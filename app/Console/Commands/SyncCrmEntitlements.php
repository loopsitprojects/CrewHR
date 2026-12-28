<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Employee\Models\Employee;
use Modules\Leave\Models\EmployeeLeaveBalance;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Models\LieuLeaveClaim;

class SyncCrmEntitlements extends Command
{
    protected $signature = 'crm:sync-entitlements {--from=} {--to=}';

    protected $description = 'Daily sync of Lieu Leave and Late Work Recovery entitlements from CRM API';

    public function handle(): int
    {
        $url = rtrim((string) config('services.crm.url'), '/');
        $secret = (string) config('services.crm.secret');

        if (!$url || !$secret) {
            $this->error('CRM_ENTITLEMENTS_URL or CRM_ENTITLEMENTS_SECRET is not configured.');
            return self::FAILURE;
        }

        $tz = 'Asia/Colombo';
        $from = $this->option('from') ?: Carbon::now($tz)->subDays(30)->toDateString();
        $to = $this->option('to') ?: Carbon::now($tz)->toDateString();

        try {
            $response = Http::withToken($secret)
                ->acceptJson()
                ->timeout(30)
                ->get("{$url}/api/hr/entitlements", [
                    'from' => $from,
                    'to' => $to,
                ])
                ->throw();
        } catch (\Throwable $e) {
            $this->error('CRM API call failed: ' . $e->getMessage());
            return self::FAILURE;
        }

        $recoveries = (array) $response->json('data.late_work_recoveries', []);
        $lieuLeaves = (array) $response->json('data.lieu_leaves', []);
        $cancellations = (array) $response->json('data.cancelled', []);

        $activeRefs = [];
        $cancelledCount = 0;
        $usedRefs = [];

        DB::transaction(function () use ($recoveries, $lieuLeaves, $cancellations, $from, $to, &$activeRefs, &$cancelledCount, &$usedRefs) {
            foreach ($lieuLeaves as $item) {
                $ref = (string) ($item['reference_number'] ?? '');
                if (!$ref) continue;
                $activeRefs[] = $ref;

                $emp = $this->resolveEmployee($item['employee'] ?? []);
                if (!$emp) continue;

                $work = (array) ($item['work'] ?? []);
                $workedDate = Carbon::parse($work['date'] ?? now())->startOfDay();
                $days = (float) ($item['lieu_leave_count'] ?? ($item['lieu_leave']['days'] ?? 0));
                $code = strtolower((string) ($item['lieu_leave']['code'] ?? ($days <= 0.5 ? 'half' : 'full')));
                $durationType = $code === 'half' ? 'half_day' : ($code === 'one_and_half' ? 'one_and_half' : 'full_day');

                $this->upsertClaim(
                    $ref,
                    'LIEU',
                    'LL-EXT-',
                    $emp->id,
                    $workedDate,
                    $work['actual_clock_in'] ?? $work['start_time'] ?? '09:00',
                    $work['actual_clock_out'] ?? $work['finish_time'] ?? '17:00',
                    $work['work_category'] ?? 'weekend',
                    $durationType,
                    (float) ($work['duration_hours'] ?? 0),
                    $days,
                    $item['lieu_leave']['entitled'] ?? $work['reason'] ?? 'Lieu leave entitled',
                    30
                );
            }

            foreach ($recoveries as $item) {
                $ref = (string) ($item['reference_number'] ?? '');
                if (!$ref) continue;
                $activeRefs[] = $ref;

                $emp = $this->resolveEmployee($item['employee'] ?? []);
                if (!$emp) continue;

                $work = (array) ($item['work'] ?? []);
                $nsr = (array) ($item['late_work_recovery'] ?? []);
                $workedDate = Carbon::parse($work['date'] ?? now())->startOfDay();
                if (($nsr['format'] ?? '') === 'hours' || isset($nsr['recovery_hours'])) {
                    $recoveryHours = (float) ($nsr['recovery_hours'] ?? 0);
                    $days = round($recoveryHours / 8, 4);
                    $durationType = 'hours_' . str_replace('.', '_', (string) $recoveryHours);
                } else {
                    $code = strtolower((string) ($nsr['code'] ?? '10am'));
                    $days = match ($code) {
                        '10am' => 0.125,
                        '11am' => 0.25,
                        'half' => 0.5,
                        'full' => 1.0,
                        default => 0.125,
                    };
                    $durationType = match ($code) {
                        'half' => 'half_day',
                        'full' => 'full_day',
                        default => $code,
                    };
                }

                $this->upsertClaim(
                    $ref,
                    'NIGHT_SHIFT_RECOVERY',
                    'NSR-EXT-',
                    $emp->id,
                    $workedDate,
                    $work['actual_clock_in'] ?? '09:00',
                    $work['actual_clock_out'] ?? '22:00',
                    'weekday',
                    $durationType,
                    0,
                    $days,
                    trim('Night Shift Recovery: ' . ($nsr['label'] ?? $nsr['time_to_report'] ?? '')),
                    3
                );
            }

            // Requests the CRM reports as deleted or un-approved. This covers claims from the
            // webhook too, and shifts older than the sync window. A reference that is listed
            // as active again was re-approved after the cancellation, so it is kept.
            foreach ($cancellations as $item) {
                $ref = (string) ($item['reference_number'] ?? '');
                if (!$ref || in_array($ref, $activeRefs, true)) continue;

                $claim = LieuLeaveClaim::where('external_reference_id', $ref)
                    ->where('status', 'Approved')
                    ->lockForUpdate()
                    ->first();
                if (!$claim) continue;

                if ($claim->is_used) {
                    $usedRefs[] = $ref;
                    continue;
                }

                $this->cancelClaim($claim);
                $cancelledCount++;
            }

            // Cancel any previously synced CRM records in [from, to] that are no longer listed
            $toCancel = LieuLeaveClaim::where('external_source', 'crm_entitlements')
                ->whereBetween('worked_date', [$from, $to])
                ->where('status', 'Approved')
                ->where('is_used', false)
                ->when(!empty($activeRefs), fn($q) => $q->whereNotIn('external_reference_id', $activeRefs))
                ->get();

            foreach ($toCancel as $stale) {
                $this->cancelClaim($stale);
                $cancelledCount++;
            }
        });

        $this->info('CRM sync complete: ' . count($lieuLeaves) . ' lieu leave(s), ' . count($recoveries) . ' late work recovery(ies), ' . $cancelledCount . ' cancelled.');

        foreach (array_unique($usedRefs) as $ref) {
            $this->warn("CRM cancelled {$ref}, but the employee has already used it; left for HR to review.");
        }

        return self::SUCCESS;
    }

