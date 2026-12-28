<?php

namespace Modules\Leave\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Employee\Models\Employee;
use Modules\Leave\Models\EmployeeLeaveBalance;
use Modules\Leave\Models\Holiday;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Models\LieuLeaveClaim;

class ExternalLieuLeaveService
{
    /**
     * Allocate compensatory lieu leave from an external application webhook
     * after checkout time is recorded, adhering to Policy 3.11(f).
     *
     * @return array{claim: LieuLeaveClaim, already_processed: bool}
     */
    public function allocateFromExternal(array $payload): array
    {
        $externalRef = (string) $payload['external_reference_id'];
        $existing = LieuLeaveClaim::where('external_reference_id', $externalRef)->first();
        if ($existing) {
            if (!empty($payload['is_update'])) {
                return $this->applyCorrection($existing->id, $payload);
            }
            return ['claim' => $existing, 'already_processed' => true];
        }

        if (isset($payload['credit_days']) && (float) $payload['credit_days'] <= 0) {
            return ['type' => 'skipped', 'message' => 'Nothing to allocate: the entitlement is zero.', 'already_processed' => false];
        }

        $employee = $this->resolveEmployee((string) $payload['employee_identifier']);
        if (!$employee) {
            throw new \InvalidArgumentException('Employee not found for identifier: ' . $payload['employee_identifier']);
        }

        $workedDate = !empty($payload['worked_date'])
            ? Carbon::parse($payload['worked_date'])->startOfDay()
            : Carbon::now('Asia/Colombo')->startOfDay();

        $leaveTypeCode = strtoupper((string) ($payload['leave_type'] ?? 'LIEU'));
        $preCalculatedDuration = $payload['duration_type'] ?? null;
        $preCalculatedDays = isset($payload['credit_days']) ? (float) $payload['credit_days'] : null;

        if ($preCalculatedDuration !== null || $preCalculatedDays !== null) {
            if ($preCalculatedDays !== null) {
                $creditDays = $preCalculatedDays;
                $durationType = $preCalculatedDuration ?: ($creditDays === 0.5 ? 'half_day' : ($creditDays === 1.0 ? 'full_day' : (string) $creditDays));
            } else {
                $norm = strtolower(str_replace(' ', '_', (string) $preCalculatedDuration));
                $creditDays = match ($norm) {
                    '10am' => 0.125,
                    '11am' => 0.25,
                    'half_day' => 0.5,
                    default => 1.0,
                };
                $durationType = $norm;
            }
            $dayType = $this->resolveDayType($workedDate) ?: ($leaveTypeCode === 'NIGHT_SHIFT_RECOVERY' ? 'Weekday' : 'weekend');
            [$checkIn, $checkOut] = $this->resolveTimes($payload, $workedDate, $creditDays);
            $hoursWorked = $this->resolveHoursWorked($payload, $checkIn, $checkOut);
        } else {
            $dayType = $this->resolveDayType($workedDate);

            if (empty($payload['check_in_time']) || empty($payload['check_out_time'])) {
                throw new \DomainException('Either duration_type/credit_days or check_in_time/check_out_time must be provided.');
            }

            $checkIn = Carbon::parse($payload['check_in_time']);
            $checkOut = Carbon::parse($payload['check_out_time']);
            if ($checkOut->lessThanOrEqualTo($checkIn)) {
                // Handle overnight shift when time-only strings are passed
                $checkOut = $checkOut->copy()->addDay();
            }

            // Working day (weekday, non-holiday): apply Policy 3.11 Working Late Concessions (overrides org grace period)
            if (!$dayType) {
                $concession = $this->resolveWorkingDayConcession($checkOut);
                if (!$concession) {
                    throw new \DomainException('Working day checkout is before 9:00 PM; standard organizational grace period applies.');
                }

                return [
                    'type' => 'working_late_concession',
                    'concession' => $concession,
                    'already_processed' => false,
                ];
            }

            $hoursWorked = round($checkIn->diffInMinutes($checkOut) / 60, 2);
            [$creditDays, $durationType] = $this->calculateCreditTier($hoursWorked);

            if ($creditDays <= 0) {
                throw new \DomainException("Worked hours ({$hoursWorked}h) is under the 4-hour minimum required by Policy 3.11(f).");
            }
        }

        // Claims and balances store two decimals; credit what is stored so corrections and cancellations match.
        $creditDays = round($creditDays, 2);

        $approverId = null;
        if (!empty($payload['approved_by'])) {
            $approver = $this->resolveEmployee((string) $payload['approved_by']);
            $approverId = $approver?->id;
        }

        $expiryDays = $leaveTypeCode === 'NIGHT_SHIFT_RECOVERY' ? 3 : 30;
        $claimPrefix = $leaveTypeCode === 'NIGHT_SHIFT_RECOVERY' ? 'NSR-EXT-' : 'LL-EXT-';

        return DB::transaction(function () use (
            $externalRef,
            $payload,
            $employee,
            $workedDate,
            $dayType,
            $checkIn,
            $checkOut,
            $hoursWorked,
            $creditDays,
            $durationType,
            $approverId,
            $leaveTypeCode,
            $expiryDays,
            $claimPrefix
        ) {
            $lockedExisting = LieuLeaveClaim::where('external_reference_id', $externalRef)
                ->lockForUpdate()
                ->first();

            if ($lockedExisting) {
                return ['claim' => $lockedExisting, 'already_processed' => true];
            }

            $claim = LieuLeaveClaim::create([
                'claim_number' => $claimPrefix . strtoupper(Str::random(8)),
                'external_reference_id' => $externalRef,
                'external_source' => $payload['external_source'] ?? 'external_app',
                'employee_id' => $employee->id,
                'worked_date' => $workedDate->toDateString(),
                'start_time' => $checkIn->format('H:i:s'),
                'end_time' => $checkOut->format('H:i:s'),
                'day_type' => $dayType,
                'duration_type' => $durationType,
                'hours_worked' => $hoursWorked,
                'credit_days' => $creditDays,
                'reason' => $payload['reason'] ?? 'Allocated via external application after checkout',
                'status' => 'Approved',
                'manager_employee_id' => $approverId,
                'approved_at' => !empty($payload['approved_at']) ? Carbon::parse($payload['approved_at']) : now(),
                'expires_at' => Carbon::now('Asia/Colombo')->addDays($expiryDays)->endOfDay(),
                'is_used' => false,
            ]);

            $this->adjustBalance($employee->id, $workedDate->year, $leaveTypeCode, $creditDays);

            return ['claim' => $claim, 'already_processed' => false];
        });
    }

