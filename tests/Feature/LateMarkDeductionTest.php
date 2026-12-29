<?php

use App\Models\LateMarkDeduction;
use App\Models\Setting;
use App\Models\User;
use App\Services\LateAttendancePolicy;
use App\Services\LateMarkDeductionService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Employee\Models\Employee;
use Modules\Leave\Models\EmployeeLeaveBalance;
use Modules\Leave\Models\LeaveRequest;
use Modules\Leave\Models\LeaveType;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2027-01-05 10:00:00', 'Asia/Colombo'));
    Setting::set('late_policy_enabled', '1');
    Setting::set('late_policy_effective_date', '2026-11-01'); // November record-only, December deducts

    $this->user = User::factory()->create();
    $deptId = DB::table('departments')->insertGetId(['name' => 'Ops', 'created_at' => now(), 'updated_at' => now()]);
    $desigId = DB::table('designations')->insertGetId(['name' => 'Officer', 'department_id' => $deptId, 'created_at' => now(), 'updated_at' => now()]);
    $this->makeEmployee = fn (array $extra = []) => Employee::create(array_merge([
        'user_id' => User::factory()->create()->id,
        'employee_id_number' => 'EMP-' . uniqid(),
        'department_id' => $deptId,
        'designation_id' => $desigId,
        'joined_date' => '2020-01-01',
    ], $extra));
    $this->emp = ($this->makeEmployee)();

    $type = fn (string $code, string $name, int $days) => LeaveType::whereRaw('UPPER(code) = ?', [$code])->first()
        ?? LeaveType::create(['name' => $name, 'code' => $code, 'days' => $days, 'is_paid' => true]);
    $this->short = $type('SHORT', 'Short Leave', 2);
    $this->casual = $type('CASUAL', 'Casual Leave', 7);
    $this->noPay = $type('NO_PAY', 'No Pay Leave', 365);
    $this->shortType = $type('SHORT', 'Short Leave', 2);

    $this->casualBalance = fn (float $left, ?Employee $e = null) => EmployeeLeaveBalance::updateOrCreate(
        ['employee_id' => ($e ?? $this->emp)->id, 'leave_type_id' => $this->casual->id, 'year' => 2026],
        ['allocated' => $left, 'used' => 0, 'carried_forward' => 0]
    );
    ($this->casualBalance)(10);

    // December 2026 working days, in order
    $this->workdays = collect(range(1, 31))
        ->map(fn ($d) => Carbon::create(2026, 12, $d))
        ->reject(fn ($d) => $d->isWeekend())
        ->map(fn ($d) => $d->toDateString())->values();

    $this->mark = function (int $lates, int $halfs = 0, ?Employee $e = null) {
        $e ??= $this->emp;
        foreach ($this->workdays as $i => $date) {
            [$status, $result, $time] = match (true) {
                $i < $lates => ['Late', 'late_mark', '10:00'],
                $i < $lates + $halfs => ['Half Day', 'half_day', '11:00'],
                default => ['Present', 'on_time', '09:00'],
            };
            DB::table('attendances')->insert([
                'employee_id' => $e->id, 'date' => $date, 'clock_in' => "$date $time:00", 'status' => $status,
                'late_policy_result' => $result, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    };
    $this->service = app(LateMarkDeductionService::class);
    $this->calc = fn (?Employee $e = null) => $this->service->calculate($e ?? $this->emp, 2026, 12);
});

afterEach(fn () => Carbon::setTestNow());

test('the policy examples', function (int $marks, int $short, float $casual) {
    ($this->mark)($marks);
    $r = ($this->calc)();

    expect([$r['late_marks'], $r['short_leaves'], $r['casual_days'], $r['no_pay_days']])->toBe([$marks, $short, $casual, 0.0]);
})->with([
    '3 marks: none' => [3, 0, 0.0],
    '5 marks: 2 short' => [5, 2, 0.0],
    '6 marks: 2 short, odd mark waits' => [6, 2, 0.0],
    '9 marks: 2 short + 1 day' => [9, 2, 1.0],
    '15 marks: 2 short + 2.5 days' => [15, 2, 2.5],
]);

test('each arrival after 10:30 costs half a day of casual leave', function () {
    ($this->mark)(2, 3);
    expect(($this->calc)())->toMatchArray(['late_marks' => 2, 'half_days' => 3, 'short_leaves' => 0, 'casual_days' => 1.5]);
});

test('with no short leave left, each of the 4th and 5th marks becomes half a day casual', function () {
    foreach (['2026-12-01', '2026-12-02'] as $i => $d) {
        LeaveRequest::create(['req_number' => "SL-$i", 'employee_id' => $this->emp->id, 'leave_type_id' => $this->short->id,
            'start_date' => $d, 'end_date' => $d, 'duration' => 0, 'reason' => 'x', 'status' => 'Approved', 'is_short_leave' => true]);
    }
    ($this->mark)(5);

    expect(($this->calc)())->toMatchArray(['short_leaves' => 0, 'casual_days' => 1.0, 'no_pay_days' => 0.0]);
});

test('when casual leave runs out the rest is no-pay', function () {
    ($this->casualBalance)(0.5);
    ($this->mark)(9); // 1 day casual due

    expect(($this->calc)())->toMatchArray(['casual_days' => 0.5, 'no_pay_days' => 0.5]);
});

test('missed clock-ins count unless excused, and only for fingerprint users', function () {
    $bio = ($this->makeEmployee)(['biometric_id' => '9001']);
    ($this->casualBalance)(10, $bio);
    // Clocked in every working day except the first five
    foreach ($this->workdays->slice(5) as $date) {
        DB::table('attendances')->insert(['employee_id' => $bio->id, 'date' => $date, 'clock_in' => "$date 09:00:00",
            'status' => 'Present', 'late_policy_result' => 'on_time', 'created_at' => now(), 'updated_at' => now()]);
    }
    [$d1, $d2, $d3, $d4, $d5] = $this->workdays->take(5)->all();
    DB::table('holidays')->insert(['date' => $d1, 'title' => 'Poya', 'created_at' => now(), 'updated_at' => now()]);
    LeaveRequest::create(['req_number' => 'CL-1', 'employee_id' => $bio->id, 'leave_type_id' => $this->casual->id,
        'start_date' => $d2, 'end_date' => $d2, 'duration' => 1, 'reason' => 'x', 'status' => 'Approved']);
    // reported the same day: excused; reported a day later: still counts
    DB::table('attendance_adjustments')->insert(['employee_id' => $bio->id, 'date' => $d3, 'reason' => 'Machine down',
        'status' => 'Pending', 'created_at' => "$d3 15:00:00", 'updated_at' => now()]);
    DB::table('attendance_adjustments')->insert(['employee_id' => $bio->id, 'date' => $d4, 'reason' => 'Forgot',
        'status' => 'Pending', 'created_at' => Carbon::parse($d4)->addDay()->setTime(9, 0), 'updated_at' => now()]);

    $r = ($this->calc)($bio);
    expect($r['missed_clockins'])->toBe(2)->and($r['details']['missed'])->toBe([$d4, $d5]);

    // Someone without a fingerprint ID with no attendance at all: nothing counted
    expect(($this->calc)(($this->makeEmployee)())['missed_clockins'])->toBe(0);
});

test('days before the effective date and today are not counted', function () {
    Setting::set('late_policy_effective_date', '2026-12-15');
    ($this->mark)(15); // late marks on the first 15 working days: 1–21 Dec

    $r = ($this->calc)();
    expect($r['late_marks'])->toBe(5) // 15–21 Dec only
        ->and(LateMarkDeductionService::periodStatus(2026, 12))->toBe('record_only')
        ->and(LateMarkDeductionService::periodStatus(2026, 11))->toBe('before')
        ->and(LateMarkDeductionService::periodStatus(2027, 1))->toBe('deductions');
});

test('applying records the leave and takes it from the balances', function () {
    ($this->mark)(9);
    $this->service->generate(2026, 12);
    $row = LateMarkDeduction::where('employee_id', $this->emp->id)->first();

    $this->service->apply($row, $this->user->id);

    $leave = LeaveRequest::where('late_mark_deduction_id', $row->id)->with('leaveType')->get();
    expect($row->fresh()->status)->toBe('applied')
        ->and($leave->where('leaveType.code', 'SHORT')->count())->toBe(2)
        ->and((float) $leave->firstWhere('leaveType.code', 'CASUAL')->duration)->toBe(1.0)
        ->and($leave->every(fn ($l) => $l->status === 'Approved' && $l->start_date == '2026-12-31'))->toBeTrue()
        ->and((float) EmployeeLeaveBalance::where(['employee_id' => $this->emp->id, 'leave_type_id' => $this->casual->id, 'year' => 2026])->value('used'))->toBe(1.0);

    expect(fn () => $this->service->apply($row->fresh(), $this->user->id))->toThrow(RuntimeException::class);
});

test('short leave recorded as a deduction does not excuse that day\'s late arrival', function () {
    ($this->mark)(5);
    $this->service->generate(2026, 12);
    $this->service->apply(LateMarkDeduction::first(), $this->user->id); // short leaves dated 31 Dec

    expect(app(LateAttendancePolicy::class)->evaluate($this->emp->id, '2026-12-31', Carbon::parse('2026-12-31 10:00', 'Asia/Colombo')))
        ->toBe(['Late', 'late_mark']);
});

test('the record-only month can be counted but not applied', function () {
    Setting::set('late_policy_effective_date', '2026-12-01');
    ($this->mark)(9);
    $this->service->generate(2026, 12);
    $row = LateMarkDeduction::first();

    expect($row->record_only)->toBeTrue();
    expect(fn () => $this->service->apply($row, $this->user->id))->toThrow(RuntimeException::class);
    expect(LeaveRequest::whereNotNull('late_mark_deduction_id')->count())->toBe(0);
});

test('a recount keeps the deduction HR adjusted', function () {
    ($this->mark)(9);
    $this->service->generate(2026, 12);
    $row = LateMarkDeduction::first();
    $row->update(['casual_days' => 0, 'adjusted' => true]);

    DB::table('attendances')->where('employee_id', $this->emp->id)->whereDate('date', $this->workdays[20])
        ->update(['status' => 'Late', 'late_policy_result' => 'late_mark']);
    $this->service->generate(2026, 12);

    expect($row->fresh()->only('late_marks', 'casual_days'))->toBe(['late_marks' => 10, 'casual_days' => 0.0]);
});

test('HR can review, adjust and apply on the page; employees cannot open it', function () {
    ($this->mark)(9);

    $this->actingAs($this->user)->withSession(['current_role' => 'Staff / Employee'])->get(route('late_marks.index'))->assertForbidden();

    $this->actingAs($this->user)->withSession(['current_role' => 'HR Lead']);
    $this->post(route('late_marks.calculate', ['year' => 2026, 'month' => 12]))->assertRedirect();
    $row = LateMarkDeduction::first();

    $this->get(route('late_marks.index', ['year' => 2026, 'month' => 12]))->assertOk()
        ->assertSee('Late marks')->assertSee('To review');

    $this->put(route('late_marks.update', $row), ['short_leaves' => 1, 'casual_days' => 0.5, 'no_pay_days' => 0, 'note' => 'One day excused'])
        ->assertRedirect();
    expect($row->fresh()->only('short_leaves', 'casual_days', 'adjusted'))->toBe(['short_leaves' => 1, 'casual_days' => 0.5, 'adjusted' => true]);

    $this->post(route('late_marks.apply_all', ['year' => 2026, 'month' => 12]))->assertRedirect();
    expect($row->fresh()->status)->toBe('applied')
        ->and(LeaveRequest::where('late_mark_deduction_id', $row->id)->count())->toBe(2);
});

test('with auto-deduct on, a finished month is applied without HR', function () {
    ($this->mark)(9);
    Setting::set('late_policy_auto_deduct', '1');

    $this->artisan('attendance:count-late-marks')->assertSuccessful(); // counts Dec (finished) and Jan

    $row = LateMarkDeduction::where(['employee_id' => $this->emp->id, 'year' => 2026, 'month' => 12])->first();
    expect($row->status)->toBe('applied')->and($row->applied_by)->toBeNull()
        ->and(LeaveRequest::where('late_mark_deduction_id', $row->id)->count())->toBe(3);
});

test('auto-deduct leaves alone: a switched-off setting, the month in progress and the record-only month', function () {
    ($this->mark)(9);
    $this->service->generate(2026, 12);
    expect($this->service->autoApply(2026, 12))->toBe(0); // switch off

    Setting::set('late_policy_auto_deduct', '1');
    expect($this->service->autoApply(2027, 1))->toBe(0); // January isn't over

    Setting::set('late_policy_effective_date', '2026-12-01');
    LateMarkDeduction::query()->update(['record_only' => true]);
    expect($this->service->autoApply(2026, 12))->toBe(0)
        ->and(LateMarkDeduction::first()->status)->toBe('draft');
});

test('reverting gives the leave back, and auto-deduct does not apply it again', function () {
    ($this->mark)(9);
    Setting::set('late_policy_auto_deduct', '1');
    $this->service->generate(2026, 12);
    $this->service->autoApply(2026, 12);
    $row = LateMarkDeduction::first();
    $casualUsed = fn () => (float) EmployeeLeaveBalance::where(['employee_id' => $this->emp->id, 'leave_type_id' => $this->casual->id, 'year' => 2026])->value('used');
    expect($casualUsed())->toBe(1.0);

    $this->service->revert($row->fresh(), $this->user->id);

    expect($row->fresh()->status)->toBe('reverted')
        ->and(LeaveRequest::where('late_mark_deduction_id', $row->id)->count())->toBe(0)
        ->and($casualUsed())->toBe(0.0);

    $this->artisan('attendance:count-late-marks')->assertSuccessful();
    expect($row->fresh()->status)->toBe('reverted');

    // A person can still apply it again by hand
    $this->service->apply($row->fresh(), $this->user->id);
    expect($row->fresh()->status)->toBe('applied')->and($casualUsed())->toBe(1.0);
});

test('only a Super Admin can revert', function () {
    ($this->mark)(9);
    $this->service->generate(2026, 12);
    $row = LateMarkDeduction::first();
    $this->service->apply($row, $this->user->id);

    $this->actingAs($this->user)->withSession(['current_role' => 'HR Lead'])
        ->post(route('late_marks.revert', $row))->assertForbidden();
    expect($row->fresh()->status)->toBe('applied');

    $this->actingAs($this->user)->withSession(['current_role' => 'Super (Admin)'])
        ->post(route('late_marks.revert_all', ['year' => 2026, 'month' => 12]))->assertRedirect();
    expect($row->fresh()->status)->toBe('reverted');
});

test('the employee is notified when a deduction is applied and when it is reverted', function () {
    ($this->mark)(9);
    $this->service->generate(2026, 12);
    $row = LateMarkDeduction::first();

    $this->service->apply($row, $this->user->id);
    $note = \App\Models\HrNotification::where('user_id', $this->emp->user_id)->latest('id')->first();
    expect($note->title)->toBe('Late attendance deduction for December 2026')
        ->and($note->message)->toContain('9 late mark(s)')->toContain('2 short leaves')->toContain('1 day(s) casual leave');

    $this->service->revert($row->fresh(), $this->user->id);
    expect(\App\Models\HrNotification::where('user_id', $this->emp->user_id)->latest('id')->first()->title)
        ->toBe('Late attendance deduction reverted for December 2026');
});

test('only a Super Admin can switch automatic deduction on', function () {
    $this->actingAs($this->user)->withSession(['current_role' => 'HR Lead'])
        ->postJson(route('settings.module.toggle'), ['module' => 'late_auto_deduct', 'enabled' => true])->assertForbidden();
    expect(Setting::isLateAutoDeductEnabled())->toBeFalse();

    $this->actingAs($this->user)->withSession(['current_role' => 'Super (Admin)'])
        ->postJson(route('settings.module.toggle'), ['module' => 'late_auto_deduct', 'enabled' => true])->assertOk();
    expect(Setting::isLateAutoDeductEnabled())->toBeTrue();
});
