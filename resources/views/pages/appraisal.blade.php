@extends('layouts.app', ['title' => 'Loops HR - Performance Appraisals', 'breadcrumb' => 'Performance Appraisals'])

@section('content')
@php
    $isHrOrAdmin = in_array($role, ['Super Admin', 'HR Lead', 'Super (Admin)', 'HR Manager']);
    $category = request('category'); // 'quarterly' | 'biannual' | null
    $m = now()->month;
    $defaultPeriod = $category === 'quarterly'
        ? ($m >= 4 && $m <= 6 ? 'Q1' : ($m >= 7 && $m <= 9 ? 'Q2' : ($m >= 10 ? 'Q3' : 'Q4')))
        : ($category === 'biannual' ? ($m >= 4 && $m <= 9 ? 'H1' : 'H2') : '');
    $selectedPeriod = strtoupper((string) request('period', $defaultPeriod));

    $periods = $category === 'quarterly'
        ? [
            ['code' => 'Q1', 'label' => 'Q1 (Quarter 1)', 'desc' => 'Apr – Jun'],
            ['code' => 'Q2', 'label' => 'Q2 (Quarter 2)', 'desc' => 'Jul – Sep'],
            ['code' => 'Q3', 'label' => 'Q3 (Quarter 3)', 'desc' => 'Oct – Dec'],
            ['code' => 'Q4', 'label' => 'Q4 (Quarter 4)', 'desc' => 'Jan – Mar'],
        ]
        : [
            ['code' => 'H1', 'label' => 'H1 (1st Half)', 'desc' => 'Apr – Sep'],
            ['code' => 'H2', 'label' => 'H2 (2nd Half)', 'desc' => 'Oct – Mar (Manual Increments)'],
        ];

    $filteredAppraisals = collect($appraisals ?? []);
    $myPeriodAppraisals = collect($myAppraisals ?? []);
    if ($category && $selectedPeriod) {
        $filteredAppraisals = $filteredAppraisals->filter(function ($app) use ($selectedPeriod) {
            return str_contains(strtoupper((string) ($app->cycle?->name ?? '')), $selectedPeriod);
        })->values();
        $myPeriodAppraisals = $myPeriodAppraisals->filter(function ($app) use ($selectedPeriod) {
            return str_contains(strtoupper((string) ($app->cycle?->name ?? '')), $selectedPeriod);
        })->values();
    }

    $activeTemplates = \Modules\Performance\Models\AppraisalTemplate::where('is_active', true)->orderBy('title')->get();
@endphp

