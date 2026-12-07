@extends('layouts.app', ['title' => request('tab') === 'self' ? 'Loops HR - My Appraisals' : 'Loops HR - Team Appraisals', 'breadcrumb' => request('tab') === 'self' ? 'My Appraisals' : 'Team Appraisals'])

@section('content')
@php
    $cyclesPayload = collect($cycleCardsData)->map(function($item) {
        $c = $item['cycle'];
        $isQuarterly = $c->isMidYear();
        $period = ($c->start_date && $c->end_date)
            ? \Carbon\Carbon::parse($c->start_date)->format('M d') . ' – ' . \Carbon\Carbon::parse($c->end_date)->format('M d, Y')
            : $item['period_label'];
        $actionLabel = $c->status === 'Completed' ? 'View Report' : ($c->status === 'Active' ? 'Open Roster' : 'Configure');
        $url = $c->status === 'Completed'
            ? route('appraisal.analytics', ['cycle_id' => $c->id])
            : route('appraisal.index', ['category' => $isQuarterly ? 'quarterly' : 'biannual', 'cycle_id' => $c->id]);
        return [
            'id' => $c->id,
            'name' => $c->name,
            'track' => $isQuarterly ? 'Quarterly' : 'Bi-Annual',
            'period' => $period,
            'submitted' => $item['completed'],
            'total' => $item['total'],
            'progress' => $item['rate'],
            'status' => $c->status,
            'actionLabel' => $actionLabel,
            'url' => $url,
        ];
    })->values();
