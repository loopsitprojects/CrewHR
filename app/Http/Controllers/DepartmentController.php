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
