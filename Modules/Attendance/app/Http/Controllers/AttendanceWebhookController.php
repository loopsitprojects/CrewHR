<?php

namespace Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use App\Models\User;
use Modules\Attendance\Models\Attendance;
use Modules\Employee\Models\Department;
use Modules\Employee\Models\Designation;
use Modules\Employee\Models\Employee;

class AttendanceWebhookController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'event' => ['nullable', 'string'],
            'webhook_id' => ['nullable', 'integer'],
            'sent_at' => ['nullable', 'string'],
            'count' => ['nullable', 'integer'],
            'data' => ['required', 'array'],
            'data.*.user_id' => ['required', 'string'],
            'data.*.employee_name' => ['nullable', 'string'],
            'data.*.date' => ['required', 'string'],
            'data.*.day' => ['nullable', 'string'],
            'data.*.pr_ab' => ['nullable', 'string'],
            'data.*.in' => ['nullable', 'string'],
            'data.*.out' => ['nullable', 'string'],
            'data.*.in_2' => ['nullable', 'string'],
            'data.*.out_2' => ['nullable', 'string'],
            'data.*.late' => ['nullable', 'string'],
        ]);

        $shiftSettings = $this->getShiftSettings();
        $processed = 0;
        $skipped = 0;
        $unmatched = [];

        foreach ($validated['data'] as $row) {
            $employee = $this->resolveEmployee($row['user_id'], $row['employee_name'] ?? null);

            if (!$employee) {
                $skipped++;
                $unmatched[] = [
                    'user_id' => $row['user_id'],
                    'employee_name' => $row['employee_name'] ?? null,
                ];
                Log::warning('Attendance webhook: unmatched employee', [
                    'user_id' => $row['user_id'],
                    'employee_name' => $row['employee_name'] ?? null,
                ]);
                continue;
            }

            $date = $this->parseDate($row['date']);
            $dateStr = $date->toDateString();
            $prAbRaw = trim($row['pr_ab'] ?? '');

            if ($date->isWeekend() || $date->isFuture() || $prAbRaw === '-') {
                $skipped++;
                continue;
            }

            $clockIn = $this->parseTime($dateStr, $row['in'] ?? null);
            $clockOut = $this->parseTime($dateStr, $row['out'] ?? null);
            $clockIn2 = $this->parseTime($dateStr, $row['in_2'] ?? null);
            $clockOut2 = $this->parseTime($dateStr, $row['out_2'] ?? null);

            if ($clockIn && $clockOut && $clockOut->lessThan($clockIn)) {
                $clockOut->addDay();
            }

            $status = $this->determineStatus($dateStr, $row, $clockIn, $shiftSettings);
            [$status, $policyResult] = app(\App\Services\LateAttendancePolicy::class)
                ->apply((int) $employee->id, $dateStr, $clockIn, $status);
            $hours = $this->calculateHours($dateStr, $clockIn, $clockOut, $shiftSettings);

            $values = [
                'clock_in' => $clockIn,
                'clock_out' => $clockOut,
                'clock_in_2' => $clockIn2,
                'clock_out_2' => $clockOut2,
                'total_hours' => $hours['total_hours'],
                'regular_hours' => $hours['regular_hours'],
                'early_ot_hours' => $hours['early_ot_hours'],
                'late_ot_hours' => $hours['late_ot_hours'],
                'total_ot_hours' => $hours['total_ot_hours'],
            ];
            // A status HR set by hand stays; only the times are refreshed.
            $manual = Attendance::where('employee_id', $employee->id)->whereDate('date', $dateStr)->value('status_manual');
            if (!$manual) {
                $values['status'] = $status;
                $values['late_policy_result'] = $policyResult;
            }

            Attendance::updateOrCreate(
                [
                    'employee_id' => $employee->id,
                    'date' => $dateStr,
                ],
                $values
            );

            $processed++;
        }

        \Illuminate\Support\Facades\DB::table('settings')->updateOrInsert(
            ['key' => 'biometric_webhook_last_ping'],
            [
                'value' => json_encode([
                    'timestamp' => now()->toIso8601String(),
                    'event' => $validated['event'] ?? 'attendance.sync',
                    'processed' => $processed,
                    'skipped' => $skipped,
                ]),
                'updated_at' => now(),
            ]
        );

        return response()->json([
            'status' => 'ok',
            'processed' => $processed,
            'skipped' => $skipped,
            'unmatched' => $unmatched,
        ]);
    }

    private function resolveEmployee(string $biometricId, ?string $employeeName): ?Employee
    {
        $stripped = ltrim(trim($biometricId), '0') ?: trim($biometricId);
        $padded = str_pad($stripped, 6, '0', STR_PAD_LEFT);
        $bioCandidates = array_unique([$biometricId, $stripped, $padded]);
        $empIdCandidates = array_unique(["BIO-{$stripped}", "BIO-{$padded}", $stripped, $padded]);

        $employee = Employee::whereIn('biometric_id', $bioCandidates)
            ->orWhereIn('employee_id_number', $empIdCandidates)
            ->first();
        if ($employee) {
            if (!$employee->biometric_id) {
                $employee->biometric_id = $biometricId;
                $employee->save();
            }
            return $employee;
        }

        if (!empty($employeeName)) {
            $normalized = strtolower(trim($employeeName));
            $matches = Employee::whereHas('user', function ($query) use ($normalized) {
                $query->whereRaw('LOWER(name) = ?', [$normalized]);
            })->get();

            if ($matches->count() === 1) {
                $matched = $matches->first();
                $matched->biometric_id = $biometricId;
                $matched->save();
                return $matched;
            }

            return $this->createEmployeeFromWebhook($biometricId, trim($employeeName));
        }

        return null;
    }

    private function createEmployeeFromWebhook(string $biometricId, string $employeeName): Employee
    {
        return DB::transaction(function () use ($biometricId, $employeeName) {
            $department = Department::first() ?? Department::create([
                'name' => 'General',
                'code' => 'GEN',
            ]);

            $designation = Designation::first() ?? Designation::create([
                'name' => 'Staff',
                'department_id' => $department->id,
            ]);

            $email = 'biometric_' . preg_replace('/[^a-zA-Z0-9_-]/', '', $biometricId) . '@loopshr.local';
            $user = User::create([
                'name' => $employeeName,
                'email' => $email,
                'password' => Hash::make(Str::random(24)),
            ]);

            return Employee::create([
                'user_id' => $user->id,
                'biometric_id' => $biometricId,
                'employee_id_number' => 'BIO-' . $biometricId,
                'department_id' => $department->id,
                'designation_id' => $designation->id,
                'company_email' => $email,
            ]);
        });
    }

    private function parseDate(string $rawDate): Carbon
    {
        try {
            return Carbon::createFromFormat('d/m/Y', trim($rawDate))->startOfDay();
        } catch (\Throwable) {
            return Carbon::parse($rawDate)->startOfDay();
        }
    }

    private function parseTime(string $dateStr, ?string $time): ?Carbon
    {
        if (empty($time) || trim($time) === '00:00') {
            return null;
        }

        return Carbon::parse($dateStr . ' ' . trim($time));
    }

    private function determineStatus(string $dateStr, array $row, ?Carbon $clockIn, array $shiftSettings): string
    {
        $prAb = strtolower(trim($row['pr_ab'] ?? ''));
        if ($prAb === 'ab') {
            return 'Absent';
        }

        if (!$clockIn) {
            return 'Absent';
        }

        $lateThreshold = Carbon::parse($dateStr . ' ' . $shiftSettings['shift_start'])
            ->addMinutes($shiftSettings['grace_period']);

        return $clockIn->greaterThan($lateThreshold) ? 'Late' : 'Present';
    }

    private function calculateHours(string $dateStr, ?Carbon $clockIn, ?Carbon $clockOut, array $shiftSettings): array
    {
        if (!$clockIn || !$clockOut) {
            return [
                'total_hours' => 0.0,
                'regular_hours' => 0.0,
                'early_ot_hours' => 0.0,
                'late_ot_hours' => 0.0,
                'total_ot_hours' => 0.0,
            ];
        }

        $totalHours = round($clockIn->diffInMinutes($clockOut) / 60, 2);
        $earlyOt = 0.0;
        $lateOt = 0.0;

        if ($shiftSettings['auto_ot']) {
            $shiftStart = Carbon::parse($dateStr . ' ' . $shiftSettings['shift_start']);
            $shiftEnd = Carbon::parse($dateStr . ' ' . $shiftSettings['shift_end']);

            if ($clockIn->lessThan($shiftStart)) {
                $earlyOt = round($clockIn->diffInMinutes($shiftStart) / 60, 2);
            }
            if ($clockOut->greaterThan($shiftEnd)) {
                $lateOt = round($shiftEnd->diffInMinutes($clockOut) / 60, 2);
            }
        }

        $totalOt = round($earlyOt + $lateOt, 2);
        $regularHours = max(0.0, round($totalHours - $totalOt, 2));

        return [
            'total_hours' => $totalHours,
            'regular_hours' => $regularHours,
            'early_ot_hours' => $earlyOt,
            'late_ot_hours' => $lateOt,
            'total_ot_hours' => $totalOt,
        ];
    }

    private function getShiftSettings(): array
    {
        $settings = DB::table('settings')->pluck('value', 'key');

        return [
            'shift_start' => $settings['shift_start_time'] ?? '09:00',
            'shift_end' => $settings['shift_end_time'] ?? '17:00',
            'grace_period' => (int) ($settings['grace_period_minutes'] ?? 30),
            'auto_ot' => ($settings['auto_overtime_calculation'] ?? '1') == '1',
        ];
    }
}
