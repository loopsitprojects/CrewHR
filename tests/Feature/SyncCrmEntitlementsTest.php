<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Employee\Models\Employee;
use Modules\Leave\Models\EmployeeLeaveBalance;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Models\LieuLeaveClaim;
use Tests\TestCase;

class SyncCrmEntitlementsTest extends TestCase
{
    use RefreshDatabase;

    protected Employee $employee;
    protected LeaveType $lieuType;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2026-12-28 10:00:00', 'Asia/Colombo'));
        config(['services.crm.url' => 'https://crm.test', 'services.crm.secret' => 'secret']);

        $user = User::factory()->create(['email' => 'sync.crm@example.com']);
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
    }

    private function fakeCrm(array $lieuLeaves = [], array $cancelled = []): void
    {
        Http::fake(['crm.test/*' => Http::response([
            'success' => true,
            'data' => ['late_work_recoveries' => [], 'lieu_leaves' => $lieuLeaves, 'cancelled' => $cancelled],
        ])]);
    }

    private function lieuItem(string $ref, string $date = '2026-12-20'): array
    {
        return [
            'reference_number' => $ref,
            'employee' => ['employee_number' => 'EMP-132'],
            'work' => ['date' => $date, 'actual_clock_in' => '09:00', 'actual_clock_out' => '17:00', 'duration_hours' => 8, 'work_category' => 'weekend'],
            'lieu_leave_count' => 1.0,
            'lieu_leave' => ['code' => 'full', 'days' => 1.0, 'entitled' => 'Entitled: Full Day Leave (1.0 day)'],
        ];
    }

    private function cancelledItem(string $ref, string $workDate): array
    {
        return [
            'reference_number' => $ref,
            'record_type' => 'lieu_leave',
            'work_date' => $workDate,
            'cancelled_at' => '2026-12-27T10:00:00+05:30',
            'employee' => ['employee_number' => 'EMP-132'],
        ];
    }

    /** A claim made earlier by the webhook, with its day already on the balance. */
    private function existingClaim(string $ref, string $workedDate, bool $used = false): LieuLeaveClaim
    {
        EmployeeLeaveBalance::updateOrCreate(
            ['employee_id' => $this->employee->id, 'leave_type_id' => $this->lieuType->id, 'year' => 2026],
            ['allocated' => 1, 'allocated_days' => 1, 'used' => 0, 'used_days' => 0, 'carried_forward' => 0]
        );

        return LieuLeaveClaim::create([
            'claim_number' => 'LL-EXT-' . $ref,
            'external_reference_id' => $ref,
            'external_source' => 'external_app',
            'employee_id' => $this->employee->id,
            'worked_date' => $workedDate,
            'start_time' => '09:00',
            'end_time' => '17:00',
            'day_type' => 'weekend',
            'duration_type' => 'full_day',
            'hours_worked' => 8,
            'credit_days' => 1,
            'reason' => 'Lieu leave entitled',
            'status' => 'Approved',
            'approved_at' => now(),
            'expires_at' => now()->addDays(30),
            'is_used' => $used,
        ]);
    }

    private function allocated(): float
    {
        return (float) EmployeeLeaveBalance::where('employee_id', $this->employee->id)
            ->where('leave_type_id', $this->lieuType->id)->where('year', 2026)->value('allocated_days');
    }

    public function test_cancels_a_claim_the_crm_reports_as_cancelled_even_outside_the_window(): void
    {
        // Worked 45 days ago: outside the 30-day window, and created by the webhook.
        $claim = $this->existingClaim('LW-OLD-1', '2026-11-13');
        $this->fakeCrm([], [$this->cancelledItem('LW-OLD-1', '2026-11-13')]);

        $this->artisan('crm:sync-entitlements')
            ->expectsOutputToContain('1 cancelled')
            ->assertSuccessful();

        $this->assertSame('Cancelled', $claim->fresh()->status);
        $this->assertSame(0.0, $this->allocated());
    }

    public function test_keeps_a_claim_that_was_re_approved_after_being_cancelled(): void
    {
        $claim = $this->existingClaim('LW-BACK-1', '2026-12-20');
        $this->fakeCrm([$this->lieuItem('LW-BACK-1')], [$this->cancelledItem('LW-BACK-1', '2026-12-20')]);

        $this->artisan('crm:sync-entitlements')->assertSuccessful();

        $this->assertSame('Approved', $claim->fresh()->status);
        $this->assertSame(1.0, $this->allocated());
    }

    public function test_leaves_an_already_used_claim_for_hr_and_says_so(): void
    {
        $claim = $this->existingClaim('LW-USED-1', '2026-12-20', used: true);
        $this->fakeCrm([], [$this->cancelledItem('LW-USED-1', '2026-12-20')]);

        $this->artisan('crm:sync-entitlements')
            ->expectsOutputToContain('LW-USED-1')
            ->assertSuccessful();

        $this->assertSame('Approved', $claim->fresh()->status);
        $this->assertSame(1.0, $this->allocated());
    }

    public function test_re_approval_after_a_cancellation_puts_the_full_day_back(): void
    {
        $claim = $this->existingClaim('LW-AGAIN-1', '2026-12-20');

        $body = fn (array $lieu, array $cancelled) => ['success' => true, 'data' => ['late_work_recoveries' => [], 'lieu_leaves' => $lieu, 'cancelled' => $cancelled]];
        Http::fake(['crm.test/*' => Http::sequence()
            ->push($body([], [$this->cancelledItem('LW-AGAIN-1', '2026-12-20')]))
            ->push($body([$this->lieuItem('LW-AGAIN-1')], []))]);

        $this->artisan('crm:sync-entitlements')->assertSuccessful();
        $this->assertSame(0.0, $this->allocated());

        $this->artisan('crm:sync-entitlements')->assertSuccessful();

        $this->assertSame('Approved', $claim->fresh()->status);
        $this->assertSame(1.0, $this->allocated());
    }

    public function test_the_sync_is_scheduled_once(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($e) => str_contains((string) $e->command, 'crm:sync-entitlements'));

        $this->assertCount(1, $events);
        $this->assertSame('* * * * *', $events->first()->expression);
    }
}
