@extends('layouts.app', ['title' => 'Loops HR - Employee Profile Details'])

@section('breadcrumbs')
    <span class="text-slate-300">/</span>
    <a href="{{ route('employee.index') }}" class="text-slate-500 hover:text-blue-600 transition-colors">Employees Directory</a>
    <span class="text-slate-300">/</span>
    <span class="text-blue-600 font-black">{{ $employee->user->name ?? 'Profile Details' }}</span>
@endsection

@php
    $currentRole = session('current_role', Auth::user()?->employee?->system_role ?? 'Super (Admin)');
    $isHrOrAdmin = in_array($currentRole, ['HR Lead', 'Super (Admin)', 'Super Admin']);
    $canChangeStatus = $isHrOrAdmin && Auth::id() !== $employee->user_id;
    $showCompensation = $showCompensation ?? is_compensation_enabled();

    // Calculate profile completion count for personal info
    $infoFields = [
        $employee->employee_id_number ?? null,
        $employee->user->name ?? null,
        $employee->user->username ?? null,
        $employee->company_email ?: ($employee->user->email ?? null),
        $employee->personal_email ?? null,
        $employee->phone_number ?? null,
        $employee->date_of_birth ?? null,
        $employee->gender ?? null,
        $employee->nic_passport ?? null,
        $employee->emergency_contact ?? null,
        $employee->residential_address ?? null,
    ];
    $filledCount = collect($infoFields)->filter(fn($f) => !empty($f) && $f !== 'N/A')->count();
    $totalFields = count($infoFields);
    $completionPct = round(($filledCount / $totalFields) * 100);

    // Calculate joined duration
    $joinedYears = $employee->joined_date ? \Carbon\Carbon::parse($employee->joined_date)->diffInYears(now()) : null;
    $age = $employee->date_of_birth ? \Carbon\Carbon::parse($employee->date_of_birth)->age : null;
    $compEmail = $employee->company_email ?: ($employee->user->email ?? '');
@endphp

@section('header_left')
    <div class="h-5 w-px bg-slate-200 dark:bg-white/10 hidden sm:block shrink-0"></div>
    <div class="flex items-center gap-2 min-w-0">
        <h1 class="text-base sm:text-lg font-bold text-slate-900 dark:text-white tracking-tight leading-none truncate sm:shrink-0">
            {{ $employee->user->name ?? 'Employee Profile' }}
        </h1>
        <span class="text-slate-300 dark:text-slate-600 hidden sm:inline">&bull;</span>
        <span class="text-xs text-slate-500 dark:text-slate-400 font-medium truncate hidden sm:inline">
            {{ $employee->employee_id_number }} &bull; {{ $employee->designation->name ?? 'Staff' }} &bull; <span class="text-blue-600 dark:text-blue-400">{{ $employee->department->name ?? 'General' }}</span>
        </span>
    </div>
@endsection

@section('header_actions')
    @if($isHrOrAdmin || Auth::id() === $employee->user_id)
    <a href="{{ route('employee.edit', $employee->id) }}" aria-label="Edit Profile" title="Edit Profile" class="inline-flex items-center gap-1.5 px-2.5 sm:px-4 py-1.5 bg-[#0071E3] hover:bg-[#0077ED] active:scale-95 text-white rounded-lg text-xs font-semibold shadow-sm shadow-blue-500/25 transition-all cursor-pointer">
        <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
        <span class="hidden sm:inline">Edit Profile</span>
    </a>
    @endif
    @if($canChangeStatus)
        @if($employee->isResigned())
            <form method="POST" action="{{ route('employee.reactivate', $employee->id) }}" class="inline"
                  onsubmit="return confirm('Reactivate {{ addslashes($employee->user->name ?? 'this employee') }}? They will be able to sign in again.')">
                @csrf
                <button class="inline-flex items-center gap-1.5 px-2.5 sm:px-4 py-1.5 border border-emerald-300 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-950/40 rounded-lg text-xs font-semibold transition-all cursor-pointer" title="Reactivate" aria-label="Reactivate">
                    <i data-lucide="user-check" class="w-3.5 h-3.5"></i>
                    <span class="hidden sm:inline">Reactivate</span>
                </button>
            </form>
        @else
            <button type="button" x-data @click="$dispatch('open-resign')"
                    class="inline-flex items-center gap-1.5 px-2.5 sm:px-4 py-1.5 border border-rose-200 dark:border-rose-900 text-rose-700 dark:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-950/40 rounded-lg text-xs font-semibold transition-all cursor-pointer" title="Mark as resigned" aria-label="Mark as resigned">
                <i data-lucide="user-x" class="w-3.5 h-3.5"></i>
                <span class="hidden sm:inline">Mark as resigned</span>
            </button>
        @endif
    @endif
@endsection

