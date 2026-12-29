<?php

use App\Models\Setting;
use App\Models\User;
use App\Services\LateAttendancePolicy;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Attendance\Models\Attendance;
use Modules\Employee\Models\Employee;
use Modules\Leave\Models\LeaveRequest;
use Modules\Leave\Models\LeaveType;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-29 18:00:00', 'Asia/Colombo'));
    DB::table('settings')->updateOrInsert(['key' => 'shift_start_time'], ['value' => '09:00']);
    DB::table('settings')->updateOrInsert(['key' => 'grace_period_minutes'], ['value' => '15']);

    $this->user = User::factory()->create();
    $deptId = DB::table('departments')->insertGetId(['name' => 'Engineering', 'created_at' => now(), 'updated_at' => now()]);
    $desigId = DB::table('designations')->insertGetId(['name' => 'Engineer', 'department_id' => $deptId, 'created_at' => now(), 'updated_at' => now()]);
    $this->employee = Employee::create([
        'user_id' => $this->user->id,
        'employee_id_number' => 'EMP-LATE-1',
        'biometric_id' => '7001',
        'department_id' => $deptId,
        'designation_id' => $desigId,
        'system_role' => 'Super (Admin)',
    ]);

    $type = fn (string $code, string $name) => LeaveType::whereRaw('UPPER(code) = ?', [$code])->first()
        ?? LeaveType::create(['name' => $name, 'code' => $code, 'is_paid' => true]);
    $this->short = $type('SHORT', 'Short Leave');
    $this->duty = $type('DUTY', 'Duty Leave');
    $this->nsr = $type('NIGHT_SHIFT_RECOVERY', 'Night Shift Recovery');

    $this->policy = app(LateAttendancePolicy::class);
    $this->at = fn (string $time, string $date = '2026-12-28') => Carbon::parse("$date $time", 'Asia/Colombo');
    $this->leave = function (LeaveType $type, array $extra = []) {
        static $n = 0;
        return LeaveRequest::create(array_merge([
            'req_number' => 'REQ-LATE-' . (++$n),
            'employee_id' => $this->employee->id,
            'leave_type_id' => $type->id,
            'start_date' => '2026-12-28',
            'end_date' => '2026-12-28',
            'duration' => 1,
            'reason' => 'Test',
            'status' => 'Approved',
        ], $extra));
    };
});

afterEach(fn () => Carbon::setTestNow());

test('when the policy is off, the old status is kept', function () {
    expect($this->policy->apply($this->employee->id, '2026-12-28', ($this->at)('10:45'), 'Late'))
        ->toBe(['Late', null]);
});

test('clock-in times are classified by the 9:30 and 10:30 lines', function (string $time, string $status, string $result) {
    Setting::set('late_policy_enabled', '1');

    expect($this->policy->apply($this->employee->id, '2026-12-28', ($this->at)($time), 'Present'))
        ->toBe([$status, $result]);
})->with([
    'early' => ['08:50', 'Present', 'on_time'],
    'exactly 9:30' => ['09:30:00', 'Present', 'on_time'],
    'one minute after' => ['09:31', 'Late', 'late_mark'],
    'exactly 10:30' => ['10:30:00', 'Late', 'late_mark'],
    'after 10:30' => ['10:31', 'Half Day', 'half_day'],
]);

test('no clock-in stays absent', function () {
    Setting::set('late_policy_enabled', '1');
    expect($this->policy->apply($this->employee->id, '2026-12-28', null, 'Absent'))->toBe(['Absent', null]);
});

test('approved short leave cancels a late mark and a half day', function () {
    Setting::set('late_policy_enabled', '1');
    ($this->leave)($this->short);

    expect($this->policy->evaluate($this->employee->id, '2026-12-28', ($this->at)('10:00')))->toBe(['Present', 'exempt_short'])
        ->and($this->policy->evaluate($this->employee->id, '2026-12-28', ($this->at)('11:15')))->toBe(['Present', 'exempt_short']);
});

test('pending short leave does not cancel the late mark', function () {
    Setting::set('late_policy_enabled', '1');
    ($this->leave)($this->short, ['status' => 'Pending']);

    expect($this->policy->evaluate($this->employee->id, '2026-12-28', ($this->at)('10:00')))->toBe(['Late', 'late_mark']);
});

test('duty leave counts only when applied for within 24 hours of the late arrival', function () {
    Setting::set('late_policy_enabled', '1');
    $req = ($this->leave)($this->duty);

    $req->forceFill(['created_at' => ($this->at)('09:00', '2026-12-29')])->save(); // next morning: in time
    expect($this->policy->evaluate($this->employee->id, '2026-12-28', ($this->at)('10:00')))->toBe(['Present', 'exempt_duty']);

    $req->forceFill(['created_at' => ($this->at)('11:00', '2026-12-29')])->save(); // 25 hours later: too late
    expect($this->policy->evaluate($this->employee->id, '2026-12-28', ($this->at)('10:00')))->toBe(['Late', 'late_mark']);
});