    /**
     * Policy 3.11 Working Late Concessions for working days (overrides org grace period).
     *
     * @return array{concession_type: string, report_time: ?string, label: string}|null
     */
    public function resolveWorkingDayConcession(Carbon $checkOut): ?array
    {
        $minutes = ($checkOut->hour * 60) + $checkOut->minute;

        // 9:00 PM (1260) - 10:30 PM (1350) -> 10:00 AM
        if ($minutes >= 1260 && $minutes <= 1350) {
            return ['concession_type' => 'late_report', 'report_time' => '10:00:00', 'label' => '10.00 a.m.'];
        }
        // 10:31 PM (1351) - 12:00 AM (0) -> 11:00 AM
        if ($minutes >= 1351 || $minutes === 0) {
            return ['concession_type' => 'late_report', 'report_time' => '11:00:00', 'label' => '11.00 a.m.'];
        }
        // 12:01 AM (1) - 3:00 AM (180) -> Half day off
        if ($minutes >= 1 && $minutes <= 180) {
            return ['concession_type' => 'half_day_off', 'report_time' => null, 'label' => 'Half day off'];
        }
        // Beyond 3:00 AM (181 - 360) -> Full day off
        if ($minutes > 180 && $minutes <= 360) {
            return ['concession_type' => 'full_day_off', 'report_time' => null, 'label' => 'Full day off'];
        }

        return null;
    }