<div class="space-y-6" x-data="{
    showSendModal: false,
    sendCategory: '{{ $category ?: 'quarterly' }}',
    sendCode: '{{ $selectedPeriod ?: ($category === 'biannual' ? 'H1' : 'Q1') }}',
    sendYear: {{ now()->year }},
    selfDeadline: '{{ now()->addDays(14)->toDateString() }}',
    managerDeadline: '{{ now()->addDays(21)->toDateString() }}',
    hodDeadline: '{{ now()->addDays(28)->toDateString() }}'
}">

    @if(!$category)
        <!-- HEADER -->
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">Performance Appraisals</h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    Select a review category below to view or manage appraisals.
                </p>
            </div>
            @if($isHrOrAdmin)
                <button type="button" @click="showSendModal = true"
                        class="inline-flex items-center gap-2 bg-blue-600 hover:bg-blue-700 text-white px-4 py-2.5 rounded-xl text-xs font-semibold shadow-sm transition-all cursor-pointer shrink-0">
                    <i class="ph-bold ph-paper-plane-tilt text-sm"></i>
                    <span>+ Send Appraisal</span>
                </button>
            @endif
        </div>

        <!-- ONLY THE TWO CATEGORIES -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <a href="{{ route('appraisal.index', ['category' => 'quarterly']) }}"
               class="group bg-gradient-to-br from-blue-600 to-sky-500 p-6 rounded-2xl border border-blue-500/30 flex items-center justify-between gap-4 transition-all shadow-md shadow-blue-500/20 hover:shadow-lg hover:shadow-blue-500/30 hover:-translate-y-0.5 text-white">
                <div class="flex items-center gap-4">
                    <div class="w-12 h-12 rounded-xl bg-white/20 text-white flex items-center justify-center shrink-0 backdrop-blur-xs">
                        <i class="ph ph-calendar-check text-2xl"></i>
                    </div>
                    <div>
                        <h2 class="text-lg font-bold text-white">Quarterly Reviews</h2>
                        <p class="text-xs text-blue-100 mt-0.5">Q1, Q2, Q3 &amp; Q4 performance check-ins</p>
                    </div>
                </div>
                <span class="text-xs font-bold text-white/90 group-hover:translate-x-0.5 transition-transform">Open &rarr;</span>
            </a>

            <a href="{{ route('appraisal.index', ['category' => 'biannual']) }}"
               class="group bg-gradient-to-br from-indigo-600 to-purple-600 p-6 rounded-2xl border border-indigo-500/30 flex items-center justify-between gap-4 transition-all shadow-md shadow-indigo-500/20 hover:shadow-lg hover:shadow-indigo-500/30 hover:-translate-y-0.5 text-white">
                <div class="flex items-center gap-4">
                    <div class="w-12 h-12 rounded-xl bg-white/20 text-white flex items-center justify-center shrink-0 backdrop-blur-xs">
                        <i class="ph ph-chart-line-up text-2xl"></i>
                    </div>
                    <div>
                        <h2 class="text-lg font-bold text-white">Bi-Annual Reviews</h2>
                        <p class="text-xs text-indigo-100 mt-0.5">H1 &amp; H2 reviews (manual increments in H2)</p>
                    </div>
                </div>
                <span class="text-xs font-bold text-white/90 group-hover:translate-x-0.5 transition-transform">Open &rarr;</span>
            </a>
        </div>

        @php
            $currentYear = (string) now()->year;
            $myYearAppraisals = collect($myAppraisals ?? [])->filter(function ($a) use ($currentYear) {
                $cycleName = (string) ($a->cycle?->name ?? '');
                $finYear = (string) ($a->cycle?->financial_year ?? '');
                return str_contains($cycleName, $currentYear) || str_contains($finYear, $currentYear);
            })->values();
            $myPending = $myYearAppraisals->where('status', '!=', 'completed')->values();
            $myCompleted = $myYearAppraisals->where('status', 'completed')->values();
        @endphp

        <!-- MY APPRAISALS THIS YEAR (PENDING & COMPLETED) -->
        <div class="bg-white dark:bg-[#111927] rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs overflow-hidden">
            <div class="p-4 sm:p-5 border-b border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">My Appraisals ({{ $currentYear }})</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Your pending and completed appraisals for {{ $currentYear }}</p>
                </div>
                <div class="flex items-center gap-2 text-xs">
                    <span class="px-2.5 py-1 rounded-full font-semibold bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300">
                        Pending: {{ $myPending->count() }}
                    </span>
                    <span class="px-2.5 py-1 rounded-full font-semibold bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300">
                        Completed: {{ $myCompleted->count() }}
                    </span>
                </div>
            </div>
            <div class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse($myYearAppraisals as $myApp)
                    <div class="p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div class="space-y-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="text-sm font-bold text-slate-900 dark:text-white">{{ $myApp->cycle?->name ?? 'Performance Appraisal' }}</span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $myApp->status === 'completed' ? 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300' : 'bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300' }}">
                                    {{ $myApp->status === 'completed' ? 'Completed' : ucwords(str_replace('_', ' ', $myApp->status)) }}
                                </span>
                            </div>
                            <div class="text-xs text-slate-500 dark:text-slate-400">
                                @if($myApp->status === 'completed')
                                    Score: <strong class="text-slate-700 dark:text-slate-200">{{ number_format($myApp->total_weighted_score, 2) }} / 5.00</strong>
                                @elseif($myApp->cycle?->self_eval_deadline)
                                    Employee Deadline: <strong class="text-slate-700 dark:text-slate-200">{{ $myApp->cycle->self_eval_deadline->format('M d, Y') }}</strong>
                                @endif
                            </div>
                        </div>
                        <a href="{{ route('appraisal.show', $myApp->id) }}"
                           class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl text-xs font-semibold shrink-0 {{ $myApp->status === 'pending_self_eval' ? 'bg-blue-600 hover:bg-blue-700 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200' }}">
                            <span>{{ $myApp->status === 'pending_self_eval' ? 'Fill Self-Evaluation' : 'View Appraisal' }}</span>
                            <i class="ph-bold ph-arrow-right text-xs"></i>
                        </a>
                    </div>
                @empty
                    <div class="p-8 text-center text-xs text-slate-500 dark:text-slate-400">
                        No appraisals found for {{ $currentYear }}.
                    </div>
                @endforelse
            </div>
        </div>

    @else
        <!-- INSIDE CATEGORY: QUARTERLY (4 QUARTERS) OR BI-ANNUAL (2 HALVES) -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <a href="{{ route('appraisal.index') }}"
                   class="px-3 py-2 rounded-xl bg-white dark:bg-[#111927] border border-slate-200 dark:border-slate-800 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50">
                    &larr; Back
                </a>
                <div>
                    <h1 class="text-xl font-bold text-slate-900 dark:text-white">
                        {{ $category === 'quarterly' ? 'Quarterly Reviews' : 'Bi-Annual Reviews' }}
                    </h1>
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        {{ $selectedPeriod ? "Showing appraisals for {$selectedPeriod}" : 'Select a period below to view its appraisals' }}
                    </p>
                </div>
            </div>
            @if($isHrOrAdmin)
                <button type="button" @click="showSendModal = true"
                        class="inline-flex items-center gap-2 bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-xl text-xs font-semibold cursor-pointer">
                    <span>+ Send {{ $selectedPeriod ?: ($category === 'quarterly' ? 'Quarterly' : 'Bi-Annual') }} Appraisal</span>
                </button>
            @endif
        </div>

        <!-- PERIOD SELECTOR CARDS (Q1-Q4 or H1-H2) -->
        <div class="grid grid-cols-2 {{ $category === 'quarterly' ? 'sm:grid-cols-4' : 'sm:grid-cols-2' }} gap-3">
            @foreach($periods as $p)
                @php $isActivePeriod = $selectedPeriod === $p['code']; @endphp
                <a href="{{ route('appraisal.index', ['category' => $category, 'period' => $p['code']]) }}"
                   class="p-4 rounded-2xl border transition-all {{ $isActivePeriod ? 'bg-blue-600 border-blue-600 text-white shadow-md' : 'bg-white dark:bg-[#111927] border-slate-200 dark:border-slate-800 hover:border-blue-400 text-slate-900 dark:text-white' }}">
                    <div class="text-base font-bold">{{ $p['code'] }}</div>
                    <div class="text-xs {{ $isActivePeriod ? 'text-blue-100' : 'text-slate-500 dark:text-slate-400' }} mt-0.5">{{ $p['desc'] }}</div>
                </a>
            @endforeach
        </div>

        <!-- APPRAISALS LIST FOR SELECTED PERIOD (MY APPRAISALS vs TEAM APPRAISALS) -->
        @if($selectedPeriod)
            <div x-data="{
                periodTab: '{{ $role === 'Employee' ? 'my' : 'team' }}',
                teamSearch: '',
                teamDept: '',
                teamPeriod: '',
                teamYear: '',
                myPeriod: '',
                myYear: '',
                matchesTeam(name, dept, cycle) {
                    const q = this.teamSearch.toLowerCase().trim();
                    if (q && !name.toLowerCase().includes(q)) return false;
                    if (this.teamDept && dept !== this.teamDept) return false;
                    if (this.teamPeriod && !cycle.toUpperCase().includes(this.teamPeriod)) return false;
                    if (this.teamYear && !cycle.includes(this.teamYear)) return false;
                    return true;
                },
                matchesMy(cycle) {
                    if (this.myPeriod && !cycle.toUpperCase().includes(this.myPeriod)) return false;
                    if (this.myYear && !cycle.includes(this.myYear)) return false;
                    return true;
                }
            }" class="space-y-4">
                <div class="flex items-center gap-2">
                    <button type="button" @click="periodTab = 'my'"
                            :class="periodTab === 'my' ? 'bg-blue-600 text-white' : 'bg-white dark:bg-[#111927] text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-800'"
                            class="px-4 py-2 rounded-xl text-xs font-semibold transition-all cursor-pointer inline-flex items-center gap-2">
                        <span>My Appraisals</span>
                        <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-black/10 dark:bg-white/10">{{ $myPeriodAppraisals->count() }}</span>
                    </button>
                    @if($role !== 'Employee')
                        <button type="button" @click="periodTab = 'team'"
                                :class="periodTab === 'team' ? 'bg-blue-600 text-white' : 'bg-white dark:bg-[#111927] text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-800'"
                                class="px-4 py-2 rounded-xl text-xs font-semibold transition-all cursor-pointer inline-flex items-center gap-2">
                            <span>Team Appraisals</span>
                            <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-black/10 dark:bg-white/10">{{ $filteredAppraisals->count() }}</span>
                        </button>
                    @endif
                </div>

                <!-- MY APPRAISALS TAB -->
                <div x-show="periodTab === 'my'" x-cloak class="bg-white dark:bg-[#111927] rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs overflow-hidden">
                    <div class="p-4 border-b border-slate-100 dark:border-slate-800 flex flex-wrap items-center gap-2">
                        <select x-model="myPeriod" class="pl-3 pr-8 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-xs text-slate-900 dark:text-white">
                            <option value="">All Periods</option>
                            @foreach($periods as $p)
                                <option value="{{ $p['code'] }}">{{ $p['code'] }}</option>
                            @endforeach
                        </select>
                        <select x-model="myYear" class="pl-3 pr-8 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-xs text-slate-900 dark:text-white">
                            <option value="">All Years</option>
                            @for($y = now()->year - 1; $y <= now()->year + 1; $y++)
                                <option value="{{ $y }}">{{ $y }}</option>
                            @endfor
                        </select>
                    </div>
                    <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse($myPeriodAppraisals as $myApp)
                        <div x-show="matchesMy(@js($myApp->cycle?->name ?? ''))" class="p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                            <div class="space-y-1">
                                <div class="text-sm font-bold text-slate-900 dark:text-white">{{ $myApp->cycle?->name ?? $selectedPeriod }}</div>
                                <div class="text-xs text-slate-500 dark:text-slate-400">
                                    Status: <strong class="text-slate-700 dark:text-slate-200">{{ ucwords(str_replace('_', ' ', $myApp->status)) }}</strong>
                                    @if($myApp->cycle?->self_eval_deadline)
                                        &bull; Deadline: <strong class="text-slate-700 dark:text-slate-200">{{ $myApp->cycle->self_eval_deadline->format('M d, Y') }}</strong>
                                    @endif
                                </div>
                            </div>
                            <a href="{{ route('appraisal.show', $myApp->id) }}"
                               class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl text-xs font-semibold shrink-0 {{ $myApp->status === 'pending_self_eval' ? 'bg-blue-600 hover:bg-blue-700 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200' }}">
                                <span>{{ $myApp->status === 'pending_self_eval' ? 'Fill Self-Evaluation' : 'View Appraisal' }}</span>
                                <i class="ph-bold ph-arrow-right text-xs"></i>
                            </a>
                        </div>
                    @empty
                        <div class="p-10 text-center text-xs text-slate-500 dark:text-slate-400">No personal appraisals for {{ $selectedPeriod }}.</div>
                    @endforelse
                    </div>
                </div>

                <!-- TEAM APPRAISALS TAB -->
                @if($role !== 'Employee')
                    <div x-show="periodTab === 'team'" x-cloak class="bg-white dark:bg-[#111927] rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs overflow-hidden">
                        <div class="p-4 border-b border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="flex flex-wrap items-center gap-2">
                                <input type="text" x-model="teamSearch" placeholder="Search by name..."
                                       class="px-3 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-xs text-slate-900 dark:text-white w-44">
                                <select x-model="teamDept" class="pl-3 pr-8 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-xs text-slate-900 dark:text-white">
                                    <option value="">All Departments</option>
                                    @foreach(($departments ?? []) as $dept)
                                        <option value="{{ $dept->id }}">{{ $dept->name }}</option>
                                    @endforeach
                                </select>
                                <select x-model="teamPeriod" class="pl-3 pr-8 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-xs text-slate-900 dark:text-white">
                                    <option value="">All Periods</option>
                                    @foreach($periods as $p)
                                        <option value="{{ $p['code'] }}">{{ $p['code'] }}</option>
                                    @endforeach
                                </select>
                                <select x-model="teamYear" class="pl-3 pr-8 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-xs text-slate-900 dark:text-white">
                                    <option value="">All Years</option>
                                    @for($y = now()->year - 1; $y <= now()->year + 1; $y++)
                                        <option value="{{ $y }}">{{ $y }}</option>
                                    @endfor
                                </select>
                            </div>
                            <span class="text-xs text-slate-500 dark:text-slate-400 shrink-0">{{ $filteredAppraisals->count() }} total</span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr class="border-b border-slate-100 dark:border-slate-800 text-[11px] font-bold uppercase text-slate-400">
                                        <th class="py-3 px-4">Employee</th>
                                        <th class="py-3 px-4">Manager / HOD</th>
                                        <th class="py-3 px-4">Status</th>
                                        <th class="py-3 px-4">Score</th>
                                        <th class="py-3 px-4 text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-800 text-xs">
                                    @forelse($filteredAppraisals as $app)
                                        <tr x-show="matchesTeam(@js($app->employee?->user?->name ?? ''), '{{ $app->employee?->department_id }}', @js($app->cycle?->name ?? ''))" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/30">
                                            <td class="py-3.5 px-4 font-bold text-slate-900 dark:text-white">{{ $app->employee?->user?->name ?? 'Employee' }}</td>
                                            <td class="py-3.5 px-4 text-slate-500 dark:text-slate-400">
                                                {{ $app->reportingManager?->user?->name ?? 'No Manager (2-Tier)' }} / {{ $app->hod?->user?->name ?? 'HOD' }}
                                            </td>
                                            <td class="py-3.5 px-4">
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200">
                                                    {{ ucwords(str_replace('_', ' ', $app->status)) }}
                                                </span>
                                            </td>
                                            <td class="py-3.5 px-4 font-semibold text-slate-700 dark:text-slate-200">
                                                {{ $app->total_weighted_score > 0 ? number_format($app->total_weighted_score, 2) . ' / 5.00' : '—' }}
                                            </td>
                                            <td class="py-3.5 px-4 text-right">
                                                <a href="{{ route('appraisal.show', $app->id) }}" class="text-blue-600 dark:text-blue-400 font-bold hover:underline">Open &rarr;</a>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="py-10 text-center text-slate-500 dark:text-slate-400">
                                                No appraisals sent for {{ $selectedPeriod }} yet.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            </div>
        @endif
    @endif

    <!-- SEND APPRAISAL MODAL (HR / ADMIN) -->
    @if($isHrOrAdmin)
        <div x-show="showSendModal" x-cloak class="sheet-backdrop fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div @click.away="showSendModal = false" class="sheet bg-white dark:bg-[#111927] rounded-2xl border border-slate-200 dark:border-slate-800 w-full max-w-lg p-6 space-y-4 shadow-2xl">
                <div class="flex items-center justify-between">
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Send Appraisal</h3>
                    <button type="button" @click="showSendModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">&times;</button>
                </div>

                <form method="POST" action="{{ route('appraisal.cycles.quick-send') }}" class="space-y-4 text-xs">
                    @csrf
                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Type</label>
                            <select name="category" x-model="sendCategory" @change="sendCode = sendCategory === 'quarterly' ? 'Q1' : 'H1'"
                                    class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-slate-900 dark:text-white">
                                <option value="quarterly">Quarterly</option>
                                <option value="biannual">Bi-Annual</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Period</label>
                            <select name="code" x-model="sendCode"
                                    class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-slate-900 dark:text-white">
                                <template x-if="sendCategory === 'quarterly'">
                                    <optgroup label="Quarterly">
                                        <option value="Q1">Q1</option>
                                        <option value="Q2">Q2</option>
                                        <option value="Q3">Q3</option>
                                        <option value="Q4">Q4</option>
                                    </optgroup>
                                </template>
                                <template x-if="sendCategory === 'biannual'">
                                    <optgroup label="Bi-Annual">
                                        <option value="H1">H1 (1st Half)</option>
                                        <option value="H2">H2 (2nd Half)</option>
                                    </optgroup>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Year</label>
                            <input type="number" name="year" x-model="sendYear" min="2020" max="2100"
                                   class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-slate-900 dark:text-white">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Employee Deadline</label>
                            <input type="date" name="self_eval_deadline" x-model="selfDeadline" required
                                   class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-slate-900 dark:text-white">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Manager Deadline</label>
                            <input type="date" name="manager_eval_deadline" x-model="managerDeadline" required
                                   class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-slate-900 dark:text-white">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">HOD Deadline</label>
                            <input type="date" name="hod_eval_deadline" x-model="hodDeadline" required
                                   class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-slate-900 dark:text-white">
                        </div>
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Templates to Send</label>
                        <div class="max-h-32 overflow-y-auto space-y-1.5 p-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900">
                            @forelse($activeTemplates as $tpl)
                                <label class="flex items-center gap-2 text-slate-700 dark:text-slate-200 cursor-pointer">
                                    <input type="checkbox" name="template_ids[]" value="{{ $tpl->id }}" checked class="rounded text-blue-600">
                                    <span>{{ $tpl->title }}</span>
                                </label>
                            @empty
                                <span class="text-slate-400">No active templates found.</span>
                            @endforelse
                        </div>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="showSendModal = false" class="px-4 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 font-semibold cursor-pointer">Cancel</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-semibold cursor-pointer">Send Appraisal</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
@endsection
