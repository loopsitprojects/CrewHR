<?php

namespace App\Console\Commands;

use App\Services\LateAttendancePolicy;
use App\Services\LateMarkDeductionService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Keeps the Late Marks page up to date: every night it counts last month and this month
 * so far. When a Super Admin has switched on automatic deduction, a finished month's
 * deductions are applied too; otherwise they wait for HR to press Apply.
 */
class CountLateMarks extends Command
{
    protected $signature = 'attendance:count-late-marks {--year=} {--month=}';

    protected $description = 'Count late marks into the Late Marks page, and apply finished months when auto-deduct is on';

    public function handle(LateMarkDeductionService $service): int
    {
        if (!LateAttendancePolicy::enabled()) {
            $this->info('Late Attendance policy is switched off: nothing counted.');
            return self::SUCCESS;
        }

        if ($this->option('year') && $this->option('month')) {
            $periods = [[(int) $this->option('year'), (int) $this->option('month')]];
        } else {
            $last = Carbon::today()->subMonthNoOverflow();
            $periods = [[$last->year, $last->month], [Carbon::today()->year, Carbon::today()->month]];
        }

        foreach ($periods as [$year, $month]) {
            $label = sprintf('%04d-%02d', $year, $month);
            $status = LateMarkDeductionService::periodStatus($year, $month);
            if (in_array($status, ['unset', 'before'], true)) {
                $this->info("{$label}: " . ($status === 'unset' ? 'no policy effective date set' : 'before the effective date') . ', nothing counted.');
                continue;
            }

            $counted = $service->generate($year, $month);
            $applied = $service->autoApply($year, $month);
            $this->info("{$label}: {$counted} employee(s) counted" . ($applied ? ", {$applied} deduction(s) applied automatically" : '') . '.');
        }

        return self::SUCCESS;
    }
}