    protected function cancelClaim(LieuLeaveClaim $claim): void
    {
        $leaveTypeCode = str_starts_with((string) $claim->claim_number, 'NSR-EXT-') ? 'NIGHT_SHIFT_RECOVERY' : 'LIEU';
        $this->adjustBalance($claim->employee_id, Carbon::parse($claim->worked_date)->year, $leaveTypeCode, -(float) $claim->credit_days);
        $claim->update(['status' => 'Cancelled']);
    }

    protected function resolveEmployee(array $empData): ?Employee
    {
        if (!empty($empData['employee_number'])) {
            $raw = trim((string) $empData['employee_number']);
            $stripped = ltrim($raw, '0') ?: $raw;
            $digits = preg_replace('/^\D+/', '', $raw) ?: $raw;
            $digitsStripped = ltrim($digits, '0') ?: $digits;

            $emp = Employee::whereIn('employee_id_number', array_unique([
                    $raw,
                    $stripped,
                    'BIO-' . $raw,
                    'BIO-' . $stripped,
                    $digits,
                    $digitsStripped,
                    'BIO-' . $digits,
                    'BIO-' . $digitsStripped,
                ]))
                ->orWhereIn('biometric_id', array_unique([$raw, $stripped, $digits, $digitsStripped]))
                ->first();
            if ($emp) return $emp;
        }

        if (!empty($empData['email'])) {
            $email = (string) $empData['email'];
            return Employee::where('company_email', $email)
                ->orWhereHas('user', fn($q) => $q->where('email', $email))
                ->first();
        }

        return null;
    }

