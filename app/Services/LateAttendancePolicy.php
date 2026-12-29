<?php

namespace App\Services;

use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Leave\Models\LeaveRequest;

/**
 * Daily rules of the Late Attendance policy (Policy Update, 20 Oct 2026, sections 3 and 5).
 *
 *   clock-in by shift start + 30 min (9:30)          -> on time
 *   up to shift start + 90 min (10:30)               -> one late mark   (status "Late")
 *   after that                                       -> half day        (status "Half Day")
 *
 * A late arrival is not a late mark when covered by approved short leave, approved duty leave
 * applied for in advance or within 24 hours, or an approved late-work (Night Shift Recovery)
 * concession, which moves the start time.
 *
 * Only applies while a Super Admin has switched the policy on; otherwise the old rules stand.
 */
class LateAttendancePolicy
{
    public const GRACE_MINUTES = 30;
    public const HALF_DAY_AFTER_MINUTES = 90;

    public static function enabled(): bool
    {
        return Setting::isLatePolicyEnabled();
    }

    /**
     * Apply the policy on top of the status the old rules worked out.
     *
     * @return array{0: string, 1: ?string} [status, late_policy_result]
     */
    public function apply(int $employeeId, string $date, ?Carbon $clockIn, string $computedStatus): array
    {
        if (!$clockIn || !static::enabled() || in_array($computedStatus, ['Absent', 'Holiday'], true)) {
            return [$computedStatus, null];
        }

        [$status, $result] = $this->evaluate($employeeId, $date, $clockIn);

        // On time, but the old rules made it a half day for working too few hours: keep that.
        if ($status === 'Present' && $computedStatus === 'Half Day') {
            return ['Half Day', $result];
        }

        return [$status, $result];
    }

    /**
     * @return array{0: string, 1: string} [status, late_policy_result]
     */
    public function evaluate(int $employeeId, string $date, Carbon $clockIn): array
    {
        $tz = $clockIn->getTimezone();
        $shiftStart = (string) (DB::table('settings')->where('key', 'shift_start_time')->value('value') ?: '09:00');
        $start = Carbon::parse($date . ' ' . $shiftStart, $tz);
        $concession = false;

        $recovery = $this->approvedLeave($employeeId, $date, ['NIGHT_SHIFT_RECOVERY'])->first();
        if ($recovery) {
            $category = $recovery->concession_category;
            if ($category === 'full_day_off') {
                return ['On Leave', 'exempt_concession'];
            }
            $moved = match (true) {
                $category === 'report_10am' || $recovery->night_report_time === '10:00:00' => '10:00:00',
                $category === 'report_11am' || $recovery->night_report_time === '11:00:00' => '11:00:00',
                $category === 'half_day_off' => '13:00:00',
                default => null,
            };
            if ($moved) {
                $start = Carbon::parse($date . ' ' . $moved, $tz);
                $concession = true;
            }
        }

        if ($clockIn->lessThanOrEqualTo($start->copy()->addMinutes(self::GRACE_MINUTES))) {
            return ['Present', $concession ? 'exempt_concession' : 'on_time'];
        }

        foreach ($this->approvedLeave($employeeId, $date, ['SHORT', 'DUTY'])->get() as $leave) {
            if ($leave->leaveType?->code === 'SHORT') {
                return ['Present', 'exempt_short'];
            }
            // Duty leave counts only if applied for before, or within 24 hours of, the late arrival.
            if ($leave->created_at && $leave->created_at->lessThanOrEqualTo($clockIn->copy()->addDay())) {
                return ['Present', 'exempt_duty'];
            }
        }

        if ($clockIn->lessThanOrEqualTo($start->copy()->addMinutes(self::HALF_DAY_AFTER_MINUTES))) {
            return ['Late', 'late_mark'];
        }

        return ['Half Day', 'half_day'];
    }

    private function approvedLeave(int $employeeId, string $date, array $codes)
    {
        return LeaveRequest::with('leaveType')
            ->where('employee_id', $employeeId)
            ->where('status', 'Approved')
            ->whereNull('late_mark_deduction_id') // short leave taken *as* a late-mark deduction is no excuse
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->whereHas('leaveType', fn ($q) => $q->whereIn('code', $codes))
            ->orderBy('created_at');
    }
}