test('a night-shift concession moves the start time', function () {
    Setting::set('late_policy_enabled', '1');
    ($this->leave)($this->nsr, ['concession_category' => 'report_10am']);

    expect($this->policy->evaluate($this->employee->id, '2026-12-28', ($this->at)('10:20')))->toBe(['Present', 'exempt_concession'])
        ->and($this->policy->evaluate($this->employee->id, '2026-12-28', ($this->at)('10:45')))->toBe(['Late', 'late_mark'])
        ->and($this->policy->evaluate($this->employee->id, '2026-12-28', ($this->at)('11:45')))->toBe(['Half Day', 'half_day']);
});

test('a full-day-off concession marks the day as leave', function () {
    Setting::set('late_policy_enabled', '1');
    ($this->leave)($this->nsr, ['concession_category' => 'full_day_off']);

    expect($this->policy->evaluate($this->employee->id, '2026-12-28', ($this->at)('12:00')))->toBe(['On Leave', 'exempt_concession']);
});

test('an on-time day that the old rules made a half day for short hours stays a half day', function () {
    Setting::set('late_policy_enabled', '1');
    expect($this->policy->apply($this->employee->id, '2026-12-28', ($this->at)('09:10'), 'Half Day'))->toBe(['Half Day', 'on_time']);
});

test('fingerprint data from the webhook is marked by the policy', function () {
    Setting::set('late_policy_enabled', '1');

    $this->postJson('/api/attendance-webhook', ['data' => [
        ['user_id' => '7001', 'date' => '28/12/2026', 'pr_ab' => 'PR', 'in' => '09:20', 'out' => '17:00'],
        ['user_id' => '7001', 'date' => '24/12/2026', 'pr_ab' => 'PR', 'in' => '09:45', 'out' => '17:00'],
        ['user_id' => '7001', 'date' => '23/12/2026', 'pr_ab' => 'PR', 'in' => '10:40', 'out' => '17:00'],
    ]])->assertOk();

    $row = fn ($d) => Attendance::where('employee_id', $this->employee->id)->whereDate('date', $d)->first();
    // 9:20 would have been "Late" under the old 15-minute grace saved in settings
    expect($row('2026-12-28')->only('status', 'late_policy_result'))->toBe(['status' => 'Present', 'late_policy_result' => 'on_time'])
        ->and($row('2026-12-24')->only('status', 'late_policy_result'))->toBe(['status' => 'Late', 'late_policy_result' => 'late_mark'])
        ->and($row('2026-12-23')->only('status', 'late_policy_result'))->toBe(['status' => 'Half Day', 'late_policy_result' => 'half_day']);
});

test('a status HR set by hand survives the next sync', function () {
    Setting::set('late_policy_enabled', '1');
    DB::table('attendances')->insert([
        'employee_id' => $this->employee->id, 'date' => '2026-12-24', 'status' => 'Present', 'status_manual' => true,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->postJson('/api/attendance-webhook', ['data' => [
        ['user_id' => '7001', 'date' => '24/12/2026', 'pr_ab' => 'PR', 'in' => '09:45', 'out' => '17:00'],
    ]])->assertOk();

    $att = Attendance::where('employee_id', $this->employee->id)->whereDate('date', '2026-12-24')->first();
    expect($att->status)->toBe('Present')->and($att->clock_in->format('H:i'))->toBe('09:45');
});

test('the hourly command removes a late mark once short leave is approved', function () {
    Setting::set('late_policy_enabled', '1');
    $att = Attendance::create([
        'employee_id' => $this->employee->id, 'date' => '2026-12-28', 'clock_in' => ($this->at)('10:05'),
        'status' => 'Late', 'late_policy_result' => 'late_mark',
    ]);
    ($this->leave)($this->short);

    $this->artisan('attendance:apply-late-policy')->assertSuccessful();

    expect($att->fresh()->only('status', 'late_policy_result'))->toBe(['status' => 'Present', 'late_policy_result' => 'exempt_short']);
});

test('only a Super Admin can switch the policy, and switching it on re-marks recent days', function () {
    $att = Attendance::create([
        'employee_id' => $this->employee->id, 'date' => '2026-12-28', 'clock_in' => ($this->at)('09:20'), 'status' => 'Late',
    ]);

    $this->actingAs($this->user)->withSession(['current_role' => 'HR Lead'])
        ->postJson(route('settings.module.toggle'), ['module' => 'late_policy', 'enabled' => true])->assertForbidden();
    expect(Setting::isLatePolicyEnabled())->toBeFalse();

    $this->actingAs($this->user)->withSession(['current_role' => 'Super (Admin)'])
        ->postJson(route('settings.module.toggle'), ['module' => 'late_policy', 'enabled' => true])
        ->assertOk()->assertJson(['success' => true]);

    expect(Setting::isLatePolicyEnabled())->toBeTrue()
        ->and($att->fresh()->status)->toBe('Present');
});
