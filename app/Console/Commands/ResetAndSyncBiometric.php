<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Attendance\Models\Attendance;
use Modules\Employee\Models\Employee;

class ResetAndSyncBiometric extends Command
{
    protected $signature = 'biometric:reset-and-sync
                            {--token= : Bearer token (defaults to BIOMETRIC_API_TOKEN env)}
                            {--from= : Optional start date filter for attendance (YYYY-MM-DD)}
                            {--force : Skip confirmation prompt}';

    protected $description = 'Remove dummy employees/attendance (keeping Super Admin) and sync all employees and attendance from the biometric API';

    public function handle(): int
    {
        $token = $this->option('token') ?: env('BIOMETRIC_API_TOKEN');

        if (empty($token)) {
            $this->error('Missing API token. Pass --token=... or set BIOMETRIC_API_TOKEN in .env.');
            return self::FAILURE;
        }

        if (!$this->option('force') && !$this->confirm('This will delete all non-Super-Admin employees and all attendance records, then sync from the biometric API. Continue?')) {
            return self::SUCCESS;
        }

        $superAdminEmployees = Employee::whereIn('system_role', ['Super Admin', 'Super (Admin)'])->get();
        $keepEmployeeIds = $superAdminEmployees->pluck('id')->all();
        $keepUserIds = $superAdminEmployees->pluck('user_id')->filter()->all();

        DB::transaction(function () use ($keepEmployeeIds, $keepUserIds) {
            if (Schema::hasTable('attendance_adjustments')) {
                DB::table('attendance_adjustments')->delete();
            }
            Attendance::query()->delete();

            Employee::whereNotIn('id', $keepEmployeeIds)->delete();
            User::whereNotIn('id', $keepUserIds)->delete();
        });

        $this->info('Cleared dummy attendance and non-Super-Admin employees.');

        $this->call('biometric:sync-employees', ['--token' => $token]);

        $attArgs = ['--token' => $token];
        if ($this->option('from')) {
            $attArgs['--from'] = $this->option('from');
        }
        $this->call('biometric:sync-attendance', $attArgs);

        return self::SUCCESS;
    }
}
