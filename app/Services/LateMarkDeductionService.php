<?php

namespace App\Services;

use App\Models\LateMarkDeduction;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Attendance\Models\Attendance;
use Modules\Attendance\Models\AttendanceAdjustment;
use Modules\Employee\Models\Employee;
use Modules\Leave\Models\EmployeeLeaveBalance;
use Modules\Leave\Models\Holiday;
use Modules\Leave\Models\LeaveRequest;
use Modules\Leave\Models\LeaveType;
use RuntimeException;

/**
 * Month-end part of the Late Attendance policy (sections 4, 6 and 8).
 *
 *   late marks 1–3             no deduction
 *   4th and 5th                one short leave each (0.5 day casual if none left that month)
 *   every 2 after the 5th      0.5 day casual leave
 *   each day after 10:30       0.5 day casual leave (section 3)
 *   casual leave run out       the rest is no-pay
 *
 * A working day with no clock-in counts as a late mark unless the employee raised a
 * correction request that same day (section 6). The month that holds the policy's
 * effective date is record-only (section 8). HR reviews each month before it is applied.
 */
class LateMarkDeductionService
{
    public const FREE_MARKS = 3;
    public const SHORT_LEAVE_MARKS = 2;
    public const DEFAULT_SHORT_QUOTA = 2;

    public static function effectiveDate(): ?Carbon
    {
        $value = Setting::get('late_policy_effective_date');

        return $value ? Carbon::parse($value)->startOfDay() : null;
    }

    /** before | record_only | deductions | unset */
    public static function periodStatus(int $year, int $month): string
    {
        $effective = static::effectiveDate();
        if (!$effective) {
            return 'unset';
        }
        $monthStart = Carbon::create($year, $month, 1)->startOfDay();
        if ($monthStart->copy()->endOfMonth()->lt($effective)) {
            return 'before';
        }

        return $monthStart->isSameMonth($effective) ? 'record_only' : 'deductions';
    }

    /**
     * Count one employee's month and work out the deduction.
     */
    public function calculate(Employee $employee, int $year, int $month): array
    {
        $monthStart = Carbon::create($year, $month, 1)->startOfDay();
        $from = $monthStart->copy();
        if ($effective = static::effectiveDate()) {
            $from = $from->max($effective);
        }
        if ($employee->joined_date) {
            $from = $from->max(Carbon::parse($employee->joined_date)->startOfDay());
        }
        // Only finished days: today can still change. Nothing after a resigned employee's last day.
        $to = $monthStart->copy()->endOfMonth()->startOfDay()->min(Carbon::today()->subDay());
        if ($employee->isResigned() && $employee->resigned_on) {
            $to = $to->min(Carbon::parse($employee->resigned_on)->startOfDay());
        }

        $late = $half = $missed = [];

        if ($from->lte($to)) {
            $rows = Attendance::where('employee_id', $employee->id)
                ->whereDate('date', '>=', $from->toDateString())
                ->whereDate('date', '<=', $to->toDateString())
                ->get()
                ->keyBy(fn ($a) => $a->date->toDateString());

            foreach ($rows as $date => $att) {
                if ($att->status === 'Late' && ($att->late_policy_result === 'late_mark' || $att->status_manual)) {
                    $late[] = $date;
                } elseif ($att->status === 'Half Day' && $att->late_policy_result === 'half_day' && !$att->status_manual) {
                    $half[] = $date;
                }
            }

            // Section 6 only for people who use the fingerprint machine.
            if ($employee->biometric_id) {
                $missed = $this->missedClockIns($employee, $from, $to, $rows);
            }
        }

        return $this->deduction($employee, $year, $month, $late, $missed, $half);
    }

    private function missedClockIns(Employee $employee, Carbon $from, Carbon $to, $rows): array
    {
        $holidays = Holiday::whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->pluck('date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->flip();

        $leaves = LeaveRequest::where('employee_id', $employee->id)
            ->where('status', 'Approved')
            ->whereNull('late_mark_deduction_id')
            ->whereDate('start_date', '<=', $to->toDateString())
            ->whereDate('end_date', '>=', $from->toDateString())
            ->get(['start_date', 'end_date']);

        $reportedSameDay = AttendanceAdjustment::where('employee_id', $employee->id)
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->get(['date', 'created_at'])
            ->filter(fn ($a) => $a->created_at && Carbon::parse($a->date)->isSameDay($a->created_at))
            ->map(fn ($a) => Carbon::parse($a->date)->toDateString())
            ->flip();

        $missed = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $date = $d->toDateString();
            if ($d->isWeekend() || isset($holidays[$date]) || isset($reportedSameDay[$date])) {
                continue;
            }
            $att = $rows[$date] ?? null;
            if ($att && ($att->clock_in || in_array($att->status, ['On Leave', 'Holiday'], true) || $att->status_manual)) {
                continue;
            }
            $onLeave = $leaves->contains(fn ($l) => Carbon::parse($l->start_date)->lte($d) && Carbon::parse($l->end_date)->gte($d));
            if (!$onLeave) {
                $missed[] = $date;
            }
        }

        return $missed;
    }