    protected function upsertClaim(
        string $ref,
        string $leaveTypeCode,
        string $prefix,
        int $employeeId,
        Carbon $workedDate,
        string $startTime,
        string $endTime,
        string $dayType,
        string $durationType,
        float $hoursWorked,
        float $creditDays,
        string $reason,
        int $expiryDays
    ): void {
        $existing = LieuLeaveClaim::where('external_reference_id', $ref)->lockForUpdate()->first();

        if ($existing) {
            // An expired claim stays expired: reviving it would put it back on the cards, and
            // the daily expiry job would then deduct its days from the balance a second time.
            if ($existing->status === 'Expired') {
                return;
            }

            // A cancelled claim had its days taken off the balance, so a re-approval adds them all back.
            $oldDays = $existing->status === 'Cancelled' ? 0.0 : (float) $existing->credit_days;
            $diff = $creditDays - $oldDays;

            $existing->update([
                'duration_type' => $durationType,
                'credit_days' => $creditDays,
                'hours_worked' => $hoursWorked,
                'reason' => $reason,
                'status' => 'Approved',
            ]);

            if (abs($diff) > 0.0001) {
                $this->adjustBalance($employeeId, $workedDate->year, $leaveTypeCode, $diff);
            }
            return;
        }

        LieuLeaveClaim::create([
            'claim_number' => $prefix . strtoupper(Str::random(8)),
            'external_reference_id' => $ref,
            'external_source' => 'crm_entitlements',
            'employee_id' => $employeeId,
            'worked_date' => $workedDate->toDateString(),
            'start_time' => $startTime,
            'end_time' => $endTime,
            'day_type' => $dayType,
            'duration_type' => $durationType,
            'hours_worked' => $hoursWorked,
            'credit_days' => $creditDays,
            'reason' => $reason,
            'status' => 'Approved',
            'approved_at' => now(),
            'expires_at' => Carbon::now('Asia/Colombo')->addDays($expiryDays)->endOfDay(),
            'is_used' => false,
        ]);

        $this->adjustBalance($employeeId, $workedDate->year, $leaveTypeCode, $creditDays);

        $emp = Employee::find($employeeId);
        if ($emp && $emp->user_id) {
            $title = $leaveTypeCode === 'NIGHT_SHIFT_RECOVERY'
                ? 'Night Shift Recovery Credited'
                : 'Lieu Leave Credited';
            $expiryLabel = $leaveTypeCode === 'NIGHT_SHIFT_RECOVERY' ? '3 days' : '30 days';
            $message = $leaveTypeCode === 'NIGHT_SHIFT_RECOVERY'
                ? "You received a Night Shift Recovery ({$durationType}) for {$workedDate->toDateString()}. Please use it within {$expiryLabel}."
                : "You received {$creditDays} Lieu Leave day(s) for {$workedDate->toDateString()}. Please use it within {$expiryLabel}.";

            \App\Models\HrNotification::create([
                'user_id' => $emp->user_id,
                'title' => $title,
                'message' => $message,
                'type' => 'leave_approved',
                'is_read' => false,
                'action_url' => route('dashboard'),
            ]);
        }
    }

    protected function adjustBalance(int $employeeId, int $year, string $leaveTypeCode, float $delta): void
    {
        $type = LeaveType::where('code', $leaveTypeCode)->first();
        if (!$type) return;

        $balance = EmployeeLeaveBalance::where('employee_id', $employeeId)
            ->where('leave_type_id', $type->id)
            ->where('year', $year)
            ->lockForUpdate()
            ->first();

        if ($balance) {
            $newAlloc = max((float) $balance->used, (float) $balance->allocated + $delta);
            $newAllocDays = max((float) $balance->used_days, (float) $balance->allocated_days + $delta);
            $balance->update([
                'allocated' => $newAlloc,
                'allocated_days' => $newAllocDays,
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
}
