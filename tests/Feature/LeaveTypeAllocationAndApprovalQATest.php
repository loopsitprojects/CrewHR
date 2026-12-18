<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\Employee\Models\Employee;
use Modules\Leave\Models\EmployeeLeaveBalance;
use Modules\Leave\Models\LeaveRequest;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Models\LieuLeaveClaim;
use Modules\Employee\Models\Department;
use Modules\Employee\Models\Designation;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LeaveTypeAllocationAndApprovalQATest extends TestCase
{
    use RefreshDatabase;

    private User $employeeUser;
    private Employee $employee;
    private User $managerUser;
    private Employee $manager;
    private Employee $coveringColleague;

    protected function setUp(): void
    {
        parent::setUp();

        $dept = Department::firstOrCreate(['name' => 'Engineering QA']);
        $desig = Designation::firstOrCreate(['name' => 'QA Engineer']);
        $mgrDesig = Designation::firstOrCreate(['name' => 'Engineering Manager']);

        $this->managerUser = User::create([
            'name' => 'Manager QA',
            'email' => 'manager.qa@example.com',
            'password' => Hash::make('password'),
        ]);
        $this->manager = Employee::create([
            'user_id' => $this->managerUser->id,
            'employee_id_number' => 'EMP-MGR-01',
            'department_id' => $dept->id,
            'designation_id' => $mgrDesig->id,
            'system_role' => 'Manager (Team Approvals)',
        ]);

        $this->employeeUser = User::create([
            'name' => 'Employee QA',
            'email' => 'employee.qa@example.com',
            'password' => Hash::make('password'),
        ]);
        $this->employee = Employee::create([
            'user_id' => $this->employeeUser->id,
            'employee_id_number' => 'EMP-QA-01',
            'department_id' => $dept->id,
            'designation_id' => $desig->id,
            'reporting_person_id' => $this->manager->id,
            'system_role' => 'Employee',
        ]);

        $coveringUser = User::create([
            'name' => 'Covering QA',
            'email' => 'covering.qa@example.com',
            'password' => Hash::make('password'),
        ]);
        $this->coveringColleague = Employee::create([
            'user_id' => $coveringUser->id,
            'employee_id_number' => 'EMP-COV-01',
            'department_id' => $dept->id,
            'designation_id' => $desig->id,
            'system_role' => 'Employee',
        ]);
    }

    #[DataProvider('leaveTypeProvider')]
    public function test_each_leave_type_is_sent_for_approval_and_deducts_allocated_leaves_properly(
        string $code,
        string $name,
        int $allocatedDays,
        float $expectedDuration,
        bool $shouldDeductBalance,
        array $extraPayload = []
    ): void {
        $leaveType = LeaveType::firstOrCreate(
            ['code' => $code],
            ['name' => $name, 'days' => $allocatedDays, 'is_active' => true]
        );

        $year = Carbon::now()->year;
        $balance = EmployeeLeaveBalance::create([
            'employee_id' => $this->employee->id,
            'leave_type_id' => $leaveType->id,
            'year' => $year,
            'allocated' => $allocatedDays,
            'used' => 0,
            'carried_forward' => 0,
        ]);

        if ($code === 'LIEU') {
            LieuLeaveClaim::create([
                'claim_number' => 'LIEU-QA-001',
                'employee_id' => $this->employee->id,
                'worked_date' => Carbon::now()->subDays(5)->toDateString(),
                'reason' => 'Weekend deployment',
                'status' => 'Approved',
                'is_used' => false,
            ]);
        }

        // Pick a weekday (next Monday) so working days calculation is deterministic
        $targetDate = $code === 'MEDICAL'
            ? Carbon::now()->previous(Carbon::MONDAY)->toDateString()
            : Carbon::now()->next(Carbon::MONDAY)->toDateString();
        $endDate = $code === 'ANNUAL'
            ? Carbon::parse($targetDate)->addDays(3)->toDateString() // Mon-Thu = 4 working days
            : $targetDate;

        $payload = array_merge([
            'leave_type_id' => $leaveType->id,
            'start_date' => $targetDate,
            'end_date' => $endDate,
            'handover_notes' => "QA handover for {$code}",
            'covering_employee_id' => $this->coveringColleague->id,
        ], $extraPayload);

        $response = $this->actingAs($this->employeeUser)
            ->post(route('leave.store'), $payload);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');

        // 1. Verify LeaveRequest is created and sent for Manager Approval
        $leaveRequest = LeaveRequest::where('employee_id', $this->employee->id)
            ->where('leave_type_id', $leaveType->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($leaveRequest, "LeaveRequest was not created for {$code}");
        $this->assertEquals('Pending Manager Approval', $leaveRequest->status, "{$code} status should be Pending Manager Approval");
        $this->assertEquals('Pending', $leaveRequest->manager_status, "{$code} manager_status should be Pending");
        $this->assertEquals($this->manager->id, $leaveRequest->manager_employee_id, "{$code} should be assigned to reporting manager");
        $this->assertEquals($expectedDuration, (float) $leaveRequest->duration, "{$code} duration mismatch");

        // 2. Verify allocated leave balance deduction
        $balance->refresh();
        if ($shouldDeductBalance) {
            $this->assertEquals(
                $expectedDuration,
                (float) $balance->used,
                "{$code} should deduct {$expectedDuration} from allocated balance"
            );
            $remaining = ($balance->allocated + $balance->carried_forward) - $balance->used;
            $this->assertEquals($allocatedDays - $expectedDuration, (float) $remaining);
        } else {
            $this->assertEquals(
                0.0,
                (float) $balance->used,
                "{$code} is exempt and should NOT deduct from EmployeeLeaveBalance"
            );
        }

        if ($code === 'LIEU') {
            $this->assertDatabaseHas('lieu_leave_claims', [
                'employee_id' => $this->employee->id,
                'is_used' => true,
                'leave_request_id' => $leaveRequest->id,
            ]);
        }

        // 3. Verify Manager can approve the request
        $approveResponse = $this->actingAs($this->managerUser)
            ->post(route('approvals.action', $leaveRequest->id), [
                'action_type' => 'manager_approve',
            ]);

        $approveResponse->assertSessionHasNoErrors();
        $leaveRequest->refresh();
        $this->assertEquals('Approved', $leaveRequest->status, "{$code} should be Approved after manager_approve");
        $this->assertEquals('Approved', $leaveRequest->manager_status);
    }

    public static function leaveTypeProvider(): array
    {
        return [
            'Annual Leave (ANNUAL)' => ['ANNUAL', 'Annual Leave', 14, 4.0, true, []],
            'Casual Leave (CASUAL)' => ['CASUAL', 'Casual Leave', 7, 1.0, true, []],
            'Medical / Sick Leave (MEDICAL)' => ['MEDICAL', 'Medical / Sick Leave', 7, 1.0, true, []],
            'Short Leave (SHORT)' => ['SHORT', 'Short Leave', 2, 0.2, false, ['is_short_leave' => 1, 'short_leave_slot' => '08:30 AM – 10:00 AM']],
            'Half Day Leave (HALF_DAY)' => ['HALF_DAY', 'Half Day Leave', 7, 0.5, true, ['is_half_day' => 1, 'half_day_slot' => 'Morning']],
            'Duty Leave (DUTY)' => ['DUTY', 'Duty Leave', 30, 1.0, false, ['project_client_name' => 'Client ABC']],
            'Lieu Leave (LIEU)' => ['LIEU', 'Lieu Leave', 5, 1.0, true, []],
            'Night Shift Recovery (NIGHT_SHIFT_RECOVERY)' => ['NIGHT_SHIFT_RECOVERY', 'Night Shift Recovery', 0, 0.5, false, ['concession_category' => 'half_day_off']],
        ];
    }
}
