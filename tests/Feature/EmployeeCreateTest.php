<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Employee\Models\Employee;

beforeEach(function () {
    $this->deptId = DB::table('departments')->insertGetId(['name' => 'Engineering', 'created_at' => now(), 'updated_at' => now()]);
    $this->desigId = DB::table('designations')->insertGetId(['name' => 'Engineer', 'department_id' => $this->deptId, 'created_at' => now(), 'updated_at' => now()]);
    $this->admin = User::factory()->create();
    Employee::create(['user_id' => $this->admin->id, 'employee_id_number' => 'EMP-ADMIN', 'department_id' => $this->deptId,
        'designation_id' => $this->desigId, 'system_role' => 'Super (Admin)']);
    $this->actingAs($this->admin)->withSession(['current_role' => 'Super (Admin)']);

    $this->form = fn (array $extra = []) => array_merge([
        'full_name' => 'Nimal Perera',
        'company_email' => 'nimal.perera@example.com',
        'employee_id_number' => 'EMP-2001',
        'department_id' => $this->deptId,
        'designation_id' => $this->desigId,
    ], $extra);
});

test('HR can add an employee without choosing a head of department', function () {
    $this->post(route('employee.store'), ($this->form)())
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('employee.index'));

    expect(Employee::where('employee_id_number', 'EMP-2001')->exists())->toBeTrue();
});

test('the current residential address is saved, shown and can be edited', function () {
    $this->post(route('employee.store'), ($this->form)(['residential_address' => "12 Galle Road\nColombo 03"]))
        ->assertSessionHasNoErrors();
    $emp = Employee::where('employee_id_number', 'EMP-2001')->first();
    expect($emp->residential_address)->toBe("12 Galle Road\nColombo 03");

    $this->get(route('employee.show', $emp->id))->assertOk()->assertSee('12 Galle Road');
    $this->get(route('employee.edit', $emp->id))->assertOk()->assertSee('name="residential_address"', false);
    $this->get(route('employee.create'))->assertOk()->assertSee('name="residential_address"', false);
});

describe('resigning', function () {
    beforeEach(function () {
        $this->leaverUser = User::factory()->create(['email' => 'leaver@example.com', 'password' => bcrypt('secret123')]);
        $this->leaver = Employee::create(['user_id' => $this->leaverUser->id, 'employee_id_number' => 'EMP-3001',
            'department_id' => $this->deptId, 'designation_id' => $this->desigId, 'system_role' => 'Staff / Employee']);
        DB::table('attendances')->insert(['employee_id' => $this->leaver->id, 'date' => '2026-12-10', 'status' => 'Present',
            'created_at' => now(), 'updated_at' => now()]);
    });

    test('HR marks someone as resigned and their records are kept', function () {
        $this->post(route('employee.resign', $this->leaver->id), ['resigned_on' => '2026-12-31', 'resignation_reason' => 'Moving abroad'])
            ->assertRedirect(route('employee.show', $this->leaver->id));

        $this->leaver->refresh();
        expect($this->leaver->isResigned())->toBeTrue()
            ->and($this->leaver->resigned_on)->toStartWith('2026-12-31')
            ->and(DB::table('attendances')->where('employee_id', $this->leaver->id)->count())->toBe(1)
            ->and(User::find($this->leaverUser->id))->not->toBeNull();

        $this->get(route('employee.show', $this->leaver->id))->assertOk()
            ->assertSee('Resigned')->assertSee('Moving abroad')->assertSee('Reactivate');
    });

    test('a resigned person cannot sign in, and an open session is signed out', function () {
        $this->leaver->forceFill(['employment_status' => 'resigned', 'resigned_on' => '2026-12-31'])->save();
        auth()->logout();

        $this->post(route('login'), ['login' => 'leaver@example.com', 'password' => 'secret123'])
            ->assertSessionHasErrors(['login' => 'This account has been deactivated. Please contact HR.']);
        $this->assertGuest();

        $this->actingAs($this->leaverUser)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    });

    test('the employee list hides resigned people unless asked', function () {
        $this->leaver->forceFill(['employment_status' => 'resigned', 'resigned_on' => '2026-12-31'])->save();

        $this->get(route('employee.index'))->assertOk()->assertDontSee('EMP-3001')->assertSee('Resigned (1)');
        $this->get(route('employee.index', ['status' => 'resigned']))->assertOk()->assertSee('EMP-3001');
    });

    test('HR can reactivate someone', function () {
        $this->leaver->forceFill(['employment_status' => 'resigned', 'resigned_on' => '2026-12-31'])->save();

        $this->post(route('employee.reactivate', $this->leaver->id))->assertRedirect();
        expect($this->leaver->fresh()->isResigned())->toBeFalse()
            ->and($this->leaver->fresh()->resigned_on)->toBeNull();
    });

    test('only HR and Super Admins can do it, and nobody can deactivate themselves', function () {
        $this->actingAs($this->leaverUser)->withSession(['current_role' => 'Staff / Employee'])
            ->post(route('employee.resign', $this->leaver->id), ['resigned_on' => '2026-12-31'])->assertForbidden();

        $adminEmp = Employee::where('user_id', $this->admin->id)->first();
        $this->actingAs($this->admin)->withSession(['current_role' => 'Super (Admin)'])
            ->post(route('employee.resign', $adminEmp->id), ['resigned_on' => '2026-12-31'])->assertSessionHas('error');
        expect($adminEmp->fresh()->isResigned())->toBeFalse();
    });
});
