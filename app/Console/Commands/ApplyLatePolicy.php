<?php

namespace App\Console\Commands;

use App\Services\LateAttendancePolicy;
use Illuminate\Console\Command;
use Modules\Attendance\Models\Attendance;

/**
 * Re-marks recent attendance days under the Late Attendance policy, so short leave,
 * duty leave or a night-shift concession approved after the day was marked removes
 * the late mark. Days whose status HR set by hand are left alone.
 */
class ApplyLatePolicy extends Command
{
    protected $signature = 'attendance:apply-late-policy {--days=40 : How many days back to re-check}';

    protected $description = 'Re-apply the Late Attendance policy daily rules to recent attendance';

    public function handle(LateAttendancePolicy $policy): int
    {
        if (!LateAttendancePolicy::enabled()) {
            $this->info('Late Attendance policy is switched off: nothing to do.');
            return self::SUCCESS;
        }

        $from = now()->subDays(max(1, (int) $this->option('days')))->toDateString();
        $changed = 0;

        Attendance::whereDate('date', '>=', $from)
            ->whereNotNull('clock_in')
            ->where('status_manual', false)
            ->where(function ($q) {
                $q->whereIn('status', ['Present', 'Late', 'Half Day'])->orWhereNotNull('late_policy_result');
            })
            ->orderBy('id')
            ->chunkById(500, function ($rows) use ($policy, &$changed) {
                foreach ($rows as $att) {
                    // A half day the policy didn't cause came from working too few hours: keep it.
                    $base = ($att->status === 'Half Day' && $att->late_policy_result !== 'half_day') ? 'Half Day' : 'Present';
                    [$status, $result] = $policy->apply($att->employee_id, $att->date->toDateString(), $att->clock_in, $base);

                    if ($att->status !== $status || $att->late_policy_result !== $result) {
                        $att->forceFill(['status' => $status, 'late_policy_result' => $result])->save();
                        $changed++;
                    }
                }
            });

        $this->info("Late Attendance policy applied from {$from}: {$changed} day(s) updated.");

        return self::SUCCESS;
    }
}
