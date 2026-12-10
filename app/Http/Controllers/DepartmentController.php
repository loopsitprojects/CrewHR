<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Employee\Models\Department;
use Modules\Employee\Models\Employee;

class DepartmentController extends Controller
{
    public function index()
    {
        $departments = Department::withCount('employees')->orderBy('name')->get();
        $employees = Employee::with('user')->get();

        return view('pages.departments.index', compact('departments', 'employees'));
    }

    public function store(Request $request)
    {
        $this->authorizeAdminOrHr();

        $validated = $request->validate([
            'name' => 'required|string|max:120|unique:departments,name',
            'code' => 'nullable|string|max:20|unique:departments,code',
            'hod_employee_id' => 'nullable|exists:employees,id',
            'hod_name' => 'nullable|string|max:120',
            'description' => 'nullable|string|max:500',
            'manager_ids' => 'nullable|array',
            'manager_ids.*' => 'exists:employees,id',
        ]);

        if (!empty($validated['hod_employee_id'])) {
            $hodEmp = Employee::with('user')->find($validated['hod_employee_id']);
            $validated['hod_name'] = $hodEmp?->user?->name ?? $validated['hod_name'] ?? null;
        }

        $dept = Department::create([
            'name' => $validated['name'],
            'code' => $validated['code'] ?? null,
            'hod_name' => $validated['hod_name'] ?? null,
            'description' => $validated['description'] ?? null,
        ]);

        if (!empty($validated['hod_employee_id'])) {
            Employee::where('department_id', $dept->id)->update(['hod_id' => $validated['hod_employee_id']]);
        }
        if (!empty($validated['manager_ids'])) {
            Employee::whereIn('id', $validated['manager_ids'])->update([
                'department_id' => $dept->id,
                'system_role' => 'Manager (Team Approvals)',
            ]);
        }

        return redirect()->route('departments.index')->with('success', 'Department created successfully.');
    }

    public function update(Request $request, $id)
    {
        $this->authorizeAdminOrHr();

        $department = Department::findOrFail($id);
        $validated = $request->validate([
            'name' => 'required|string|max:120|unique:departments,name,' . $department->id,
            'code' => 'nullable|string|max:20|unique:departments,code,' . $department->id,
            'hod_employee_id' => 'nullable|exists:employees,id',
            'hod_name' => 'nullable|string|max:120',
            'description' => 'nullable|string|max:500',
            'manager_ids' => 'nullable|array',
            'manager_ids.*' => 'exists:employees,id',
        ]);

        if (!empty($validated['hod_employee_id'])) {
            $hodEmp = Employee::with('user')->find($validated['hod_employee_id']);
            $validated['hod_name'] = $hodEmp?->user?->name ?? $validated['hod_name'] ?? null;
            Employee::where('department_id', $department->id)->update(['hod_id' => $validated['hod_employee_id']]);
        }

        $department->update([
            'name' => $validated['name'],
            'code' => $validated['code'] ?? null,
            'hod_name' => $validated['hod_name'] ?? null,
            'description' => $validated['description'] ?? null,
        ]);

        if (!empty($validated['manager_ids'])) {
            Employee::whereIn('id', $validated['manager_ids'])->update([
                'department_id' => $department->id,
                'system_role' => 'Manager (Team Approvals)',
            ]);
        }

        return redirect()->route('departments.index')->with('success', 'Department updated successfully.');
    }

    public function destroy($id)
    {
        $this->authorizeAdminOrHr();

        $user = auth()->user();
        $employee = $user ? Employee::where('user_id', $user->id)->first() : null;
        $role = session('current_role', $employee->system_role ?? 'Employee');
        $isSuperAdmin = in_array($role, ['Super (Admin)', 'Super Admin']);

        $department = Department::withCount('employees')->findOrFail($id);
        if ($department->employees_count > 0) {
            if (!$isSuperAdmin) {
                return redirect()->route('departments.index')->with('error', 'Cannot delete department with assigned employees.');
            }
            $fallbackDept = Department::where('id', '!=', $department->id)->first();
            if (!$fallbackDept) {
                return redirect()->route('departments.index')->with('error', 'Cannot delete the only remaining department while employees are assigned.');
            }
            Employee::where('department_id', $department->id)->update(['department_id' => $fallbackDept->id]);
        }

        $department->delete();

        return redirect()->route('departments.index')->with('success', 'Department deleted successfully.');
    }

