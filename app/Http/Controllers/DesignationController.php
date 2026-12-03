<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Employee\Models\Designation;

class DesignationController extends Controller
{
    public function index(Request $request)
    {
        $designations = Designation::with(['employees.user', 'employees.department'])
            ->withCount('employees')
            ->orderBy('name')
            ->get();

        return view('pages.designations', compact('designations'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255|unique:designations,name',
        ]);

        Designation::create(['name' => trim($request->name)]);

        return back()->with('success', 'Designation added successfully.');
    }

    public function update(Request $request, $id)
    {
        $designation = Designation::findOrFail($id);

        $request->validate([
            'name' => 'required|string|max:255|unique:designations,name,' . $designation->id,
        ]);

        $designation->update(['name' => trim($request->name)]);

        return back()->with('success', 'Designation updated successfully.');
    }

    public function destroy($id)
    {
        $designation = Designation::withCount('employees')->findOrFail($id);
        if ($designation->employees_count > 0) {
            return back()->with('error', 'Cannot delete designation assigned to existing employees.');
        }

        $designation->delete();

        return back()->with('success', 'Designation deleted successfully.');
    }
}
