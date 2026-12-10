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
                <input type="hidden" name="code" value="{{ old('code', $department->code) }}">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-slate-700 dark:text-slate-300 mb-1.5">Department Name <span class="text-rose-500">*</span></label>
                        <input type="text" name="name" value="{{ old('name', $department->name) }}" class="w-full border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-[#1e2d4d] text-slate-900 dark:text-white rounded-xl text-xs font-bold p-3 focus:ring-2 focus:ring-indigo-500/20" required>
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

        <!-- 2-COLUMN WORKSPACE: Department Staff Pool (5 cols) + Teams (7 cols) -->
        @php
            $deptTeams = \Illuminate\Support\Facades\DB::table('department_teams')
                ->where('department_id', $department->id)
                ->orderBy('name')
                ->get();
            $teamMemberRows = \Illuminate\Support\Facades\DB::table('department_team_members')
                ->whereIn('department_team_id', $deptTeams->pluck('id'))
                ->get()
                ->groupBy('department_team_id');
            $employeeTeamNames = [];
            foreach ($deptTeams as $t) {
                foreach ($teamMemberRows->get($t->id, collect()) as $mr) {
                    $employeeTeamNames[$mr->employee_id][] = $t->name;
                }
            }
            $allDeptAndCompanyEmployees = \Modules\Employee\Models\Employee::with('user')
                ->get()
                ->keyBy('id');
            $unassignedEmployees = \Modules\Employee\Models\Employee::with('user')
                ->where(function($q) use ($department) {
                    $q->whereNull('department_id')->orWhere('department_id', '!=', $department->id);
                })
                ->get()
                ->sortBy(fn($e) => $e->user?->name ?? '');
        @endphp

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">

            <!-- LEFT (5 cols): Department Staff Pool -->
            <div class="lg:col-span-5 bg-white dark:bg-[#111927] rounded-2xl border border-slate-200/80 dark:border-slate-800/90 p-5 shadow-sm space-y-4">
                <div class="flex items-center justify-between gap-2 border-b border-slate-100 dark:border-slate-800 pb-3.5">
                    <div class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-xl bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 flex items-center justify-center border border-emerald-100 dark:border-emerald-900/60">
                            <i class="ph ph-users text-base"></i>
                        </div>
                        <div>
                            <h2 class="text-sm font-black text-slate-900 dark:text-white">Department Staff ({{ $department->employees->count() }})</h2>
                            <p class="text-[11px] font-semibold text-slate-400">Assign personnel to {{ $department->name }}</p>
                        </div>
                    </div>
                    <a href="{{ route('employee.index') }}" class="text-[11px] font-bold text-blue-600 dark:text-blue-400 hover:underline shrink-0">Directory &nearr;</a>
                </div>

                <!-- Assign Member Form -->
                <form method="POST" action="{{ route('departments.assign-member', $department->id) }}" class="flex items-center gap-2">
                    @csrf
                    <select name="employee_id" required class="flex-1 min-w-0 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/70 text-xs font-semibold text-slate-800 dark:text-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-emerald-500/30">
                        <option value="">Assign employee to {{ $department->name }}...</option>
                        @foreach($unassignedEmployees as $uEmp)
                            <option value="{{ $uEmp->id }}">{{ $uEmp->user?->name ?? 'Employee #' . $uEmp->id }} ({{ $uEmp->employee_id_number }})</option>
                        @endforeach
                    </select>
                    <button type="submit" class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-xl shadow-xs transition-all cursor-pointer shrink-0">+ Assign</button>
                </form>

                <!-- Staff List -->
                <div class="space-y-2 max-h-[520px] overflow-y-auto pr-1">
                    @forelse($department->employees as $emp)
                        @php $empTeams = $employeeTeamNames[$emp->id] ?? []; @endphp
                        <div class="p-2.5 bg-slate-50/70 dark:bg-slate-800/40 rounded-xl border border-slate-200/70 dark:border-slate-800 flex items-center justify-between gap-2.5">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div class="w-8 h-8 rounded-xl bg-gradient-to-tr from-blue-500 to-indigo-600 text-white font-black text-xs flex items-center justify-center shrink-0">
                                    {{ strtoupper(substr($emp->user?->name ?? 'U', 0, 2)) }}
                                </div>
                                <div class="min-w-0">
                                    <span class="text-xs font-bold text-slate-900 dark:text-white block truncate">{{ $emp->user?->name ?? 'Staff' }}</span>
                                    <span class="text-[10px] font-semibold text-slate-400 truncate block">{{ $emp->designation?->name ?? 'No Designation' }}</span>
                                </div>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                @if(!empty($empTeams))
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-md bg-indigo-500/15 text-indigo-600 dark:text-indigo-300 border border-indigo-500/20">{{ implode(', ', $empTeams) }}</span>
                                @else
                                    <span class="text-[10px] font-semibold px-2 py-0.5 rounded-md bg-slate-200/70 dark:bg-slate-800 text-slate-500 dark:text-slate-400">Unassigned</span>
                                @endif
                                <form method="POST" action="{{ route('departments.remove-member', [$department->id, $emp->id]) }}" onsubmit="return confirm('Remove this member from {{ $department->name }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" title="Remove from {{ $department->name }}" class="w-6 h-6 rounded-lg text-slate-400 hover:text-rose-500 hover:bg-rose-500/10 flex items-center justify-center transition-colors cursor-pointer">&times;</button>
                                </form>
                            </div>
                        </div>
                    @empty
                        <div class="py-8 text-center bg-slate-50 dark:bg-slate-800/40 rounded-xl border border-dashed border-slate-200 dark:border-slate-800 text-xs text-slate-400">
                            No employees currently assigned to {{ $department->name }}.
                        </div>
                    @endforelse
                </div>
            </div>

            <!-- RIGHT (7 cols): Teams & Reporting Managers -->
            <div class="lg:col-span-7 bg-white dark:bg-[#111927] rounded-2xl border border-slate-200/80 dark:border-slate-800/90 p-5 shadow-sm space-y-4">
                <div class="flex items-center justify-between gap-2 border-b border-slate-100 dark:border-slate-800 pb-3.5">
                    <div class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center border border-indigo-100 dark:border-indigo-900/60">
                            <i class="ph ph-users-three text-base"></i>
                        </div>
                        <div>
                            <h2 class="text-sm font-black text-slate-900 dark:text-white">Teams ({{ $deptTeams->count() }})</h2>
                            <p class="text-[11px] font-semibold text-slate-400">Divide {{ $department->name }} into teams, each with a Reporting Manager</p>
                        </div>
                    </div>
                </div>

                <!-- Full-width Create Team Bar -->
                <form method="POST" action="{{ route('departments.teams.store', $department->id) }}" class="grid grid-cols-1 sm:grid-cols-12 gap-2.5">
                    @csrf
                    <input type="text" name="name" required placeholder="Team name (e.g. Team A)"
                           class="sm:col-span-4 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/70 text-xs font-semibold text-slate-800 dark:text-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
                    <div x-data="{
                        open: false,
                        q: '',
                        staff: @js($department->employees->map(fn($e) => ['id' => $e->id, 'name' => $e->user?->name ?? ('Employee #' . $e->id)])->values()),
                        selectedId: '',
                        get selectedLabel() {
                            const f = this.staff.find(s => s.id == this.selectedId);
                            return f ? f.name : 'Select Reporting Manager (optional)...';
                        },
                        get filtered() {
                            if (!this.q) return this.staff;
                            const s = this.q.toLowerCase();
                            return this.staff.filter(i => i.name.toLowerCase().includes(s));
                        }
                    }" @click.away="open = false" class="sm:col-span-5 relative">
                        <input type="hidden" name="manager_employee_id" :value="selectedId">
                        <button type="button" @click="open = !open"
                                class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/70 text-xs font-semibold text-slate-800 dark:text-white px-3 py-2 flex items-center justify-between text-left cursor-pointer">
                            <span class="truncate" x-text="selectedLabel"></span>
                            <span class="text-slate-400 text-[10px]">&#9662;</span>
                        </button>
                        <div x-show="open" x-cloak class="absolute z-50 mt-1 w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl shadow-xl overflow-hidden">
                            <input type="text" x-model="q" placeholder="Search manager..." class="w-full h-9 px-3 text-xs bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-white border-b border-slate-200 dark:border-slate-700 focus:outline-none">
                            <div class="max-h-44 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800">
                                <button type="button" @click="selectedId = ''; open = false" class="w-full text-left px-3 py-2 text-xs text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-800 cursor-pointer">-- None --</button>
                                <template x-for="emp in filtered" :key="emp.id">
                                    <button type="button" @click="selectedId = emp.id; open = false" class="w-full text-left px-3 py-2 text-xs font-semibold hover:bg-indigo-50 dark:hover:bg-slate-800 text-slate-800 dark:text-slate-200 cursor-pointer" x-text="emp.name"></button>
                                </template>
                                <div x-show="filtered.length === 0" class="px-3 py-2 text-xs text-slate-400">No matching staff</div>
                            </div>
                        </div>
                    </div>
                    <button type="submit" class="sm:col-span-3 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-xl shadow-xs transition-all cursor-pointer">+ Create Team</button>
                </form>

                <!-- Teams List -->
                <div class="space-y-3">
                    @forelse($deptTeams as $team)
                        @php
                            $manager = $team->manager_employee_id ? $allDeptAndCompanyEmployees->get($team->manager_employee_id) : null;
                            $members = $teamMemberRows->get($team->id, collect());
                            $memberIds = $members->pluck('employee_id')->all();
                            $availableForTeam = $department->employees->whereNotIn('id', $memberIds);
                        @endphp
                        <div x-data="{ addOpen: false }" class="p-4 rounded-xl bg-slate-50/70 dark:bg-slate-800/40 border border-slate-200/80 dark:border-slate-800 space-y-3">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="flex items-center gap-2">
                                        <h3 class="text-sm font-extrabold text-slate-900 dark:text-white">{{ $team->name }}</h3>
                                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-slate-200/70 dark:bg-slate-800 text-slate-600 dark:text-slate-300 tabular-nums">{{ $members->count() }} members</span>
                                    </div>
                                    <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 mt-0.5">
                                        Reporting Manager: <span class="text-indigo-600 dark:text-indigo-400 font-bold">{{ $manager?->user?->name ?? 'Not assigned' }}</span>
                                    </p>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    @if($availableForTeam->isNotEmpty())
                                        <button type="button" @click="addOpen = !addOpen" class="px-2.5 py-1 rounded-lg bg-emerald-600/15 text-emerald-700 dark:text-emerald-300 border border-emerald-500/30 text-[11px] font-bold hover:bg-emerald-600/25 transition-colors cursor-pointer">
                                            <span x-text="addOpen ? 'Close' : '+ Add Members'"></span>
                                        </button>
                                    @endif
                                    <form method="POST" action="{{ route('departments.teams.destroy', [$department->id, $team->id]) }}" onsubmit="return confirm('Delete team {{ $team->name }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-[11px] font-bold text-rose-500 hover:underline cursor-pointer">Delete</button>
                                    </form>
                                </div>
                            </div>

                            <!-- Collapsible Multi-Select Add Members Drawer -->
                            @if($availableForTeam->isNotEmpty())
                                <form x-show="addOpen" x-cloak method="POST" action="{{ route('departments.teams.members.store', [$department->id, $team->id]) }}" class="space-y-2 pt-1">
                                    @csrf
                                    <div class="max-h-32 overflow-y-auto rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900/70 p-2 grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                                        @foreach($availableForTeam as $availEmp)
                                            <label class="flex items-center gap-2 px-2 py-1 rounded-md hover:bg-slate-50 dark:hover:bg-slate-800/70 cursor-pointer text-xs font-semibold text-slate-800 dark:text-slate-200">
                                                <input type="checkbox" name="employee_ids[]" value="{{ $availEmp->id }}" class="rounded border-slate-300 dark:border-slate-600 text-emerald-600 focus:ring-emerald-500/30">
                                                <span class="truncate">{{ $availEmp->user?->name ?? 'Employee #' . $availEmp->id }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                    <div class="flex justify-end">
                                        <button type="submit" class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold rounded-lg cursor-pointer shrink-0">+ Add Selected</button>
                                    </div>
                                </form>
                            @endif

                            <!-- Team Members Chips -->
                            <div class="flex flex-wrap gap-1.5">
                                @forelse($members as $mRow)
                                    @php $mEmp = $allDeptAndCompanyEmployees->get($mRow->employee_id); @endphp
                                    @if($mEmp)
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-[11px] font-semibold text-slate-800 dark:text-slate-200">
                                            <span>{{ $mEmp->user?->name ?? 'Staff' }}</span>
                                            @if((int)$team->manager_employee_id === (int)$mEmp->id)
                                                <span class="text-[9px] font-black uppercase px-1.5 py-0.2 bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 rounded">Mgr</span>
                                            @endif
                                            <form method="POST" action="{{ route('departments.teams.members.destroy', [$department->id, $team->id, $mEmp->id]) }}" class="inline">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-slate-400 hover:text-rose-500 font-bold cursor-pointer">&times;</button>
                                            </form>
                                        </span>
                                    @endif
                                @empty
                                    <span class="text-[11px] text-slate-400 italic">No members in this team yet.</span>
                                @endforelse
                            </div>
                        </div>
                    @empty
                        <div class="py-8 text-center bg-slate-50 dark:bg-slate-800/40 rounded-xl border border-dashed border-slate-200 dark:border-slate-800 text-xs text-slate-400">
                            No teams created in {{ $department->name }} yet.
                        </div>
                    @endforelse
                </div>
            </div>

        </div>

    </div>
</div>
@endsection