    public function assignMember(Request $request, $id)
    {
        $this->authorizeAdminOrHr();

        $request->validate([
            'employee_id' => 'required|exists:employees,id',
        ]);

        $department = Department::findOrFail($id);
        Employee::where('id', $request->employee_id)->update(['department_id' => $department->id]);

        return back()->with('success', 'Team member assigned to ' . $department->name . '.');
    }

    public function removeMember($id, $employeeId)
    {
        $this->authorizeAdminOrHr();

        $department = Department::findOrFail($id);
        Employee::where('id', $employeeId)
            ->where('department_id', $department->id)
            ->update(['department_id' => null]);

        return back()->with('success', 'Team member removed from ' . $department->name . '.');
    }

    public function storeTeam(Request $request, $id)
    {
        $this->authorizeAdminOrHr();

        $request->validate([
            'name' => 'required|string|max:255',
            'manager_employee_id' => 'nullable|exists:employees,id',
        ]);

        $department = Department::findOrFail($id);
        $teamId = \Illuminate\Support\Facades\DB::table('department_teams')->insertGetId([
            'department_id' => $department->id,
            'name' => trim($request->name),
            'manager_employee_id' => $request->manager_employee_id ?: null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($request->manager_employee_id) {
            \Illuminate\Support\Facades\DB::table('department_team_members')->updateOrInsert([
                'department_team_id' => $teamId,
                'employee_id' => (int) $request->manager_employee_id,
            ], [
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return back()->with('success', 'Team "' . $request->name . '" created.');
    }

    public function destroyTeam($id, $teamId)
    {
        $this->authorizeAdminOrHr();

        \Illuminate\Support\Facades\DB::table('department_teams')
            ->where('id', $teamId)
            ->where('department_id', $id)
            ->delete();

        return back()->with('success', 'Team deleted.');
    }

    public function addTeamMember(Request $request, $id, $teamId)
    {
        $this->authorizeAdminOrHr();

        $request->validate([
            'employee_id' => 'nullable|exists:employees,id',
            'employee_ids' => 'nullable|array',
            'employee_ids.*' => 'exists:employees,id',
        ]);

        $ids = collect($request->input('employee_ids', []));
        if ($request->filled('employee_id')) {
            $ids->push($request->input('employee_id'));
        }
        $ids = $ids->map(fn($v) => (int) $v)->unique()->filter()->values();

        if ($ids->isEmpty()) {
            return back()->with('error', 'Please select at least one employee.');
        }

        foreach ($ids as $empId) {
            \Illuminate\Support\Facades\DB::table('department_team_members')->updateOrInsert([
                'department_team_id' => (int) $teamId,
                'employee_id' => $empId,
            ], [
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return back()->with('success', $ids->count() . ' member(s) added to team.');
    }

    public function removeTeamMember($id, $teamId, $employeeId)
    {
        $this->authorizeAdminOrHr();

        \Illuminate\Support\Facades\DB::table('department_team_members')
            ->where('department_team_id', $teamId)
            ->where('employee_id', $employeeId)
            ->delete();

        return back()->with('success', 'Member removed from team.');
    }

    private function authorizeAdminOrHr(): void
    {
        $user = auth()->user();
        $employee = $user ? Employee::where('user_id', $user->id)->first() : null;
        $role = session('current_role', $employee->system_role ?? 'Employee');
        if (!in_array($role, ['HR Lead', 'Super (Admin)', 'Super Admin'])) {
            abort(403, 'Unauthorized action.');
        }
    }
}