    private function deduction(Employee $employee, int $year, int $month, array $late, array $missed, array $half): array
    {
        $total = count($late) + count($missed);
        $shortNeeded = min(self::SHORT_LEAVE_MARKS, max(0, $total - self::FREE_MARKS));
        $shortLeft = max(0, $this->shortQuota() - $this->shortUsed($employee, $year, $month));
        $short = min($shortNeeded, $shortLeft);
        $shortfall = $shortNeeded - $short;

        $afterFifth = max(0, $total - self::FREE_MARKS - self::SHORT_LEAVE_MARKS);
        $casualNeeded = floor($afterFifth / 2) * 0.5 + count($half) * 0.5 + $shortfall * 0.5;
        $casualLeft = max(0.0, $this->casualLeft($employee, $year));
        $casual = min($casualNeeded, $casualLeft);

        return [
            'late_marks' => count($late),
            'missed_clockins' => count($missed),
            'half_days' => count($half),
            'short_leaves' => $short,
            'casual_days' => round($casual, 2),
            'no_pay_days' => round($casualNeeded - $casual, 2),
            'details' => [
                'late' => $late,
                'missed' => $missed,
                'half' => $half,
                'short_needed' => $shortNeeded,
                'short_left' => $shortLeft,
                'casual_left' => round($casualLeft, 2),
            ],
        ];
    }

    /**
     * Create or refresh the draft rows for a month. Applied rows are never touched;
     * rows HR adjusted keep HR's deduction and only get fresh counts.
     */
    public function generate(int $year, int $month): int
    {
        $recordOnly = static::periodStatus($year, $month) === 'record_only';
        $touched = 0;

        foreach (Employee::orderBy('id')->get() as $employee) {
            $row = LateMarkDeduction::firstOrNew(['employee_id' => $employee->id, 'year' => $year, 'month' => $month]);
            if ($row->isApplied()) {
                continue;
            }

            $calc = $this->calculate($employee, $year, $month);
            if (!$row->exists && $calc['late_marks'] + $calc['missed_clockins'] + $calc['half_days'] === 0) {
                continue;
            }

            $counts = array_intersect_key($calc, array_flip(['late_marks', 'missed_clockins', 'half_days', 'details']));
            $row->fill($row->adjusted ? $counts : $calc);
            $row->record_only = $recordOnly;
            $row->status = $row->isReverted() ? 'reverted' : 'draft'; // a reverted month waits for a person
            $row->save();
            $touched++;
        }

        return $touched;
    }

    /**
     * Record the deduction as approved leave, so balances, usage records and the
     * leave calendar all show it the same way as leave an employee applied for.
     */
    public function apply(LateMarkDeduction $row, ?int $userId): void
    {
        if ($row->isApplied()) {
            throw new RuntimeException('This month has already been applied.');
        }
        if ($row->record_only) {
            throw new RuntimeException('This is the record-only first month (policy section 8): nothing is deducted.');
        }

        DB::transaction(function () use ($row, $userId) {
            $date = Carbon::create($row->year, $row->month, 1)->endOfMonth()->toDateString();
            $label = Carbon::create($row->year, $row->month, 1)->format('F Y');
            $reason = "Late attendance deduction for {$label}: {$row->totalMarks()} late mark(s)"
                . ($row->half_days ? ", {$row->half_days} arrival(s) after 10:30" : '') . '.';
            $n = 0;

            $make = function (string $code, float $duration, array $extra = []) use ($row, $date, $reason, &$n) {
                $type = LeaveType::whereRaw('UPPER(code) = ?', [$code])->first();
                if (!$type) {
                    throw new RuntimeException("Leave type {$code} is missing.");
                }
                LeaveRequest::create(array_merge([
                    'req_number' => sprintf('LATE-%04d%02d-%d-%d', $row->year, $row->month, $row->id, ++$n),
                    'employee_id' => $row->employee_id,
                    'leave_type_id' => $type->id,
                    'start_date' => $date,
                    'end_date' => $date,
                    'duration' => $duration,
                    'status' => 'Approved',
                    'covering_status' => 'Approved',
                    'manager_status' => 'Approved',
                    'hr_status' => 'Approved',
                    'reason' => $reason,
                    'applied_at' => Carbon::today()->toDateString(),
                    'is_refunded' => false,
                    'late_mark_deduction_id' => $row->id,
                ], $extra));

                if ($code !== 'SHORT' && $duration > 0) {
                    EmployeeLeaveBalance::firstOrCreate(
                        ['employee_id' => $row->employee_id, 'leave_type_id' => $type->id, 'year' => $row->year],
                        ['allocated' => $type->days, 'used' => 0, 'carried_forward' => 0]
                    )->increment('used', $duration);
                }
            };

            for ($i = 0; $i < $row->short_leaves; $i++) {
                $make('SHORT', 0, ['is_short_leave' => true, 'short_leave_slot' => 'Late-mark deduction']);
            }
            if ($row->casual_days > 0) {
                $make('CASUAL', $row->casual_days);
            }
            if ($row->no_pay_days > 0) {
                $make('NO_PAY', $row->no_pay_days);
            }

            $row->forceFill([
                'status' => 'applied', 'applied_at' => now(), 'applied_by' => $userId,
                'reverted_at' => null, 'reverted_by' => null,
            ])->save();
        });

        NotificationService::notifyLateMarkDeductionApplied($row);
    }

