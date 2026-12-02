<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Modules\Employee\Models\Employee;
use Modules\Leave\Models\EmployeeLeaveBalance;
use Modules\Leave\Models\LeaveType;
use Tests\TestCase;

class ExternalLieuLeaveTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Employee $employee;
    protected LeaveType $lieuType;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.external_lieu.token', 'test-secret-token');

        $this->user = User::factory()->create([
            'email' => 'test.lieu@example.com',
        ]);

        $deptId = DB::table('departments')->insertGetId([
            'name' => 'Engineering',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $desigId = DB::table('designations')->insertGetId([
            'name' => 'Software Engineer',
            'department_id' => $deptId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->employee = Employee::create([
            'user_id' => $this->user->id,
            'employee_id_number' => 'EMP-999',
            'department_id' => $deptId,
            'designation_id' => $desigId,
        ]);

        $this->lieuType = LeaveType::whereRaw('UPPER(code) = ?', ['LIEU'])->first()
            ?? LeaveType::create([
                'name' => 'Lieu Leave',
                'code' => 'LIEU',
                'is_paid' => true,
            ]);
    }

    public function test_requires_valid_bearer_token_when_configured(): void
    {
        $response = $this->postJson('/api/integrations/lieu-leave/allocate', []);
        $response->assertStatus(401);
    }

    public function test_rejects_allocation_without_checkout_time(): void
    {
        $response = $this->withToken('test-secret-token')
            ->postJson('/api/integrations/lieu-leave/allocate', [
                'external_reference_id' => 'EXT-NO-CHECKOUT-1',
                'employee_identifier' => $this->user->email,
                'worked_date' => '2026-12-05', // Saturday
                'check_in_time' => '09:00:00',
                'status' => 'approved',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['check_out_time']);
    }

    public function test_rejects_shift_under_4_hours_per_policy_3_11_f(): void
    {
        $response = $this->withToken('test-secret-token')
            ->postJson('/api/integrations/lieu-leave/allocate', [
                'external_reference_id' => 'EXT-UNDER-4H-1',
                'employee_identifier' => $this->user->email,
                'worked_date' => '2026-12-05', // Saturday
                'check_in_time' => '09:00:00',
                'check_out_time' => '12:30:00', // 3.5 hours
                'status' => 'approved',
            ]);

        $response->assertStatus(422);
    }

    public function test_allocates_1_5_days_for_12_hours_and_is_idempotent(): void
    {
        $initialBalance = EmployeeLeaveBalance::where('employee_id', $this->employee->id)
            ->where('leave_type_id', $this->lieuType->id)
            ->where('year', 2026)
            ->first();
        $initialAllocated = $initialBalance ? (float) $initialBalance->allocated : 0.0;

        $payload = [
            'external_reference_id' => 'EXT-12H-1',
            'external_source' => 'external_attendance_app',
            'employee_identifier' => $this->user->email,
            'worked_date' => '2026-12-05', // Saturday
            'check_in_time' => '08:00:00',
            'check_out_time' => '20:00:00', // 12 hours -> 1.50 days
            'status' => 'approved',
            'reason' => 'Weekend release deployment',
        ];

        $first = $this->withToken('test-secret-token')
            ->postJson('/api/integrations/lieu-leave/allocate', $payload);

        $first->assertStatus(201)
            ->assertJsonPath('data.credit_days', 1.5)
            ->assertJsonPath('data.duration_type', 'one_and_half_day')
            ->assertJsonPath('data.status', 'Approved');

        // Retry with same external_reference_id must be idempotent
        $second = $this->withToken('test-secret-token')
            ->postJson('/api/integrations/lieu-leave/allocate', $payload);

        $second->assertStatus(200)
            ->assertJsonPath('data.credit_days', 1.5);

        $updatedBalance = EmployeeLeaveBalance::where('employee_id', $this->employee->id)
            ->where('leave_type_id', $this->lieuType->id)
            ->where('year', 2026)
            ->first();

        $this->assertNotNull($updatedBalance);
        $this->assertEquals($initialAllocated + 1.5, (float) $updatedBalance->allocated);

        $claim = \Modules\Leave\Models\LieuLeaveClaim::where('external_reference_id', 'EXT-12H-1')->first();
        $this->assertNotNull($claim);
        $this->assertEquals('2027-01-04', $claim->expires_at->toDateString());
    }
}