    /**
     * Policy 3.11(f):
     * - < 4h: 0 days
     * - >= 4h and < 8h: 0.50 days (half_day)
     * - >= 8h and < 12h: 1.00 days (full_day)
     * - >= 12h: 1.50 days (one_and_half_day)
     *
     * @return array{0: float, 1: string}
     */
    public function calculateCreditTier(float $hoursWorked): array
    {
        if ($hoursWorked >= 12.0) {
            return [1.50, 'one_and_half_day'];
        }
        if ($hoursWorked >= 8.0) {
            return [1.00, 'full_day'];
        }
        if ($hoursWorked >= 4.0) {
            return [0.50, 'half_day'];
        }

        return [0.00, 'ineligible'];
    }

    protected function resolveEmployee(string $identifier): ?Employee
    {
        return Employee::where('employee_id_number', $identifier)
            ->orWhereHas('user', fn ($q) => $q->where('email', $identifier))
            ->when(is_numeric($identifier), fn ($q) => $q->orWhere('id', (int) $identifier))
            ->first();
    }

    protected function resolveDayType(Carbon $date): ?string
    {
        $holiday = Holiday::whereDate('date', $date->toDateString())->first();
        if ($holiday) {
            return $holiday->type ?? 'Public Holiday';
        }

        if ($date->isWeekend()) {
            return 'Weekend';
        }

        return null;
    }

    /**
     * Apply a corrected entitlement the external app sent for a claim it sent before.
     * A zero entitlement cancels the claim; a cancelled claim with a new entitlement is approved again.
     *
     * @return array<string, mixed>
     */
    protected function applyCorrection(int $claimId, array $payload): array
    {
        return DB::transaction(function () use ($claimId, $payload) {
            $claim = LieuLeaveClaim::lockForUpdate()->findOrFail($claimId);

            if ($claim->status === 'Expired') {
                return ['type' => 'skipped', 'message' => 'The claim has already expired; it was not changed.', 'already_processed' => false];
            }

            $leaveTypeCode = str_starts_with((string) $claim->claim_number, 'NSR-EXT-') ? 'NIGHT_SHIFT_RECOVERY' : 'LIEU';
            $year = Carbon::parse($claim->worked_date)->year;
            $oldDays = $claim->status === 'Approved' ? (float) $claim->credit_days : 0.0;
            $newDays = round(isset($payload['credit_days']) ? (float) $payload['credit_days'] : (float) $claim->credit_days, 2);

            if ($claim->is_used && $newDays < $oldDays) {
                throw new \DomainException('The employee has already used this claim; HR must adjust it by hand.');
            }

            if ($newDays <= 0) {
                if ($oldDays > 0) {
                    $this->adjustBalance($claim->employee_id, $year, $leaveTypeCode, -$oldDays);
                }
                $claim->update(['status' => 'Cancelled']);

                return ['type' => 'cancelled', 'claim' => $claim->fresh(), 'already_processed' => false];
            }

            $workedDate = Carbon::parse($claim->worked_date)->startOfDay();
            $hasTimes = !empty($payload['check_in_time']) && !empty($payload['check_out_time']);
            [$checkIn, $checkOut] = $hasTimes
                ? $this->resolveTimes($payload, $workedDate, $newDays)
                : [Carbon::parse($claim->start_time), Carbon::parse($claim->end_time)];

            $claim->update(array_filter([
                'credit_days' => $newDays,
                'duration_type' => $payload['duration_type'] ?? $claim->duration_type,
                'start_time' => $checkIn->format('H:i:s'),
                'end_time' => $checkOut->format('H:i:s'),
                'hours_worked' => isset($payload['hours_worked']) || $hasTimes
                    ? $this->resolveHoursWorked($payload, $checkIn, $checkOut)
                    : (float) $claim->hours_worked,
                'reason' => $payload['reason'] ?? null,
                'status' => 'Approved',
            ], fn ($v) => $v !== null));

            if (abs($newDays - $oldDays) > 0.0001) {
                $this->adjustBalance($claim->employee_id, $year, $leaveTypeCode, $newDays - $oldDays);
            }

            return ['type' => 'updated', 'claim' => $claim->fresh(), 'already_processed' => false];
        });
    }

