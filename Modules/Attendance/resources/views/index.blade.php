@extends('layouts.app', ['title' => 'Loops HR - Attendance & Time Tracking', 'breadcrumb' => 'Attendance & Time Tracking'])

@section('content')
<div class="space-y-6" x-data="{ 
    tab: '{{ $tab }}',
    clockedIn: {{ $isClockedIn ? 'true' : 'false' }},
    currentTime: '',
    currentDate: '',
    manualModalOpen: false,
    manualEditMode: false,
    manualForm: {
        id: '',
        employee_id: '{{ $activeEmp ? $activeEmp->id : ($employees->first()->id ?? '') }}',
        date: '{{ $date }}',
        clock_in: '09:00',
        clock_out: '17:00',
        notes: ''
    },
    adjustmentModalOpen: false,
    importModalOpen: false,
    adjForm: {
        date: '{{ $date }}',
        clock_in: '09:00',
        clock_out: '17:00',
        reason: ''
    },
    reviewModalOpen: false,
    reviewForm: {
        id: '',
        action: 'Approved',
        review_remarks: '',
        emp_name: '',
        date: '',
        clock_in: '',
        clock_out: '',
        reason: ''
    },
    init() {
        this.updateClock();
        setInterval(() => this.updateClock(), 1000);
    },
    updateClock() {
        const now = new Date();
        this.currentTime = now.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true });
        this.currentDate = now.toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
    },
    openManualCreate() {
        this.manualEditMode = false;
        this.manualForm = {
            id: '',
            employee_id: '{{ $activeEmp ? $activeEmp->id : ($employees->first()->id ?? '') }}',
            date: '{{ $date }}',
            clock_in: '09:00',
            clock_out: '17:00',
            notes: ''
        };
        this.manualModalOpen = true;
    },
    openManualEdit(att, empId, empDate) {
        this.manualEditMode = true;
        this.manualForm = {
            id: att.id,
            employee_id: empId,
            date: empDate,
            clock_in: att.clock_in ? att.clock_in.substring(11, 16) : '09:00',
            clock_out: att.clock_out ? att.clock_out.substring(11, 16) : '17:00',
            notes: att.notes || ''
        };
        this.manualModalOpen = true;
    },
    openReviewModal(adj) {
        this.reviewForm = {
            id: adj.id,
            action: 'Approved',
            review_remarks: '',
            emp_name: adj.employee && adj.employee.user ? adj.employee.user.name : 'Employee',
            date: adj.date,
            clock_in: adj.clock_in,
            clock_out: adj.clock_out,
            reason: adj.reason
        };
        this.reviewModalOpen = true;
    }
}">

    @php
        $isEmployeeRole = in_array($role, ['Employee', 'Staff / Employee']);
    @endphp

    <!-- Alert Banners -->

    {{-- Success and error messages come from the main layout's banner. --}}

    @if(session('info'))
        <div class="bg-blue-50 border border-blue-200 text-blue-800 px-4 py-3 rounded-2xl flex items-center justify-between text-xs font-extrabold shadow-sm">
            <div class="flex items-center gap-2">
                <i class="ph ph-info text-blue-600 text-lg"></i>
                <span>{{ session('info') }}</span>
            </div>
            <button onclick="this.parentElement.remove()" class="text-blue-500 hover:text-blue-700"><i class="ph ph-x text-base"></i></button>
        </div>
    @endif

    <!-- Multi-View Navigation Tabs -->
    <div class="flex flex-wrap items-center justify-between border-b border-slate-200 dark:border-slate-800 gap-2">
        <div class="flex items-center gap-1 max-w-full overflow-x-auto whitespace-nowrap [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
            @if(!$isEmployeeRole)
                <a href="{{ route('attendance.index', ['tab' => 'daily', 'date' => $date, 'department_id' => $deptFilter]) }}" 
                    class="px-4 py-2.5 text-xs font-bold rounded-t-xl transition-all flex items-center gap-2 border-b-2 {{ $tab === 'daily' ? 'border-blue-600 text-blue-600 dark:text-blue-400 bg-white dark:bg-[#111927] font-black' : 'border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200' }}">
                    <i class="ph ph-calendar-check text-base"></i>
                    <span>Daily Roster</span>
                </a>

                <a href="{{ route('attendance.index', ['tab' => 'monthly', 'month' => $month, 'year' => $year, 'department_id' => $deptFilter]) }}" 
                    class="px-4 py-2.5 text-xs font-bold rounded-t-xl transition-all flex items-center gap-2 border-b-2 {{ $tab === 'monthly' ? 'border-blue-600 text-blue-600 dark:text-blue-400 bg-white dark:bg-[#111927] font-black' : 'border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200' }}">
                    <i class="ph ph-grid-four text-base"></i>
                    <span>Monthly Timesheet Matrix</span>
                </a>
            @endif

            <a href="{{ route('attendance.index', ['tab' => 'my_attendance', 'month' => $month, 'year' => $year]) }}" 
                class="px-4 py-2.5 text-xs font-bold rounded-t-xl transition-all flex items-center gap-2 border-b-2 {{ $tab === 'my_attendance' ? 'border-blue-600 text-blue-600 dark:text-blue-400 bg-white dark:bg-[#111927] font-black' : 'border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200' }}">
                <i class="ph ph-user text-base"></i>
                <span>My Attendance</span>
            </a>

            <a href="{{ route('attendance.index', ['tab' => 'adjustments']) }}" 
                class="px-4 py-2.5 text-xs font-bold rounded-t-xl transition-all flex items-center gap-2 border-b-2 {{ $tab === 'adjustments' ? 'border-blue-600 text-blue-600 dark:text-blue-400 bg-white dark:bg-[#111927] font-black' : 'border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200' }}">
                <i class="ph ph-arrows-counter-clockwise text-base"></i>
                <span>Regularizations</span>
                @if(!$isEmployeeRole && $pendingAdjustmentsCount > 0)
                    <span class="bg-amber-500 text-white text-[10px] font-black px-1.5 py-0.2 rounded-full">{{ $pendingAdjustmentsCount }}</span>
                @endif
            </a>

            @if(!$isEmployeeRole)
                <a href="{{ route('attendance.index', ['tab' => 'import']) }}" 
                    class="px-4 py-2.5 text-xs font-bold rounded-t-xl transition-all flex items-center gap-2 border-b-2 {{ $tab === 'import' ? 'border-blue-600 text-blue-600 dark:text-blue-400 bg-white dark:bg-[#111927] font-black' : 'border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200' }}">
                    <i class="ph ph-upload-simple text-base"></i>
                    <span>Biometric Import</span>
                </a>
            @endif

            @if(is_late_policy_enabled() && in_array($role, ['Super Admin', 'Super (Admin)', 'HR Admin', 'HR Manager', 'HR Lead'], true))
                <a href="{{ route('late_marks.index') }}"
                    class="px-4 py-2.5 text-xs font-bold rounded-t-xl transition-all flex items-center gap-2 border-b-2 border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200">
                    <i class="ph ph-alarm text-base"></i>
                    <span>Late Marks</span>
                </a>
            @endif
        </div>
    </div>

    <!-- TAB 1: DAILY ROSTER -->
    @if($tab === 'daily')
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-sm space-y-4">
            <!-- Filter & Action Bar -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 pb-3 border-b border-slate-100">
                <form method="GET" action="{{ route('attendance.index') }}" class="flex flex-wrap items-center gap-2.5 text-xs font-bold text-slate-600">
                    <input type="hidden" name="tab" value="daily">
                    
                    <div class="flex items-center gap-1.5">
                        <span class="text-slate-400 font-semibold">Date:</span>
                        <input type="date" name="date" value="{{ $date }}" onchange="this.form.submit()" class="border-slate-200 rounded-xl text-xs font-extrabold bg-slate-50 py-1.5 px-3">
                    </div>

                    <div class="flex items-center gap-1.5">
                        <span class="text-slate-400 font-semibold">Department:</span>
                        <select name="department_id" onchange="this.form.submit()" class="border-slate-200 rounded-xl text-xs font-extrabold bg-slate-50 py-1.5 px-3">
                            <option value="">All Departments</option>
                            @foreach($departments as $dept)
                                <option value="{{ $dept->id }}" {{ $deptFilter == $dept->id ? 'selected' : '' }}>{{ $dept->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex items-center gap-1.5 relative">
                        <i class="ph ph-magnifying-glass text-slate-400 absolute left-3 text-sm pointer-events-none"></i>
                        <input type="text"
                               id="dailySearchInput"
                               oninput="const q = this.value.toLowerCase().trim(); document.querySelectorAll('#dailyRosterBody tr').forEach(r => { r.style.display = (!q || r.textContent.toLowerCase().includes(q)) ? '' : 'none'; });"
                               placeholder="Search by name or ID..."
                               class="border border-slate-200 rounded-xl text-xs font-semibold bg-slate-50 py-1.5 pl-8 pr-3 w-48 sm:w-56 focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400">
                    </div>
                </form>

                @if(!$isEmployeeRole)
                    <div class="flex items-center gap-2">
                        <form action="{{ route('attendance.sync_leaves') }}" method="POST">
                            @csrf
                            <input type="hidden" name="date" value="{{ $date }}">
                            <button type="submit" class="bg-purple-50 hover:bg-purple-100 text-purple-700 border border-purple-200 px-3 py-1.5 rounded-xl text-xs font-bold flex items-center gap-1.5 transition-all">
                                <i class="ph ph-arrows-clockwise text-sm"></i>
                                <span>Sync With Approved Leaves</span>
                            </button>
                        </form>
                    </div>
                @endif
            </div>

            <!-- Table -->
            <div class="overflow-x-auto border border-slate-200/80 rounded-xl">
                <table class="w-full text-left text-xs font-semibold text-slate-600">
                    <thead class="bg-slate-50 text-slate-400 uppercase text-[10px] font-extrabold border-b border-slate-200">
                        <tr>
                            <th class="p-3">Employee</th>
                            <th class="p-3">Department</th>
                            <th class="p-3 text-center">In</th>
                            <th class="p-3 text-center">Out</th>
                            <th class="p-3 text-center">In 2</th>
                            <th class="p-3 text-center">Out 2</th>
                            <th class="p-3 text-center">Status</th>
                            @if(!$isEmployeeRole)
                                <th class="p-3 text-right">Actions</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody id="dailyRosterBody" class="divide-y divide-slate-100">
                        @php
                            $sortedRosterEmployees = $employees->sortByDesc(function ($e) use ($attendances) {
                                $a = $attendances->get($e->id);
                                if (!$a) return 0;
                                return max(
                                    $a->clock_out ? \Carbon\Carbon::parse($a->clock_out)->timestamp : 0,
                                    $a->clock_in ? \Carbon\Carbon::parse($a->clock_in)->timestamp : 0
                                );
                            });
                        @endphp
                        @forelse($sortedRosterEmployees as $emp)
                            @php
                                $att = $attendances->get($emp->id);
                                $isOnLeave = isset($leavesOnDate[$emp->id]);
                            @endphp
                            <tr class="hover:bg-slate-50/70 transition-colors">
                                <td class="p-3">
                                    <div class="flex items-center gap-2.5">
                                        <div class="w-8 h-8 rounded-full bg-blue-100 text-blue-700 font-bold flex items-center justify-center text-xs">
                                            {{ substr($emp->user->name ?? 'E', 0, 1) }}
                                        </div>
                                        <div>
                                            <div class="font-bold text-slate-900">{{ $emp->user->name ?? 'Employee' }}</div>
                                            <div class="text-[10px] text-slate-400">{{ $emp->employee_id_number ?? 'EMP-'.$emp->id }} &bull; {{ $emp->designation->name ?? 'Staff' }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="p-3">
                                    <span class="bg-slate-100 text-slate-700 text-[10px] font-bold px-2 py-0.5 rounded">
                                        {{ $emp->department->name ?? 'Corporate' }}
                                    </span>
                                </td>
                                <td class="p-3 text-center font-bold text-slate-900">
                                    @if(!$isEmployeeRole && $att)
                                        <input type="time"
                                               value="{{ $att->clock_in ? Carbon\Carbon::parse($att->clock_in)->format('H:i') : '' }}"
                                               onchange="fetch('{{ route('attendance.update', $att->id) }}', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' }, body: JSON.stringify({ _method: 'PUT', employee_id: {{ $emp->id }}, clock_in: this.value }) })"
                                               class="w-28 text-center text-xs font-bold border border-transparent hover:border-slate-200 focus:border-blue-500 rounded-lg px-1.5 py-1 bg-transparent hover:bg-slate-50 focus:bg-white transition-colors cursor-pointer">
                                    @else
                                        {{ $att && $att->clock_in ? Carbon\Carbon::parse($att->clock_in)->format('h:i A') : '—' }}
                                    @endif
                                </td>
                                <td class="p-3 text-center font-bold text-slate-900">
                                    @if(!$isEmployeeRole && $att)
                                        <input type="time"
                                               value="{{ $att->clock_out ? Carbon\Carbon::parse($att->clock_out)->format('H:i') : '' }}"
                                               onchange="fetch('{{ route('attendance.update', $att->id) }}', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' }, body: JSON.stringify({ _method: 'PUT', employee_id: {{ $emp->id }}, clock_out: this.value }) })"
                                               class="w-28 text-center text-xs font-bold border border-transparent hover:border-slate-200 focus:border-blue-500 rounded-lg px-1.5 py-1 bg-transparent hover:bg-slate-50 focus:bg-white transition-colors cursor-pointer">
                                    @else
                                        {{ $att && $att->clock_out ? Carbon\Carbon::parse($att->clock_out)->format('h:i A') : ($att && $att->clock_in ? 'In Progress' : '—') }}
                                    @endif
                                </td>
                                <td class="p-3 text-center font-bold text-slate-900">
                                    @if(!$isEmployeeRole && $att)
                                        <input type="time"
                                               value="{{ $att->clock_in_2 ? Carbon\Carbon::parse($att->clock_in_2)->format('H:i') : '' }}"
                                               onchange="fetch('{{ route('attendance.update', $att->id) }}', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' }, body: JSON.stringify({ _method: 'PUT', employee_id: {{ $emp->id }}, clock_in_2: this.value }) })"
                                               class="w-28 text-center text-xs font-bold border border-transparent hover:border-slate-200 focus:border-blue-500 rounded-lg px-1.5 py-1 bg-transparent hover:bg-slate-50 focus:bg-white transition-colors cursor-pointer">
                                    @else
                                        {{ $att && $att->clock_in_2 ? Carbon\Carbon::parse($att->clock_in_2)->format('h:i A') : '—' }}
                                    @endif
                                </td>
                                <td class="p-3 text-center font-bold text-slate-900">
                                    @if(!$isEmployeeRole && $att)
                                        <input type="time"
                                               value="{{ $att->clock_out_2 ? Carbon\Carbon::parse($att->clock_out_2)->format('H:i') : '' }}"
                                               onchange="fetch('{{ route('attendance.update', $att->id) }}', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' }, body: JSON.stringify({ _method: 'PUT', employee_id: {{ $emp->id }}, clock_out_2: this.value }) })"
                                               class="w-28 text-center text-xs font-bold border border-transparent hover:border-slate-200 focus:border-blue-500 rounded-lg px-1.5 py-1 bg-transparent hover:bg-slate-50 focus:bg-white transition-colors cursor-pointer">
                                    @else
                                        {{ $att && $att->clock_out_2 ? Carbon\Carbon::parse($att->clock_out_2)->format('h:i A') : '—' }}
                                    @endif
                                </td>
                                <td class="p-3 text-center">
                                    @if($att)
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black border {{ $att->status_badge_class }}">
                                            ● {{ $att->status }}
                                        </span>
                                    @elseif($isOnLeave)
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-purple-50 text-purple-700 border border-purple-200">
                                            ● On Leave
                                        </span>
                                    @else
                                        <span class="bg-slate-100 text-slate-400 text-[10px] font-semibold px-2 py-0.5 rounded-full">
                                            Not Checked In
                                        </span>
                                    @endif
                                </td>
                                @if(!$isEmployeeRole)
                                    <td class="p-3 text-right">
                                        @if($att)
                                            <div class="flex items-center justify-end gap-1.5">
                                                <button @click="openManualEdit({{ json_encode($att) }}, {{ $emp->id }}, '{{ $date }}')" class="p-1 rounded-lg hover:bg-slate-100 text-slate-500 hover:text-blue-600 transition-colors" title="Edit Record">
                                                    <i class="ph ph-pencil-simple text-sm"></i>
                                                </button>
                                                <form action="{{ route('attendance.destroy', $att->id) }}" method="POST" onsubmit="return confirm('Remove attendance record for this date?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="p-1 rounded-lg hover:bg-rose-50 text-slate-400 hover:text-rose-600 transition-colors" title="Delete">
                                                        <i class="ph ph-trash text-sm"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        @else
                                            <button @click="manualForm.employee_id = '{{ $emp->id }}'; manualForm.date = '{{ $date }}'; manualModalOpen = true;" class="text-blue-600 hover:text-blue-800 text-[11px] font-bold">
                                                + Log
                                            </button>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="11" class="p-8 text-center text-slate-400 text-xs font-semibold">
                                    No employees found for this criteria.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <!-- TAB 2: MONTHLY TIMESHEET MATRIX (1-31 GRID) -->
    @if($tab === 'monthly')
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-sm space-y-4">
            <!-- Filter Toolbar & Legend -->
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-3 border-b border-slate-100">
                <form method="GET" action="{{ route('attendance.index') }}" class="flex flex-wrap items-center gap-2.5 text-xs font-bold text-slate-600">
                    <input type="hidden" name="tab" value="monthly">
                    
                    <div class="flex items-center gap-1.5">
                        <span class="text-slate-400 font-semibold">Month:</span>
                        <select name="month" onchange="this.form.submit()" class="border-slate-200 rounded-xl text-xs font-extrabold bg-slate-50 py-1.5 pl-3 pr-8">
                            @foreach($monthsList as $mNum => $mName)
                                <option value="{{ $mNum }}" {{ $month == $mNum ? 'selected' : '' }}>{{ $mName }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex items-center gap-1.5">
                        <span class="text-slate-400 font-semibold">Year:</span>
                        <select name="year" onchange="this.form.submit()" class="border-slate-200 rounded-xl text-xs font-extrabold bg-slate-50 py-1.5 pl-3 pr-8">
                            @foreach($yearsList as $yNum)
                                <option value="{{ $yNum }}" {{ $year == $yNum ? 'selected' : '' }}>{{ $yNum }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex items-center gap-1.5">
                        <span class="text-slate-400 font-semibold">Department:</span>
                        <select name="department_id" onchange="this.form.submit()" class="border-slate-200 rounded-xl text-xs font-extrabold bg-slate-50 py-1.5 px-3">
                            <option value="">All Departments</option>
                            @foreach($departments as $dept)
                                <option value="{{ $dept->id }}" {{ $deptFilter == $dept->id ? 'selected' : '' }}>{{ $dept->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex items-center gap-1.5 relative">
                        <i class="ph ph-magnifying-glass text-slate-400 absolute left-3 text-sm pointer-events-none"></i>
                        <input type="text"
                               id="dailySearchInput"
                               oninput="const q = this.value.toLowerCase().trim(); document.querySelectorAll('#dailyRosterBody tr').forEach(r => { r.style.display = (!q || r.textContent.toLowerCase().includes(q)) ? '' : 'none'; });"
                               placeholder="Search by name or ID..."
                               class="border border-slate-200 rounded-xl text-xs font-semibold bg-slate-50 py-1.5 pl-8 pr-3 w-48 sm:w-56 focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400">
                    </div>
                </form>

                <div class="flex flex-wrap items-center gap-2">
                    <form method="POST" action="{{ route('attendance.sync_hub') }}" class="inline m-0">
                        @csrf
                        <input type="hidden" name="month" value="{{ $month }}">
                        <input type="hidden" name="year" value="{{ $year }}">
                        <button type="submit"
                                class="bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs px-3.5 py-1.5 rounded-xl text-xs font-bold flex items-center gap-1.5 transition-all cursor-pointer">
                            <i class="ph ph-arrows-clockwise text-base"></i>
                            <span>Sync Now</span>
                        </button>
                    </form>
                    <a href="{{ route('attendance.export_monthly', ['month' => $month, 'year' => $year, 'department_id' => $deptFilter]) }}" class="bg-blue-600 hover:bg-blue-700 text-white shadow-xs px-3.5 py-1.5 rounded-xl text-xs font-bold flex items-center gap-1.5 transition-all">
                        <i class="ph ph-file-csv text-base"></i>
                        <span>Export Timesheet (CSV)</span>
                    </a>
                </div>
            </div>

            <!-- Matrix Legend Badges -->
            <div class="flex flex-wrap items-center gap-2 text-[10px] font-bold text-slate-500 bg-slate-50 p-2.5 rounded-xl border border-slate-200/70">
                <span class="text-slate-400 font-extrabold uppercase mr-1">Legend:</span>
                <span class="bg-emerald-100 text-emerald-800 px-2 py-0.5 rounded">P: Present</span>
                <span class="bg-amber-100 text-amber-800 px-2 py-0.5 rounded">L: Late</span>
                <span class="bg-indigo-100 text-indigo-800 px-2 py-0.5 rounded">HD: Half Day</span>
                <span class="bg-purple-100 text-purple-800 px-2 py-0.5 rounded">AL: Annual</span>
                <span class="bg-purple-100 text-purple-800 px-2 py-0.5 rounded">CL: Casual</span>
                <span class="bg-purple-100 text-purple-800 px-2 py-0.5 rounded">ML: Medical</span>
                <span class="bg-purple-100 text-purple-800 px-2 py-0.5 rounded">SL: Short</span>
                <span class="bg-purple-100 text-purple-800 px-2 py-0.5 rounded">DL: Duty</span>
                <span class="bg-purple-100 text-purple-800 px-2 py-0.5 rounded">LL: Lieu</span>
                <span class="bg-blue-100 text-blue-800 px-2 py-0.5 rounded">H: Holiday</span>
                <span class="bg-slate-200 text-slate-600 px-2 py-0.5 rounded">WO: Week Off</span>
                <span class="bg-rose-100 text-rose-700 px-2 py-0.5 rounded">A: Absent</span>
            </div>

            <!-- Matrix Grid -->
            <div class="overflow-x-auto border border-slate-200/80 rounded-xl max-h-[600px]">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-100 text-slate-600 font-black sticky top-0 z-10 border-b border-slate-200 shadow-2xs">
                        <tr>
                            <th class="p-2.5 sticky left-0 z-20 bg-slate-100 min-w-[160px] border-r border-slate-200">Employee</th>
                            @foreach($monthDays as $mDay)
                                <th class="p-1 text-center min-w-[28px] border-r border-slate-200 {{ $mDay['is_weekend'] ? 'bg-slate-200/70 text-slate-400' : '' }}">
                                    <div class="text-[9px] uppercase">{{ $mDay['day_name'][0] }}</div>
                                    <div class="text-[11px]">{{ $mDay['day'] }}</div>
                                </th>
                            @endforeach
                            <th class="p-2 text-center bg-emerald-50 text-emerald-800 font-extrabold border-r border-slate-200 min-w-[45px]">Pres</th>
                            <th class="p-2 text-center bg-amber-50 text-amber-800 font-extrabold border-r border-slate-200 min-w-[45px]">Late</th>
                            <th class="p-2 text-center bg-purple-50 text-purple-800 font-extrabold border-r border-slate-200 min-w-[45px]">Leave</th>
                            <th class="p-2 text-center bg-blue-50 text-blue-800 font-extrabold border-r border-slate-200 min-w-[50px]">Hours</th>
                            <th class="p-2 text-center bg-indigo-50 text-indigo-800 font-extrabold min-w-[45px]">OT</th>
                        </tr>
                    </thead>
                    <tbody id="dailyRosterBody" class="divide-y divide-slate-100">
                        @foreach($matrixEmployees as $item)
                            @php
                                $emp = $item['employee'];
                            @endphp
                            <tr class="monthly-timesheet-row hover:bg-slate-50/60 transition-colors"
                                data-search="{{ strtolower(trim(($emp->user->name ?? '') . ' ' . ($emp->employee_id_number ?? '') . ' ' . ($emp->biometric_id ?? ''))) }}">
                                <td class="p-2.5 sticky left-0 z-10 bg-white border-r border-slate-200">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="min-w-0">
                                            <div class="font-bold text-slate-900 truncate max-w-[130px]">{{ $emp->user->name ?? 'Employee' }}</div>
                                            <div class="text-[10px] text-slate-400 truncate">{{ $emp->employee_id_number }}</div>
                                        </div>
                                        <a href="{{ route('attendance.employee_show', ['employee' => $emp->id, 'month' => $month, 'year' => $year]) }}"
                                           title="View daily times"
                                           class="shrink-0 px-2 py-1 rounded-lg text-[10px] font-bold text-blue-600 bg-blue-50 hover:bg-blue-100 border border-blue-200/70 transition-colors">
                                            View
                                        </a>
                                    </div>
                                </td>

                                @foreach($monthDays as $mDay)
                                    @php
                                        $d = $mDay['day'];
                                        $dayInfo = $item['days'][$d] ?? ['code' => '-', 'badge' => 'text-slate-300'];
                                        $code = $dayInfo['code'];
                                        $badgeStyle = match($code) {
                                            'P' => 'bg-emerald-100 text-emerald-800 font-bold',
                                            'L' => 'bg-amber-100 text-amber-800 font-bold',
                                            'HD' => 'bg-indigo-100 text-indigo-800 font-bold',
                                            'LV' => 'bg-purple-100 text-purple-800 font-bold',
                                            'AL' => 'bg-purple-100 text-purple-800 font-bold',
                                            'CL' => 'bg-purple-100 text-purple-800 font-bold',
                                            'ML' => 'bg-purple-100 text-purple-800 font-bold',
                                            'SL' => 'bg-purple-100 text-purple-800 font-bold',
                                            'DL' => 'bg-purple-100 text-purple-800 font-bold',
                                            'LL' => 'bg-purple-100 text-purple-800 font-bold',
                                            'H' => 'bg-blue-100 text-blue-800 font-bold',
                                            'WO' => 'bg-slate-100 text-slate-400',
                                            'A' => 'bg-rose-100 text-rose-700 font-bold',
                                            default => 'text-slate-300'
                                        };
                                    @endphp
                                    <td class="p-0.5 text-center border-r border-slate-200/60 cursor-default select-none {{ $mDay['is_weekend'] ? 'bg-slate-50/50' : '' }}" title="{{ $dayInfo['status'] ?? '' }}">
                                        <div class="w-6 h-6 mx-auto rounded flex items-center justify-center text-[10px] {{ $badgeStyle }}">
                                            {{ $code }}
                                        </div>
                                    </td>
                                @endforeach

                                <td class="p-2 text-center font-bold text-emerald-700 bg-emerald-50/30 border-r border-slate-200">{{ $item['present_days'] }}</td>
                                <td class="p-2 text-center font-bold text-amber-700 bg-amber-50/30 border-r border-slate-200">{{ $item['late_days'] }}</td>
                                <td class="p-2 text-center font-bold text-purple-700 bg-purple-50/30 border-r border-slate-200">{{ $item['leave_days'] }}</td>
                                <td class="p-2 text-center font-black text-blue-700 bg-blue-50/30 border-r border-slate-200">{{ $item['total_hours'] }}h</td>
                                <td class="p-2 text-center font-black text-indigo-700 bg-indigo-50/30">{{ $item['total_ot_hours'] }}h</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <!-- TAB 3: MY ATTENDANCE (PERSONAL TIMESHEET) -->
    @if($tab === 'my_attendance')
        @php
            $myEmpId = auth()->user()?->employee?->id;
            $myMatrixItem = collect($matrixEmployees ?? [])->first(fn($i) => ($i['employee']->id ?? null) === $myEmpId);
        @endphp
        <div class="space-y-4">
            <!-- Month & Year Filter Bar -->
            <div class="bg-white dark:bg-[#111927] rounded-2xl border border-slate-200/80 dark:border-slate-800/90 px-5 py-3.5 shadow-sm flex flex-wrap items-center justify-between gap-4">
                <form method="GET" action="{{ route('attendance.index') }}" class="flex flex-wrap items-center gap-4">
                    <input type="hidden" name="tab" value="my_attendance">
                    <div class="flex items-center gap-2.5">
                        <span class="text-xs font-bold text-slate-600 dark:text-slate-400">Month:</span>
                        <select name="month" onchange="this.form.submit()" class="pl-3.5 pr-9 min-w-[120px] py-1.5 rounded-xl text-xs font-bold bg-slate-50 dark:bg-[#182235] border border-slate-200 dark:border-slate-700/80 text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500/30 cursor-pointer transition-colors">
                            @for($m = 1; $m <= 12; $m++)
                                <option value="{{ $m }}" {{ (int)($month ?? now()->month) === $m ? 'selected' : '' }}>
                                    {{ \Carbon\Carbon::create()->month($m)->format('F') }}
                                </option>
                            @endfor
                        </select>
                    </div>
                    <div class="flex items-center gap-2.5">
                        <span class="text-xs font-bold text-slate-600 dark:text-slate-400">Year:</span>
                        <select name="year" onchange="this.form.submit()" class="pl-3.5 pr-9 min-w-[88px] py-1.5 rounded-xl text-xs font-bold bg-slate-50 dark:bg-[#182235] border border-slate-200 dark:border-slate-700/80 text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500/30 cursor-pointer tabular-nums transition-colors">
                            @for($y = now()->year + 1; $y >= now()->year - 3; $y--)
                                <option value="{{ $y }}" {{ (int)($year ?? now()->year) === $y ? 'selected' : '' }}>
                                    {{ $y }}
                                </option>
                            @endfor
                        </select>
                    </div>
                </form>
            </div>

            @if($myMatrixItem)
                <div class="bg-white dark:bg-[#111927] rounded-2xl border border-slate-200/80 dark:border-slate-800/90 p-5 shadow-sm space-y-4">
                    <div class="flex flex-wrap items-center gap-2 text-[11px] font-bold text-slate-600 dark:text-slate-300 bg-slate-50 dark:bg-[#162032] px-3.5 py-2.5 rounded-xl border border-slate-200/80 dark:border-slate-800">
                        <span class="text-slate-500 dark:text-slate-400 font-extrabold uppercase tracking-wider text-[10px] mr-1.5">Legend:</span>
                        <span class="bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-500/30 px-2.5 py-0.5 rounded-md">P: Present</span>
                        <span class="bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/30 px-2.5 py-0.5 rounded-md">L: Late</span>
                        <span class="bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-500/30 px-2.5 py-0.5 rounded-md">HD: Half Day</span>
                        <span class="bg-purple-500/15 text-purple-700 dark:text-purple-300 border border-purple-500/30 px-2.5 py-0.5 rounded-md">AL: Annual</span>
                <span class="bg-purple-500/15 text-purple-700 dark:text-purple-300 border border-purple-500/30 px-2.5 py-0.5 rounded-md">CL: Casual</span>
                <span class="bg-purple-500/15 text-purple-700 dark:text-purple-300 border border-purple-500/30 px-2.5 py-0.5 rounded-md">ML: Medical</span>
                <span class="bg-purple-500/15 text-purple-700 dark:text-purple-300 border border-purple-500/30 px-2.5 py-0.5 rounded-md">SL: Short</span>
                <span class="bg-purple-500/15 text-purple-700 dark:text-purple-300 border border-purple-500/30 px-2.5 py-0.5 rounded-md">DL: Duty</span>
                <span class="bg-purple-500/15 text-purple-700 dark:text-purple-300 border border-purple-500/30 px-2.5 py-0.5 rounded-md">LL: Lieu</span>
                        <span class="bg-sky-500/15 text-sky-700 dark:text-sky-300 border border-sky-500/30 px-2.5 py-0.5 rounded-md">H: Holiday</span>
                        <span class="bg-slate-500/15 text-slate-600 dark:text-slate-300 border border-slate-500/30 px-2.5 py-0.5 rounded-md">WO: Week Off</span>
                        <span class="bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-500/30 px-2.5 py-0.5 rounded-md">A: Absent</span>
                    </div>

                    <div class="overflow-x-auto border border-slate-200/80 dark:border-slate-800 rounded-xl">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead class="bg-slate-100/90 dark:bg-[#162032] text-slate-600 dark:text-slate-300 font-extrabold border-b border-slate-200 dark:border-slate-800">
                                <tr>
                                    <th class="p-3 sticky left-0 z-10 bg-slate-100/95 dark:bg-[#162032] min-w-[148px] border-r border-slate-200 dark:border-slate-800 text-[11px] uppercase tracking-wider">Employee</th>
                                    @foreach($monthDays as $mDay)
                                        <th class="p-1.5 text-center min-w-[30px] border-r border-slate-200/70 dark:border-slate-800/80 tabular-nums {{ $mDay['is_weekend'] ? 'bg-slate-200/60 dark:bg-[#121a2a] text-slate-500 dark:text-slate-400' : '' }}">
                                            <div class="text-[9px] uppercase font-bold opacity-80">{{ $mDay['day_name'][0] }}</div>
                                            <div class="text-[11px] font-bold">{{ $mDay['day'] }}</div>
                                        </th>
                                    @endforeach
                                    <th class="p-2.5 text-center bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 font-extrabold border-r border-slate-200/70 dark:border-slate-800 min-w-[48px] text-[11px]">Pres</th>
                                    <th class="p-2.5 text-center bg-amber-500/10 text-amber-700 dark:text-amber-300 font-extrabold border-r border-slate-200/70 dark:border-slate-800 min-w-[48px] text-[11px]">Late</th>
                                    <th class="p-2.5 text-center bg-purple-500/10 text-purple-700 dark:text-purple-300 font-extrabold border-r border-slate-200/70 dark:border-slate-800 min-w-[48px] text-[11px]">Leave</th>
                                    <th class="p-2.5 text-center bg-sky-500/10 text-sky-700 dark:text-sky-300 font-extrabold border-r border-slate-200/70 dark:border-slate-800 min-w-[56px] text-[11px]">Hours</th>
                                    <th class="p-2.5 text-center bg-indigo-500/10 text-indigo-700 dark:text-indigo-300 font-extrabold min-w-[50px] text-[11px]">OT</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                                <tr class="hover:bg-slate-50/70 dark:hover:bg-[#182235]/60 transition-colors">
                                    <td class="p-3 sticky left-0 z-10 bg-white dark:bg-[#111927] border-r border-slate-200 dark:border-slate-800">
                                        <div class="font-bold text-slate-900 dark:text-slate-100 truncate max-w-[136px]">{{ $myMatrixItem['employee']->user->name ?? 'Employee' }}</div>
                                        <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400 truncate tabular-nums">{{ $myMatrixItem['employee']->employee_id_number }}</div>
                                    </td>
                                    @foreach($monthDays as $mDay)
                                        @php
                                            $d = $mDay['day'];
                                            $dayInfo = $myMatrixItem['days'][$d] ?? ['code' => '-', 'badge' => 'text-slate-400'];
                                            $code = $dayInfo['code'];
                                            $badgeStyle = match($code) {
                                                'P' => 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-500/30 font-bold',
                                                'L' => 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/30 font-bold',
                                                'HD' => 'bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-500/30 font-bold',
                                                'LV' => 'bg-purple-500/15 text-purple-700 dark:text-purple-300 border border-purple-500/30 font-bold',
                                            'AL' => 'bg-purple-500/15 text-purple-700 dark:text-purple-300 border border-purple-500/30 font-bold',
                                            'CL' => 'bg-purple-500/15 text-purple-700 dark:text-purple-300 border border-purple-500/30 font-bold',
                                            'ML' => 'bg-purple-500/15 text-purple-700 dark:text-purple-300 border border-purple-500/30 font-bold',
                                            'SL' => 'bg-purple-500/15 text-purple-700 dark:text-purple-300 border border-purple-500/30 font-bold',
                                            'DL' => 'bg-purple-500/15 text-purple-700 dark:text-purple-300 border border-purple-500/30 font-bold',
                                            'LL' => 'bg-purple-500/15 text-purple-700 dark:text-purple-300 border border-purple-500/30 font-bold',
                                                'H' => 'bg-sky-500/15 text-sky-700 dark:text-sky-300 border border-sky-500/30 font-bold',
                                                'WO' => 'bg-slate-500/15 text-slate-600 dark:text-slate-400 border border-slate-500/25 font-semibold',
                                                'A' => 'bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-500/30 font-bold',
                                                default => 'text-slate-400 dark:text-slate-600'
                                            };
                                        @endphp
                                        <td class="p-1 text-center border-r border-slate-200/60 dark:border-slate-800/70 cursor-default select-none {{ $mDay['is_weekend'] ? 'bg-slate-50/60 dark:bg-[#0e1523]/70' : '' }}" title="{{ $dayInfo['status'] ?? '' }}">
                                            <div class="w-6 h-6 mx-auto rounded-md flex items-center justify-center text-[10px] {{ $badgeStyle }}">
                                                {{ $code }}
                                            </div>
                                        </td>
                                    @endforeach
                                    <td class="p-2.5 text-center font-bold text-emerald-700 dark:text-emerald-300 bg-emerald-500/5 border-r border-slate-200/70 dark:border-slate-800 tabular-nums">{{ $myMatrixItem['present_days'] }}</td>
                                    <td class="p-2.5 text-center font-bold text-amber-700 dark:text-amber-300 bg-amber-500/5 border-r border-slate-200/70 dark:border-slate-800 tabular-nums">{{ $myMatrixItem['late_days'] }}</td>
                                    <td class="p-2.5 text-center font-bold text-purple-700 dark:text-purple-300 bg-purple-500/5 border-r border-slate-200/70 dark:border-slate-800 tabular-nums">{{ $myMatrixItem['leave_days'] }}</td>
                                    <td class="p-2.5 text-center font-extrabold text-sky-700 dark:text-sky-300 bg-sky-500/5 border-r border-slate-200/70 dark:border-slate-800 tabular-nums">{{ $myMatrixItem['total_hours'] }}h</td>
                                    <td class="p-2.5 text-center font-extrabold text-indigo-700 dark:text-indigo-300 bg-indigo-500/5 tabular-nums">{{ $myMatrixItem['total_ot_hours'] }}h</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
            <!-- Personal Logs Table -->
            <div class="bg-white dark:bg-[#111927] rounded-2xl border border-slate-200/80 dark:border-slate-800/90 p-5 shadow-sm space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3 pb-3.5 border-b border-slate-100 dark:border-slate-800">
                    <h3 class="text-sm font-black text-slate-900 dark:text-slate-100 tracking-tight">My Monthly Attendance Log</h3>
                    <button @click="adjustmentModalOpen = true" class="bg-blue-600 hover:bg-blue-500 text-white px-4 py-2 rounded-xl text-xs font-bold flex items-center gap-1.5 shadow-sm transition-all cursor-pointer">
                        <i class="ph ph-plus-circle text-sm"></i>
                        <span>Request Regularization</span>
                    </button>
                </div>

                <div class="overflow-x-auto border border-slate-200/80 dark:border-slate-800 rounded-xl">
                    <table class="w-full text-left text-xs font-semibold text-slate-600 dark:text-slate-300">
                        <thead class="bg-slate-50 dark:bg-[#162032] text-slate-500 dark:text-slate-400 uppercase text-[10px] font-extrabold tracking-wider border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th class="px-4 py-3">Date</th>
                                <th class="px-4 py-3 text-center">Clock In</th>
                                <th class="px-4 py-3 text-center">Clock Out</th>
                                <th class="px-4 py-3 text-center">Regular Hours</th>
                                <th class="px-4 py-3 text-center">Overtime Hours</th>
                                <th class="px-4 py-3 text-center">Total Hours</th>
                                <th class="px-4 py-3 text-right">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800/70">
                            @forelse($myMonthlyAttendances as $myAtt)
                                @php
                                    $statusText = strtolower((string)($myAtt->status ?? ''));
                                    $statusPillClass = match(true) {
                                        str_contains($statusText, 'present') => 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-500/30',
                                        str_contains($statusText, 'late') => 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-500/30',
                                        str_contains($statusText, 'absent') => 'bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-500/30',
                                        str_contains($statusText, 'leave') => 'bg-purple-500/15 text-purple-700 dark:text-purple-300 border-purple-500/30',
                                        default => 'bg-slate-500/15 text-slate-700 dark:text-slate-300 border-slate-500/30',
                                    };
                                @endphp
                                <tr class="monthly-timesheet-row hover:bg-slate-50/80 dark:hover:bg-[#182235]/80 transition-colors"
                                data-search="{{ strtolower(trim(($emp->user->name ?? '') . ' ' . ($emp->employee_id_number ?? '') . ' ' . ($emp->biometric_id ?? ''))) }}">
                                    <td class="px-4 py-3 font-bold text-slate-900 dark:text-slate-100">
                                        {{ Carbon\Carbon::parse($myAtt->date)->format('D, M d, Y') }}
                                    </td>
                                    <td class="px-4 py-3 text-center font-bold text-slate-800 dark:text-slate-200 tabular-nums">
                                        {{ $myAtt->clock_in ? Carbon\Carbon::parse($myAtt->clock_in)->format('h:i A') : '—' }}
                                    </td>
                                    <td class="px-4 py-3 text-center font-bold text-slate-800 dark:text-slate-200 tabular-nums">
                                        {{ $myAtt->clock_out ? Carbon\Carbon::parse($myAtt->clock_out)->format('h:i A') : '—' }}
                                    </td>
                                    <td class="px-4 py-3 text-center text-slate-600 dark:text-slate-300 tabular-nums">
                                        {{ $myAtt->regular_hours }}h
                                    </td>
                                    <td class="px-4 py-3 text-center font-bold text-indigo-600 dark:text-indigo-400 tabular-nums">
                                        {{ $myAtt->total_ot_hours > 0 ? '+'.$myAtt->total_ot_hours.'h' : '0' }}
                                    </td>
                                    <td class="px-4 py-3 text-center font-extrabold text-slate-900 dark:text-white tabular-nums">
                                        {{ $myAtt->total_hours }}h
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $statusPillClass }}">
                                            <span class="w-1.5 h-1.5 rounded-full bg-current"></span>
                                            {{ $myAtt->status }}
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="p-8 text-center text-slate-400 dark:text-slate-500 text-xs">
                                        No attendance records logged for this month yet.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    <!-- TAB 4: REGULARIZATION REQUESTS -->
    @if($tab === 'adjustments')
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-sm space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-slate-100">
                <div>
                    <h3 class="text-sm font-black text-slate-800">Attendance Regularization & Missed Punch Requests</h3>
                    <p class="text-xs text-slate-400">Employees can request corrections for missed clock-ins or clock-outs.</p>
                </div>

                <div class="flex items-center gap-2.5">
                    @if(!$isEmployeeRole)
                        <form method="GET" action="{{ route('attendance.index') }}" class="flex items-center gap-1.5 text-xs font-bold text-slate-600">
                            <input type="hidden" name="tab" value="adjustments">
                            <span class="text-slate-400 font-semibold hidden md:inline">Dept:</span>
                            <select name="department_id" onchange="this.form.submit()" class="border-slate-200 rounded-xl text-xs font-extrabold bg-slate-50 py-1.5 px-3">
                                <option value="">All Departments</option>
                                @foreach($departments as $dept)
                                    <option value="{{ $dept->id }}" {{ $deptFilter == $dept->id ? 'selected' : '' }}>{{ $dept->name }}</option>
                                @endforeach
                            </select>
                        </form>
                    @endif

                    <button @click="adjustmentModalOpen = true" class="bg-blue-600 hover:bg-blue-700 text-white px-3.5 py-1.5 rounded-xl text-xs font-bold flex items-center gap-1.5 transition-all">
                        <i class="ph ph-plus text-sm"></i>
                        <span>New Request</span>
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto border border-slate-200/80 rounded-xl">
                <table class="w-full text-left text-xs font-semibold text-slate-600">
                    <thead class="bg-slate-50 text-slate-400 uppercase text-[10px] font-extrabold border-b border-slate-200">
                        <tr>
                            <th class="p-3">Employee</th>
                            <th class="p-3">Date</th>
                            <th class="p-3 text-center">Proposed In</th>
                            <th class="p-3 text-center">Proposed Out</th>
                            <th class="p-3">Reason</th>
                            <th class="p-3 text-center">Status</th>
                            <th class="p-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="dailyRosterBody" class="divide-y divide-slate-100">
                        @forelse($adjustments as $adj)
                            <tr class="monthly-timesheet-row hover:bg-slate-50/60 transition-colors"
                                data-search="{{ strtolower(trim(($emp->user->name ?? '') . ' ' . ($emp->employee_id_number ?? '') . ' ' . ($emp->biometric_id ?? ''))) }}">
                                <td class="p-3">
                                    <div class="font-bold text-slate-900">{{ $adj->employee->user->name ?? 'Employee' }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $adj->employee->employee_id_number ?? '' }} &bull; {{ $adj->employee->department->name ?? 'Dept' }}</div>
                                </td>
                                <td class="p-3 font-bold text-slate-800">
                                    {{ Carbon\Carbon::parse($adj->date)->format('M d, Y') }}
                                </td>
                                <td class="p-3 text-center font-mono font-bold text-slate-800">
                                    {{ $adj->clock_in ?? '—' }}
                                </td>
                                <td class="p-3 text-center font-mono font-bold text-slate-800">
                                    {{ $adj->clock_out ?? '—' }}
                                </td>
                                <td class="p-3 max-w-[200px] truncate text-slate-600" title="{{ $adj->reason }}">
                                    {{ $adj->reason }}
                                </td>
                                <td class="p-3 text-center">
                                    @if($adj->status === 'Pending')
                                        <span class="bg-amber-50 text-amber-700 border border-amber-200 px-2.5 py-0.5 rounded-full text-[10px] font-bold">
                                            ● Pending
                                        </span>
                                    @elseif($adj->status === 'Approved')
                                        <span class="bg-emerald-50 text-emerald-700 border border-emerald-200 px-2.5 py-0.5 rounded-full text-[10px] font-bold">
                                            ● Approved
                                        </span>
                                    @else
                                        <span class="bg-rose-50 text-rose-700 border border-rose-200 px-2.5 py-0.5 rounded-full text-[10px] font-bold">
                                            ● Rejected
                                        </span>
                                    @endif
                                </td>
                                <td class="p-3 text-right">
                                    @if($adj->status === 'Pending' && !$isEmployeeRole)
                                        <button @click="openReviewModal({{ json_encode($adj) }})" class="bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 px-3 py-1 rounded-lg text-xs font-bold transition-all">
                                            Review
                                        </button>
                                    @elseif($adj->reviewed_at)
                                        <div class="text-[10px] text-slate-400">
                                            By {{ $adj->reviewer->name ?? 'Admin' }} on {{ $adj->reviewed_at->format('M d') }}
                                        </div>
                                    @else
                                        <span class="text-slate-300 text-[11px]">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="p-8 text-center text-slate-400 text-xs">
                                    No regularization requests found.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <!-- TAB 5: BIOMETRIC / BULK IMPORT -->
    @if($tab === 'import')
        <div class="space-y-6 max-w-4xl">
            <!-- Header card -->
            <div class="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h3 class="text-base font-black text-slate-900 flex items-center gap-2">
                        <i class="ph ph-fingerprint text-blue-600 text-xl"></i>
                        <span>Biometric Device & Machine Log CSV Import</span>
                    </h3>
                    <p class="text-xs text-slate-500 mt-1">Upload and auto-sync attendance records directly from timeclock machines, biometric scanners, and turnstiles.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('attendance.sample_csv', ['format' => 'summary']) }}" class="px-3.5 py-2 rounded-xl text-xs font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 flex items-center gap-1.5 transition-all shadow-2xs">
                        <i class="ph ph-download-simple text-sm text-blue-600"></i>
                        <span>Summary Template</span>
                    </a>
                    <a href="{{ route('attendance.sample_csv', ['format' => 'raw']) }}" class="px-3.5 py-2 rounded-xl text-xs font-bold bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 flex items-center gap-1.5 transition-all shadow-2xs">
                        <i class="ph ph-download-simple text-sm text-indigo-600"></i>
                        <span>Raw Punches Template</span>
                    </a>
                </div>
            </div>

            <!-- Upload Area & Supported Formats -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <!-- Upload Box (Left) -->
                <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200/80 p-6 shadow-sm space-y-4">
                    <h4 class="text-xs font-black text-slate-800 uppercase tracking-wider">Select & Upload CSV File</h4>
                    
                    <form action="{{ route('attendance.import') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                        @csrf
                        
                        <!-- Month & Year Selection for Import -->
                        <div class="grid grid-cols-2 gap-3 bg-slate-50 p-3.5 rounded-xl border border-slate-200/80">
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 mb-1">Target Month</label>
                                <select name="target_month" class="w-full border-slate-200 rounded-xl text-xs font-bold bg-white p-2">
                                    @foreach(['01'=>'January','02'=>'February','03'=>'March','04'=>'April','05'=>'May','06'=>'June','07'=>'July','08'=>'August','09'=>'September','10'=>'October','11'=>'November','12'=>'December'] as $mNum => $mName)
                                        <option value="{{ (int)$mNum }}" {{ (int)$mNum === (int)$month ? 'selected' : '' }}>{{ $mName }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 mb-1">Target Year</label>
                                <select name="target_year" class="w-full border-slate-200 rounded-xl text-xs font-bold bg-white p-2">
                                    @for($y = 2024; $y <= 2030; $y++)
                                        <option value="{{ $y }}" {{ $y === (int)$year ? 'selected' : '' }}>{{ $y }}</option>
                                    @endfor
                                </select>
                            </div>
                        </div>

                        <div class="border-2 border-dashed border-blue-200 hover:border-blue-500 rounded-2xl p-6 text-center bg-blue-50/20 transition-all">
                            <div class="w-12 h-12 rounded-2xl bg-blue-100 text-blue-600 flex items-center justify-center mx-auto mb-2">
                                <i class="ph ph-file-csv text-2xl"></i>
                            </div>
                            <div class="text-xs font-black text-slate-800">Select Machine CSV Log / Excel File</div>
                            <div class="text-[11px] text-slate-400 mt-0.5">Supports .xlsx, .xls, .csv, .txt, .dat, .log, .tsv (Up to 20MB)</div>
                            
                            <input type="file" name="csv_file" required accept=".xlsx,.xls,.csv,.txt,.dat,.log,.tsv,text/*,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="mt-3 text-xs text-slate-600 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-black file:bg-blue-600 file:text-white hover:file:bg-blue-700 cursor-pointer">
                        </div>

                        <div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200 text-xs text-slate-600 space-y-1.5">
                            <div class="flex items-center gap-1.5 font-bold text-slate-800">
                                <i class="ph ph-sparkle text-amber-500"></i>
                                <span>Automatic Intelligence Engine:</span>
                            </div>
                            <ul class="list-disc list-inside text-[11px] text-slate-500 space-y-0.5 ml-1">
                                <li>Auto-detects employee via Employee ID Number, EPF No, or System ID.</li>
                                <li>Automatically calculates working hours, grace period late arrivals, and half days.</li>
                                <li>Auto-calculates early/late overtime and syncs with the Payroll Overtime module.</li>
                            </ul>
                        </div>

                        <div class="flex items-center justify-end">
                            <button type="submit" class="bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 text-white px-6 py-2.5 rounded-xl text-xs font-black shadow-md shadow-blue-500/20 transition-all flex items-center gap-2">
                                <i class="ph ph-upload-simple text-base"></i>
                                <span>Import & Sync Attendance</span>
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Format Guidance (Right) -->
                <div class="lg:col-span-5 space-y-4">
                    <!-- Format 1 Card -->
                    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-sm space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-black uppercase tracking-wider text-slate-800">Format A: Daily Summary Log</span>
                            <span class="text-[10px] bg-emerald-50 text-emerald-700 font-bold px-2 py-0.5 rounded-full border border-emerald-200">Recommended</span>
                        </div>
                        <p class="text-[11px] text-slate-500">Each row specifies one employee's shift date, clock-in, and clock-out.</p>
                        <div class="font-mono text-[10px] bg-slate-50 p-2.5 rounded-xl border border-slate-200/80 text-slate-700 overflow-x-auto">
                            Employee_ID,Date,Clock_In,Clock_Out<br>
                            EMP-001,2026-09-10,08:52,17:08<br>
                            EMP-002,2026-09-10,09:25,17:15
                        </div>
                    </div>

                    <!-- Format 2 Card -->
                    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-sm space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-black uppercase tracking-wider text-slate-800">Format B: Raw Device Punches</span>
                            <span class="text-[10px] bg-indigo-50 text-indigo-700 font-bold px-2 py-0.5 rounded-full border border-indigo-200">Biometric Dumps</span>
                        </div>
                        <p class="text-[11px] text-slate-500">Continuous punch logs from turnstiles/scanners. Earliest punch = In, latest = Out.</p>
                        <div class="font-mono text-[10px] bg-slate-50 p-2.5 rounded-xl border border-slate-200/80 text-slate-700 overflow-x-auto">
                            Employee_ID,Timestamp,Punch_Type<br>
                            EMP-001,2026-09-10 08:52:00,In<br>
                            EMP-001,2026-09-10 17:08:00,Out
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- MODAL 1: MANUAL ATTENDANCE RECORD (CREATE / EDIT) -->
    <div x-show="manualModalOpen" x-cloak class="sheet-backdrop fixed inset-0 z-50 overflow-y-auto bg-slate-900/40 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="sheet bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4" @click.away="manualModalOpen = false">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <h3 class="text-sm font-black text-slate-800" x-text="manualEditMode ? 'Edit Attendance Record' : 'Log Manual Attendance'"></h3>
                <button @click="manualModalOpen = false" class="text-slate-400 hover:text-slate-600"><i class="ph ph-x text-base"></i></button>
            </div>

            <form action="{{ route('attendance.manual_store') }}" method="POST" class="space-y-3.5">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Employee</label>
                    <select name="employee_id" x-model="manualForm.employee_id" required class="w-full border-slate-200 rounded-xl text-xs font-bold bg-slate-50 p-2.5">
                        @foreach($employees as $e)
                            <option value="{{ $e->id }}">{{ $e->user->name ?? 'Employee' }} ({{ $e->employee_id_number }})</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Date</label>
                    <input type="date" name="date" x-model="manualForm.date" required class="w-full border-slate-200 rounded-xl text-xs font-bold bg-slate-50 p-2.5">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Clock In (Time)</label>
                        <input type="time" name="clock_in" x-model="manualForm.clock_in" required class="w-full border-slate-200 rounded-xl text-xs font-bold bg-slate-50 p-2.5">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Clock Out (Time)</label>
                        <input type="time" name="clock_out" x-model="manualForm.clock_out" required class="w-full border-slate-200 rounded-xl text-xs font-bold bg-slate-50 p-2.5">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Notes / Remarks</label>
                    <textarea name="notes" x-model="manualForm.notes" rows="2" placeholder="e.g. Field visit, Client meeting" class="w-full border-slate-200 rounded-xl text-xs bg-slate-50 p-2.5"></textarea>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" @click="manualModalOpen = false" class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100">Cancel</button>
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded-xl text-xs font-bold shadow-sm">Save Record</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 2: REQUEST REGULARIZATION -->
    <div x-show="adjustmentModalOpen" x-cloak class="sheet-backdrop fixed inset-0 z-50 overflow-y-auto bg-slate-900/40 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="sheet bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4" @click.away="adjustmentModalOpen = false">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <h3 class="text-sm font-black text-slate-800">Submit Attendance Regularization Request</h3>
                <button @click="adjustmentModalOpen = false" class="text-slate-400 hover:text-slate-600"><i class="ph ph-x text-base"></i></button>
            </div>

            <form action="{{ route('attendance.adjustments.store') }}" method="POST" class="space-y-3.5">
                @csrf
                @if(!$isEmployeeRole)
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Employee</label>
                        <select name="employee_id" class="w-full border-slate-200 rounded-xl text-xs font-bold bg-slate-50 p-2.5">
                            @foreach($employees as $e)
                                <option value="{{ $e->id }}">{{ $e->user->name ?? 'Employee' }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Date of Missed Punch</label>
                    <input type="date" name="date" x-model="adjForm.date" required class="w-full border-slate-200 rounded-xl text-xs font-bold bg-slate-50 p-2.5">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Actual Clock In</label>
                        <input type="time" name="clock_in" x-model="adjForm.clock_in" required class="w-full border-slate-200 rounded-xl text-xs font-bold bg-slate-50 p-2.5">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Actual Clock Out</label>
                        <input type="time" name="clock_out" x-model="adjForm.clock_out" required class="w-full border-slate-200 rounded-xl text-xs font-bold bg-slate-50 p-2.5">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Reason for Missing Punch</label>
                    <textarea name="reason" x-model="adjForm.reason" rows="3" required placeholder="e.g. Biometric scanner offline, worked at client site, forgot punch card..." class="w-full border-slate-200 rounded-xl text-xs bg-slate-50 p-2.5"></textarea>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" @click="adjustmentModalOpen = false" class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100">Cancel</button>
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded-xl text-xs font-bold shadow-sm">Submit Request</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 3: REVIEW REGULARIZATION (APPROVE / REJECT) -->
    <div x-show="reviewModalOpen" x-cloak class="sheet-backdrop fixed inset-0 z-50 overflow-y-auto bg-slate-900/40 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="sheet bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4" @click.away="reviewModalOpen = false">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <h3 class="text-sm font-black text-slate-800">Review Regularization Request</h3>
                <button @click="reviewModalOpen = false" class="text-slate-400 hover:text-slate-600"><i class="ph ph-x text-base"></i></button>
            </div>

            <div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200/80 text-xs space-y-1.5">
                <div>Employee: <strong class="text-slate-800" x-text="reviewForm.emp_name"></strong></div>
                <div>Date: <strong class="text-slate-800" x-text="reviewForm.date"></strong></div>
                <div>Proposed Timings: <strong class="text-slate-800" x-text="reviewForm.clock_in + ' – ' + reviewForm.clock_out"></strong></div>
                <div class="pt-1 text-slate-600 italic" x-text="'Reason: ' + reviewForm.reason"></div>
            </div>

            <form :action="'/attendance/adjustments/' + reviewForm.id + '/review'" method="POST" class="space-y-3.5">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Decision</label>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 cursor-pointer hover:bg-blue-50/50" :class="reviewForm.action === 'Approved' ? 'border-blue-500 bg-blue-50' : ''">
                            <input type="radio" name="action" value="Approved" x-model="reviewForm.action" class="text-blue-600">
                            <span class="text-xs font-bold text-blue-700">Approve</span>
                        </label>

                        <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 cursor-pointer hover:bg-rose-50/50" :class="reviewForm.action === 'Rejected' ? 'border-rose-500 bg-rose-50' : ''">
                            <input type="radio" name="action" value="Rejected" x-model="reviewForm.action" class="text-rose-600">
                            <span class="text-xs font-bold text-rose-700">Reject</span>
                        </label>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Review Remarks</label>
                    <textarea name="review_remarks" x-model="reviewForm.review_remarks" rows="2" placeholder="Optional notes regarding approval/rejection" class="w-full border-slate-200 rounded-xl text-xs bg-slate-50 p-2.5"></textarea>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" @click="reviewModalOpen = false" class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100">Cancel</button>
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded-xl text-xs font-bold shadow-sm">Confirm Decision</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 4: UPLOAD MACHINE CSV -->
    <div x-show="importModalOpen" x-cloak class="sheet-backdrop fixed inset-0 z-50 overflow-y-auto bg-slate-900/40 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="sheet bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl space-y-4" @click.away="importModalOpen = false">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                        <i class="ph ph-file-csv text-lg"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-black text-slate-800">Upload Machine Attendance CSV</h3>
                        <p class="text-[11px] text-slate-400">Import punch logs from biometric devices or timeclock CSVs</p>
                    </div>
                </div>
                <button @click="importModalOpen = false" class="text-slate-400 hover:text-slate-600"><i class="ph ph-x text-base"></i></button>
            </div>

            <div class="flex items-center justify-between bg-slate-50 p-2.5 rounded-xl border border-slate-200">
                <span class="text-xs font-semibold text-slate-600">Need a sample file?</span>
                <div class="flex items-center gap-1.5">
                    <a href="{{ route('attendance.sample_csv', ['format' => 'summary']) }}" class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-white hover:bg-slate-100 text-blue-600 border border-slate-200 shadow-2xs">
                        Daily Summary .CSV
                    </a>
                    <a href="{{ route('attendance.sample_csv', ['format' => 'raw']) }}" class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-white hover:bg-slate-100 text-indigo-600 border border-slate-200 shadow-2xs">
                        Raw Punches .CSV
                    </a>
                </div>
            </div>

            <form action="{{ route('attendance.import') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                @csrf

                <!-- Month & Year Selection for Import -->
                <div class="grid grid-cols-2 gap-3 bg-slate-50 p-3 rounded-xl border border-slate-200/80">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Target Month</label>
                        <select name="target_month" class="w-full border-slate-200 rounded-xl text-xs font-bold bg-white p-2">
                            @foreach(['01'=>'January','02'=>'February','03'=>'March','04'=>'April','05'=>'May','06'=>'June','07'=>'July','08'=>'August','09'=>'September','10'=>'October','11'=>'November','12'=>'December'] as $mNum => $mName)
                                <option value="{{ (int)$mNum }}" {{ (int)$mNum === (int)$month ? 'selected' : '' }}>{{ $mName }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Target Year</label>
                        <select name="target_year" class="w-full border-slate-200 rounded-xl text-xs font-bold bg-white p-2">
                            @for($y = 2024; $y <= 2030; $y++)
                                <option value="{{ $y }}" {{ $y === (int)$year ? 'selected' : '' }}>{{ $y }}</option>
                            @endfor
                        </select>
                    </div>
                </div>

                <div class="border-2 border-dashed border-blue-200 hover:border-blue-500 rounded-2xl p-6 text-center bg-blue-50/20 transition-all">
                    <i class="ph ph-cloud-arrow-up text-3xl text-blue-600 mb-2"></i>
                    <div class="text-xs font-bold text-slate-800">Choose CSV Log / Excel File</div>
                    <div class="text-[10px] text-slate-400 mt-0.5">Supports .xlsx, .xls, .csv, .txt, .dat, .log, .tsv up to 20MB</div>
                    <input type="file" name="csv_file" required accept=".xlsx,.xls,.csv,.txt,.dat,.log,.tsv,text/*,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="mt-3 text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-xl file:border-0 file:text-xs file:font-black file:bg-blue-600 file:text-white hover:file:bg-blue-700 cursor-pointer">
                </div>

                <div class="text-[11px] text-slate-500 bg-slate-50 p-3 rounded-xl border border-slate-200/80 space-y-1">
                    <div class="font-bold text-slate-700">Supported CSV Formats:</div>
                    <p>• <strong>Format A (Summary):</strong> <span class="font-mono text-slate-600">Employee_ID, Date, Clock_In, Clock_Out</span></p>
                    <p>• <strong>Format B (Raw Dumps):</strong> <span class="font-mono text-slate-600">Employee_ID, Timestamp (YYYY-MM-DD HH:MM:SS)</span></p>
                </div>

                <div class="flex items-center justify-end gap-2 pt-1">
                    <button type="button" @click="importModalOpen = false" class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100">Cancel</button>
                    <button type="submit" class="bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 text-white px-5 py-2.5 rounded-xl text-xs font-black shadow-md shadow-blue-500/20">
                        Upload & Sync Attendance
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>

<!-- Individual Employee Timesheet Modal -->
<div id="employeeTimesheetModal" class="sheet-backdrop hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="sheet bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-3xl max-h-[85vh] flex flex-col overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/70">
            <div>
                <h3 id="empModalName" class="text-base font-extrabold text-slate-900">Employee</h3>
                <p id="empModalMeta" class="text-xs text-slate-500 font-semibold mt-0.5"></p>
            </div>
            <button type="button" onclick="closeEmployeeTimesheetModal()" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-200/60">
                <i class="ph ph-x text-lg"></i>
            </button>
        </div>
        <div class="p-4 overflow-y-auto flex-1">
            <table class="w-full text-xs border-collapse">
                <thead>
                    <tr class="bg-slate-50 text-slate-500 uppercase text-[10px] font-extrabold border-b border-slate-200">
                        <th class="py-2 px-3 text-left">Day</th>
                        <th class="py-2 px-3 text-left">Status</th>
                        <th class="py-2 px-3 text-center">Clock In</th>
                        <th class="py-2 px-3 text-center">Clock Out</th>
                        <th class="py-2 px-3 text-right">Hours</th>
                        <th class="py-2 px-3 text-right">OT</th>
                    </tr>
                </thead>
                <tbody id="empModalBody" class="divide-y divide-slate-100"></tbody>
            </table>
        </div>
    </div>
</div>

<script>
function filterMonthlyTimesheet(query) {
    const q = (query || '').trim().toLowerCase();
    document.querySelectorAll('.monthly-timesheet-row').forEach(function (row) {
        const haystack = row.getAttribute('data-search') || '';
        row.style.display = (!q || haystack.includes(q)) ? '' : 'none';
    });
}

function openEmployeeTimesheetModal(btn) {
    const name = btn.getAttribute('data-name') || 'Employee';
    const code = btn.getAttribute('data-code') || '';
    const present = btn.getAttribute('data-present') || 0;
    const late = btn.getAttribute('data-late') || 0;
    const leave = btn.getAttribute('data-leave') || 0;
    const hours = btn.getAttribute('data-hours') || 0;
    const ot = btn.getAttribute('data-ot') || 0;
    const days = JSON.parse(btn.getAttribute('data-days') || '{}');

    document.getElementById('empModalName').textContent = name + (code ? ' (' + code + ')' : '');
    document.getElementById('empModalMeta').textContent =
        'Present: ' + present + '  •  Late: ' + late + '  •  Leave: ' + leave + '  •  Hours: ' + hours + 'h  •  OT: ' + ot + 'h';

    const tbody = document.getElementById('empModalBody');
    tbody.innerHTML = '';

    Object.keys(days).sort((a, b) => Number(a) - Number(b)).forEach(function (dayNum) {
        const d = days[dayNum] || {};
        const status = d.status || '-';
        const clockIn = d.clock_in || '—';
        const clockOut = d.clock_out || '—';
        const hrs = d.hours ? Number(d.hours).toFixed(2) + 'h' : '—';
        const otHrs = d.ot ? Number(d.ot).toFixed(2) + 'h' : '—';

        const badgeClass = d.code === 'P' ? 'bg-emerald-100 text-emerald-800'
            : d.code === 'L' ? 'bg-amber-100 text-amber-800'
            : d.code === 'A' ? 'bg-rose-100 text-rose-700'
            : d.code === 'LV' ? 'bg-purple-100 text-purple-800'
            : d.code === 'H' ? 'bg-blue-100 text-blue-800'
            : 'bg-slate-100 text-slate-600';

        const tr = document.createElement('tr');
        tr.className = 'hover:bg-slate-50/70';
        tr.innerHTML =
            '<td class="py-2 px-3 font-bold text-slate-700">Day ' + dayNum + '</td>' +
            '<td class="py-2 px-3"><span class="px-2 py-0.5 rounded font-bold text-[10px] ' + badgeClass + '">' + status + '</span></td>' +
            '<td class="py-2 px-3 text-center font-mono font-semibold text-slate-800">' + clockIn + '</td>' +
            '<td class="py-2 px-3 text-center font-mono font-semibold text-slate-800">' + clockOut + '</td>' +
            '<td class="py-2 px-3 text-right font-semibold text-slate-700">' + hrs + '</td>' +
            '<td class="py-2 px-3 text-right font-semibold text-indigo-600">' + otHrs + '</td>';
        tbody.appendChild(tr);
    });

    document.getElementById('employeeTimesheetModal').classList.remove('hidden');
}

function closeEmployeeTimesheetModal() {
    document.getElementById('employeeTimesheetModal').classList.add('hidden');
}

// Real-time auto-refresh every 30s when no modal is open
setInterval(() => {
    const modal = document.getElementById('employeeTimesheetModal');
    const isModalOpen = modal && !modal.classList.contains('hidden');
    const isTyping = ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName);
    if (!isModalOpen && !isTyping) {
        window.location.reload();
    }
}, 30000);
</script>
@endsection
