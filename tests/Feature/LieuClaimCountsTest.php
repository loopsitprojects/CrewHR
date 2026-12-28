<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Employee\Models\Employee;
use Modules\Leave\Models\LieuLeaveClaim;
use Tests\TestCase;

/**
 * Lieu Leave and Night Shift Recovery card counts, built from the claims the CRM sync creates.
 */
class LieuClaimCountsTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        // The dashboard and usage pages run the CRM sync on load; never let it reach the real CRM.
        Http::preventStrayRequests();
        $this->seed();
        Carbon::setTestNow(Carbon::parse('2026-12-28 10:00:00', 'Asia/Colombo'));

        $this->user = User::factory()->create(['email' => 'counts@example.com']);
        $deptId = DB::table('departments')->value('id');
        $desigId = DB::table('designations')->value('id');
        $this->employee = Employee::create([
            'user_id' => $this->user->id,
            'employee_id_number' => '1001',
            'department_id' => $deptId,
            'designation_id' => $desigId,
            'system_role' => 'Staff / Employee',
        ]);
    }

    private function claim(string $prefix, float $days, string $reason, string $status = 'Approved', bool $used = false): LieuLeaveClaim
    {
        return LieuLeaveClaim::create([
            'claim_number' => $prefix . strtoupper(Str::random(8)),
            'external_reference_id' => 'LW-' . Str::random(6),
            'external_source' => 'crm_entitlements',
            'employee_id' => $this->employee->id,
            'worked_date' => '2026-12-11',
            'start_time' => '09:00',
            'end_time' => '22:00',
            'day_type' => 'weekday',
            'duration_type' => 'full_day',
            'hours_worked' => 0,
            'credit_days' => $days,
            'reason' => $reason,
            'status' => $status,
            'approved_at' => now(),
            'expires_at' => now()->addDays(3),
            'is_used' => $used,
        ]);
    }

    public function test_days_earned_reads_the_stored_credit(): void
    {
        $this->assertSame(1.5, $this->claim('LL-EXT-', 1.5, 'Entitled: 1 Day & Half Day Leave (1.5 days)')->fresh()->days_earned);
        $this->assertSame(0.25, $this->claim('NSR-EXT-', 0.25, 'Night Shift Recovery: 2 hrs')->fresh()->days_earned);
    }

    public function test_lieu_card_adds_up_days_and_leaves_out_expired_cancelled_and_recoveries(): void
    {
        $this->claim('LL-EXT-', 1.0, 'Entitled: Full Day Leave (1.0 day)');
        $this->claim('LL-EXT-', 0.5, 'Entitled: Half Day Leave (0.5 day)');
        $this->claim('LL-EXT-', 1.0, 'Entitled: Full Day Leave (1.0 day)', 'Approved', used: true);
        $this->claim('LL-EXT-', 1.0, 'Entitled: Full Day Leave (1.0 day)', 'Expired');
        $this->claim('LL-EXT-', 1.0, 'Entitled: Full Day Leave (1.0 day)', 'Cancelled');
        $this->claim('NSR-EXT-', 0.13, 'Night Shift Recovery: 1 hr');

        $this->assertSame(['available' => 1.5, 'used' => 1.0, 'pct' => 60], LieuLeaveClaim::summaryFor($this->employee->id, false));
    }

    public function test_night_shift_recovery_card_counts_available_recoveries(): void
    {
        $this->claim('NSR-EXT-', 0.13, 'Night Shift Recovery: 1 hr');
        $this->claim('NSR-EXT-', 0.13, 'Night Shift Recovery: 10:00 AM');
        $this->claim('NSR-EXT-', 0.25, 'Night Shift Recovery: 2 hrs', 'Expired');
        $this->claim('LL-EXT-', 1.0, 'Entitled: Full Day Leave (1.0 day)');

        $this->assertSame(['available' => 2, 'used' => 0, 'pct' => 100], LieuLeaveClaim::summaryFor($this->employee->id, true));
    }

    public function test_dashboard_and_usage_records_show_the_counts(): void
    {
        $this->claim('LL-EXT-', 1.5, 'Entitled: 1 Day & Half Day Leave (1.5 days)');
        $this->claim('NSR-EXT-', 0.13, 'Night Shift Recovery: 1 hr');
        $this->claim('NSR-EXT-', 0.25, 'Night Shift Recovery: 2 hrs');

        $this->actingAs($this->user)->withSession(['active_role' => 'Employee'])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('1.5</span>', false)  // Lieu Leave: 1.5 days left (was always 0)
            ->assertSee('2</span>', false);   // Night Shift Recovery: 2 slots left

        $this->actingAs($this->user)->withSession(['active_role' => 'Employee'])
            ->get(route('my-usage-records.index'))
            ->assertOk()
            ->assertSee('1.5 Day(s)')
            ->assertSee('0.25 Day(s)');
    }

    public function test_the_sync_does_not_revive_an_expired_claim(): void
    {
        config(['services.crm.url' => 'https://crm.test', 'services.crm.secret' => 'secret']);
        $claim = $this->claim('NSR-EXT-', 0.13, 'Night Shift Recovery: 1 hr', 'Expired');
        Http::fake(['crm.test/*' => Http::response(['success' => true, 'data' => [
            'lieu_leaves' => [],
            'cancelled' => [],
            'late_work_recoveries' => [[
                'reference_number' => $claim->external_reference_id,
                'employee' => ['employee_number' => '1001'],
                'work' => ['date' => '2026-12-11', 'actual_clock_in' => '09:00', 'actual_clock_out' => '22:00'],
                'late_work_recovery' => ['format' => 'hours', 'recovery_hours' => 1, 'label' => '1 hr'],
            ]],
        ]])]);

        $this->artisan('crm:sync-entitlements')->assertSuccessful();

        $this->assertSame('Expired', $claim->fresh()->status);
    }
}
