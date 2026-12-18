<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Employee\Models\Department;
use Modules\Employee\Models\Designation;
use Modules\Employee\Models\Employee;
use Modules\Leave\Models\EmployeeLeaveBalance;
use Modules\Leave\Models\LeaveRequest;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Models\LieuLeaveClaim;
use Tests\TestCase;

class LeaveFunctionalityTest extends TestCase
{
    use RefreshDatabase;

    protected User $employeeUser;
    protected Employee $employee;
    protected User $managerUser;
    protected Employee $manager;
    protected Department $dept;
    protected Designation $desig;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dept = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->desig = Designation::create(['name' => 'Software Engineer']);

        $this->managerUser = User::factory()->create(['name' => 'Manager One', 'email' => 'manager@test.lk']);
        $this->manager = Employee::create([
            'user_id' => $this->managerUser->id,
            'employee_id_number' => 'EMP-MGR-01',
            'department_id' => $this->dept->id,
            'designation_id' => $this->desig->id,
            'system_role' => 'Manager',
            'joined_date' => '2022-01-01',
            'job_category' => 'Full Time',
            'company_email' => 'manager@test.lk',
        ]);

        $this->employeeUser = User::factory()->create(['name' => 'Employee One', 'email' => 'emp@test.lk']);
        $this->employee = Employee::create([
            'user_id' => $this->employeeUser->id,
            'employee_id_number' => 'EMP-001',
            'department_id' => $this->dept->id,
            'designation_id' => $this->desig->id,
            'reporting_person_id' => $this->manager->id,
            'system_role' => 'Employee',
            'joined_date' => '2022-01-01',
            'job_category' => 'Full Time',
            'company_email' => 'emp@test.lk',
        ]);

        $year = now()->year;
        $types = [
            ['code' => 'ANNUAL', 'name' => 'Annual Leave', 'days' => 14],
            ['code' => 'CASUAL', 'name' => 'Casual Leave', 'days' => 7],
            ['code' => 'MEDICAL', 'name' => 'Medical / Sick Leave', 'days' => 7],
            ['code' => 'SHORT', 'name' => 'Short Leave', 'days' => 2],
            ['code' => 'HALF_DAY', 'name' => 'Half Day Leave', 'days' => 7],
            ['code' => 'DUTY', 'name' => 'Duty Leave', 'days' => 30],
            ['code' => 'LIEU', 'name' => 'Lieu Leave', 'days' => 5],
            ['code' => 'NO_PAY', 'name' => 'No Pay Leave', 'days' => 365],
        ];

