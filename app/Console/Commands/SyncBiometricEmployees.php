<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Employee\Models\Department;
use Modules\Employee\Models\Designation;
use Modules\Employee\Models\Employee;

class SyncBiometricEmployees extends Command
{
    protected $signature = 'biometric:sync-employees
                            {--url=https://uat.loopsintegrated.co/atthub/api/employees : Biometric employees API URL}
                            {--token= : Bearer token (defaults to BIOMETRIC_API_TOKEN env)}';

    protected $description = 'Pull all employees from the centralized biometric system API and sync them into the HR system';

    public function handle(): int
    {
        $url = $this->option('url');
        $token = $this->option('token') ?: env('BIOMETRIC_API_TOKEN');

        if (empty($token)) {
            $this->error('Missing API token. Pass --token=... or set BIOMETRIC_API_TOKEN in .env.');
            return self::FAILURE;
        }

        $department = Department::first() ?? Department::create(['name' => 'General', 'code' => 'GEN']);
        $designation = Designation::first() ?? Designation::create(['name' => 'Staff', 'department_id' => $department->id]);

        $page = 1;
        $lastPage = 1;
        $created = 0;
        $linked = 0;
        $existing = 0;
        $skipped = 0;

        do {
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(30)
                ->get($url, ['page' => $page]);

            if ($response->failed()) {
                $this->error("API request failed on page {$page}: HTTP {$response->status()}");
                return self::FAILURE;
            }

            $payload = $response->json();
            $rows = $payload['data'] ?? [];
            $lastPage = (int) ($payload['meta']['last_page'] ?? 1);

            foreach ($rows as $row) {
                $biometricId = trim((string) ($row['user_id'] ?? ''));
                $name = trim((string) ($row['name'] ?? ''));

                if ($biometricId === '' || $name === '') {
                    $skipped++;
                    continue;
                }

                $employee = Employee::where('biometric_id', $biometricId)->first();
                if ($employee) {
                    $existing++;
                    continue;
                }

                $normalized = strtolower($name);
                $matches = Employee::whereHas('user', function ($query) use ($normalized) {
                    $query->whereRaw('LOWER(name) = ?', [$normalized]);
                })->get();

                if ($matches->count() === 1) {
                    $matched = $matches->first();
                    $matched->biometric_id = $biometricId;
                    $matched->save();
                    $linked++;
                    continue;
                }

                DB::transaction(function () use ($biometricId, $name, $department, $designation) {
                    $email = 'biometric_' . preg_replace('/[^a-zA-Z0-9_-]/', '', $biometricId) . '@loopshr.local';

                    $user = User::firstOrCreate(
                        ['email' => $email],
                        [
                            'name' => $name,
                            'password' => Hash::make(Str::random(24)),
                        ]
                    );

                    Employee::create([
                        'user_id' => $user->id,
                        'biometric_id' => $biometricId,
                        'employee_id_number' => 'BIO-' . $biometricId,
                        'department_id' => $department->id,
                        'designation_id' => $designation->id,
                        'company_email' => $email,
                    ]);
                });

                $created++;
            }

            $page++;
        } while ($page <= $lastPage);

        $this->info("Biometric employee sync complete: Created={$created}, Linked={$linked}, AlreadySynced={$existing}, Skipped={$skipped}");

        return self::SUCCESS;
    }
}