@endphp
@if(!in_array(request('category'), ['quarterly', 'biannual']))
<div class="space-y-6" x-data="{
    showCycleModal: false,
    activeDrawerTrack: null,
    trackFilter: 'All',
    cycleSearch: '',
    cycles: {{ \Illuminate\Support\Js::from($cyclesPayload) }},
    get filteredCycles() {
        const q = this.cycleSearch.toLowerCase().trim();
        return this.cycles.filter(c => {
            const matchesTrack = this.trackFilter === 'All' || c.track === this.trackFilter;
            const matchesSearch = !q || c.name.toLowerCase().includes(q) || c.period.toLowerCase().includes(q) || c.track.toLowerCase().includes(q) || c.status.toLowerCase().includes(q);
            return matchesTrack && matchesSearch;
        });
    },
    get drawerCycles() {
        if (!this.activeDrawerTrack) return [];
        return this.cycles.filter(c => c.track === this.activeDrawerTrack);
    }
}">

    <!-- 1. Page Header Row -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-[26px] font-bold tracking-tight text-slate-900 dark:text-white leading-tight">
                {{ request('tab') === 'self' ? 'My Appraisals' : 'Team Appraisals' }}
            </h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">
                Select an appraisal review track to view evaluation cycles, submission progress, and team rosters.
            </p>
        </div>

        @if(in_array($role, ['Super Admin', 'HR Lead']))
            <div class="shrink-0">
                <button type="button"
                        @click="showCycleModal = true"
                        class="inline-flex items-center gap-2 bg-[#2563eb] hover:bg-[#1d4ed8] active:scale-[0.99] text-white px-4 py-2.5 rounded-xl text-xs font-semibold shadow-sm transition-all cursor-pointer">
                    <i class="ph-bold ph-plus text-sm"></i>
                    <span>Activate & Send</span>
                </button>
            </div>
        @endif
    </div>

    <!-- 2. Two Primary Review Track Cards (Equal 2-Column Grid on Desktop) -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">

        <!-- Card 1: Quarterly Reviews -->
        <div @click="window.location.href = '{{ route('appraisal.index', array_filter(['category' => 'quarterly', 'tab' => request('tab')])) }}'"
             class="group bg-white dark:bg-[#111927] rounded-2xl border border-[#e2e8f0] dark:border-slate-800 p-6 shadow-xs hover:shadow-md hover:border-blue-300 dark:hover:border-blue-700/70 hover:-translate-y-0.5 transition-all duration-200 cursor-pointer flex flex-col justify-between space-y-5">
            <div class="space-y-4">
                <!-- Top row: Icon badge on left, Appraisals pill on right -->
                <div class="flex items-center justify-between gap-3">
                    <div class="w-11 h-11 rounded-xl bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400 border border-blue-100 dark:border-blue-800/60 flex items-center justify-center shrink-0">
                        <i class="ph ph-calendar-check text-xl"></i>
                    </div>
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200/80 dark:border-slate-700 tabular-nums">
                        4 Appraisals
                    </span>
                </div>

                <!-- Title + Status Pill -->
                <div class="space-y-1.5">
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <h2 class="text-lg font-bold text-slate-900 dark:text-white tracking-tight">
                            Quarterly Reviews
                        </h2>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-400 border border-emerald-200/80 dark:border-emerald-800/60">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                            <span>Active</span>
                        </span>
                    </div>
                    <p class="text-xs sm:text-[13px] text-slate-500 dark:text-slate-400 leading-relaxed">
                        Click to view all quarterly &amp; mid-year appraisals, KPI evaluations, and progress reviews.
                    </p>
                </div>
            </div>

            <!-- Divider + Footer Row -->
            <div class="pt-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-3 text-xs">
                <div class="flex items-center gap-1.5 text-slate-500 dark:text-slate-400 font-medium">
                    <i class="ph ph-clock text-sm text-slate-400"></i>
                    <span>FY 2026/2027 Mid-Year Review</span>
                </div>
                <span class="inline-flex items-center gap-1 font-semibold text-blue-600 dark:text-blue-400 group-hover:translate-x-0.5 transition-transform">
                    <span>Open Page</span>
                    <span aria-hidden="true">&rarr;</span>
                </span>
            </div>
        </div>

        <!-- Card 2: Bi-Annual Reviews -->
        <div @click="window.location.href = '{{ route('appraisal.index', array_filter(['category' => 'biannual', 'tab' => request('tab')])) }}'"
             class="group bg-white dark:bg-[#111927] rounded-2xl border border-[#e2e8f0] dark:border-slate-800 p-6 shadow-xs hover:shadow-md hover:border-blue-300 dark:hover:border-blue-700/70 hover:-translate-y-0.5 transition-all duration-200 cursor-pointer flex flex-col justify-between space-y-5">
            <div class="space-y-4">
                <!-- Top row: Icon badge on left, Appraisals pill on right -->
                <div class="flex items-center justify-between gap-3">
                    <div class="w-11 h-11 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 border border-indigo-100 dark:border-indigo-800/60 flex items-center justify-center shrink-0">
                        <i class="ph ph-chart-line-up text-xl"></i>
                    </div>
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200/80 dark:border-slate-700 tabular-nums">
                        2 Appraisals
                    </span>
                </div>

                <!-- Title + Status Pill -->
                <div class="space-y-1.5">
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <h2 class="text-lg font-bold text-slate-900 dark:text-white tracking-tight">
                            Bi-Annual Reviews
                        </h2>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
                            <span class="w-1.5 h-1.5 rounded-full bg-slate-500"></span>
                            <span>Year-End</span>
                        </span>
                    </div>
                    <p class="text-xs sm:text-[13px] text-slate-500 dark:text-slate-400 leading-relaxed">
                        Click to view all bi-annual &amp; year-end appraisals, final band scoring, promotions, and salary increments.
                    </p>
                </div>
            </div>

            <!-- Divider + Footer Row -->
            <div class="pt-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-3 text-xs">
                <div class="flex items-center gap-1.5 text-slate-500 dark:text-slate-400 font-medium">
                    <i class="ph ph-clock text-sm text-slate-400"></i>
                    <span>FY 2026/2027 Year-End Review</span>
                </div>
                <span class="inline-flex items-center gap-1 font-semibold text-blue-600 dark:text-blue-400 group-hover:translate-x-0.5 transition-transform">
                    <span>Open Page</span>
                    <span aria-hidden="true">&rarr;</span>
                </span>
            </div>
        </div>

    </div>

    <!-- 3. Active Evaluation Cycles Table Section -->
    <div class="bg-white dark:bg-[#111927] rounded-2xl border border-[#e2e8f0] dark:border-slate-800 shadow-xs overflow-hidden">
        <!-- Table Header -->
        <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="flex items-center gap-3 flex-wrap">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">
                    Active Evaluation Cycles
                </h3>
                <!-- Track Filter Pills -->
                <div class="inline-flex items-center p-1 rounded-xl bg-slate-100 dark:bg-slate-800/80 border border-slate-200/70 dark:border-slate-700/70">
                    <template x-for="tab in ['All', 'Quarterly', 'Bi-Annual']" :key="tab">
                        <button type="button"
                                @click="trackFilter = tab"
                                :class="trackFilter === tab ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-xs' : 'text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200'"
                                class="px-3 py-1 rounded-lg text-xs font-semibold transition-all cursor-pointer"
                                x-text="tab"></button>
                    </template>
                </div>
            </div>

            <!-- Search Input -->
            <div class="relative w-full md:w-64">
                <i class="ph ph-magnifying-glass text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 text-sm"></i>
                <input type="text"
                       x-model="cycleSearch"
                       placeholder="Search cycles..."
                       class="w-full pl-9 pr-3 py-2 rounded-xl text-xs font-medium bg-slate-50 dark:bg-slate-900/60 border border-[#e2e8f0] dark:border-slate-700 text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-500/25 focus:border-blue-500">
            </div>
        </div>

        <!-- Table -->
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-100 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-900/40 text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        <th class="py-3.5 px-5">Cycle Name</th>
                        <th class="py-3.5 px-4">Track</th>
                        <th class="py-3.5 px-4">Fiscal Period</th>
                        <th class="py-3.5 px-4">Submission Progress</th>
                        <th class="py-3.5 px-4">Status</th>
                        <th class="py-3.5 px-5 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/70 text-xs">
                    <template x-for="cycle in filteredCycles" :key="cycle.id">
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/30 transition-colors">
                            <td class="py-3.5 px-5 font-semibold text-slate-900 dark:text-white" x-text="cycle.name"></td>
                            <td class="py-3.5 px-4">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-semibold border"
                                      :class="cycle.track === 'Quarterly' ? 'bg-blue-50 text-blue-700 border-blue-200/70 dark:bg-blue-950/50 dark:text-blue-300 dark:border-blue-800/60' : 'bg-indigo-50 text-indigo-700 border-indigo-200/70 dark:bg-indigo-950/50 dark:text-indigo-300 dark:border-indigo-800/60'"
                                      x-text="cycle.track"></span>
                            </td>
                            <td class="py-3.5 px-4 text-slate-600 dark:text-slate-300 font-medium tabular-nums" x-text="cycle.period"></td>
                            <td class="py-3.5 px-4">
                                <div class="flex items-center gap-3 min-w-[150px]">
                                    <div class="flex-1 h-1.5 bg-slate-100 dark:bg-slate-800 rounded-full overflow-hidden">
                                        <div class="h-full rounded-full transition-all duration-500"
                                             :class="cycle.progress === 100 ? 'bg-emerald-500' : 'bg-[#2563eb]'"
                                             :style="'width: ' + cycle.progress + '%'"></div>
                                    </div>
                                    <span class="text-xs font-semibold text-slate-700 dark:text-slate-300 tabular-nums w-9 text-right" x-text="cycle.progress + '%'"></span>
                                </div>
                            </td>
                            <td class="py-3.5 px-4">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold border"
                                      :class="{
                                          'bg-emerald-50 text-emerald-700 border-emerald-200/80 dark:bg-emerald-950/50 dark:text-emerald-400 dark:border-emerald-800/60': cycle.status === 'Active',
                                          'bg-blue-50 text-blue-700 border-blue-200/80 dark:bg-blue-950/50 dark:text-blue-300 dark:border-blue-800/60': cycle.status === 'Completed',
                                          'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700': cycle.status === 'Upcoming' || cycle.status === 'Year-End'
                                      }">
                                    <span class="w-1.5 h-1.5 rounded-full"
                                          :class="{
                                              'bg-emerald-500': cycle.status === 'Active',
                                              'bg-blue-500': cycle.status === 'Completed',
                                              'bg-slate-400': cycle.status === 'Upcoming' || cycle.status === 'Year-End'
                                          }"></span>
                                    <span x-text="cycle.status"></span>
                                </span>
                            </td>
                            <td class="py-3.5 px-5 text-right">
                                <a :href="cycle.url"
                                   class="inline-flex items-center gap-1 font-semibold text-blue-600 hover:text-blue-700 dark:text-blue-400 dark:hover:text-blue-300 transition-colors">
                                    <span x-text="cycle.actionLabel"></span>
                                    <span aria-hidden="true">&rarr;</span>
                                </a>
                            </td>
                        </tr>
                    </template>
                    <tr x-show="filteredCycles.length === 0" x-cloak>
                        <td colspan="6" class="py-10 px-5 text-center text-xs text-slate-500 dark:text-slate-400">
                            No evaluation cycles match your current filter or search.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    @if(in_array($role, ['Super Admin', 'HR Lead']) && request('tab') !== 'self')
    @php
        $qsQuarterlyJson = \Illuminate\Support\Facades\DB::table('settings')->where('key', 'appraisal_quarterly_categories')->value('value');
        $qsBiannualJson = \Illuminate\Support\Facades\DB::table('settings')->where('key', 'appraisal_biannual_categories')->value('value');
        $qsQuarterly = json_decode($qsQuarterlyJson ?: '[]', true);
        if (empty($qsQuarterly)) {
            $qsQuarterly = [
                ['code' => 'Q1', 'title' => 'Quarter 1 (Q1)', 'sub' => 'Apr – Jun'],
                ['code' => 'Q2', 'title' => 'Quarter 2 (Q2)', 'sub' => 'Jul – Sep'],
                ['code' => 'Q3', 'title' => 'Quarter 3 (Q3)', 'sub' => 'Oct – Dec'],
                ['code' => 'Q4', 'title' => 'Quarter 4 (Q4)', 'sub' => 'Jan – Mar'],
            ];
        }
        $qsBiannual = json_decode($qsBiannualJson ?: '[]', true);
        if (empty($qsBiannual)) {
            $qsBiannual = [
                ['code' => 'H1', 'title' => 'Half 1 (H1)', 'sub' => 'Apr – Sep (Mid-Year)'],
                ['code' => 'H2', 'title' => 'Half 2 (H2)', 'sub' => 'Oct – Mar (Year-End)'],
            ];
        }
        $activeCyclesWithAppraisals = \Modules\Performance\Models\AppraisalCycle::where('status', 'Active')
            ->whereHas('appraisals')
            ->with(['appraisals' => fn($q) => $q->select('id', 'cycle_id', 'template_id')->with('template:id,title')])
            ->get();
        $activeCycleNames = $activeCyclesWithAppraisals
            ->pluck('name')
            ->map(fn($n) => strtoupper($n))
            ->toArray();
        $sentTemplateSummary = $activeCyclesWithAppraisals->flatMap(function($cycle) {
            return $cycle->appraisals->groupBy('template_id')->map(function($group) use ($cycle) {
                return [
                    'cycle' => $cycle->name,
                    'template' => $group->first()->template->title ?? 'Default Template',
                    'count' => $group->count(),
                ];
            });
        })->values();
        $isChipSent = function($code) use ($activeCycleNames) {
            $c = strtoupper($code);
            $yr = (string) now()->year;
            foreach ($activeCycleNames as $name) {
                if (str_contains($name, $yr) && preg_match('/\b' . preg_quote($c, '/') . '\b/', $name)) {
                    return true;
                }
            }
            return false;
        };
    @endphp
    <!-- Quick Send Appraisals by Quarter / Half Chip -->
    <div class="bg-white dark:bg-[#111927] rounded-2xl border border-[#e2e8f0] dark:border-slate-800 p-5 shadow-xs space-y-3"
         x-data="{
             showQuickSendModal: false,
             qsCode: '',
             qsCategory: 'quarterly',
             qsPeriod: '',
             qsYear: '{{ now()->year }}',
             qsSelfDeadline: '{{ now()->addDays(14)->toDateString() }}',
             qsManagerDeadline: '{{ now()->addDays(28)->toDateString() }}',
             openQuickSend(code, category, period) {
                 this.qsCode = code;
                 this.qsCategory = category;
                 this.qsPeriod = period;
                 this.showQuickSendModal = true;
             }
         }">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Quick Send Appraisals</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400">Select a period chip to set submission deadlines and send designation-matched templates to all employees.</p>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
            @foreach($qsQuarterly as $qChip)
                @php $qSent = $isChipSent($qChip['code']); @endphp
                <button type="button"
                        @click="openQuickSend('{{ $qChip['code'] }}', 'quarterly', '{{ addslashes($qChip['sub'] ?? '') }}')"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold border transition-all cursor-pointer {{ $qSent ? 'bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white dark:bg-emerald-950/50 dark:hover:bg-emerald-600 dark:text-emerald-300 border-emerald-300 dark:border-emerald-700' : 'bg-blue-50 hover:bg-blue-600 text-blue-700 hover:text-white dark:bg-blue-950/50 dark:hover:bg-blue-600 dark:text-blue-300 border-blue-200/80 dark:border-blue-800/60' }}">
                    <span>{{ $qChip['code'] }}</span>
                    @if(!empty($qChip['sub']))
                        <span class="opacity-75 font-medium">&middot; {{ $qChip['sub'] }}</span>
                    @endif
                    <i class="ph-bold {{ $qSent ? 'ph-check-circle' : 'ph-paper-plane-tilt' }} text-xs ml-0.5"></i>
                </button>
            @endforeach

            <span class="h-5 w-px bg-slate-200 dark:bg-slate-700 mx-1 hidden sm:inline-block"></span>

            @foreach($qsBiannual as $hChip)
                @php $hSent = $isChipSent($hChip['code']); @endphp
                <button type="button"
                        @click="openQuickSend('{{ $hChip['code'] }}', 'biannual', '{{ addslashes($hChip['sub'] ?? '') }}')"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold border transition-all cursor-pointer {{ $hSent ? 'bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white dark:bg-emerald-950/50 dark:hover:bg-emerald-600 dark:text-emerald-300 border-emerald-300 dark:border-emerald-700' : 'bg-indigo-50 hover:bg-indigo-600 text-indigo-700 hover:text-white dark:bg-indigo-950/50 dark:hover:bg-indigo-600 dark:text-indigo-300 border-indigo-200/80 dark:border-indigo-800/60' }}">
                    <span>{{ $hChip['code'] }}</span>
                    @if(!empty($hChip['sub']))
                        <span class="opacity-75 font-medium">&middot; {{ $hChip['sub'] }}</span>
                    @endif
                    <i class="ph-bold {{ $hSent ? 'ph-check-circle' : 'ph-paper-plane-tilt' }} text-xs ml-0.5"></i>
                </button>
            @endforeach
        </div>

        @if($sentTemplateSummary->isNotEmpty())
            <div class="pt-2 border-t border-slate-100 dark:border-slate-800/80 flex flex-wrap items-center gap-2 text-xs">
                <span class="font-semibold text-slate-500 dark:text-slate-400">Sent templates:</span>
                @foreach($sentTemplateSummary as $item)
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-50/80 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200/70 dark:border-emerald-800/60 font-medium">
                        <i class="ph-bold ph-file-text text-xs"></i>
                        <span>{{ $item['template'] }}</span>
                        <span class="font-bold">({{ $item['count'] }})</span>
                    </span>
                @endforeach
            </div>
        @endif

        <!-- Quick Send Confirmation Modal -->
        <div x-show="showQuickSendModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
            <div @click.away="showQuickSendModal = false" class="bg-white dark:bg-[#111927] border border-slate-200 dark:border-slate-800 rounded-2xl p-6 max-w-md w-full shadow-2xl space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">
                            Send <span x-text="qsCode"></span> Appraisals
                        </h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400" x-text="qsPeriod ? ('Period: ' + qsPeriod) : 'Designation-matched templates'"></p>
                    </div>
                    <button type="button" @click="showQuickSendModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer"><i class="ph ph-x text-lg"></i></button>
                </div>

                <form method="POST" action="{{ route('appraisal.cycles.quick-send') }}" class="space-y-4 text-xs font-semibold">
                    @csrf
                    <input type="hidden" name="code" :value="qsCode">
                    <input type="hidden" name="category" :value="qsCategory">
                    <input type="hidden" name="performance_period" :value="qsPeriod">

                    <div>
                        <label class="block text-slate-700 dark:text-slate-300 mb-1.5">Year</label>
                        <select name="year" x-model="qsYear" class="w-full px-3 py-2 rounded-xl border border-[#e2e8f0] dark:border-slate-700 bg-slate-50 dark:bg-slate-900/60 text-slate-900 dark:text-white">
                            @for($y = now()->year - 1; $y <= now()->year + 2; $y++)
                                <option value="{{ $y }}">{{ $y }}</option>
                            @endfor
                        </select>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-slate-700 dark:text-slate-300 mb-1.5">Self-Eval Deadline</label>
                            <input type="date" name="self_eval_deadline" x-model="qsSelfDeadline" required
                                   class="w-full px-3 py-2 rounded-xl border border-[#e2e8f0] dark:border-slate-700 bg-slate-50 dark:bg-slate-900/60 text-slate-900 dark:text-white">
                        </div>
                        <div>
                            <label class="block text-slate-700 dark:text-slate-300 mb-1.5">Manager Deadline</label>
                            <input type="date" name="manager_eval_deadline" x-model="qsManagerDeadline" required
                                   class="w-full px-3 py-2 rounded-xl border border-[#e2e8f0] dark:border-slate-700 bg-slate-50 dark:bg-slate-900/60 text-slate-900 dark:text-white">
                        </div>
                    </div>

                    <div>
                        <label class="block text-slate-700 dark:text-slate-300 mb-1.5">Templates to Send</label>
                        @php $qsActiveTemplates = \Modules\Performance\Models\AppraisalTemplate::where('is_active', true)->orderBy('title')->get(); @endphp
                        <div class="max-h-36 overflow-y-auto space-y-1.5 p-2.5 rounded-xl border border-[#e2e8f0] dark:border-slate-700 bg-slate-50 dark:bg-slate-900/60">
                            @forelse($qsActiveTemplates as $tpl)
                                <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-200 cursor-pointer">
                                    <input type="checkbox" name="template_ids[]" value="{{ $tpl->id }}" checked
                                           class="rounded border-slate-300 dark:border-slate-600 text-blue-600 focus:ring-blue-500">
                                    <span>{{ $tpl->title }}</span>
                                </label>
                            @empty
                                <p class="text-[11px] text-slate-400">No active templates found.</p>
                            @endforelse
                        </div>
                    </div>

                    <div class="p-3 rounded-xl bg-blue-50/70 dark:bg-blue-950/30 border border-blue-200/70 dark:border-blue-800/50 text-[11px] text-blue-700 dark:text-blue-300 font-medium">
                        Each active employee will automatically receive the template mapped to their designation in <strong>Appraisal Templates</strong>.
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" @click="showQuickSendModal = false" class="px-4 py-2 rounded-xl text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">Cancel</button>
                        <button type="submit" class="bg-[#2563eb] hover:bg-[#1d4ed8] text-white px-4 py-2 rounded-xl cursor-pointer">Send Appraisals</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif

    <!-- ========================================================= -->
    <!-- SLIDE-OVER DRAWER: Track Detail View                      -->
    <!-- ========================================================= -->
    <div x-show="activeDrawerTrack !== null" x-cloak class="fixed inset-0 z-50 flex justify-end bg-slate-900/50 backdrop-blur-xs">
        <div @click.away="activeDrawerTrack = null"
             class="bg-white dark:bg-[#111927] border-l border-[#e2e8f0] dark:border-slate-800 w-full max-w-lg h-full shadow-2xl flex flex-col justify-between overflow-y-auto">
            <div class="p-6 space-y-5">
                <div class="flex items-start justify-between gap-4 border-b border-slate-100 dark:border-slate-800 pb-4">
                    <div>
                        <span class="text-[11px] font-semibold uppercase tracking-wider text-blue-600 dark:text-blue-400" x-text="activeDrawerTrack + ' Track'"></span>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mt-0.5" x-text="activeDrawerTrack + ' Reviews'"></h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                            Evaluation cycles and submission progress for this review track.
                        </p>
                    </div>
                    <button type="button" @click="activeDrawerTrack = null" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">
                        <i class="ph ph-x text-lg"></i>
                    </button>
                </div>

                <div class="space-y-3">
                    <template x-for="dc in drawerCycles" :key="dc.id">
                        <div class="p-4 rounded-xl border border-[#e2e8f0] dark:border-slate-800 bg-slate-50/60 dark:bg-slate-900/40 space-y-3">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <h4 class="text-sm font-bold text-slate-900 dark:text-white" x-text="dc.name"></h4>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums" x-text="dc.period"></p>
                                </div>
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold border shrink-0"
                                      :class="dc.status === 'Active' ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-400' : 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-300'"
                                      x-text="dc.status"></span>
                            </div>
                            <div class="flex items-center gap-3">
                                <div class="flex-1 h-1.5 bg-slate-200 dark:bg-slate-800 rounded-full overflow-hidden">
                                    <div class="h-full bg-[#2563eb] rounded-full" :style="'width: ' + dc.progress + '%'"></div>
                                </div>
                                <span class="text-xs font-semibold text-slate-700 dark:text-slate-300 tabular-nums" x-text="dc.submitted + '/' + dc.total + ' (' + dc.progress + '%)'"></span>
                            </div>
                            <div class="flex justify-end">
                                <a :href="dc.url" class="text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline">
                                    <span x-text="dc.actionLabel"></span> &rarr;
                                </a>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <div class="p-4 border-t border-slate-100 dark:border-slate-800 flex justify-end">
                <button type="button" @click="activeDrawerTrack = null" class="px-4 py-2 rounded-xl text-xs font-semibold bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 cursor-pointer">
                    Close
                </button>
            </div>
        </div>
    </div>

    <!-- ========================================================= -->
    <!-- MODAL: Create Appraisal Cycle                             -->
    <!-- ========================================================= -->
    <div x-show="showCycleModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
        <div @click.away="showCycleModal = false" class="bg-white dark:bg-[#111927] border border-slate-200 dark:border-slate-800 rounded-2xl p-6 sm:p-7 max-w-2xl w-full shadow-2xl space-y-5 overflow-visible"
             x-data="cyclePresetForm()">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700 flex items-center justify-center">
                        <i class="ph ph-calendar-plus text-lg"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Activate & Send Appraisals</h3>
                        <p class="text-[11px] text-slate-400 font-medium">Activate a cycle and send designation-matched appraisals to all employees</p>
                    </div>
                </div>
                <button type="button" @click="showCycleModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer"><i class="ph ph-x text-lg"></i></button>
            </div>

            <form action="{{ route('appraisal.cycles.store') }}" method="POST" class="space-y-4 text-xs font-semibold">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-slate-700 dark:text-slate-300 mb-1.5">Cycle Name *</label>
                        <input type="text" name="name" x-model="cycleName" required placeholder="e.g. FY 2026/2027 Q3 Review"
                               class="w-full px-3 py-2 rounded-xl border border-[#e2e8f0] dark:border-slate-700 bg-slate-50 dark:bg-slate-900/60 text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-slate-700 dark:text-slate-300 mb-1.5">Category *</label>
                        <select name="cycle_type" x-model="cycleType"
                                class="w-full px-3 py-2 rounded-xl border border-[#e2e8f0] dark:border-slate-700 bg-slate-50 dark:bg-slate-900/60 text-slate-900 dark:text-white">
                            <option value="mid_year">Quarterly / Mid-Year Review</option>
                            <option value="year_end">Bi-Annual / Year-End Review</option>
                        </select>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                    <button type="button" @click="showCycleModal = false" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit" class="bg-[#2563eb] hover:bg-[#1d4ed8] text-white px-5 py-2 rounded-xl text-xs font-semibold cursor-pointer">
                        Activate & Send
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>

<script>
function cyclePresetForm() {
    return {
        cycleType: 'mid_year',
        cycleName: '',
    };
}
</script>
@else
@php
    $cat = request('category');
    $isQuarterlyCat = $cat === 'quarterly';
    $catTitle = $isQuarterlyCat ? 'Quarterly Reviews' : 'Bi-Annual Reviews';
    $selectedQuarter = $isQuarterlyCat ? request('quarter', 'all') : 'all';
    $selectedHalf = !$isQuarterlyCat ? request('half', 'all') : 'all';
    $selectedYear = request('year', 'all');

    $availableYears = ($appraisals ?? collect())
        ->map(fn($app) => $app->cycle?->start_date ? \Carbon\Carbon::parse($app->cycle->start_date)->format('Y') : null)
        ->filter()
        ->unique()
        ->sortDesc()
        ->values();

    $matchesQuarterAndYear = function($app) use ($isQuarterlyCat, $selectedQuarter, $selectedHalf, $selectedYear) {
        if ($selectedYear !== 'all') {
            $appYear = $app->cycle?->start_date ? \Carbon\Carbon::parse($app->cycle->start_date)->format('Y') : null;
            if ($appYear !== (string) $selectedYear) return false;
        }
        if ($isQuarterlyCat) {
            if ($selectedQuarter === 'all') return true;
            $q = 'Q1';
            if ($app->cycle && preg_match('/\b(Q[1-4])\b/i', $app->cycle->name ?? '', $qm)) {
                $q = strtoupper($qm[1]);
            }
            return $q === strtoupper($selectedQuarter);
        } else {
            if ($selectedHalf === 'all') return true;
            $cName = strtolower($app->cycle->name ?? '');
            $isH1 = str_contains($cName, 'h1') || str_contains($cName, 'first half') || ($app->cycle && $app->cycle->isMidYear());
            return strtoupper($selectedHalf) === 'H1' ? $isH1 : !$isH1;
        }
    };

    $catSelf = ($myAppraisals ?? collect())->filter(function($app) use ($isQuarterlyCat, $matchesQuarterAndYear) {
        $inCat = $isQuarterlyCat ? (bool) $app->cycle?->isMidYear() : !$app->cycle?->isMidYear();
        return $inCat && $matchesQuarterAndYear($app);
    })->values();

    $catCurrent = $catSelf->firstWhere('cycle.status', 'Active') ?? $catSelf->first();
    $catPast = $catCurrent ? $catSelf->reject(fn($a) => $a->id === $catCurrent->id)->values() : collect();

    $catRosterAll = ($appraisals ?? collect())->filter(function($app) use ($isQuarterlyCat, $matchesQuarterAndYear) {
        $inCat = $isQuarterlyCat ? (bool) $app->cycle?->isMidYear() : !$app->cycle?->isMidYear();
        return $inCat && $matchesQuarterAndYear($app);
    })->values();

    $perPage = 24; // 6 rows of 4 cards on desktop
    $currentPage = \Illuminate\Pagination\Paginator::resolveCurrentPage('page');
    $catRoster = new \Illuminate\Pagination\LengthAwarePaginator(
        $catRosterAll->forPage($currentPage, $perPage)->values(),
        $catRosterAll->count(),
        $perPage,
        $currentPage,
        ['path' => request()->url(), 'query' => request()->query()]
    );
@endphp
<div class="space-y-6" x-data="{
    activeTab: '{{ request('tab', in_array($role, ['Super Admin', 'HR Lead', 'Manager']) ? 'roster' : 'self') }}',
    searchFilter: '',
    statusFilter: '',
    deptFilter: '',
    viewMode: localStorage.getItem('appraisalViewMode') || 'card',
    rosterViewMode: localStorage.getItem('appraisalViewMode') || 'card',
    setViewMode(m) {
        this.viewMode = m;
        this.rosterViewMode = m;
        localStorage.setItem('appraisalViewMode', m);
    }
}">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <a href="{{ route('appraisal.index', array_filter(['tab' => request('tab')])) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-white dark:bg-[#111927] border border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors">
                <i class="ph ph-arrow-left"></i>
                <span>All Categories</span>
            </a>
            <span class="text-slate-300 dark:text-slate-700">/</span>
            <h1 class="text-lg sm:text-xl font-bold text-slate-900 dark:text-white">{{ $catTitle }}</h1>
        </div>

        <div class="flex items-center gap-2 self-start sm:self-auto">
            <form method="GET" action="{{ route('appraisal.index') }}" class="inline-flex items-center">
                <input type="hidden" name="category" value="{{ $cat }}">
                @if($isQuarterlyCat && $selectedQuarter !== 'all')
                    <input type="hidden" name="quarter" value="{{ $selectedQuarter }}">
                @endif
                @if(request('tab'))
                    <input type="hidden" name="tab" value="{{ request('tab') }}">
                @endif
                <select name="year" onchange="this.form.submit()" class="px-3 py-1.5 rounded-xl text-xs font-semibold bg-white dark:bg-[#111927] border border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-blue-500/25 cursor-pointer">
                    <option value="all" {{ $selectedYear === 'all' ? 'selected' : '' }}>All Years</option>
                    @foreach($availableYears as $yr)
                        <option value="{{ $yr }}" {{ (string)$selectedYear === (string)$yr ? 'selected' : '' }}>{{ $yr }}</option>
                    @endforeach
                </select>
            </form>

            @if($isQuarterlyCat)
                <a href="{{ route('appraisal.index', array_filter(['category' => 'quarterly', 'year' => $selectedYear !== 'all' ? $selectedYear : null, 'tab' => request('tab')])) }}"
                   class="px-3 py-1.5 rounded-xl text-xs font-semibold border transition-all {{ $selectedQuarter === 'all' ? 'bg-blue-600 text-white border-blue-600' : 'bg-white dark:bg-[#111927] text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-800 hover:bg-slate-50' }}">
                    All Quarters
                </a>
            @else
                <a href="{{ route('appraisal.index', array_filter(['category' => 'biannual', 'year' => $selectedYear !== 'all' ? $selectedYear : null, 'tab' => request('tab')])) }}"
                   class="px-3 py-1.5 rounded-xl text-xs font-semibold border transition-all {{ $selectedHalf === 'all' ? 'bg-blue-600 text-white border-blue-600' : 'bg-white dark:bg-[#111927] text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-800 hover:bg-slate-50' }}">
                    All Periods
                </a>
            @endif
        </div>
    </div>

    @php
        $quarterlyCatsJson = \Illuminate\Support\Facades\DB::table('settings')->where('key', 'appraisal_quarterly_categories')->value('value');
        $biannualCatsJson = \Illuminate\Support\Facades\DB::table('settings')->where('key', 'appraisal_biannual_categories')->value('value');
        $quarterlySubCats = json_decode($quarterlyCatsJson ?: '[]', true);
        if (empty($quarterlySubCats)) {
            $quarterlySubCats = [
                ['code' => 'Q1', 'title' => 'Quarter 1 (Q1)', 'sub' => 'Apr – Jun'],
                ['code' => 'Q2', 'title' => 'Quarter 2 (Q2)', 'sub' => 'Jul – Sep'],
                ['code' => 'Q3', 'title' => 'Quarter 3 (Q3)', 'sub' => 'Oct – Dec'],
                ['code' => 'Q4', 'title' => 'Quarter 4 (Q4)', 'sub' => 'Jan – Mar'],
            ];
        }
        $biannualSubCats = json_decode($biannualCatsJson ?: '[]', true);
        if (empty($biannualSubCats)) {
            $biannualSubCats = [
                ['code' => 'H1', 'title' => 'Half 1 (H1)', 'sub' => 'Apr – Sep (Mid-Year)'],
                ['code' => 'H2', 'title' => 'Half 2 (H2)', 'sub' => 'Oct – Mar (Year-End)'],
            ];
        }
    @endphp

    @if($isQuarterlyCat)
        <!-- Quarter Sub-Category Cards -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach($quarterlySubCats as $qMeta)
                @php $qKey = $qMeta['code'] ?? 'Q1'; @endphp
                <a href="{{ route('appraisal.index', array_filter(['category' => 'quarterly', 'quarter' => $qKey, 'year' => $selectedYear !== 'all' ? $selectedYear : null, 'tab' => request('tab')])) }}"
                   class="p-4 rounded-2xl border transition-all flex items-center justify-between gap-3 {{ $selectedQuarter === $qKey ? 'bg-blue-50/70 dark:bg-blue-950/40 border-blue-500 ring-2 ring-blue-500/15' : 'bg-white dark:bg-[#111927] border-slate-200/90 dark:border-slate-800 hover:border-blue-300 dark:hover:border-blue-700/70' }}">
                    <div>
                        <div class="text-sm font-bold text-slate-900 dark:text-white">{{ $qMeta['title'] ?? $qKey }}</div>
                        <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">{{ $qMeta['sub'] ?? '' }}</div>
                    </div>
                    <span class="w-8 h-8 rounded-xl flex items-center justify-center text-xs font-black shrink-0 {{ $selectedQuarter === $qKey ? 'bg-blue-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300' }}">
                        {{ $qKey }}
                    </span>
                </a>
            @endforeach
        </div>
    @else
        <!-- Bi-Annual Sub-Category Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            @foreach($biannualSubCats as $hMeta)
                @php $hKey = $hMeta['code'] ?? 'H1'; @endphp
                <a href="{{ route('appraisal.index', array_filter(['category' => 'biannual', 'half' => $hKey, 'year' => $selectedYear !== 'all' ? $selectedYear : null, 'tab' => request('tab')])) }}"
                   class="p-4 rounded-2xl border transition-all flex items-center justify-between gap-3 {{ $selectedHalf === $hKey ? 'bg-blue-50/70 dark:bg-blue-950/40 border-blue-500 ring-2 ring-blue-500/15' : 'bg-white dark:bg-[#111927] border-slate-200/90 dark:border-slate-800 hover:border-blue-300 dark:hover:border-blue-700/70' }}">
                    <div>
                        <div class="text-sm font-bold text-slate-900 dark:text-white">{{ $hMeta['title'] ?? $hKey }}</div>
                        <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">{{ $hMeta['sub'] ?? '' }}</div>
                    </div>
                    <span class="w-8 h-8 rounded-xl flex items-center justify-center text-xs font-black shrink-0 {{ $selectedHalf === $hKey ? 'bg-blue-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300' }}">
                        {{ $hKey }}
                    </span>
                </a>
            @endforeach
        </div>
    @endif

    <!-- Single Unified Toolbar: Search, Department Filter & View Switcher -->
    <div class="bg-white dark:bg-[#111927] border border-[#e2e8f0] dark:border-slate-800 rounded-2xl p-3.5 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div class="flex flex-col sm:flex-row sm:items-center gap-3 flex-1 min-w-0">
            <div class="relative flex-1 min-w-0">
                <i class="ph ph-magnifying-glass text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 text-sm pointer-events-none"></i>
                <input type="text"
                       x-model="searchFilter"
                       placeholder="Search by employee name or ID..."
                       class="w-full pl-9 pr-3 py-2 rounded-xl text-xs font-medium bg-slate-50 dark:bg-slate-900/60 border border-[#e2e8f0] dark:border-slate-700 text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-500/25 focus:border-blue-500">
            </div>

            @if(isset($departments) && $departments->isNotEmpty())
                <div class="w-full sm:w-52 shrink-0">
                    <select x-model="deptFilter"
                            class="w-full px-3 py-2 rounded-xl text-xs font-semibold bg-slate-50 dark:bg-slate-900/60 border border-[#e2e8f0] dark:border-slate-700 text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500/25 focus:border-blue-500">
                        <option value="">All Departments</option>
                        @foreach($departments as $dept)
                            <option value="{{ $dept->name }}">{{ $dept->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <button type="button"
                    x-show="searchFilter || deptFilter"
                    x-cloak
                    @click="searchFilter = ''; deptFilter = '';"
                    class="px-3 py-2 rounded-xl text-xs font-semibold bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 transition-colors cursor-pointer shrink-0">
                Reset
            </button>
        </div>

        <div class="inline-flex items-center p-1 rounded-xl bg-slate-100 dark:bg-slate-800/80 border border-slate-200/70 dark:border-slate-700/70 self-start lg:self-auto shrink-0">
            <button type="button" @click="setViewMode('table')"
                    :class="viewMode === 'table' ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-xs' : 'text-slate-500 dark:text-slate-400'"
                    class="px-3 py-1 rounded-lg text-xs font-semibold transition-all cursor-pointer flex items-center gap-1.5">
                <i class="ph ph-table"></i>
                <span>Table</span>
            </button>
            <button type="button" @click="setViewMode('card')"
                    :class="viewMode === 'card' ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-xs' : 'text-slate-500 dark:text-slate-400'"
                    class="px-3 py-1 rounded-lg text-xs font-semibold transition-all cursor-pointer flex items-center gap-1.5">
                <i class="ph ph-squares-four"></i>
                <span>Cards</span>
            </button>
        </div>
    </div>

    <!-- TAB 1: MY APPRAISALS -->
    <div x-show="activeTab === 'self'" class="space-y-6">
        @if($catSelf->isEmpty())
            <div class="bg-white dark:bg-[#111927] border border-slate-200/90 dark:border-slate-800 rounded-2xl p-12 text-center space-y-2">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">No {{ $catTitle }} Assigned</h3>
                <p class="text-xs text-slate-400">You do not currently have any appraisals in this track.</p>
            </div>
        @else
            <div x-show="viewMode === 'table'">
                @include('pages.partials.appraisal-self-table', ['apps' => $catSelf])
            </div>
            <div x-show="viewMode === 'card'" class="space-y-6">
                @if($catCurrent)
                    <div class="space-y-3">
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-blue-600 dark:bg-blue-400"></span>
                            <h3 class="text-xs font-black uppercase tracking-wider text-slate-600 dark:text-slate-400">Current Appraisal</h3>
                        </div>
                        @include('pages.partials.appraisal-roster-cards', ['apps' => collect([$catCurrent]), 'category' => $cat, 'isSelfView' => true])
                    </div>
                @endif
                @if($catPast->isNotEmpty())
                    <div class="space-y-3 pt-2">
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-slate-400 dark:bg-slate-600"></span>
                            <h3 class="text-xs font-black uppercase tracking-wider text-slate-600 dark:text-slate-400">Past Appraisals ({{ $catPast->count() }})</h3>
                        </div>
                        @include('pages.partials.appraisal-roster-cards', ['apps' => $catPast, 'category' => $cat, 'isSelfView' => true])
                    </div>
                @endif
            </div>
        @endif
    </div>

    <!-- TAB 2: EMPLOYEES ROSTER (Manager/HOD = Department Only, HR/Admin = All) -->
    @if(in_array($role, ['Super Admin', 'HR Lead', 'Manager']))
    <div x-show="activeTab === 'roster'" class="space-y-4">
        @if($catRoster->isEmpty())
            <div class="bg-white dark:bg-[#111927] border border-slate-200/90 dark:border-slate-800 rounded-2xl p-12 text-center space-y-2">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">No Employee Appraisals Found</h3>
                <p class="text-xs text-slate-400">No appraisals found for this track.</p>
            </div>
        @else
            <div x-show="viewMode === 'table'" class="bg-white dark:bg-[#111927] border border-slate-200/90 dark:border-slate-800 rounded-2xl overflow-hidden shadow-xs">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 dark:bg-slate-800/50 text-[11px] font-black uppercase text-slate-500 dark:text-slate-400 border-b border-slate-200/80 dark:border-slate-800">
                            <tr>
                                <th class="p-3.5 pl-5">Employee</th>
                                <th class="p-3.5">Department</th>
                                <th class="p-3.5">Cycle</th>
                                <th class="p-3.5">Status</th>
                                <th class="p-3.5">Score</th>
                                <th class="p-3.5 pr-5 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                            @foreach($catRoster as $app)
                                @php
                                    $rowName = $app->employee?->user?->name ?? 'Employee';
                                    $rowId = $app->employee?->employee_id_number ?? '';
                                    $rowDept = $app->employee?->department?->name ?? 'General';
                                    $rowSearch = strtolower($rowName . ' ' . $rowId . ' ' . $rowDept);
                                @endphp
                                <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/30"
                                    x-show="(!searchFilter || '{{ $rowSearch }}'.includes(searchFilter.toLowerCase().trim())) && (!deptFilter || '{{ $rowDept }}' === deptFilter)">
                                    <td class="p-3.5 pl-5 font-semibold text-slate-900 dark:text-white">
                                        {{ $rowName }}
                                    </td>
                                    <td class="p-3.5 text-slate-600 dark:text-slate-300">{{ $rowDept }}</td>
                                    <td class="p-3.5 text-slate-600 dark:text-slate-300">{{ $app->cycle?->name ?? '—' }}</td>
                                    <td class="p-3.5 text-slate-600 dark:text-slate-300">{{ ucwords(str_replace('_', ' ', $app->status)) }}</td>
                                    <td class="p-3.5 font-semibold text-slate-900 dark:text-white">{{ $app->overall_score ? number_format($app->overall_score, 2) . ' / 5.00' : '—' }}</td>
                                    <td class="p-3.5 pr-5 text-right">
                                        <a href="{{ route('appraisal.show', $app->id) }}" class="text-blue-600 dark:text-blue-400 font-semibold hover:underline">Review &rarr;</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div x-show="viewMode === 'card'">
                @include('pages.partials.appraisal-roster-cards', ['apps' => $catRoster, 'category' => $cat, 'isSelfView' => false])
            </div>

            @if($catRoster->hasPages())
                <div class="pt-4">
                    {{ $catRoster->links() }}
                </div>
            @endif
        @endif
    </div>
    @endif
</div>
@endif
@endsection
