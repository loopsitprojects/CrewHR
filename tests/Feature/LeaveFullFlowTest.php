<?php

namespace Tests\Feature;

use App\Models\HrNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Employee\Models\Department;
use Modules\Employee\Models\Designation;
use Modules\Employee\Models\Employee;
use Modules\Leave\Models\EmployeeLeaveBalance;
use Modules\Leave\Models\LeaveRequest;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Models\LieuLeaveClaim;
use Tests\TestCase;

class LeaveFullFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $shimalUser;
    private Employee $shimalEmp;
    private User $managerUser;
    private Employee $managerEmp;

    protected function setUp(): void
    {
        parent::setUp();

        $dept = Department::create(['name' => 'IT', 'hod_name' => 'Arosh Somatilake']);
        $desig = Designation::create(['name' => 'AI Developer']);

        $this->managerUser = User::factory()->create(['name' => 'Arosh Somatilake', 'email' => 'arosh@loopsintegrated.com']);
        $this->managerEmp = Employee::create([
            'user_id' => $this->managerUser->id,
            'employee_id_number' => 'BIO-111',
            'department_id' => $dept->id,
            'designation_id' => $desig->id,
            'system_role' => 'Manager',
            'joined_date' => '2021-08-23',
        ]);

        $this->shimalUser = User::factory()->create(['name' => 'Shimal Fernando', 'email' => 'shimal@loopsintegrated.com']);
        $this->shimalEmp = Employee::create([
            'user_id' => $this->shimalUser->id,
            'employee_id_number' => 'BIO-1000',
            'department_id' => $dept->id,
            'designation_id' => $desig->id,
            'reporting_person_id' => $this->managerEmp->id,
            'hod_id' => $this->managerEmp->id,
            'system_role' => 'Employee',
            'joined_date' => '2023-01-01',
        ]);

        $types = [
            ['code' => 'ANNUAL', 'name' => 'Annual Leave', 'days' => 14],
            ['code' => 'CASUAL', 'name' => 'Casual Leave', 'days' => 7],
            ['code' => 'MEDICAL', 'name' => 'Medical Leave', 'days' => 7],
            ['code' => 'SHORT', 'name' => 'Short Leave', 'days' => 2],
            ['code' => 'DUTY', 'name' => 'Duty Leave', 'days' => 30],
            ['code' => 'LIEU', 'name' => 'Lieu Leave', 'days' => 0],
            ['code' => 'NIGHT_SHIFT_RECOVERY', 'name' => 'Night Shift Recovery', 'days' => 0],
        ];

        foreach ($types as $t) {
            $lt = LeaveType::create($t);
            EmployeeLeaveBalance::create([
                'employee_id' => $this->shimalEmp->id,
                'leave_type_id' => $lt->id,
                'year' => now()->year,
                'allocated' => $t['days'],
                'used' => 0,
            ]);
        }

        LieuLeaveClaim::create([
            'employee_id' => $this->shimalEmp->id,
            'claim_number' => 'LL-TEST-1',
            'worked_date' => now()->subDays(2)->toDateString(),
            'reason' => 'Weekend deployment',
            'status' => 'Approved',
            'expires_at' => now()->addDays(28)->toDateString(),
        ]);

        LieuLeaveClaim::create([
            'employee_id' => $this->shimalEmp->id,
            'claim_number' => 'LL-TEST-1',
            'claim_number' => 'NSR-TEST-1',
            'worked_date' => now()->subDay()->toDateString(),
            'reason' => 'Night Shift Recovery: 1 hr',
            'status' => 'Approved',
            'expires_at' => now()->addDays(7)->toDateString(),
        ]);
    }

    public function test_shimal_full_leave_lifecycle_across_all_types(): void
    {
        $casual = LeaveType::where('code', 'CASUAL')->first();

        // 1. Apply Casual Leave -> creates LeaveRequest + Notification
        $res = $this->actingAs($this->shimalUser)
            ->withSession(['current_role' => 'Employee'])
            ->post(route('leave.store'), [
                'leave_type_id' => $casual->id,
                'start_date' => now()->next(\Carbon\Carbon::MONDAY)->toDateString(),
                'end_date' => now()->next(\Carbon\Carbon::MONDAY)->toDateString(),
                'reason' => 'Personal family errand requiring full day off',
                'handover_notes' => 'Handed over tasks to Arosh',
                'covering_employee_id' => $this->managerEmp->id,
            ]);
        $res->assertRedirect();
        $res->assertSessionHasNoErrors();

        $leave = LeaveRequest::where('employee_id', $this->shimalEmp->id)->latest('id')->first();
        $this->assertNotNull($leave);
        $this->assertEquals('Pending Manager Approval', $leave->status);

        // 2. Notification sent to Manager
        $this->assertTrue(
            HrNotification::where('user_id', $this->managerUser->id)->exists()
        );

        // 3. Cancel Leave
        $cancelRes = $this->actingAs($this->shimalUser)
            ->withSession(['current_role' => 'Employee'])
            ->post(route('my-leaves.cancel', $leave->id));
        $cancelRes->assertRedirect();
        $leave->refresh();
        $this->assertEquals('Canceled', $leave->status);

        // 4. Apply another Casual Leave & Approve by Manager -> balance updates
        $this->actingAs($this->shimalUser)
            ->withSession(['current_role' => 'Employee'])
            ->post(route('leave.store'), [
                'leave_type_id' => $casual->id,
                'start_date' => now()->next(\Carbon\Carbon::TUESDAY)->toDateString(),
                'end_date' => now()->next(\Carbon\Carbon::TUESDAY)->toDateString(),
                'reason' => 'Family matter requiring full day off',
                'handover_notes' => 'Handed over tasks to Arosh',
                'covering_employee_id' => $this->managerEmp->id,
            ]);
        $leave2 = LeaveRequest::where('employee_id', $this->shimalEmp->id)->latest('id')->first();

        $this->actingAs($this->managerUser)
            ->withSession(['current_role' => 'Super (Admin)'])
            ->post(route('approvals.action', $leave2->id), ['action_type' => 'manager_approve']);
        $leave2->refresh();
        $this->assertEquals('Approved', $leave2->status);

        $bal = EmployeeLeaveBalance::where('employee_id', $this->shimalEmp->id)
            ->where('leave_type_id', $casual->id)
            ->first();
        $this->assertGreaterThan(0, (float) $bal->used);

        // 5. Reject a leave -> status Rejected, balance unchanged
        $medical = LeaveType::where('code', 'MEDICAL')->first();
        $this->actingAs($this->shimalUser)
            ->withSession(['current_role' => 'Employee'])
            ->post(route('leave.store'), [
                'leave_type_id' => $medical->id,
                'start_date' => now()->next(\Carbon\Carbon::WEDNESDAY)->toDateString(),
                'end_date' => now()->next(\Carbon\Carbon::WEDNESDAY)->toDateString(),
                'reason' => 'Medical checkup appointment',
                'handover_notes' => 'Handed over tasks to Arosh',
                'covering_employee_id' => $this->managerEmp->id,
            ]);
        $leave3 = LeaveRequest::where('employee_id', $this->shimalEmp->id)->latest('id')->first();

        $this->actingAs($this->managerUser)
            ->withSession(['current_role' => 'HOD / Manager'])
            ->post(route('approvals.action', $leave3->id), ['action_type' => 'reject_manager', 'rejection_reason' => 'Busy day']);
        $leave3->refresh();
        $this->assertEquals('Rejected', $leave3->status);

        $medBal = EmployeeLeaveBalance::where('employee_id', $this->shimalEmp->id)
            ->where('leave_type_id', $medical->id)
            ->first();
        $this->assertEquals(0.0, (float) $medBal->used);

        // 6. Verify leaves appear in My Usage Records
        $usageRes = $this->actingAs($this->shimalUser)
            ->withSession(['current_role' => 'Employee'])
            ->get(route('my-usage-records.index'));
        $usageRes->assertStatus(200);
        $usageRes->assertSee('Family matter requiring full day off');
        $usageRes->assertSee('Medical checkup appointment');
    }
}
