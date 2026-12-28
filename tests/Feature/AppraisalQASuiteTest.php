<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Employee\Models\Department;
use Modules\Employee\Models\Designation;
use Modules\Employee\Models\Employee;
use Modules\Performance\Models\Appraisal;
use Modules\Performance\Models\AppraisalChangeRequest;
use Modules\Performance\Models\AppraisalCriteriaScore;
use Modules\Performance\Models\AppraisalCycle;
use Modules\Performance\Models\AppraisalTemplate;
use Modules\Performance\Models\AppraisalTemplateCriterion;
use Tests\TestCase;

class AppraisalQASuiteTest extends TestCase
{
    use RefreshDatabase;

    protected User $hrUser;
    protected Employee $hrEmp;
    protected User $mgrUser;
    protected Employee $mgrEmp;
    protected User $empUser;
    protected Employee $emp;
    protected User $otherEmpUser;
    protected Employee $otherEmp;
    protected AppraisalCycle $activeCycle;
    protected AppraisalTemplate $template;
    protected AppraisalTemplateCriterion $criterion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enablePerformanceModule();

        $dept = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $desig = Designation::create(['name' => 'Developer']);

        $this->hrUser = User::factory()->create(['name' => 'HR Lead', 'email' => 'hr@test.lk']);
        $this->hrEmp = Employee::create([
            'user_id' => $this->hrUser->id,
            'employee_id_number' => 'EMP-HR-01',
            'department_id' => $dept->id,
            'designation_id' => $desig->id,
            'system_role' => 'HR Lead',
            'joined_date' => '2020-01-01',
            'job_category' => 'Full Time',
            'company_email' => 'hr@test.lk',
        ]);

        $this->mgrUser = User::factory()->create(['name' => 'Manager One', 'email' => 'mgr@test.lk']);
        $this->mgrEmp = Employee::create([
            'user_id' => $this->mgrUser->id,
            'employee_id_number' => 'EMP-MGR-01',
            'department_id' => $dept->id,
            'designation_id' => $desig->id,
            'system_role' => 'Manager',
            'joined_date' => '2021-01-01',
            'job_category' => 'Full Time',
            'company_email' => 'mgr@test.lk',
        ]);

        $this->empUser = User::factory()->create(['name' => 'Dev One', 'email' => 'dev1@test.lk']);
        $this->emp = Employee::create([
            'user_id' => $this->empUser->id,
            'employee_id_number' => 'EMP-DEV-01',
            'department_id' => $dept->id,
            'designation_id' => $desig->id,
            'reporting_person_id' => $this->mgrEmp->id,
            'hod_id' => $this->hrEmp->id,
            'system_role' => 'Employee',
            'joined_date' => '2022-01-01',
            'job_category' => 'Full Time',
            'company_email' => 'dev1@test.lk',
        ]);

        $this->otherEmpUser = User::factory()->create(['name' => 'Dev Two', 'email' => 'dev2@test.lk']);
        $this->otherEmp = Employee::create([
            'user_id' => $this->otherEmpUser->id,
            'employee_id_number' => 'EMP-DEV-02',
            'department_id' => $dept->id,
            'designation_id' => $desig->id,
            'system_role' => 'Employee',
            'joined_date' => '2022-01-01',
            'job_category' => 'Full Time',
            'company_email' => 'dev2@test.lk',
        ]);

        $this->activeCycle = AppraisalCycle::create([
            'name' => 'FY 2026/2027 Q1 Review',
            'review_period' => 'Mid-Year',
            'cycle_type' => 'mid_year',
            'financial_year' => 'FY 2026/2027',
            'start_date' => now()->subDays(10),
            'end_date' => now()->addDays(20),
            'self_eval_deadline' => now()->addDays(10),
            'manager_eval_deadline' => now()->addDays(15),
            'status' => 'Active',
        ]);

        $this->template = AppraisalTemplate::create([
            'title' => 'Engineering KPI',
            'designation_id' => $desig->id,
            'is_active' => true,
        ]);

