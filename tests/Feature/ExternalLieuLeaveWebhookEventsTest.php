<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Modules\Employee\Models\Employee;
use Modules\Leave\Models\EmployeeLeaveBalance;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Models\LieuLeaveClaim;
use Tests\TestCase;

/**
 * The CRM's webhook events, in the payload shape the CRM sends (LieuLeaveWebhookService).
 */
class ExternalLieuLeaveWebhookEventsTest extends TestCase
{
    use RefreshDatabase;

    protected Employee $employee;
    protected LeaveType $lieuType;
    protected LeaveType $nsrType;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('services.external_lieu.token', 'test-secret-token');

        $user = User::factory()->create(['email' => 'webhook.events@example.com']);
        $deptId = DB::table('departments')->insertGetId(['name' => 'Engineering', 'created_at' => now(), 'updated_at' => now()]);
        $desigId = DB::table('designations')->insertGetId(['name' => 'Engineer', 'department_id' => $deptId, 'created_at' => now(), 'updated_at' => now()]);
        $this->employee = Employee::create([
            'user_id' => $user->id,
            'employee_id_number' => 'EMP-132',
            'department_id' => $deptId,
            'designation_id' => $desigId,
        ]);

        $this->lieuType = LeaveType::whereRaw('UPPER(code) = ?', ['LIEU'])->first()
            ?? LeaveType::create(['name' => 'Lieu Leave', 'code' => 'LIEU', 'is_paid' => true]);
        $this->nsrType = LeaveType::whereRaw('UPPER(code) = ?', ['NIGHT_SHIFT_RECOVERY'])->first()
            ?? LeaveType::create(['name' => 'Night Shift Recovery', 'code' => 'NIGHT_SHIFT_RECOVERY', 'is_paid' => true]);
    }

    private function send(array $payload)
    {
        return $this->withToken('test-secret-token')->postJson('/api/integrations/lieu-leave/allocate', $payload);
    }

    private function lieu(string $event, ?string $code, float $days, float $hours = 8.5): array
    {
        return [
            'event' => $event,
            'reference_number' => 'LW-2026-0042',
            'employee' => ['employee_number' => 'EMP-132', 'email' => 'webhook.events@example.com'],
            'work' => [
                'date' => '2026-12-05', // Saturday
                'start_time' => '09:00',
                'finish_time' => '13:00',
                'actual_clock_in' => '08:45',
                'actual_clock_out' => '17:15',
                'duration_hours' => $hours,
            ],
            'lieu_leave_count' => $days,
            'lieu_leave' => ['code' => $code, 'days' => $days, 'entitled' => 'Entitled'],
            'approval' => ['status' => 'approved', 'approved_by' => 'HOD', 'approved_at' => '2026-12-06T10:00:00+05:30'],
        ];
    }

    private function recovery(string $event, float $hours): array
    {
        return [
            'event' => $event,
            'reference_number' => 'LW-2026-0077',
            'employee' => ['employee_number' => 'EMP-132'],
            'work' => ['type' => 'weekday', 'date' => '2026-12-08', 'actual_clock_in' => '09:05', 'actual_clock_out' => '23:10'],
            'late_work_recovery' => ['format' => 'hours', 'recovery_hours' => $hours, 'label' => "{$hours} hrs", 'approved_by' => 'HOD'],
            'approval' => ['status' => 'approved'],
        ];
    }

    private function allocated(LeaveType $type): float
    {
        return (float) EmployeeLeaveBalance::where('employee_id', $this->employee->id)
            ->where('leave_type_id', $type->id)->where('year', 2026)->value('allocated_days');
    }

    public function test_entitled_uses_actual_fingerprint_hours_and_keeps_one_and_a_half_days(): void
    {
        $this->send($this->lieu('lieu_leave.entitled', 'one_and_half', 1.5, 12.5))
            ->assertStatus(201)
            ->assertJsonPath('data.credit_days', 1.5)
            ->assertJsonPath('data.hours_worked', 12.5);

        $claim = LieuLeaveClaim::where('external_reference_id', 'LW-2026-0042')->first();
        $this->assertSame('08:45:00', $claim->start_time);
        $this->assertSame('17:15:00', $claim->end_time);
        $this->assertSame(1.5, $this->allocated($this->lieuType));
    }

    public function test_updated_corrects_the_claim_and_the_balance(): void
    {
        $this->send($this->lieu('lieu_leave.entitled', 'full', 1.0))->assertStatus(201);

        $this->send($this->lieu('lieu_leave.updated', 'half', 0.5, 6.0))
            ->assertOk()
            ->assertJsonPath('type', 'updated')
            ->assertJsonPath('data.credit_days', 0.5)
            ->assertJsonPath('data.hours_worked', 6);

        $this->assertSame(0.5, $this->allocated($this->lieuType));
        $this->assertSame(1, LieuLeaveClaim::count());
    }

    public function test_updated_to_nothing_cancels_and_a_later_update_restores_it(): void
    {
        $this->send($this->lieu('lieu_leave.entitled', 'full', 1.0))->assertStatus(201);

        $this->send($this->lieu('lieu_leave.updated', null, 0.0, 3.0))
            ->assertOk()->assertJsonPath('type', 'cancelled')->assertJsonPath('data.status', 'Cancelled');
        $this->assertSame(0.0, $this->allocated($this->lieuType));

        $this->send($this->lieu('lieu_leave.updated', 'full', 1.0))
            ->assertOk()->assertJsonPath('data.status', 'Approved');
        $this->assertSame(1.0, $this->allocated($this->lieuType));
    }

    public function test_entitled_again_is_still_idempotent(): void
    {
        $this->send($this->lieu('lieu_leave.entitled', 'full', 1.0))->assertStatus(201);
        $this->send($this->lieu('lieu_leave.entitled', 'half', 0.5))->assertOk();

        $this->assertSame(1.0, $this->allocated($this->lieuType));
    }

    public function test_recovery_in_hours_is_credited_to_night_shift_recovery(): void
    {
        $this->send($this->recovery('late_work.recovery', 2))
            ->assertStatus(201)
            ->assertJsonPath('data.credit_days', 0.25)
            ->assertJsonPath('data.duration_type', 'hours_2');

        $this->assertSame(0.25, $this->allocated($this->nsrType));
        $this->assertSame(0.0, $this->allocated($this->lieuType));
        $this->assertSame('Weekday', LieuLeaveClaim::first()->day_type);
    }

    public function test_recovery_updated_changes_hours_and_back_to_normal_cancels(): void
    {
        $this->send($this->recovery('late_work.recovery', 1))->assertStatus(201);

        $this->send($this->recovery('late_work.recovery_updated', 4))->assertOk()->assertJsonPath('data.credit_days', 0.5);
        $this->assertSame(0.5, $this->allocated($this->nsrType));

        $this->send($this->recovery('late_work.recovery_updated', 0))->assertOk()->assertJsonPath('type', 'cancelled');
        $this->assertSame(0.0, $this->allocated($this->nsrType));
    }

    public function test_an_update_for_a_reference_hr_never_had_is_created(): void
    {
        $this->send($this->lieu('lieu_leave.updated', 'half', 0.5))->assertStatus(201);
        $this->assertSame(0.5, $this->allocated($this->lieuType));

        $this->send(['reference_number' => 'LW-NONE'] + $this->recovery('late_work.recovery_updated', 0))
            ->assertOk()->assertJsonPath('message', 'Nothing to allocate: the entitlement is zero.');
    }

    public function test_cannot_reduce_a_claim_already_used(): void
    {
        $this->send($this->lieu('lieu_leave.entitled', 'full', 1.0))->assertStatus(201);
        LieuLeaveClaim::query()->update(['is_used' => true]);

        $this->send($this->lieu('lieu_leave.updated', 'half', 0.5))->assertStatus(422);
        $this->assertSame(1.0, $this->allocated($this->lieuType));
    }

    public function test_test_pings_save_nothing(): void
    {
        $this->send(['test' => true] + $this->lieu('lieu_leave.test', 'full', 1.0))
            ->assertOk()->assertJsonPath('message', 'Test webhook received; nothing was saved.');

        $this->assertSame(0, LieuLeaveClaim::count());
    }
}
