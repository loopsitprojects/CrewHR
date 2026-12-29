<?php

namespace App\Console\Commands;

use App\Services\LateAttendancePolicy;
use App\Services\LateMarkDeductionService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Counts a month's late marks into draft deductions for HR to review. Runs on the 1st
 * for the month just finished; nothing is applied until HR presses Apply.
 */
class CountLateMarks extends Command
{
    protected $signature = 'attendance:count-late-marks {--year=} {--month=}';

    protected $description = 'Count late marks for a month into draft deductions for HR review';

    public function handle(LateMarkDeductionService $service): int
    {
        if (!LateAttendancePolicy::enabled()) {
            $this->info('Late Attendance policy is switched off: nothing counted.');
            return self::SUCCESS;
        }

        $last = Carbon::today()->subMonthNoOverflow();
        $year = (int) ($this->option('year') ?: $last->year);
        $month = (int) ($this->option('month') ?: $last->month);

        $status = LateMarkDeductionService::periodStatus($year, $month);
        if (in_array($status, ['unset', 'before'], true)) {
            $this->info($status === 'unset' ? 'No policy effective date set: nothing counted.' : 'Month is before the effective date: nothing counted.');
            return self::SUCCESS;
        }

        $n = $service->generate($year, $month);
        $this->info(sprintf('Late marks counted for %04d-%02d: %d employee(s) to review.', $year, $month, $n));

        return self::SUCCESS;
    }
}
