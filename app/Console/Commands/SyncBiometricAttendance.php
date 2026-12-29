<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Attendance\Models\Attendance;
use Modules\Employee\Models\Employee;

class SyncBiometricAttendance extends Command
{
    protected $signature = 'biometric:sync-attendance
                            {--url=https://uat.loopsintegrated.co/atthub/api/attendance : Biometric attendance API URL}
                            {--token= : Bearer token (defaults to BIOMETRIC_API_TOKEN env)}
                            {--from= : Start date filter (YYYY-MM-DD)}
                            {--to= : End date filter (YYYY-MM-DD)}
                            {--max-pages=0 : Max pages to fetch (0 = all)}';

    protected $description = 'Pull attendance punches from the centralized biometric system API and upsert daily attendance records';

    public function handle(): int
    {
        $url = $this->option('url');
        $token = $this->option('token') ?: env('BIOMETRIC_API_TOKEN');

        if (empty($token)) {
            $this->error('Missing API token. Pass --token=... or set BIOMETRIC_API_TOKEN in .env.');
            return self::FAILURE;
        }

        $fromDate = $this->option('from') ? Carbon::parse($this->option('from'))->startOfDay() : null;
        $toDate = $this->option('to') ? Carbon::parse($this->option('to'))->endOfDay() : null;
        $maxPages = (int) $this->option('max-pages');

        $employeeMap = Employee::whereNotNull('biometric_id')
            ->pluck('id', 'biometric_id')
            ->toArray();

        $shiftSettings = $this->getShiftSettings();
        $grouped = [];

        $page = 1;
        $lastPage = 1;

        do {
            $query = ['page' => $page];
            if ($fromDate) {
                $query['from'] = $fromDate->toDateString();
            }
            if ($toDate) {
                $query['to'] = $toDate->toDateString();
            }

            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(30)
                ->get($url, $query);

            if ($response->failed()) {
                $this->error("API request failed on page {$page}: HTTP {$response->status()}");
                return self::FAILURE;
            }

            $payload = $response->json();
            $rows = $payload['data'] ?? [];
            $lastPage = (int) ($payload['meta']['last_page'] ?? 1);

            foreach ($rows as $row) {
                $biometricId = trim((string) ($row['user_id'] ?? ''));
                $punchTimeRaw = $row['punch_time'] ?? null;

                if ($biometricId === '' || empty($punchTimeRaw) || !isset($employeeMap[$biometricId])) {
                    continue;
                }

                $punchTime = Carbon::parse($punchTimeRaw);

                if ($fromDate && $punchTime->lessThan($fromDate)) {
                    continue;
                }
                if ($toDate && $punchTime->greaterThan($toDate)) {
                    continue;
                }

                $employeeId = $employeeMap[$biometricId];
                $dateStr = $punchTime->toDateString();
                $key = "{$employeeId}|{$dateStr}";
                $state = strtoupper(trim((string) ($row['punch_state'] ?? '')));

                if (!isset($grouped[$key])) {
                    $grouped[$key] = [
                        'employee_id' => $employeeId,
                        'date' => $dateStr,
                        'ins' => [],
                        'outs' => [],
                        'all' => [],
                    ];
                }

                $grouped[$key]['all'][] = $punchTime;
                if (str_contains($state, 'IN')) {
                    $grouped[$key]['ins'][] = $punchTime;
                } elseif (str_contains($state, 'OUT')) {
                    $grouped[$key]['outs'][] = $punchTime;
                }
            }

            $this->line("Fetched page {$page}/{$lastPage}...");
            $page++;

            if ($maxPages > 0 && $page > $maxPages) {
                break;
            }
        } while ($page <= $lastPage);

        $upserted = 0;
        foreach ($grouped as $entry) {
            $clockIn = $this->earliest($entry['ins']) ?? $this->earliest($entry['all']);
            $clockOut = $this->latest($entry['outs']) ?? (count($entry['all']) > 1 ? $this->latest($entry['all']) : null);

            if ($clockIn && $clockOut && $clockOut->lessThanOrEqualTo($clockIn)) {
                $clockOut = null;
            }

            $dateStr = $entry['date'];
            $status = $this->determineStatus($dateStr, $clockIn, $shiftSettings);
            [$status, $policyResult] = app(\App\Services\LateAttendancePolicy::class)
                ->apply((int) $entry['employee_id'], $dateStr, $clockIn, $status);
            $hours = $this->calculateHours($dateStr, $clockIn, $clockOut, $shiftSettings);

            $values = [
                'clock_in' => $clockIn,
                'clock_out' => $clockOut,
                'total_hours' => $hours['total_hours'],
                'regular_hours' => $hours['regular_hours'],
                'early_ot_hours' => $hours['early_ot_hours'],
                'late_ot_hours' => $hours['late_ot_hours'],
                'total_ot_hours' => $hours['total_ot_hours'],
            ];
            // A status HR set by hand stays; only the times are refreshed.
            $manual = Attendance::where('employee_id', $entry['employee_id'])->whereDate('date', $dateStr)->value('status_manual');
            if (!$manual) {
                $values['status'] = $status;
                $values['late_policy_result'] = $policyResult;
            }

            Attendance::updateOrCreate(
                [
                    'employee_id' => $entry['employee_id'],
                    'date' => $dateStr,
                ],
                $values
            );

            $upserted++;
        }

        $this->info("Biometric attendance sync complete: Upserted={$upserted} daily records.");

        return self::SUCCESS;
    }

    private function earliest(array $times): ?Carbon
    {
        if (empty($times)) {
            return null;
        }
        usort($times, fn(Carbon $a, Carbon $b) => $a->timestamp <=> $b->timestamp);
        return $times[0];
    }

    private function latest(array $times): ?Carbon
    {
        if (empty($times)) {
            return null;
        }
        usort($times, fn(Carbon $a, Carbon $b) => $b->timestamp <=> $a->timestamp);
        return $times[0];
    }

    private function determineStatus(string $dateStr, ?Carbon $clockIn, array $shiftSettings): string
    {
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
            'grace_period' => (int) ($settings['grace_period_minutes'] ?? 15),
            'auto_ot' => ($settings['auto_overtime_calculation'] ?? '1') == '1',
        ];
    }
}