        foreach ($types as $t) {
            $lt = LeaveType::create(['code' => $t['code'], 'name' => $t['name'], 'days' => $t['days'], 'is_active' => true]);
            EmployeeLeaveBalance::create([
                'employee_id' => $this->employee->id,
                'leave_type_id' => $lt->id,
                'year' => $year,
                'allocated' => $t['days'],
                'carried_forward' => 0,
                'used' => 0,
            ]);
        }
    }

    public function test_annual_leave_apply_approve_and_reject_updates_balance_properly(): void
    {
        $lt = LeaveType::where('code', 'ANNUAL')->first();
        $start = Carbon::create(now()->year, 6, 1)->next(Carbon::MONDAY)->format('Y-m-d');
        $end = Carbon::parse($start)->addDays(3)->format('Y-m-d'); // 4 working days (Mon-Thu)

        $this->actingAs($this->employeeUser);
        $res = $this->post(route('leave.store'), [
            'leave_type_id' => $lt->id,
            'start_date' => $start,
            'end_date' => $end,
            'covering_employee_id' => $this->manager->id,
            'handover_notes' => 'Handover done',
            'reason' => 'Family vacation',
        ]);
        $res->assertSessionHasNoErrors();

        $balance = EmployeeLeaveBalance::where('employee_id', $this->employee->id)
            ->where('leave_type_id', $lt->id)
            ->where('year', now()->year)
            ->first();
        $this->assertEquals(4.0, (float)$balance->used, 'Annual leave used should be 4 after applying');

        $leave = LeaveRequest::where('employee_id', $this->employee->id)->where('leave_type_id', $lt->id)->first();
        $this->assertNotNull($leave);

        // Manager approves
        $this->actingAs($this->managerUser);
        $appRes = $this->post(route('approvals.action', $leave->id), [
            'action_type' => 'manager_approve',
        ]);
        $appRes->assertSessionHasNoErrors();
        $this->assertEquals('Approved', $leave->fresh()->status);
        $this->assertEquals(4.0, (float)$balance->fresh()->used, 'Used should remain 4 after approval');

        // Apply another 4 days and reject it -> should refund
        $start2 = Carbon::parse($start)->addWeeks(1)->format('Y-m-d');
        $end2 = Carbon::parse($start2)->addDays(3)->format('Y-m-d');
        $this->actingAs($this->employeeUser);
        $this->post(route('leave.store'), [
            'leave_type_id' => $lt->id,
            'start_date' => $start2,
            'end_date' => $end2,
            'covering_employee_id' => $this->manager->id,
            'handover_notes' => 'Handover done',
            'reason' => 'Personal day',
        ])->assertSessionHasNoErrors();

        $this->assertEquals(8.0, (float)$balance->fresh()->used);
        $leave2 = LeaveRequest::where('employee_id', $this->employee->id)->where('start_date', $start2)->first();

        $this->actingAs($this->managerUser);
        $this->post(route('approvals.action', $leave2->id), [
            'action_type' => 'reject_manager',
        ])->assertSessionHasNoErrors();

        $this->assertEquals('Rejected', $leave2->fresh()->status);
        $this->assertEquals(4.0, (float)$balance->fresh()->used, 'Used should refund back to 4 after rejection');
    }

    public function test_casual_medical_duty_nopay_leaves_apply_and_deduct_properly(): void
    {
        foreach (['CASUAL', 'MEDICAL', 'DUTY', 'NO_PAY'] as $idx => $code) {
            $lt = LeaveType::where('code', $code)->first();
            $date = $code === 'MEDICAL'
                ? Carbon::now()->previous(Carbon::WEDNESDAY)->format('Y-m-d')
                : Carbon::now()->addWeeks($idx + 2)->next(Carbon::WEDNESDAY)->format('Y-m-d');

            $this->actingAs($this->employeeUser);
            $payload = [
                'leave_type_id' => $lt->id,
                'start_date' => $date,
                'end_date' => $date,
                'covering_employee_id' => $this->manager->id,
                'handover_notes' => 'Handover done',
                'reason' => "Testing {$code}",
            ];
            if ($code === 'DUTY') {
                $payload['project_client_name'] = 'Acme Corp';
            }
            $res = $this->post(route('leave.store'), $payload);
            $res->assertSessionHasNoErrors();

            $balance = EmployeeLeaveBalance::where('employee_id', $this->employee->id)
                ->where('leave_type_id', $lt->id)
                ->where('year', Carbon::parse($date)->year)
                ->first();
            $expectedUsed = $code === 'DUTY' ? 0.0 : 1.0;
            $this->assertEquals($expectedUsed, (float)$balance->used, "{$code} used should be {$expectedUsed} after applying");

            $leave = LeaveRequest::where('employee_id', $this->employee->id)->where('leave_type_id', $lt->id)->first();
            $this->actingAs($this->managerUser);
            $this->post(route('approvals.action', $leave->id), [
                'action_type' => 'manager_approve',
            ])->assertSessionHasNoErrors();
            $this->assertEquals('Approved', $leave->fresh()->status);
        }
    }

    public function test_half_day_leave_deducts_half_day(): void
    {
        $lt = LeaveType::where('code', 'HALF_DAY')->first();
        $date = Carbon::now()->addWeeks(6)->next(Carbon::THURSDAY)->format('Y-m-d');

        $this->actingAs($this->employeeUser);
        $res = $this->post(route('leave.store'), [
            'leave_type_id' => $lt->id,
            'start_date' => $date,
            'end_date' => $date,
            'is_half_day' => 1,
            'half_day_session' => 'First Half',
            'covering_employee_id' => $this->manager->id,
            'handover_notes' => 'Handover done',
            'reason' => 'Morning errand',
        ]);
        $res->assertSessionHasNoErrors();

        $leave = LeaveRequest::where('employee_id', $this->employee->id)->where('leave_type_id', $lt->id)->first();
        $this->assertNotNull($leave);
        $this->assertEquals(0.5, (float)$leave->duration);

        $balance = EmployeeLeaveBalance::where('employee_id', $this->employee->id)
            ->where('leave_type_id', $lt->id)
            ->where('year', Carbon::parse($date)->year)
            ->first();
        $this->assertEquals(0.5, (float)$balance->used, 'Half day should deduct 0.5');
    }

    public function test_short_leave_applies_and_approves_properly(): void
    {
        $lt = LeaveType::where('code', 'SHORT')->first();
        $date = Carbon::now()->addWeeks(7)->next(Carbon::FRIDAY)->format('Y-m-d');

        $this->actingAs($this->employeeUser);
        $res = $this->post(route('leave.store'), [
            'leave_type_id' => $lt->id,
            'start_date' => $date,
            'end_date' => $date,
            'is_short_leave' => 1,
            'short_leave_slot' => 'Morning (8:30 AM - 10:00 AM)',
            'covering_employee_id' => $this->manager->id,
            'handover_notes' => 'Handover done',
            'reason' => 'Bank visit',
        ]);
        $res->assertSessionHasNoErrors();

        $leave = LeaveRequest::where('employee_id', $this->employee->id)->where('leave_type_id', $lt->id)->first();
        $this->assertNotNull($leave);

        $this->actingAs($this->managerUser);
        $this->post(route('approvals.action', $leave->id), [
            'action_type' => 'manager_approve',
        ])->assertSessionHasNoErrors();
        $this->assertEquals('Approved', $leave->fresh()->status);
    }

    public function test_lieu_leave_applies_when_approved_claim_exists(): void
    {
        $lt = LeaveType::where('code', 'LIEU')->first();
        LieuLeaveClaim::create([
            'claim_number' => 'LIEU-001',
            'employee_id' => $this->employee->id,
            'worked_date' => Carbon::now()->subDays(5)->format('Y-m-d'),
            'reason' => 'Weekend deployment',
            'credit_days' => 1,
            'status' => 'Approved',
            'approved_at' => now()->subDays(4),
            'expires_at' => now()->addDays(26),
        ]);

        $date = Carbon::now()->addWeeks(8)->next(Carbon::MONDAY)->format('Y-m-d');
        $this->actingAs($this->employeeUser);
        $res = $this->post(route('leave.store'), [
            'leave_type_id' => $lt->id,
            'start_date' => $date,
            'end_date' => $date,
            'covering_employee_id' => $this->manager->id,
            'handover_notes' => 'Handover done',
            'reason' => 'Taking lieu leave',
        ]);
        $res->assertSessionHasNoErrors();

        $leave = LeaveRequest::where('employee_id', $this->employee->id)->where('leave_type_id', $lt->id)->first();
        $this->assertNotNull($leave);
    }
}