    /**
     * Take an applied deduction back: remove the leave it recorded and return the days
     * to the balances. The row stays as "reverted", so automatic deduction won't apply
     * it again; a person can still apply it later.
     */
    public function revert(LateMarkDeduction $row, ?int $userId): void
    {
        if (!$row->isApplied()) {
            throw new RuntimeException('Only an applied deduction can be reverted.');
        }

        DB::transaction(function () use ($row, $userId) {
            foreach (LeaveRequest::with('leaveType')->where('late_mark_deduction_id', $row->id)->get() as $leave) {
                $code = strtoupper((string) $leave->leaveType?->code);
                if ($code !== 'SHORT' && (float) $leave->duration > 0) {
                    $balance = EmployeeLeaveBalance::where([
                        'employee_id' => $row->employee_id, 'leave_type_id' => $leave->leave_type_id, 'year' => $row->year,
                    ])->first();
                    if ($balance) {
                        $balance->used = max(0, (float) $balance->used - (float) $leave->duration);
                        $balance->save();
                    }
                }
                $leave->delete();
            }

            $row->forceFill([
                'status' => 'reverted', 'applied_at' => null, 'applied_by' => null,
                'reverted_at' => now(), 'reverted_by' => $userId,
            ])->save();
        });

        NotificationService::notifyLateMarkDeductionReverted($row);
    }

    /**
     * Automatic deduction: once a month is over (and past the record-only first month),
     * apply every draft. Reverted rows are left for a person to decide.
     *
     * @return int how many were applied
     */
    public function autoApply(int $year, int $month): int
    {
        if (!Setting::isLateAutoDeductEnabled() || !LateAttendancePolicy::enabled()) {
            return 0;
        }
        $monthEnd = Carbon::create($year, $month, 1)->endOfMonth();
        if ($monthEnd->gte(Carbon::today()) || static::periodStatus($year, $month) !== 'deductions') {
            return 0;
        }

        $applied = 0;
        $rows = LateMarkDeduction::where(['year' => $year, 'month' => $month, 'status' => 'draft', 'record_only' => false])->get();
        foreach ($rows as $row) {
            $this->apply($row, null);
            $applied++;
        }

        return $applied;
    }

    private function shortQuota(): int
    {
        $days = (int) (LeaveType::whereRaw('UPPER(code) = ?', ['SHORT'])->value('days') ?? 0);

        return $days > 0 ? $days : self::DEFAULT_SHORT_QUOTA;
    }

    private function shortUsed(Employee $employee, int $year, int $month): int
    {
        return LeaveRequest::where('employee_id', $employee->id)
            ->whereNull('late_mark_deduction_id')
            ->where(fn ($q) => $q->where('is_short_leave', true)->orWhereHas('leaveType', fn ($t) => $t->where('code', 'SHORT')))
            ->whereYear('start_date', $year)
            ->whereMonth('start_date', $month)
            ->whereNotIn('status', ['Rejected', 'Canceled', 'Cancelled'])
            ->count();
    }

    private function casualLeft(Employee $employee, int $year): float
    {
        $type = LeaveType::whereRaw('UPPER(code) = ?', ['CASUAL'])->first();
        if (!$type) {
            return 0.0;
        }
        $balance = EmployeeLeaveBalance::where(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => $year])->first();
        if (!$balance) {
            return (float) $type->days;
        }

        return (float) $balance->allocated + (float) $balance->carried_forward - (float) $balance->used;
    }
}
