<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Attendance\Models\Attendance;
use Modules\Employee\Models\Department;
use Modules\Employee\Models\Designation;
use Modules\Employee\Models\Employee;

uses(RefreshDatabase::class);

test('webhook matches employee by name fallback, saves biometric_id, and records attendance', function () {
    $department = Department::create(['name' => 'IT', 'code' => 'IT']);
    $designation = Designation::create(['name' => 'Software Engineer', 'department_id' => $department->id]);
    $user = User::factory()->create(['name' => 'Kavindi Witharana']);
    $employee = Employee::create([
        'user_id' => $user->id,
        'department_id' => $department->id,
        'designation_id' => $designation->id,
        'employee_id_number' => 'EMP-0207',
        'company_email' => 'kavindi@loopshr.lk',
    ]);

    $payload = [
        'event' => 'punch.received',
        'webhook_id' => 1,
        'sent_at' => '2026-12-01T06:46:46.517Z',
        'count' => 1,
        'data' => [
            [
                'user_id' => '000207',
                'employee_name' => 'Kavindi Witharana',
                'date' => '01/10/2026',
                'day' => 'Working Day',
                'pr_ab' => 'Pr',
                'in' => '09:30',
                'out' => '16:53',
                'in_2' => '00:00',
                'out_2' => '00:00',
                'late' => '00:07',
            ],
        ],
    ];

    $response = $this->postJson('/api/attendance-webhook', $payload);

    $response->assertOk()
        ->assertJson([
            'status' => 'ok',
            'processed' => 1,
            'skipped' => 0,
        ]);

    $employee->refresh();
    expect($employee->biometric_id)->toBe('000207');

    $attendance = Attendance::where('employee_id', $employee->id)
        ->whereDate('date', '2026-10-01')
        ->first();

    expect($attendance)->not->toBeNull();
    expect($attendance->status)->toBe('Present');
    expect($attendance->clock_in->format('H:i'))->toBe('09:30');
    expect($attendance->clock_out->format('H:i'))->toBe('16:53');
    expect($attendance->total_hours)->toBe(7.38);
});

test('webhook auto-creates unmatched employee when employee_name is provided', function () {
    $payload = [
        'event' => 'punch.received',
        'data' => [
            [
                'user_id' => '999999',
                'employee_name' => 'New Biometric Staff',
                'date' => '01/10/2026',
                'pr_ab' => 'Pr',
                'in' => '09:00',
                'out' => '17:00',
                'late' => '00:00',
            ],
        ],
    ];

    $response = $this->postJson('/api/attendance-webhook', $payload);

    $response->assertOk()
        ->assertJson([
            'status' => 'ok',
            'processed' => 1,
            'skipped' => 0,
        ]);

    $employee = Employee::where('biometric_id', '999999')->first();
    expect($employee)->not->toBeNull();
    expect($employee->user->name)->toBe('New Biometric Staff');
    expect($employee->employee_id_number)->toBe('BIO-999999');

    $attendance = Attendance::where('employee_id', $employee->id)
        ->whereDate('date', '2026-10-01')
        ->first();
    expect($attendance)->not->toBeNull();
    expect($attendance->status)->toBe('Present');
});