    /**
     * Clock-in and clock-out on the worked date; a clock-out at or before the clock-in is the next day.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function resolveTimes(array $payload, Carbon $workedDate, float $creditDays): array
    {
        // Bare clock times ("21:30") are on the worked date; full date-times are used as given.
        $at = fn (string $time) => preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', trim($time))
            ? Carbon::parse($workedDate->toDateString() . ' ' . trim($time))
            : Carbon::parse($time);

        $checkIn = !empty($payload['check_in_time']) ? $at((string) $payload['check_in_time']) : $workedDate->copy()->setTime(9, 0);
        $checkOut = !empty($payload['check_out_time'])
            ? $at((string) $payload['check_out_time'])
            : $checkIn->copy()->addHours($creditDays === 0.5 ? 4 : 8);

        if ($checkOut->lessThanOrEqualTo($checkIn)) {
            $checkOut = $checkOut->copy()->addDay();
        }

        return [$checkIn, $checkOut];
    }

    /**
     * The hours the external app counted, else the time between clock-in and clock-out.
     */
    protected function resolveHoursWorked(array $payload, Carbon $checkIn, Carbon $checkOut): float
    {
        if (isset($payload['hours_worked']) && is_numeric($payload['hours_worked'])) {
            return round((float) $payload['hours_worked'], 2);
        }

        return round($checkIn->diffInMinutes($checkOut) / 60, 2);
    }

    /**
     * Change an employee's balance for the claim's own leave type (Lieu Leave or Night Shift Recovery).
     * A reduction never takes the allocation below what is already used.
     */
    protected function adjustBalance(int $employeeId, int $year, string $leaveTypeCode, float $delta): void
    {
        $type = LeaveType::whereRaw('UPPER(code) = ?', [strtoupper($leaveTypeCode)])->first();
        if (!$type) {
            return;
        }

        $balance = EmployeeLeaveBalance::where('employee_id', $employeeId)
            ->where('leave_type_id', $type->id)
            ->where('year', $year)
            ->lockForUpdate()
            ->first();

        if ($balance) {
            $balance->update([
                'allocated' => max((float) $balance->used, (float) $balance->allocated + $delta),
                'allocated_days' => max((float) $balance->used_days, (float) $balance->allocated_days + $delta),
            ]);
        } elseif ($delta > 0) {
            EmployeeLeaveBalance::create([
                'employee_id' => $employeeId,
                'leave_type_id' => $type->id,
                'year' => $year,
                'allocated' => $delta,
                'allocated_days' => $delta,
                'used' => 0,
                'used_days' => 0,
                'carried_forward' => 0,
            ]);
        }
    }

    /**
     * Expire unused Lieu Leave claims that are past their 30-day validity window
     * and deduct their credit_days from the employee's Lieu Leave balance.
     */
    public function expireStaleClaims(): int
    {
        $now = Carbon::now('Asia/Colombo');
        $staleClaims = LieuLeaveClaim::where('status', 'Approved')
            ->where('is_used', false)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', $now)
            ->get();

        if ($staleClaims->isEmpty()) {
            return 0;
        }

        $lieuType = LeaveType::where('code', 'LIEU')->first();
        $nsrType = LeaveType::where('code', 'NIGHT_SHIFT_RECOVERY')->first();
        $expiredCount = 0;

        DB::transaction(function () use ($staleClaims, $lieuType, $nsrType, &$expiredCount) {
            foreach ($staleClaims as $claim) {
                $claim->update(['status' => 'Expired']);
                $expiredCount++;

                $targetType = str_starts_with((string) $claim->claim_number, 'NSR-EXT-') ? $nsrType : $lieuType;

                if ($targetType) {
                    $year = Carbon::parse($claim->worked_date)->year;
                    $balance = EmployeeLeaveBalance::where('employee_id', $claim->employee_id)
                        ->where('leave_type_id', $targetType->id)
                        ->where('year', $year)
                        ->lockForUpdate()
                        ->first();

                    if ($balance) {
                        $deduct = (float) $claim->credit_days;
                        $minAllowed = (float) $balance->used;
                        $newAllocated = max($minAllowed, (float) $balance->allocated - $deduct);
                        $newAllocatedDays = max((float) $balance->used_days, (float) $balance->allocated_days - $deduct);

                        $balance->update([
                            'allocated' => $newAllocated,
                            'allocated_days' => $newAllocatedDays,
                        ]);
                    }
                }
            }
        });

        return $expiredCount;
    }
}
