@extends('layouts.app', [
    'title' => 'Loops HR - ' . $department->name . ' Department',
    'breadcrumb' => 'Settings • Organization • ' . $department->name
])

@section('content')
<div class="space-y-6 w-full" x-data="{
    editingDesigId: null,
    editingDesigName: ''
}">

    @if(isset($errors) && $errors->any())
        <div class="p-3.5 bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-900/60 text-rose-800 dark:text-rose-300 rounded-2xl text-xs font-bold space-y-1 shadow-xs">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i class="ph ph-warning-circle text-base text-rose-600 dark:text-rose-400"></i>
                    <span>Please correct the errors below:</span>
                </div>
                <button @click="$el.parentElement.remove()" class="text-rose-600 dark:text-rose-400 hover:opacity-75"><i class="ph ph-x text-sm"></i></button>
            </div>
            <ul class="list-disc list-inside pl-4 text-[11px] font-medium space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Top Navigation & Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white dark:bg-[#152038] border border-slate-200/90 dark:border-slate-800 p-5 rounded-2xl shadow-sm">
        <div class="flex items-center gap-3.5">
            <a href="{{ route('settings.index', ['module' => 'organization', 'tab' => 'general']) }}" 
               class="p-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 text-xs font-bold flex items-center gap-1.5 transition-all cursor-pointer">
                <i class="ph ph-arrow-left text-base"></i>
                <span>Back to Departments</span>
            </a>

            <div class="h-6 w-px bg-slate-200 dark:bg-slate-700 hidden sm:block"></div>

            <div>
                <div class="flex items-center gap-2">
                    <h1 class="text-lg font-black text-slate-900 dark:text-white leading-tight">{{ $department->name }}</h1>
                    <span class="bg-indigo-50 dark:bg-indigo-950/80 text-indigo-700 dark:text-indigo-300 text-[10px] font-black px-2 py-0.5 rounded-md border border-indigo-200/80 dark:border-indigo-800/80">
                        {{ $department->code }}
                    </span>
                </div>
                <p class="text-xs font-semibold text-slate-400 mt-0.5">
                    HOD: <strong class="text-slate-700 dark:text-slate-300">{{ $department->hod_name ?: 'Not Assigned' }}</strong>
                </p>
            </div>
        </div>

        <div class="flex items-center gap-2">
            <span class="bg-blue-50 dark:bg-blue-950/60 text-blue-700 dark:text-blue-300 text-xs font-extrabold px-3 py-1.5 rounded-xl border border-blue-200 dark:border-blue-900/60 flex items-center gap-1.5">
                <i class="ph ph-identification-badge text-sm"></i>
                <span>{{ $department->designations->count() }} Designations</span>
            </span>
            <span class="bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 text-xs font-extrabold px-3 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 flex items-center gap-1.5">
                <i class="ph ph-users text-sm"></i>
                <span>{{ $department->employees->count() }} Staff Members</span>
            </span>
        </div>
    </div>

    <!-- Main Content: Each section is a full-width horizontal row -->
    <div class="space-y-6">

        <!-- Row 1: Department Information -->
        <div class="bg-white dark:bg-[#152038] rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-sm space-y-5">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3.5">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center border border-indigo-100 dark:border-indigo-900/60">
                        <i class="ph ph-tree-structure text-base"></i>
                    </div>
                    <div>
                        <h2 class="text-sm font-black text-slate-900 dark:text-white">Department Information</h2>
                        <p class="text-[11px] font-semibold text-slate-400">Configure organizational unit attributes</p>
                    </div>
                </div>
            </div>

            <form action="{{ route('settings.department.update', $department->id) }}" method="POST" class="space-y-4 text-xs font-bold">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-slate-700 dark:text-slate-300 mb-1.5">Department Name <span class="text-rose-500">*</span></label>
                        <input type="text" name="name" value="{{ old('name', $department->name) }}" class="w-full border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-[#1e2d4d] text-slate-900 dark:text-white rounded-xl text-xs font-bold p-3 focus:ring-2 focus:ring-indigo-500/20" required>
                    </div>

                    <div>
                        <label class="block text-slate-700 dark:text-slate-300 mb-1.5">Department Code <span class="text-rose-500">*</span></label>
                        <input type="text" name="code" value="{{ old('code', $department->code) }}" class="w-full border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-[#1e2d4d] text-slate-900 dark:text-white rounded-xl text-xs font-bold uppercase p-3 focus:ring-2 focus:ring-indigo-500/20" required>
                    </div>

                    @php
                        $deptStaffList = $department->employees->map(fn($e) => [
                            'id' => $e->id,
                            'name' => $e->user->name ?? ('Employee #' . $e->id),
                            'designation' => $e->designation->name ?? 'Staff',
                            'is_manager' => $e->system_role === 'Manager (Team Approvals)',
                        ])->values();
                        $initialHod = $department->employees->first(fn($e) => $department->hod_name && ($e->user->name ?? '') === $department->hod_name);
                    @endphp

                    <div x-data="{
                        open: false,
                        q: '',
                        staff: @js($deptStaffList),
                        selectedId: '{{ $initialHod?->id ?? '' }}',
                        get selectedLabel() {
                            const f = this.staff.find(s => s.id == this.selectedId);
                            return f ? (f.name + ' (' + f.designation + ')') : '-- Select HOD from Department --';
                        },
                        get filtered() {
                            if (!this.q) return this.staff;
                            const s = this.q.toLowerCase();
                            return this.staff.filter(i => (i.name + ' ' + i.designation).toLowerCase().includes(s));
                        }
                    }" @click.away="open = false" class="relative">
                        <label class="block text-slate-700 dark:text-slate-300 mb-1.5">Head of Department (HOD)</label>
                        <input type="hidden" name="hod_employee_id" :value="selectedId">
                        <button type="button" @click="open = !open" class="w-full border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-[#1e2d4d] text-slate-900 dark:text-white rounded-xl text-xs font-bold p-3 flex items-center justify-between text-left cursor-pointer">
                            <span class="truncate" x-text="selectedLabel"></span>
                            <span class="text-slate-400 text-[10px]">&#9662;</span>
                        </button>
                        <div x-show="open" x-cloak class="absolute z-50 mt-1 w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl shadow-xl overflow-hidden">
                            <input type="text" x-model="q" placeholder="Search HOD..." class="w-full h-9 px-3 text-xs bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-white border-b border-slate-200 dark:border-slate-700 focus:outline-none">
                            <div class="max-h-44 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800">
                                <button type="button" @click="selectedId = ''; open = false" class="w-full text-left px-3 py-2 text-xs text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-800 cursor-pointer">-- None --</button>
                                <template x-for="emp in filtered" :key="emp.id">
                                    <button type="button" @click="selectedId = emp.id; open = false" class="w-full text-left px-3 py-2 text-xs font-semibold hover:bg-indigo-50 dark:hover:bg-slate-800 text-slate-800 dark:text-slate-200 cursor-pointer" x-text="emp.name + ' (' + emp.designation + ')'"></button>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>

                <div x-data="{
                    open: false,
                    q: '',
                    staff: @js($deptStaffList),
                    selectedIds: @js($deptStaffList->where('is_manager', true)->pluck('id')->values()),
                    pendingId: '',
                    get pendingLabel() {
                        const f = this.staff.find(s => s.id == this.pendingId);
                        return f ? (f.name + ' (' + f.designation + ')') : 'Select employee to add as Manager...';
                    },
                    get filtered() {
                        const avail = this.staff.filter(s => !this.selectedIds.includes(s.id));
                        if (!this.q) return avail;
                        const s = this.q.toLowerCase();
                        return avail.filter(i => (i.name + ' ' + i.designation).toLowerCase().includes(s));
                    },
                    addManager() {
                        if (this.pendingId && !this.selectedIds.includes(Number(this.pendingId))) {
                            this.selectedIds.push(Number(this.pendingId));
                            this.pendingId = '';
                        }
                    },
                    removeManager(id) {
                        this.selectedIds = this.selectedIds.filter(i => i !== id);
                    },
                    getName(id) {
                        const f = this.staff.find(s => s.id == id);
                        return f ? f.name : ('Employee #' + id);
                    }
                }">
                    <label class="block text-slate-700 dark:text-slate-300 mb-1.5">Department Managers</label>
                    <template x-for="id in selectedIds" :key="'hid-' + id">
                        <input type="hidden" name="manager_ids[]" :value="id">
                    </template>
                    <input type="hidden" name="manager_ids_present" value="1">

                    <div class="flex flex-wrap gap-1.5 mb-2" x-show="selectedIds.length > 0">
                        <template x-for="id in selectedIds" :key="'chip-' + id">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 text-xs font-bold">
                                <span x-text="getName(id)"></span>
                                <button type="button" @click="removeManager(id)" class="text-indigo-400 hover:text-rose-500 cursor-pointer">&times;</button>
                            </span>
                        </template>
                    </div>

                    <div class="flex items-center gap-2" @click.away="open = false">
                        <div class="relative flex-1">
                            <button type="button" @click="open = !open" class="w-full border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-[#1e2d4d] text-slate-900 dark:text-white rounded-xl text-xs font-bold p-3 flex items-center justify-between text-left cursor-pointer">
                                <span class="truncate" x-text="pendingLabel"></span>
                                <span class="text-slate-400 text-[10px]">&#9662;</span>
                            </button>
                            <div x-show="open" x-cloak class="absolute z-50 mt-1 w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl shadow-xl overflow-hidden">
                                <input type="text" x-model="q" placeholder="Search department staff..." class="w-full h-9 px-3 text-xs bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-white border-b border-slate-200 dark:border-slate-700 focus:outline-none">
                                <div class="max-h-44 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800">
                                    <template x-for="emp in filtered" :key="emp.id">
                                        <button type="button" @click="pendingId = emp.id; open = false" class="w-full text-left px-3 py-2 text-xs font-semibold hover:bg-indigo-50 dark:hover:bg-slate-800 text-slate-800 dark:text-slate-200 cursor-pointer" x-text="emp.name + ' (' + emp.designation + ')'"></button>
                                    </template>
                                    <div x-show="filtered.length === 0" class="px-3 py-2 text-xs text-slate-400">No matching staff</div>
                                </div>
                            </div>
                        </div>
                        <button type="button" @click="addManager()" class="px-4 py-3 rounded-xl bg-slate-800 hover:bg-slate-700 text-white text-xs font-bold shrink-0 cursor-pointer">
                            + Add Manager
                        </button>
                    </div>
                </div>

                <div>
                    <label class="block text-slate-700 dark:text-slate-300 mb-1.5">Description</label>
                    <textarea name="description" rows="2" placeholder="Department responsibilities, functions, and mandate..." class="w-full border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-[#1e2d4d] text-slate-900 dark:text-white rounded-xl text-xs font-medium p-3 resize-none leading-relaxed">{{ old('description', $department->description) }}</textarea>
                </div>

                <div class="pt-2 flex items-center justify-between border-t border-slate-100 dark:border-slate-800">
                    <button type="submit" class="px-5 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black rounded-xl shadow-md shadow-indigo-500/20 cursor-pointer transition-all">
                        Save Department
                    </button>

                    <button type="button" 
                            onclick="if(confirm('Delete department {{ addslashes($department->name) }}? All data will be permanently removed.')) { document.getElementById('delete-dept-form').submit(); }"
                            class="text-xs font-bold text-rose-500 hover:text-rose-700 hover:underline cursor-pointer">
                        Delete Department
                    </button>
                </div>
            </form>

            <form id="delete-dept-form" action="{{ route('settings.department.destroy', $department->id) }}" method="POST" class="hidden">
                @csrf
                @method('DELETE')
            </form>
        </div>

        <!-- Row 3: Department Assigned Staff -->
        <div class="bg-white dark:bg-[#152038] rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-sm space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3.5">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 flex items-center justify-center border border-emerald-100 dark:border-emerald-900/60">
                        <i class="ph ph-users text-base"></i>
                    </div>
                    <div>
                        <h2 class="text-sm font-black text-slate-900 dark:text-white">
                            Assigned Team Members ({{ $department->employees->count() }})
                        </h2>
                        <p class="text-[11px] font-semibold text-slate-400">Active personnel assigned to {{ $department->name }}</p>
                    </div>
                </div>
                <a href="{{ route('employee.index') }}" class="text-[11px] font-bold text-blue-600 dark:text-blue-400 hover:underline flex items-center gap-1 shrink-0">
                    <span>View in Employee Directory</span>
                    <i class="ph ph-arrow-up-right text-xs"></i>
                </a>
            </div>

            <!-- Team Members Grid across the row -->
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3.5">
                @forelse($department->employees as $emp)
                    <div class="p-3 bg-slate-50/70 dark:bg-slate-800/40 rounded-xl border border-slate-200/70 dark:border-slate-800 flex items-center justify-between gap-3 hover:border-slate-300 dark:hover:border-slate-700 transition-all">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <div class="w-8 h-8 rounded-xl bg-gradient-to-tr from-blue-500 to-indigo-600 text-white font-black text-xs flex items-center justify-center shrink-0 shadow-xs">
                                {{ strtoupper(substr($emp->user?->name ?? 'U', 0, 2)) }}
                            </div>
                            <div class="min-w-0">
                                <span class="text-xs font-bold text-slate-900 dark:text-white block truncate">{{ $emp->user?->name ?? 'Staff' }}</span>
                                <span class="text-[10px] font-semibold text-slate-400 truncate block">{{ $emp->designation?->name ?? 'No Designation' }}</span>
                            </div>
                        </div>
                        <span class="text-[10px] font-mono font-bold px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 shrink-0">
                            {{ $emp->employee_id_number }}
                        </span>
                    </div>
                @empty
                    <div class="col-span-full py-8 text-center bg-slate-50 dark:bg-slate-800/40 rounded-xl border border-dashed border-slate-200 dark:border-slate-800 space-y-1">
                        <i class="ph ph-user-minus text-2xl text-slate-400"></i>
                        <p class="text-xs font-bold text-slate-600 dark:text-slate-300">No employees currently assigned to {{ $department->name }}.</p>
                        <p class="text-[11px] text-slate-400">Assign employees to this department in the Employee Directory.</p>
                    </div>
                @endforelse
            </div>
        </div>

    </div>
</div>
@endsection