@section('content')
<div class="w-full space-y-5 pb-12">

    @if($employee->isResigned())
        <div class="p-3.5 rounded-2xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-900 text-rose-800 dark:text-rose-300 text-xs font-semibold flex items-start gap-2">
            <i data-lucide="user-x" class="w-4 h-4 shrink-0 mt-0.5"></i>
            <div>
                <div class="font-bold">Resigned{{ $employee->resigned_on ? ' — last working day ' . \Carbon\Carbon::parse($employee->resigned_on)->format('j M Y') : '' }}</div>
                @if($employee->resignation_reason)<div class="mt-0.5 font-medium">{{ $employee->resignation_reason }}</div>@endif
                <div class="mt-0.5 font-medium opacity-80">All records are kept. This person can't sign in and is hidden from the everyday employee and attendance lists.</div>
            </div>
        </div>
    @endif

    <!-- MAIN 2-COLUMN GRID (Matching Screenshot One) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">

        <!-- ============================================== -->
        <!-- LEFT COLUMN: Personal & Employment Details (7) -->
        <!-- ============================================== -->
        <div class="lg:col-span-7 space-y-5">

            <!-- CARD 1: Personal & Contact Details -->
            <div class="bg-white dark:bg-[#111827] rounded-2xl border border-slate-200/90 dark:border-white/[0.08] p-5 shadow-sm space-y-4 transition-colors">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-white/[0.06] pb-3">
                    <div class="flex items-center gap-3">
                        <img src="{{ $employee->profile_picture ? asset($employee->profile_picture) : ('https://ui-avatars.com/api/?name=' . urlencode($employee->user->name ?? 'Employee') . '&background=0D8ABC&color=fff&size=128') }}"
                             alt="{{ $employee->user->name ?? 'Employee' }}"
                             class="w-11 h-11 rounded-xl object-cover border border-slate-200 dark:border-white/15 shrink-0 shadow-sm">
                        <div>
                            <h3 class="text-xs font-bold text-slate-900 dark:text-white uppercase tracking-wider">Personal & Contact Details</h3>
                        </div>
                    </div>

                    <!-- Profile Completion Progress -->
                    <div class="flex items-center gap-2 bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700 px-2.5 py-1 rounded-full text-[10px]">
                        <span class="text-slate-500 dark:text-slate-400 font-medium">Profile Info</span>
                        <div class="w-12 h-1.5 bg-slate-200 dark:bg-slate-700 rounded-full overflow-hidden">
                            <div class="bg-amber-500 h-full rounded-full transition-all" style="width: {{ $completionPct }}%;"></div>
                        </div>
                        <span class="font-bold text-slate-700 dark:text-slate-300 tabular-nums">{{ $filledCount }}/{{ $totalFields }}</span>
                    </div>
                </div>

                <!-- 3-Column Info Grid -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-y-4 gap-x-6 pt-1 text-xs font-semibold">
                    <!-- Row 1: Full Name, Username, Phone Number -->
                    <div>
                        <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">Full Name</span>
                        @if(!empty($employee->user->name))
                            <span class="font-bold text-slate-900 dark:text-white text-xs block truncate" title="{{ $employee->user->name }}">{{ $employee->user->name }}</span>
                        @else
                            <span class="text-slate-400 dark:text-slate-500 italic font-normal">Not provided</span>
                        @endif
                    </div>

                    <div>
                        <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">Username</span>
                        @if(!empty($employee->user->username))
                            <span class="font-bold text-blue-600 dark:text-blue-400 font-mono text-xs">@<span>{{ $employee->user->username }}</span></span>
                        @else
                            <span class="text-slate-400 dark:text-slate-500 italic font-normal">Not provided</span>
                        @endif
                    </div>

                    <!-- Row 2: Personal Email, Phone Number -->
                    <div>
                        <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">Personal Email</span>
                        @if(!empty($employee->personal_email) && $employee->personal_email !== 'N/A')
                            <span class="font-bold text-slate-900 dark:text-white text-xs truncate block" title="{{ $employee->personal_email }}">{{ $employee->personal_email }}</span>
                        @else
                            <span class="text-slate-400 dark:text-slate-500 italic font-normal">Not provided</span>
                        @endif
                    </div>

                    <div>
                        <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">Phone Number</span>
                        @if(!empty($employee->phone_number) && $employee->phone_number !== 'N/A')
                            <span class="font-bold text-slate-900 dark:text-white text-xs">{{ $employee->phone_number }}</span>
                        @else
                            <span class="text-slate-400 dark:text-slate-500 italic font-normal">Not provided</span>
                        @endif
                    </div>

                    <div class="col-span-full">
                        <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">Current Residential Address</span>
                        @if(!empty($employee->residential_address))
                            <span class="font-bold text-slate-900 dark:text-white text-xs whitespace-pre-line break-words">{{ $employee->residential_address }}</span>
                        @else
                            <span class="text-slate-400 dark:text-slate-500 italic font-normal">Not provided</span>
                        @endif
                    </div>

                    <!-- Row 3: Date of Birth, Gender, NIC / Passport -->
                    <div>
                        <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">Date of Birth</span>
                        @if(!empty($employee->date_of_birth))
                            <div class="flex items-center gap-1.5 font-bold text-slate-900 dark:text-white text-xs">
                                <span>{{ \Carbon\Carbon::parse($employee->date_of_birth)->format('d M Y') }}</span>
                                @if($age !== null)
                                    <span class="text-[10px] font-bold px-1.5 py-0.2 rounded bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-slate-700">
                                        {{ $age }} yrs
                                    </span>
                                @endif
                            </div>
                        @else
                            <span class="text-slate-400 dark:text-slate-500 italic font-normal">Not provided</span>
                        @endif
                    </div>

                    <div>
                        <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">Gender</span>
                        @if(!empty($employee->gender) && $employee->gender !== 'N/A')
                            <span class="font-bold text-slate-900 dark:text-white text-xs">{{ $employee->gender }}</span>
                        @else
                            <span class="text-slate-400 dark:text-slate-500 italic font-normal">Not provided</span>
                        @endif
                    </div>

                    <div>
                        <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">NIC / Passport</span>
                        @if(!empty($employee->nic_passport) && $employee->nic_passport !== 'N/A')
                            <span class="font-bold text-slate-900 dark:text-white text-xs font-mono">{{ $employee->nic_passport }}</span>
                        @else
                            <span class="text-slate-400 dark:text-slate-500 italic font-normal">Not provided</span>
                        @endif
                    </div>

                    <!-- Row 4: Emergency Contact & Address -->
                    <div class="sm:col-span-2">
                        <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">Emergency Contact</span>
                        @if(!empty($employee->emergency_contact) && $employee->emergency_contact !== 'N/A')
                            <span class="font-bold text-slate-900 dark:text-white text-xs flex items-center gap-1.5">
                                <i data-lucide="phone-call" class="w-3.5 h-3.5 text-rose-500 shrink-0"></i>
                                <span>{{ $employee->emergency_contact }}</span>
                            </span>
                        @else
                            <span class="text-slate-400 dark:text-slate-500 italic font-normal">Not provided</span>
                        @endif
                    </div>

                    @if(!empty($employee->residential_address) || !empty($employee->permanent_address))
                    <div>
                        <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">Address</span>
                        <span class="font-bold text-slate-900 dark:text-white text-xs truncate block" title="{{ $employee->residential_address ?: $employee->permanent_address }}">
                            {{ $employee->residential_address ?: $employee->permanent_address }}
                        </span>
                    </div>
                    @endif
                </div>
            </div>

            <!-- CARD 2: Employment & Role Details -->
            <div class="bg-white dark:bg-[#111827] rounded-2xl border border-slate-200/90 dark:border-white/[0.08] p-5 shadow-sm space-y-4 transition-colors">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-white/[0.06] pb-3">
                    <div class="flex items-center gap-2.5">
                        <div class="w-7 h-7 rounded-lg bg-indigo-50 text-indigo-600 dark:bg-indigo-500/15 dark:text-indigo-400 border border-indigo-200/60 dark:border-indigo-500/30 flex items-center justify-center shrink-0">
                            <i data-lucide="briefcase" class="w-4 h-4"></i>
                        </div>
                        <div>
                            <h3 class="text-xs font-bold text-slate-900 dark:text-white uppercase tracking-wider">Employment & Role Details</h3>
                        </div>
                    </div>
                </div>

                <div class="space-y-4 pt-1 text-xs font-semibold">
                    <!-- Top row: Employee ID, Company Email, System Access Role -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-y-4 gap-x-6">
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">Employee ID</span>
                            @if(!empty($employee->employee_id_number))
                                <span class="font-bold text-slate-900 dark:text-white text-xs block font-mono">{{ $employee->employee_id_number }}</span>
                            @else
                                <span class="text-slate-400 dark:text-slate-500 italic font-normal">Not assigned</span>
                            @endif
                        </div>
                        <div x-data="{ copied: false }">
                            <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">Company Email</span>
                            @if(!empty($compEmail))
                                <span class="inline-flex items-center gap-1 font-bold text-blue-600 dark:text-blue-400 text-xs cursor-pointer hover:underline"
                                      @click="navigator.clipboard.writeText('{{ $compEmail }}'); copied = true; setTimeout(() => copied = false, 2000)">
                                    <span class="truncate max-w-[150px]">{{ $compEmail }}</span>
                                    <i data-lucide="copy" class="w-3 h-3 text-slate-400 shrink-0" x-show="!copied"></i>
                                    <i data-lucide="check" class="w-3 h-3 text-emerald-500 shrink-0" x-show="copied" x-cloak></i>
                                </span>
                            @else
                                <span class="text-slate-400 dark:text-slate-500 italic font-normal">Not provided</span>
                            @endif
                        </div>
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">System Access Role</span>
                            <span class="font-bold text-purple-600 dark:text-purple-400">{{ $employee->system_role ?? 'Employee' }}</span>
                        </div>
                    </div>

                    <!-- Next row: Department, Designation -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-y-4 gap-x-6">
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">Department</span>
                            <span class="font-bold text-slate-900 dark:text-white">{{ $employee->department->name ?? 'General' }}</span>
                        </div>
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">Current Designation</span>
                            <span class="font-bold text-blue-600 dark:text-blue-400">{{ $employee->designation->name ?? 'Staff' }}</span>
                        </div>
                        <div></div>
                    </div>

                    <!-- Middle 3 cols -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-y-4 gap-x-6">
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">Job Category</span>
                            <span class="font-bold text-slate-900 dark:text-white">
                                {{ $employee->job_category ?? 'Full Time' }}
                                @if($employee->staff_category)
                                    <span class="text-slate-500 font-semibold text-[11px]">({{ $employee->staff_category }})</span>
                                @endif
                            </span>
                        </div>
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">Joined Date</span>
                            <span class="font-bold text-slate-900 dark:text-white">
                                {{ $employee->joined_date ? \Carbon\Carbon::parse($employee->joined_date)->format('d M Y') : 'N/A' }}
                            </span>
                        </div>
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">Reporting Person</span>
                            @php
                                $teamRow = \Illuminate\Support\Facades\DB::table('department_team_members')
                                    ->join('department_teams', 'department_teams.id', '=', 'department_team_members.department_team_id')
                                    ->where('department_team_members.employee_id', $employee->id)
                                    ->whereNotNull('department_teams.manager_employee_id')
                                    ->select('department_teams.manager_employee_id', 'department_teams.name as team_name')
                                    ->first();
                                $teamManager = $teamRow ? \Modules\Employee\Models\Employee::with('user')->find($teamRow->manager_employee_id) : null;
                                $reportingDisplay = $teamManager?->user?->name ?? ($employee->reportingPerson->user->name ?? 'None (Top Manager)');
                            @endphp
                            <span class="font-bold text-blue-600 dark:text-blue-400 block">
                                {{ $reportingDisplay }}
                                @if($teamManager && $teamRow)
                                    <span class="text-[10px] font-semibold text-slate-400">({{ $teamRow->team_name }})</span>
                                @endif
                            </span>
                        </div>
                    </div>

                    <!-- Additional Row: HOD, Past Designations, Promotion Track -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-y-4 gap-x-6">
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">Head of Department (HOD)</span>
                            <span class="font-bold text-indigo-600 dark:text-indigo-400 block truncate">
                                {{ $employee->department?->hod_name ?: ($employee->hod->user->name ?? 'Not assigned') }}
                            </span>
                        </div>
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">Past Designations</span>
                            @php
                                $pastRoles = collect($employee->working_experience_list ?? [])->filter(fn($r) => !empty($r['designation']));
                            @endphp
                            @if($pastRoles->isNotEmpty())
                                <div class="relative inline-block w-full" x-data="{ open: false }" @click.away="open = false">
                                    <button type="button" @click="open = !open" 
                                            class="font-bold text-slate-900 dark:text-white flex items-center gap-1.5 hover:text-blue-600 dark:hover:text-blue-400 transition-colors cursor-pointer group text-left">
                                        <span class="truncate">{{ $pastRoles->first()['designation'] }}</span>
                                        @if($pastRoles->count() > 1)
                                            <span class="text-[9px] font-bold px-1.5 py-0.2 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700 shrink-0">+{{ $pastRoles->count() - 1 }}</span>
                                        @endif
                                        <i data-lucide="chevron-down" class="w-3.5 h-3.5 text-slate-400 group-hover:text-blue-600 transition-transform duration-200 shrink-0 ml-1" :class="open ? 'rotate-180' : ''"></i>
                                    </button>
                                    <div x-show="open" x-cloak class="absolute left-0 top-full mt-1.5 w-64 bg-white dark:bg-[#152038] border border-slate-200/90 dark:border-slate-700 rounded-xl shadow-xl z-30 p-2 space-y-1 text-xs">
                                        <div class="text-[10px] font-black uppercase text-slate-400 px-2 py-1 border-b border-slate-100 dark:border-slate-800">Past Designations ({{ $pastRoles->count() }})</div>
                                        <div class="max-h-48 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800/60">
                                            @foreach($pastRoles as $role)
                                                <div class="p-2 space-y-0.5">
                                                    <div class="font-bold text-slate-900 dark:text-white text-xs">{{ $role['designation'] }}</div>
                                                    <div class="flex items-center justify-between text-[10px] text-slate-400">
                                                        <span>{{ $role['company'] ?? 'Previous Employer' }}</span>
                                                        @if(!empty($role['duration']))
                                                            <span class="font-semibold text-slate-500">{{ $role['duration'] }}</span>
                                                        @endif
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            @else
                                <span class="font-medium text-slate-400 dark:text-slate-500 italic">None Recorded</span>
                            @endif
                        </div>
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">Promotion Track</span>
                            @if(!empty($employee->promotion_designation))
                                <span class="font-bold text-emerald-600 dark:text-emerald-400 block truncate" title="Promoted to {{ $employee->promotion_designation }}">
                                    {{ $employee->promotion_designation }}
                                </span>
                            @else
                                <span class="font-medium text-slate-400 dark:text-slate-500 italic">Active Role Only</span>
                            @endif
                        </div>
                    </div>

                    @if(!empty($employee->promotion_designation))
                        <div class="p-3 bg-emerald-50/70 dark:bg-emerald-950/30 rounded-xl border border-emerald-200/70 dark:border-emerald-800/50 flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span>
                            <span class="text-[11px] font-bold text-emerald-800 dark:text-emerald-300">
                                Promotion Tracked: <span class="font-black">{{ $employee->promotion_designation }}</span>
                                @if($employee->promotion_date)
                                    <span class="font-normal text-slate-500 dark:text-slate-400">effective {{ \Carbon\Carbon::parse($employee->promotion_date)->format('d M Y') }}</span>
                                @endif
                            </span>
                        </div>
                    @endif

                    <!-- Statutory & Payment Terms (4 cols across) -->
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-y-3 gap-x-4 pt-3 border-t border-slate-100 dark:border-white/[0.06]">
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">EPF Registration No.</span>
                            @if(!empty($employee->epf_registration_no) && $employee->epf_registration_no !== 'N/A')
                                <span class="font-bold text-slate-900 dark:text-white">{{ $employee->epf_registration_no }}</span>
                            @else
                                <span class="text-slate-400 dark:text-slate-500 italic font-normal">Not provided</span>
                            @endif
                        </div>
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">ETF Registration No.</span>
                            @if(!empty($employee->etf_registration_no) && $employee->etf_registration_no !== 'N/A')
                                <span class="font-bold text-slate-900 dark:text-white">{{ $employee->etf_registration_no }}</span>
                            @else
                                <span class="text-slate-400 dark:text-slate-500 italic font-normal">Not provided</span>
                            @endif
                        </div>
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">Cost Center</span>
                            <span class="font-bold text-slate-900 dark:text-white">
                                {{ $employee->cost_classification ? ($employee->cost_classification . ' (' . ($employee->cost_classification == 'Direct' ? 'Cost of Sales' : 'Administrative') . ')') : 'Direct (Cost of Sales)' }}
                            </span>
                        </div>
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider block mb-0.5">Payment Method</span>
                            <span class="font-bold text-slate-900 dark:text-white">{{ $employee->payment_method ?? 'Bank Transfer' }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Direct Subordinates (if any) -->
            @if($employee->subordinates && $employee->subordinates->count() > 0)
                <div class="bg-white dark:bg-[#111827] rounded-2xl border border-slate-200/90 dark:border-white/[0.08] p-5 shadow-sm space-y-3 transition-colors">
                    <div class="flex items-center justify-between border-b border-slate-100 dark:border-white/[0.06] pb-3">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-900 dark:text-white flex items-center gap-1.5">
                            <i data-lucide="users" class="w-4 h-4 text-blue-600 dark:text-blue-400"></i> Direct Team ({{ $employee->subordinates->count() }})
                        </span>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2.5">
                        @foreach($employee->subordinates as $sub)
                            <a href="{{ route('employee.show', $sub->id) }}" class="flex items-center gap-2.5 p-2 bg-slate-50/80 dark:bg-slate-800/40 hover:bg-blue-50/80 dark:hover:bg-blue-950/40 rounded-xl border border-slate-200/80 dark:border-white/[0.06] transition-all group">
                                <img src="{{ $sub->profile_picture ? asset($sub->profile_picture) : ('https://ui-avatars.com/api/?name=' . urlencode($sub->user->name ?? 'Employee') . '&background=0D8ABC&color=fff') }}" class="w-8 h-8 rounded-full object-cover shrink-0" alt="Avatar">
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-slate-900 dark:text-white group-hover:text-blue-600 dark:group-hover:text-blue-400 truncate">{{ $sub->user->name ?? 'Subordinate' }}</div>
                                    <div class="text-[10px] text-slate-400 truncate">{{ $sub->designation->name ?? $sub->department->name ?? 'Staff' }}</div>
                                </div>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

        </div>

        <!-- ============================================== -->
        <!-- RIGHT COLUMN: Financial & Education (5)       -->
        <!-- ============================================== -->
        <div class="lg:col-span-5 space-y-5">

            <!-- CARD 3: Financial & Bank Details -->
            <div x-data="{ copied: false }" class="bg-white dark:bg-[#111827] rounded-2xl border border-slate-200/90 dark:border-white/[0.08] p-5 shadow-sm space-y-4 transition-colors">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-white/[0.06] pb-3">
                    <div class="flex items-center gap-2.5">
                        <div class="w-7 h-7 rounded-lg bg-amber-50 text-amber-600 dark:bg-amber-500/15 dark:text-amber-400 border border-amber-200/60 dark:border-amber-500/30 flex items-center justify-center shrink-0">
                            <i data-lucide="landmark" class="w-4 h-4"></i>
                        </div>
                        <div>
                            <h3 class="text-xs font-bold text-slate-900 dark:text-white uppercase tracking-wider">Financial & Bank Details</h3>
                        </div>
                    </div>

                    <!-- Payment Mode Badge -->
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800 flex items-center gap-1">
                        <i data-lucide="check-circle" class="w-3 h-3 text-emerald-500"></i>
                        <span>{{ $employee->payment_method ?? 'Bank Transfer' }}</span>
                    </span>
                </div>

                <!-- Structured Bank Details -->
                <div class="space-y-1 text-xs divide-y divide-slate-100 dark:divide-slate-800/80">
                    <div class="flex items-center justify-between py-2">
                        <span class="text-slate-400 dark:text-slate-500 font-medium text-[11px]">Account Holder</span>
                        <span class="font-bold text-slate-800 dark:text-slate-200">
                            {{ $employee->account_holder_name ?: ($employee->user->name ?? 'Not provided') }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between py-2">
                        <span class="text-slate-400 dark:text-slate-500 font-medium text-[11px]">Bank</span>
                        @if(!empty($employee->bank_name))
                            <span class="font-bold text-slate-800 dark:text-slate-200">
                                {{ $employee->bank_name }}
                            </span>
                        @else
                            <span class="text-slate-400 dark:text-slate-500 italic font-normal">Not provided</span>
                        @endif
                    </div>
                    <div class="flex items-center justify-between py-2">
                        <span class="text-slate-400 dark:text-slate-500 font-medium text-[11px]">Account Number</span>
                        <div class="flex items-center gap-1.5">
                            @if(!empty($employee->account_number))
                                <span class="font-mono font-bold text-slate-900 dark:text-white tabular-nums tracking-wide">
                                    {{ $employee->account_number }}
                                </span>
                                <button type="button" @click="navigator.clipboard.writeText('{{ $employee->account_number }}'); copied = true; setTimeout(() => copied = false, 2000)" class="p-1 rounded hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 transition-colors cursor-pointer" title="Copy account number">
                                    <i data-lucide="copy" class="w-3.5 h-3.5" x-show="!copied"></i>
                                    <i data-lucide="check" class="w-3.5 h-3.5 text-emerald-500" x-show="copied" x-cloak></i>
                                </button>
                            @else
                                <span class="text-slate-400 dark:text-slate-500 italic font-normal">Not provided</span>
                            @endif
                        </div>
                    </div>
                    <div class="flex items-center justify-between py-2">
                        <span class="text-slate-400 dark:text-slate-500 font-medium text-[11px]">Branch & Code</span>
                        @if(!empty($employee->bank_branch))
                            <span class="font-bold text-slate-800 dark:text-slate-200">
                                {{ $employee->bank_branch }} 
                                @if(!empty($employee->branch_code))
                                    <span class="text-slate-400 font-normal">(Code: {{ $employee->branch_code }})</span>
                                @endif
                            </span>
                        @else
                            <span class="text-slate-400 dark:text-slate-500 italic font-normal">Not provided</span>
                        @endif
                    </div>
                </div>
            </div>

            <!-- CARD 4: Education & Experience -->
            <div class="bg-white dark:bg-[#111827] rounded-2xl border border-slate-200/90 dark:border-white/[0.08] p-5 shadow-sm space-y-4 transition-colors">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-white/[0.06] pb-3">
                    <div class="flex items-center gap-2.5">
                        <div class="w-7 h-7 rounded-lg bg-emerald-50 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-400 border border-emerald-200/60 dark:border-emerald-500/30 flex items-center justify-center shrink-0">
                            <i data-lucide="graduation-cap" class="w-4 h-4"></i>
                        </div>
                        <div>
                            <h3 class="text-xs font-bold text-slate-900 dark:text-white uppercase tracking-wider">Education & Experience</h3>
                        </div>
                    </div>
                    @if($isHrOrAdmin || Auth::id() === $employee->user_id)
                        <a href="{{ route('employee.edit', $employee->id) }}" class="px-2.5 py-1 text-[11px] font-bold rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700 shrink-0 transition-colors flex items-center gap-1">
                            <i data-lucide="plus" class="w-3 h-3"></i> Add / Edit
                        </a>
                    @endif
                </div>

                <div class="space-y-4">
                    <!-- Higher Education Section -->
                    <div>
                        <div class="flex items-center gap-1.5 mb-2">
                            <i data-lucide="award" class="w-3.5 h-3.5 text-blue-600 dark:text-blue-400"></i>
                            <h4 class="text-[11px] font-black uppercase tracking-wider text-slate-700 dark:text-slate-300">Higher Education</h4>
                        </div>
                        @php
                            $validEdu = collect($employee->higher_education_list ?? [])->filter(fn($e) => !empty($e['qualification']) || !empty($e['institute']));
                        @endphp
                        @if($validEdu->isNotEmpty())
                            <div class="space-y-2">
                                @foreach($validEdu as $edu)
                                    <div class="p-3 bg-slate-50/80 dark:bg-slate-800/40 rounded-xl border border-slate-200/80 dark:border-white/[0.06] text-xs space-y-1">
                                        <div class="flex items-start justify-between gap-2">
                                            <span class="font-bold text-slate-900 dark:text-white">{{ $edu['qualification'] ?: 'Qualification' }}</span>
                                            @if(!empty($edu['duration']))
                                                <span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300 border border-blue-200/60 dark:border-blue-800/40 shrink-0">
                                                    {{ $edu['duration'] }}
                                                </span>
                                            @endif
                                        </div>
                                        <div class="text-[11px] text-slate-500 dark:text-slate-400 flex items-center gap-2 flex-wrap">
                                            @if(!empty($edu['institute']))
                                                <span>{{ $edu['institute'] }}</span>
                                            @endif
                                            @if(!empty($edu['country']))
                                                <span class="inline-flex items-center gap-1 text-slate-400">
                                                    &bull; {{ $edu['country'] }}
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="p-3 bg-slate-50/50 dark:bg-slate-800/30 rounded-xl border border-dashed border-slate-200 dark:border-slate-800 text-[11px] text-slate-400 dark:text-slate-500 italic">
                                No higher education records provided.
                            </div>
                        @endif
                    </div>

                    <!-- Past Working Experience Section -->
                    <div>
                        <div class="flex items-center gap-1.5 mb-2">
                            <i data-lucide="briefcase" class="w-3.5 h-3.5 text-purple-600 dark:text-purple-400"></i>
                            <h4 class="text-[11px] font-black uppercase tracking-wider text-slate-700 dark:text-slate-300">Past Working Experience</h4>
                        </div>
                        @php
                            $validExp = collect($employee->working_experience_list ?? [])->filter(fn($x) => !empty($x['designation']) || !empty($x['company']));
                        @endphp
                        @if($validExp->isNotEmpty())
                            <div class="space-y-2">
                                @foreach($validExp as $exp)
                                    <div class="p-3 bg-slate-50/80 dark:bg-slate-800/40 rounded-xl border border-slate-200/80 dark:border-white/[0.06] text-xs space-y-1">
                                        <div class="flex items-start justify-between gap-2">
                                            <span class="font-bold text-slate-900 dark:text-white">{{ $exp['designation'] ?: 'Role' }}</span>
                                            @if(!empty($exp['duration']))
                                                <span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-purple-50 dark:bg-purple-950/40 text-purple-700 dark:text-purple-300 border border-purple-200/60 dark:border-purple-800/40 shrink-0">
                                                    {{ $exp['duration'] }}
                                                </span>
                                            @endif
                                        </div>
                                        @if(!empty($exp['company']))
                                            <div class="text-[11px] text-slate-500 dark:text-slate-400">
                                                {{ $exp['company'] }}
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="p-3 bg-slate-50/50 dark:bg-slate-800/30 rounded-xl border border-dashed border-slate-200 dark:border-slate-800 text-[11px] text-slate-400 dark:text-slate-500 italic">
                                No working experience records provided.
                            </div>
                        @endif
                    </div>
                </div>
            </div>

        </div>

    </div>

    <!-- ============================================== -->
    <!-- OPTIONAL FULL-WIDTH SECTIONS BELOW             -->
    <!-- ============================================== -->

    <!-- COMPENSATION & STATUTORY PAYROLL (When authorized) -->
    @if($showCompensation && ($isHrOrAdmin || Auth::id() === $employee->user_id))
    <div class="bg-white dark:bg-[#111827] rounded-2xl border border-slate-200/90 dark:border-white/[0.08] p-5 sm:p-6 shadow-sm space-y-5 transition-colors">
        <div class="flex items-center justify-between border-b border-slate-100 dark:border-white/[0.06] pb-3">
            <div class="flex items-center gap-2.5">
                <div class="w-7 h-7 rounded-lg bg-emerald-50 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-400 border border-emerald-200/60 dark:border-emerald-500/30 flex items-center justify-center shrink-0">
                    <i data-lucide="coins" class="w-4 h-4"></i>
                </div>
                <div>
                    <h3 class="text-xs font-bold text-slate-900 dark:text-white uppercase tracking-wider">Compensation & Statutory Payroll</h3>
                </div>
            </div>
            <div class="flex items-center gap-3 text-xs font-bold">
                <span class="text-slate-500">Gross: <strong class="text-slate-900 dark:text-white">Rs. {{ number_format($employee->gross_salary, 2) }}</strong></span>
                <span class="text-emerald-600 dark:text-emerald-400">Net: Rs. {{ number_format($employee->net_take_home, 2) }}</span>
            </div>
        </div>

        <!-- 1. Base Pay Architecture -->
        <div class="space-y-2">
            <div class="flex items-center justify-between text-xs font-semibold">
                <span class="text-[11px] font-black uppercase tracking-wider text-blue-700 dark:text-blue-400">
                    1. Base Pay Architecture (EPF Liable Base)
                </span>
                <span class="text-[11px] font-extrabold text-blue-700 dark:text-blue-400">Total Base: Rs. {{ number_format($employee->total_base_pay, 2) }}</span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs font-bold">
                <div class="bg-slate-50/80 dark:bg-slate-800/40 p-3 rounded-xl border border-slate-200/80 dark:border-white/[0.06]">
                    <span class="text-[10px] text-slate-400 dark:text-slate-500 block">Basic Salary</span>
                    <span class="text-slate-900 dark:text-white">Rs. {{ number_format($employee->basic_salary, 2) }}</span>
                </div>
                <div class="bg-slate-50/80 dark:bg-slate-800/40 p-3 rounded-xl border border-slate-200/80 dark:border-white/[0.06]">
                    <span class="text-[10px] text-slate-400 dark:text-slate-500 block">Increments (Basic)</span>
                    <span class="text-slate-900 dark:text-white">Rs. {{ number_format($employee->increments_basic ?: 0, 2) }}</span>
                </div>
                <div class="bg-slate-50/80 dark:bg-slate-800/40 p-3 rounded-xl border border-slate-200/80 dark:border-white/[0.06]">
                    <span class="text-[10px] text-slate-400 dark:text-slate-500 block">Budget Allowance</span>
                    <span class="text-slate-900 dark:text-white">Rs. {{ number_format($employee->budget_allowance ?: 0, 2) }}</span>
                </div>
            </div>
        </div>

        <!-- 2. Fixed Allowances Architecture -->
        <div class="space-y-2 pt-2 border-t border-slate-100 dark:border-white/[0.06]">
            <div class="flex items-center justify-between text-xs font-semibold">
                <span class="text-[11px] font-black uppercase tracking-wider text-indigo-700 dark:text-indigo-400">
                    2. Fixed Allowances Architecture
                </span>
                <span class="text-[11px] font-extrabold text-indigo-700 dark:text-indigo-400">Total Fixed: Rs. {{ number_format($employee->total_fixed_allowance + ($employee->other_allowance ?: 0), 2) }}</span>
            </div>

            @if($employee->employeeAllowances && $employee->employeeAllowances->count() > 0)
                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2.5">
                    @foreach($employee->employeeAllowances as $allowance)
                        <div class="p-2.5 bg-slate-50/80 dark:bg-slate-800/40 rounded-xl border border-slate-200/80 dark:border-white/[0.06] flex items-center justify-between text-xs">
                            <div class="min-w-0 pr-2">
                                <span class="font-bold text-slate-800 dark:text-slate-200 truncate block text-[11px]">{{ $allowance->allowanceType->name ?? 'Allowance' }}</span>
                                <span class="text-[9px] font-extrabold {{ $allowance->allowanceType?->is_epf_liable ? 'text-blue-600 dark:text-blue-400' : 'text-slate-400' }}">
                                    {{ $allowance->allowanceType?->is_epf_liable ? 'EPF Liable' : 'Non-EPF' }}
                                </span>
                            </div>
                            <span class="font-black text-slate-900 dark:text-white shrink-0">Rs. {{ number_format($allowance->amount, 2) }}</span>
                        </div>
                    @endforeach
                    @if($employee->other_allowance > 0)
                        <div class="p-2.5 bg-slate-50/80 dark:bg-slate-800/40 rounded-xl border border-slate-200/80 dark:border-white/[0.06] flex items-center justify-between text-xs">
                            <div class="min-w-0 pr-2">
                                <span class="font-bold text-slate-800 dark:text-slate-200 truncate block text-[11px]">Other Allowance</span>
                                <span class="text-[9px] font-extrabold text-slate-400">Non-EPF</span>
                            </div>
                            <span class="font-black text-slate-900 dark:text-white shrink-0">Rs. {{ number_format($employee->other_allowance, 2) }}</span>
                        </div>
                    @endif
                </div>
            @else
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs font-bold">
                    <div class="bg-slate-50/80 dark:bg-slate-800/40 p-3 rounded-xl border border-slate-200/80 dark:border-white/[0.06]">
                        <span class="text-[10px] text-slate-400 dark:text-slate-500 block">Fixed Recurring Allowance</span>
                        <span class="text-slate-900 dark:text-white">Rs. {{ number_format($employee->fixed_allowance, 2) }}</span>
                    </div>
                    <div class="bg-slate-50/80 dark:bg-slate-800/40 p-3 rounded-xl border border-slate-200/80 dark:border-white/[0.06]">
                        <span class="text-[10px] text-slate-400 dark:text-slate-500 block">Other Allowance</span>
                        <span class="text-slate-900 dark:text-white">Rs. {{ number_format($employee->other_allowance, 2) }}</span>
                    </div>
                </div>
            @endif
        </div>

        <!-- 3. Statutory Deductions -->
        <div class="space-y-2 pt-2 border-t border-slate-100 dark:border-white/[0.06]">
            <span class="text-[11px] font-black uppercase tracking-wider text-emerald-700 dark:text-emerald-400 block">
                3. Statutory Contributions & Taxes
            </span>
            <div class="bg-blue-50/40 dark:bg-blue-950/20 p-4 rounded-xl border border-blue-100 dark:border-blue-900/40 grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs font-bold">
                <div>
                    <span class="text-[10px] text-slate-400 dark:text-slate-500 block">EPF (Employee 8%)</span>
                    <span class="text-rose-600 dark:text-rose-400 font-black">- Rs. {{ number_format($employee->epf_employee, 2) }}</span>
                </div>
                <div>
                    <span class="text-[10px] text-slate-400 dark:text-slate-500 block">EPF (Employer 12%)</span>
                    <span class="text-blue-600 dark:text-blue-400 font-black">Rs. {{ number_format($employee->epf_employer, 2) }}</span>
                </div>
                <div>
                    <span class="text-[10px] text-slate-400 dark:text-slate-500 block">ETF (Employer 3%)</span>
                    <span class="text-blue-600 dark:text-blue-400 font-black">Rs. {{ number_format($employee->etf_employer, 2) }}</span>
                </div>
                <div>
                    <span class="text-[10px] text-slate-400 dark:text-slate-500 block">APIT / Income Tax</span>
                    <span class="text-slate-900 dark:text-white font-black">- Rs. {{ number_format($employee->apit_tax ?: 0, 2) }}</span>
                </div>
            </div>
        </div>
    </div>
    @endif

    @if($canChangeStatus && !$employee->isResigned())
        <div x-data="{ open: {{ $errors->has('resigned_on') ? 'true' : 'false' }} }" @open-resign.window="open = true" @keydown.escape.window="open = false">
            <div x-show="open" x-cloak class="sheet-backdrop fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4" @click.self="open = false">
                <form method="POST" action="{{ route('employee.resign', $employee->id) }}" class="sheet bg-white dark:bg-[#1a2234] rounded-2xl border border-slate-200 dark:border-slate-800 w-full max-w-md p-5 space-y-4 shadow-xl">
                    @csrf
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Mark {{ $employee->user->name ?? 'this employee' }} as resigned</h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Their attendance, leave, payroll and appraisal records are kept. They can no longer sign in, and they're hidden from the employee list (find them under <b>Resigned</b>). You can reactivate them later.</p>
                    </div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 space-y-1.5">Last working day
                        <input type="date" name="resigned_on" required value="{{ old('resigned_on', now()->toDateString()) }}" class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-[#111927] px-3 py-2 text-xs font-bold">
                        @error('resigned_on') <span class="text-rose-500 text-[10px] font-bold block">{{ $message }}</span> @enderror
                    </label>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 space-y-1.5">Reason (optional)
                        <textarea name="resignation_reason" rows="2" maxlength="1000" placeholder="e.g. Resigned to pursue higher studies" class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-[#111927] px-3 py-2 text-xs font-medium">{{ old('resignation_reason') }}</textarea>
                    </label>
                    <div class="flex justify-end gap-2">
                        <button type="button" @click="open = false" class="px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-bold cursor-pointer">Cancel</button>
                        <button class="px-3.5 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold cursor-pointer">Mark as resigned</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

</div>
@endsection
