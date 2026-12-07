@extends('layouts.app')

@section('title', 'Departments')

@section('content')
<div class="space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-black text-slate-900 dark:text-white">Departments ({{ $departments->count() }})</h1>
            <p class="text-xs font-medium text-slate-500">Manage company departments, codes, and heads of department.</p>
        </div>
        <button onclick="document.getElementById('addDeptModal').classList.remove('hidden')" class="px-3.5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold shadow-xs cursor-pointer">
            + Add Department
        </button>
    </div>

    @if(session('success'))
        <div class="p-2.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold">{{ session('error') }}</div>
    @endif

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-5 gap-3">
        @forelse($departments as $dept)
            <div onclick="window.location='{{ route('settings.department.edit', $dept->id) }}'"
                class="bg-white dark:bg-[#1a2234] rounded-xl border border-slate-200 dark:border-slate-800 hover:border-blue-500/60 dark:hover:border-blue-500/60 transition-colors cursor-pointer p-3.5 shadow-2xs flex flex-col justify-between gap-2.5">
                <div class="space-y-1.5">
                    <div class="flex items-start justify-between gap-2">
                        <span class="text-xs font-black text-slate-900 dark:text-white leading-tight">
                            {{ $dept->name }}
                        </span>
                        <span class="shrink-0 px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 text-[10px] font-bold">
                            {{ $dept->employees_count }}
                        </span>
                    </div>
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <span class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-[10px] font-mono font-bold text-slate-600 dark:text-slate-300">
                            {{ $dept->code ?? 'N/A' }}
                        </span>
                        @if($dept->hod_name)
                            <span class="text-[11px] text-slate-500 truncate">HOD: <strong class="text-slate-700 dark:text-slate-300">{{ $dept->hod_name }}</strong></span>
                        @endif
                    </div>
                    @if($dept->description)
                        <p class="text-[11px] text-slate-400 line-clamp-1">{{ $dept->description }}</p>
                    @endif
                </div>

                <div class="pt-2 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-[11px] font-bold">
                    <span class="text-slate-400">Open →</span>
                    @php
                        $currentUser = auth()->user();
                        $currentEmp = $currentUser ? \Modules\Employee\Models\Employee::where('user_id', $currentUser->id)->first() : null;
                        $currentRole = session('current_role', $currentEmp->system_role ?? 'Employee');
                        $isSuperAdmin = in_array($currentRole, ['Super (Admin)', 'Super Admin']);
                    @endphp
                    @if($dept->employees_count === 0 || $isSuperAdmin)
                        <form method="POST" action="{{ route('departments.destroy', $dept->id) }}" onclick="event.stopPropagation()" onsubmit="return confirm('Delete {{ addslashes($dept->name) }}?{{ $dept->employees_count > 0 ? ' Assigned staff will be reassigned.' : '' }}')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-rose-600 hover:underline cursor-pointer">Delete</button>
                        </form>
                    @else
                        <span class="text-slate-300 dark:text-slate-600 cursor-not-allowed" title="Cannot delete department with assigned staff">Delete</span>
                    @endif
                </div>
            </div>
        @empty
            <div class="col-span-full p-6 text-center text-xs text-slate-500 bg-white rounded-xl border border-slate-200">
                No departments found.
            </div>
        @endforelse
    </div>
</div>

<!-- Add Department Modal -->
<div id="addDeptModal" class="hidden fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
    <div class="bg-white dark:bg-[#1a2234] rounded-2xl border border-slate-200 dark:border-slate-800 w-full max-w-md p-5 space-y-4 shadow-xl">
        <div class="flex items-center justify-between">
            <h2 class="text-sm font-black text-slate-900 dark:text-white">Add Department</h2>
            <button onclick="document.getElementById('addDeptModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-600 text-sm font-bold cursor-pointer">✕</button>
        </div>
        <form method="POST" action="{{ route('departments.store') }}" class="space-y-3">
            @csrf
            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Department Name *</label>
                <input type="text" name="name" required class="w-full rounded-xl border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-xs">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Code</label>
                <input type="text" name="code" class="w-full rounded-xl border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-xs">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Head of Department (HOD)</label>
                <select name="hod_employee_id" class="w-full rounded-xl border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-xs">
                    <option value="">-- Select HOD --</option>
                    @foreach($employees as $emp)
                        <option value="{{ $emp->id }}">{{ $emp->user->name ?? 'Employee #' . $emp->id }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Assign Managers (Hold Ctrl/Cmd for multiple)</label>
                <select name="manager_ids[]" multiple size="3" class="w-full rounded-xl border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-xs">
                    @foreach($employees as $emp)
                        <option value="{{ $emp->id }}">{{ $emp->user->name ?? 'Employee #' . $emp->id }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Description</label>
                <textarea name="description" rows="2" class="w-full rounded-xl border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-xs"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('addDeptModal').classList.add('hidden')" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold cursor-pointer">Cancel</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-bold cursor-pointer">Create</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Department Modal -->
<div id="editDeptModal" class="hidden fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
    <div class="bg-white dark:bg-[#1a2234] rounded-2xl border border-slate-200 dark:border-slate-800 w-full max-w-md p-5 space-y-4 shadow-xl">
        <div class="flex items-center justify-between">
            <h2 class="text-sm font-black text-slate-900 dark:text-white">Edit Department</h2>
            <button onclick="document.getElementById('editDeptModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-600 text-sm font-bold cursor-pointer">✕</button>
        </div>
        <form id="editDeptForm" method="POST" action="" class="space-y-3">
            @csrf
            @method('PUT')
            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Department Name *</label>
                <input type="text" id="edit_dept_name" name="name" required class="w-full rounded-xl border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-xs">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Code</label>
                <input type="text" id="edit_dept_code" name="code" class="w-full rounded-xl border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-xs">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Head of Department (HOD)</label>
                <select id="edit_dept_hod_id" name="hod_employee_id" class="w-full rounded-xl border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-xs">
                    <option value="">-- Keep / Select HOD --</option>
                    @foreach($employees as $emp)
                        <option value="{{ $emp->id }}">{{ $emp->user->name ?? 'Employee #' . $emp->id }}</option>
                    @endforeach
                </select>
                <input type="hidden" id="edit_dept_hod" name="hod_name">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Add / Assign Managers (Hold Ctrl/Cmd for multiple)</label>
                <select name="manager_ids[]" multiple size="3" class="w-full rounded-xl border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-xs">
                    @foreach($employees as $emp)
                        <option value="{{ $emp->id }}">{{ $emp->user->name ?? 'Employee #' . $emp->id }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Description</label>
                <textarea id="edit_dept_desc" name="description" rows="2" class="w-full rounded-xl border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-xs"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('editDeptModal').classList.add('hidden')" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold cursor-pointer">Cancel</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-bold cursor-pointer">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script>
function openEditDeptModal(dept) {
    document.getElementById('editDeptForm').action = '/departments/' + dept.id;
    document.getElementById('edit_dept_name').value = dept.name || '';
    document.getElementById('edit_dept_code').value = dept.code || '';
    document.getElementById('edit_dept_hod').value = dept.hod_name || '';
    document.getElementById('edit_dept_desc').value = dept.description || '';
    document.getElementById('editDeptModal').classList.remove('hidden');
}
</script>
@endsection