        $this->criterion = AppraisalTemplateCriterion::create([
            'template_id' => $this->template->id,
            'name' => 'Code Quality',
            'description' => 'Clean code',
            'weightage' => 100,
        ]);
    }

    public function test_employee_cannot_see_manager_rating_or_general_feedback_before_manager_submits(): void
    {
        $appraisal = Appraisal::create([
            'cycle_id' => $this->activeCycle->id,
            'template_id' => $this->template->id,
            'employee_id' => $this->emp->id,
            'reporting_manager_id' => $this->mgrEmp->id,
            'hod_id' => $this->hrEmp->id,
            'workflow_type' => 'three_tier',
            'status' => 'pending_manager_eval',
            'self_submitted_at' => now()->subDay(),
            'general_manager_comments' => 'Secret draft manager note',
        ]);

        AppraisalCriteriaScore::create([
            'appraisal_id' => $appraisal->id,
            'criteria_name' => 'Code Quality',
            'weightage' => 100,
            'self_rating' => 4,
            'self_comments' => 'My self comment',
            'manager_rating' => 2,
            'manager_comments' => 'Secret draft criteria comment',
        ]);

        $this->actingAs($this->empUser);
        $res = $this->get(route('appraisal.show', $appraisal->id));
        $res->assertStatus(200);
        $res->assertDontSee('Secret draft manager note');
        $res->assertDontSee('Secret draft criteria comment');
        $res->assertSee('Pending Manager / HOD review');
    }

    public function test_completed_appraisal_in_closed_cycle_is_viewable_but_upcoming_cycle_is_403(): void
    {
        $closedCycle = AppraisalCycle::create([
            'name' => 'FY 2025/2026 Mid-Year',
            'review_period' => 'Mid-Year',
            'cycle_type' => 'mid_year',
            'start_date' => now()->subYear(),
            'end_date' => now()->subMonths(6),
            'status' => 'Completed',
        ]);

        $completedApp = Appraisal::create([
            'cycle_id' => $closedCycle->id,
            'template_id' => $this->template->id,
            'employee_id' => $this->emp->id,
            'status' => 'completed',
            'total_weighted_score' => 4.20,
        ]);

        $upcomingCycle = AppraisalCycle::create([
            'name' => 'FY 2027/2028 Q1',
            'review_period' => 'Mid-Year',
            'cycle_type' => 'mid_year',
            'start_date' => now()->addMonths(3),
            'end_date' => now()->addMonths(4),
            'status' => 'Upcoming',
        ]);

        $upcomingApp = Appraisal::create([
            'cycle_id' => $upcomingCycle->id,
            'template_id' => $this->template->id,
            'employee_id' => $this->emp->id,
            'status' => 'pending_self_eval',
        ]);

        $this->actingAs($this->empUser);
        $this->get(route('appraisal.show', $completedApp->id))->assertStatus(200);
        $this->get(route('appraisal.show', $upcomingApp->id))->assertStatus(403);
    }

    public function test_unlock_and_change_request_approval_rewind_timestamps_to_start(): void
    {
        $appraisal = Appraisal::create([
            'cycle_id' => $this->activeCycle->id,
            'template_id' => $this->template->id,
            'employee_id' => $this->emp->id,
            'reporting_manager_id' => $this->mgrEmp->id,
            'hod_id' => $this->hrEmp->id,
            'status' => 'completed',
            'self_submitted_at' => now()->subDays(5),
            'manager_submitted_at' => now()->subDays(3),
            'hod_submitted_at' => now()->subDay(),
            'is_locked' => true,
        ]);

        $changeReq = AppraisalChangeRequest::create([
            'appraisal_id' => $appraisal->id,
            'requested_by_user_id' => $this->empUser->id,
            'role_at_request' => 'Employee',
            'reason' => 'Need to update KPI comment',
            'status' => 'Pending',
        ]);

        $this->actingAs($this->hrUser);
        $this->post(route('appraisal.change-requests.action', $changeReq->id), [
            'action' => 'approve',
            'target_stage' => 'pending_self_eval',
            'extension_days' => 5,
        ])->assertSessionHasNoErrors();

        $fresh = $appraisal->fresh();
        $this->assertEquals('pending_self_eval', $fresh->status);
        $this->assertNull($fresh->self_submitted_at);
        $this->assertNull($fresh->manager_submitted_at);
        $this->assertNull($fresh->hod_submitted_at);
        $this->assertTrue((bool)$fresh->is_override_unlocked);
    }

    public function test_employee_cannot_view_another_employees_appraisal(): void
    {
        $otherApp = Appraisal::create([
            'cycle_id' => $this->activeCycle->id,
            'template_id' => $this->template->id,
            'employee_id' => $this->otherEmp->id,
            'status' => 'pending_self_eval',
        ]);

        $this->actingAs($this->empUser);
        $this->get(route('appraisal.show', $otherApp->id))->assertStatus(403);
    }
}
