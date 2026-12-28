<?php

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Modules\Employee\Models\Department;
use Modules\Employee\Models\Designation;
use Modules\Employee\Models\Employee;

// The "Synced N attendance records from Attendance Hub" message is for Super Admins only.

beforeEach(function () {
    $this->seed();
    putenv('ATTHUB_API_TOKEN=test-token');
    putenv('ATTHUB_API_URL=https://atthub.test/api/attendance/summary');
    Cache::flush();

    $dept = Department::firstOrCreate(['name' => 'Engineering']);
    $desig = Designation::firstOrCreate(['name' => 'Senior Developer']);
    $this->user = User::create([
        'name' => 'Sync Message User',
        'email' => 'sync_msg@loops.lk',
        'username' => 'sync_msg',
        'password' => bcrypt('password'),
    ]);
    Employee::create([
        'user_id' => $this->user->id,
        'department_id' => $dept->id,
        'designation_id' => $desig->id,
        'employee_id_number' => 'EMP-SYNC-01',
        'joined_date' => '2023-01-01',
        'job_category' => 'Permanent',
        'system_role' => 'Staff / Employee',
        'basic_salary' => 180000,
    ]);
});

afterEach(function () {
    putenv('ATTHUB_API_TOKEN');
    putenv('ATTHUB_API_URL');
});

test('the automatic sync on page load is silent for employees and HR', function (string $role) {
    Http::fake(['atthub.test/*' => Http::response(['data' => [], 'meta' => ['last_page' => 1]])]);
    $this->actingAs($this->user)
        ->withSession(['active_role' => $role])
        ->get(route('attendance.index', ['tab' => 'my_attendance', 'month' => 12, 'year' => 2026]))
        ->assertOk()
        ->assertDontSee('from Attendance Hub');

    Http::assertSentCount(1); // the sync itself still ran
})->with(['Employee', 'HR Admin']);

test('the automatic sync on page load shows the result to a Super Admin, on that page only', function () {
    Http::fake(['atthub.test/*' => Http::response(['data' => [], 'meta' => ['last_page' => 1]])]);
    $this->actingAs($this->user)
        ->withSession(['active_role' => 'Super Admin'])
        ->get(route('attendance.index', ['tab' => 'my_attendance', 'month' => 12, 'year' => 2026]))
        ->assertOk()
        ->assertSee('Synced 0 attendance records from Attendance Hub for 2026-12.');

    $this->actingAs($this->user)
        ->withSession(['active_role' => 'Super Admin'])
        ->get(route('attendance.index', ['tab' => 'my_attendance', 'month' => 12, 'year' => 2026]))
        ->assertDontSee('from Attendance Hub');
});

test('the Sync button only reports the result to a Super Admin', function () {
    Http::fake(['atthub.test/*' => Http::response(['data' => [], 'meta' => ['last_page' => 1]])]);
    $this->actingAs($this->user)
        ->withSession(['active_role' => 'HR Admin'])
        ->post(route('attendance.sync_hub'), ['month' => 12, 'year' => 2026])
        ->assertSessionMissing('success');

    $this->actingAs($this->user)
        ->withSession(['active_role' => 'Super Admin'])
        ->post(route('attendance.sync_hub'), ['month' => 12, 'year' => 2026])
        ->assertSessionHas('success', 'Synced 0 attendance records from Attendance Hub for 2026-12.');
});

test('sync errors are also only shown to a Super Admin', function () {
    Http::fake(['atthub.test/*' => Http::response('down', 500)]);

    $this->actingAs($this->user)
        ->withSession(['active_role' => 'Employee'])
        ->get(route('attendance.index', ['tab' => 'my_attendance', 'month' => 11, 'year' => 2026]))
        ->assertOk()
        ->assertDontSee('Attendance Hub sync failed');
});
