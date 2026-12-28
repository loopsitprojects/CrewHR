@extends('layouts.app', ['title' => 'Loops HR - Designations', 'breadcrumb' => 'Designations'])

@section('content')
<div class="space-y-6" x-data="{
    search: '',
    showAddModal: false,
    showEditModal: false,
    showEmployeesModal: false,
    editId: null,
    editName: '',
    viewDesignationName: '',
    viewEmployees: [],
    openEdit(id, name) {
        this.editId = id;
        this.editName = name;
        this.showEditModal = true;
    },
    openEmployees(name, list) {
        this.viewDesignationName = name;
        this.viewEmployees = list || [];
        this.showEmployeesModal = true;
    }
}">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white tracking-tight">Designations</h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Manage company job titles and employee designations.</p>
        </div>

        <button type="button" @click="showAddModal = true"
                class="inline-flex items-center gap-2 bg-[#2563eb] hover:bg-[#1d4ed8] text-white px-4 py-2.5 rounded-xl text-xs font-semibold shadow-sm transition-all cursor-pointer self-start sm:self-auto">
            <i class="ph-bold ph-plus text-sm"></i>
            <span>Add Designation</span>
        </button>
    </div>

    <!-- Search Bar -->
    <div class="bg-white dark:bg-[#111927] border border-slate-200/90 dark:border-slate-800 rounded-2xl p-3.5 shadow-xs flex items-center justify-between gap-3">
        <div class="relative flex-1 max-w-md">
            <i class="ph ph-magnifying-glass text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 text-sm pointer-events-none"></i>
            <input type="text" x-model="search" placeholder="Search designations..."
                   class="w-full pl-9 pr-3 py-2 rounded-xl text-xs font-medium bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-500/25 focus:border-blue-500">
        </div>
        <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">
            Total: <strong class="text-slate-800 dark:text-white">{{ $designations->count() }}</strong>
        </span>
    </div>

    <!-- Designations Table -->
    <div class="bg-white dark:bg-[#111927] border border-slate-200/90 dark:border-slate-800 rounded-2xl shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-slate-800/50 text-[11px] font-black uppercase text-slate-500 dark:text-slate-400 border-b border-slate-200/80 dark:border-slate-800">
                    <tr>
                        <th class="p-3.5 pl-5">Designation Name</th>
                        <th class="p-3.5">Employees</th>
                        <th class="p-3.5 pr-5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                    @foreach($designations as $des)
                        @php
                            $empList = $des->employees->map(fn($e) => [
                                'id' => $e->id,
                                'name' => $e->user->name ?? 'Employee',
                                'emp_no' => $e->employee_id_number ?? '',
                                'dept' => $e->department->name ?? 'General',
                                'url' => route('employee.show', $e->id),
                            ])->values();
                        @endphp
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/30"
                            x-show="!search || '{{ strtolower(addslashes($des->name)) }}'.includes(search.toLowerCase().trim())">
                            <td class="p-3.5 pl-5 font-semibold text-slate-900 dark:text-white">
                                {{ $des->name }}
                            </td>
                            <td class="p-3.5">
                                <button type="button" @click="openEmployees('{{ addslashes($des->name) }}', @js($empList))"
                                        class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-blue-50 hover:bg-blue-100 dark:bg-blue-950/50 dark:hover:bg-blue-900/50 text-blue-700 dark:text-blue-300 border border-blue-200/70 dark:border-blue-800/60 cursor-pointer transition-colors">
                                    {{ $des->employees_count }} {{ Str::plural('Employee', $des->employees_count) }}
                                </button>
                            </td>
                            <td class="p-3.5 pr-5 text-right">
                                <div class="inline-flex items-center gap-2">
                                    <button type="button" @click="openEmployees('{{ addslashes($des->name) }}', @js($empList))"
                                            class="px-2.5 py-1 rounded-lg text-xs font-semibold text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800 cursor-pointer">
                                        View
                                    </button>
                                    <button type="button" @click="openEdit({{ $des->id }}, '{{ addslashes($des->name) }}')"
                                            class="px-2.5 py-1 rounded-lg text-xs font-semibold text-blue-600 hover:bg-blue-50 dark:text-blue-400 dark:hover:bg-blue-950/40 cursor-pointer">
                                        Edit
                                    </button>
                                    @if($des->employees_count === 0)
                                        <form method="POST" action="{{ route('designations.destroy', $des->id) }}" onsubmit="return confirm('Delete this designation?');" class="inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="px-2.5 py-1 rounded-lg text-xs font-semibold text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-950/40 cursor-pointer">
                                                Delete
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- Add Modal -->
    <div x-show="showAddModal" x-cloak class="sheet-backdrop fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
        <div @click.away="showAddModal = false" class="sheet bg-white dark:bg-[#111927] border border-slate-200 dark:border-slate-800 rounded-2xl p-6 max-w-md w-full shadow-2xl space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Add Designation</h3>
                <button type="button" @click="showAddModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer"><i class="ph ph-x text-lg"></i></button>
            </div>
            <form method="POST" action="{{ route('designations.store') }}" class="space-y-4 text-xs font-semibold">
                @csrf
                <div>
                    <label class="block text-slate-700 dark:text-slate-300 mb-1.5">Designation Name *</label>
                    <input type="text" name="name" required placeholder="e.g. Senior Graphic Designer"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/60 text-slate-900 dark:text-white">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                    <button type="button" @click="showAddModal = false" class="px-4 py-2 rounded-xl text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">Cancel</button>
                    <button type="submit" class="bg-[#2563eb] hover:bg-[#1d4ed8] text-white px-4 py-2 rounded-xl cursor-pointer">Save</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Modal -->
    <div x-show="showEditModal" x-cloak class="sheet-backdrop fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
        <div @click.away="showEditModal = false" class="sheet bg-white dark:bg-[#111927] border border-slate-200 dark:border-slate-800 rounded-2xl p-6 max-w-md w-full shadow-2xl space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Edit Designation</h3>
                <button type="button" @click="showEditModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer"><i class="ph ph-x text-lg"></i></button>
            </div>
            <form method="POST" :action="'/designations/' + editId" class="space-y-4 text-xs font-semibold">
                @csrf
                @method('PUT')
                <div>
                    <label class="block text-slate-700 dark:text-slate-300 mb-1.5">Designation Name *</label>
                    <input type="text" name="name" x-model="editName" required
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/60 text-slate-900 dark:text-white">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                    <button type="button" @click="showEditModal = false" class="px-4 py-2 rounded-xl text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">Cancel</button>
                    <button type="submit" class="bg-[#2563eb] hover:bg-[#1d4ed8] text-white px-4 py-2 rounded-xl cursor-pointer">Update</button>
                </div>
            </form>
        </div>
    </div>
    <!-- View Employees Modal -->
    <div x-show="showEmployeesModal" x-cloak class="sheet-backdrop fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
        <div @click.away="showEmployeesModal = false" class="sheet bg-white dark:bg-[#111927] border border-slate-200 dark:border-slate-800 rounded-2xl p-6 max-w-lg w-full shadow-2xl space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                <div>
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white" x-text="viewDesignationName"></h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400" x-text="viewEmployees.length + ' assigned employee(s)'"></p>
                </div>
                <button type="button" @click="showEmployeesModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer"><i class="ph ph-x text-lg"></i></button>
            </div>
            <div class="max-h-72 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800">
                <template x-if="viewEmployees.length === 0">
                    <p class="py-6 text-center text-xs text-slate-400">No employees assigned to this designation yet.</p>
                </template>
                <template x-for="emp in viewEmployees" :key="emp.id">
                    <div class="py-2.5 flex items-center justify-between gap-3 text-xs">
                        <div>
                            <div class="font-bold text-slate-900 dark:text-white" x-text="emp.name"></div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400" x-text="(emp.emp_no ? emp.emp_no + ' • ' : '') + emp.dept"></div>
                        </div>
                        <a :href="emp.url" class="text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline shrink-0">Profile &rarr;</a>
                    </div>
                </template>
            </div>
            <div class="flex justify-end pt-2 border-t border-slate-100 dark:border-slate-800">
                <button type="button" @click="showEmployeesModal = false" class="px-4 py-2 rounded-xl text-xs font-semibold bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 cursor-pointer">Close</button>
            </div>
        </div>
    </div>
</div>
@endsection
