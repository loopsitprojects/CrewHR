<?php

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Modules\Employee\Models\Department;
use Modules\Employee\Models\Designation;
use Modules\Employee\Models\Employee;

// "Sign in with Google" and the Performance section are off by default and
// only a Super Admin can switch them on from Settings → System.

beforeEach(function () {
    Http::preventStrayRequests();
    $this->statusesPath = base_path('modules_statuses.json');
    $this->statusesBackup = file_get_contents($this->statusesPath);
    // Saving the roles form also rewrites the permissions file; keep the real one intact.
    $this->permissionsPath = base_path('role_module_permissions.json');
    $this->permissionsBackup = file_exists($this->permissionsPath) ? file_get_contents($this->permissionsPath) : null;
    Setting::setPerformanceModuleEnabled(false);

    $dept = Department::firstOrCreate(['name' => 'Engineering']);
    $desig = Designation::firstOrCreate(['name' => 'Senior Developer']);
    $this->user = User::create([
        'name' => 'Feature Switch User',
        'email' => 'feature_switch@loops.lk',
        'username' => 'feature_switch',
        'password' => bcrypt('password'),
    ]);
    Employee::create([
        'user_id' => $this->user->id,
        'department_id' => $dept->id,
        'designation_id' => $desig->id,
        'employee_id_number' => 'EMP-FS-01',
        'joined_date' => '2023-01-01',
        'job_category' => 'Permanent',
        'system_role' => 'Super (Admin)',
        'basic_salary' => 180000,
    ]);
});

afterEach(function () {
    file_put_contents($this->statusesPath, $this->statusesBackup);
    if ($this->permissionsBackup !== null) {
        file_put_contents($this->permissionsPath, $this->permissionsBackup);
    }
});

test('the login page hides Google sign-in until it is switched on', function () {
    $this->get(route('login'))->assertOk()->assertDontSee('Sign in with Google');

    Setting::set('google_login_enabled', '1');

    $this->get(route('login'))->assertOk()->assertSee('Sign in with Google');
});

test('the Google sign-in routes refuse while it is switched off', function () {
    $this->get(route('auth.google'))->assertRedirect(route('login'))->assertSessionHas('error');
    $this->get(route('auth.google.callback'))->assertRedirect(route('login'))->assertSessionHas('error');
});

test('appraisal pages are closed while Performance is switched off', function () {
    $this->actingAs($this->user)->withSession(['current_role' => 'Super (Admin)']);

    $this->get(route('appraisal.index'))->assertNotFound();
    $this->get(route('appraisal.analytics'))->assertNotFound();
    $this->get(route('dashboard'))->assertOk()->assertDontSee('Performance Appraisals');

    Setting::setPerformanceModuleEnabled(true);

    $this->get(route('appraisal.index'))->assertOk();
});

test('a Super Admin can switch both features on and off', function () {
    $this->actingAs($this->user)->withSession(['current_role' => 'Super (Admin)']);

    $this->postJson(route('settings.module.toggle'), ['module' => 'google_login', 'enabled' => true])
        ->assertOk()->assertJson(['success' => true]);
    $this->postJson(route('settings.module.toggle'), ['module' => 'performance_module', 'enabled' => true])
        ->assertOk()->assertJson(['success' => true]);

    expect(Setting::isGoogleLoginEnabled())->toBeTrue()
        ->and(Setting::isPerformanceModuleEnabled())->toBeTrue()
        ->and(json_decode(file_get_contents($this->statusesPath), true)['Performance'])->toBeTrue();

    $this->postJson(route('settings.module.toggle'), ['module' => 'performance_module', 'enabled' => false])->assertOk();
    expect(Setting::isPerformanceModuleEnabled())->toBeFalse();
});

test('an HR Lead cannot change the feature switches', function () {
    $this->actingAs($this->user)->withSession(['current_role' => 'HR Lead']);

    $this->postJson(route('settings.module.toggle'), ['module' => 'google_login', 'enabled' => true])->assertForbidden();
    $this->postJson(route('settings.module.toggle'), ['module' => 'performance_module', 'enabled' => true])->assertForbidden();

    expect(Setting::isGoogleLoginEnabled())->toBeFalse()
        ->and(Setting::isPerformanceModuleEnabled())->toBeFalse();
});

test('an HR Lead saving the roles matrix keeps the Super Admin choice for Performance', function () {
    Setting::setPerformanceModuleEnabled(true);
    $this->actingAs($this->user)->withSession(['current_role' => 'HR Lead']);

    // The form posts without module_performance_enabled, which would normally switch it off.
    $this->post(route('settings.save'), ['active_module' => 'roles', 'module_leave_enabled' => '1']);

    expect(Setting::isPerformanceModuleEnabled())->toBeTrue();
});

test('the System settings page shows the feature switches to Super Admins only', function () {
    $this->actingAs($this->user)->withSession(['current_role' => 'Super (Admin)'])
        ->get(route('settings.index', ['module' => 'organization', 'tab' => 'system']))
        ->assertOk()->assertSee('Feature Switches');

    $this->actingAs($this->user)->withSession(['current_role' => 'HR Lead'])
        ->get(route('settings.index', ['module' => 'organization', 'tab' => 'system']))
        ->assertOk()->assertDontSee('Feature Switches');
});
