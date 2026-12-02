@extends('layouts.app', ['title' => 'Loops HR - Review Appraisals', 'breadcrumb' => 'Review Appraisals'])

@section('content')
<div class="space-y-6" x-data="{
    viewMode: localStorage.getItem('reviewAppraisalsViewMode') || 'table',
    setViewMode(m) {
        this.viewMode = m;
        localStorage.setItem('reviewAppraisalsViewMode', m);
    }
}">

    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-black text-slate-900 dark:text-white">
                Review Appraisals
            </h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                Employee self-evaluations submitted for Manager, HOD, and HR review.
            </p>
        </div>

        <div class="flex items-center gap-3">
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-blue-50 text-blue-700 dark:bg-blue-950/60 dark:text-blue-300 border border-blue-200/80 dark:border-blue-800/60">
                <i class="ph ph-clipboard-text text-sm"></i>
                <span>{{ $appraisals->count() }} {{ Str::plural('Submission', $appraisals->count()) }}</span>
            </span>

            <div class="inline-flex items-center p-1 rounded-xl bg-slate-100 dark:bg-slate-800/80 border border-slate-200/70 dark:border-slate-700/70">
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
    </div>

    <!-- Filters Bar -->
    <form method="GET" action="{{ route('appraisal.review') }}" class="bg-white dark:bg-[#111927] rounded-2xl border border-slate-200/90 dark:border-white/[0.08] p-4 shadow-sm">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1">Search Employee</label>
                <input type="text" name="search" value="{{ $search }}" placeholder="Name, email or ID..."
                       class="w-full px-3 py-2 rounded-xl text-xs font-semibold bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500/30">
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1">Review Cycle</label>
                <select name="cycle_id" class="w-full px-3 py-2 rounded-xl text-xs font-semibold bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500/30">
                    <option value="">All Cycles</option>
                    @foreach($cycles as $cycle)
                        <option value="{{ $cycle->id }}" {{ $selectedCycleId == $cycle->id ? 'selected' : '' }}>
                            {{ preg_replace('/\bFY\s*(\d{4})\/\d{4}\b/', '$1', $cycle->name) }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1">Department</label>
                <select name="department_id" class="w-full px-3 py-2 rounded-xl text-xs font-semibold bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500/30">
                    <option value="">All Departments</option>
                    @foreach($departments as $dept)
                        <option value="{{ $dept->id }}" {{ $selectedDeptId == $dept->id ? 'selected' : '' }}>
                            {{ $dept->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1">Review Status</label>
                <select name="status" class="w-full px-3 py-2 rounded-xl text-xs font-semibold bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500/30">
                    <option value="pending_review" {{ $selectedStatus === 'pending_review' ? 'selected' : '' }}>Awaiting Review</option>
                    <option value="completed" {{ $selectedStatus === 'completed' ? 'selected' : '' }}>Finalized / Completed</option>
                    <option value="all" {{ $selectedStatus === 'all' ? 'selected' : '' }}>All Submitted</option>
                </select>
            </div>

            <div class="flex items-center gap-2">
                <button type="submit" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-xl text-xs font-bold transition-all cursor-pointer">
                    Filter
                </button>
                @if($search || $selectedCycleId || $selectedDeptId || $selectedStatus !== 'pending_review')
                    <a href="{{ route('appraisal.review') }}" class="px-3 py-2 rounded-xl text-xs font-bold bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 transition-colors">
                        Reset
                    </a>
                @endif
            </div>
        </div>
    </form>

    <!-- Submissions Table / Cards -->
    @if($appraisals->isEmpty())
        <div class="bg-white dark:bg-[#111927] rounded-2xl border border-slate-200/90 dark:border-white/[0.08] shadow-sm p-12 text-center space-y-2">
            <div class="w-12 h-12 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 mx-auto flex items-center justify-center">
                <i class="ph ph-clipboard-text text-2xl"></i>
            </div>
            <h3 class="text-sm font-black text-slate-800 dark:text-white">No submitted appraisals found</h3>
            <p class="text-xs text-slate-500 dark:text-slate-400">
                There are currently no employee appraisals matching your filter criteria.
            </p>
        </div>
    @else
        <!-- Table View -->
        <div x-show="viewMode === 'table'" class="bg-white dark:bg-[#111927] rounded-2xl border border-slate-200/90 dark:border-white/[0.08] shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-slate-100 dark:border-slate-800/80 bg-slate-50/70 dark:bg-slate-900/40 text-[10px] font-black uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            <th class="py-3.5 px-5">Employee</th>
                            <th class="py-3.5 px-4">Department</th>
                            <th class="py-3.5 px-4">Cycle</th>
                            <th class="py-3.5 px-4">Submitted On</th>
                            <th class="py-3.5 px-4">Status</th>
                            <th class="py-3.5 px-4">Score</th>
                            <th class="py-3.5 px-5 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800/70 text-xs">
                        @foreach($appraisals as $app)
                            @php
                                $empName = $app->employee?->user?->name ?? 'Employee';
                                $initials = strtoupper(substr($empName, 0, 2));
                                $statusBadge = match($app->status) {
                                    'submitted_self_eval', 'pending_manager_eval' => ['label' => 'Pending Manager', 'class' => 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300'],
                                    'submitted_manager_eval', 'pending_hod_eval' => ['label' => 'Pending HOD', 'class' => 'bg-purple-100 text-purple-800 dark:bg-purple-950/60 dark:text-purple-300'],
                                    'completed' => ['label' => 'Finalized', 'class' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300'],
                                    default => ['label' => ucwords(str_replace('_', ' ', $app->status)), 'class' => 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300'],
                                };
                            @endphp
                            <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/30 transition-colors">
                                <td class="py-3.5 px-5">
                                    <div class="flex items-center gap-3">
                                        <div class="w-8 h-8 rounded-full bg-blue-600 text-white text-[11px] font-black flex items-center justify-center shrink-0">
                                            {{ $initials }}
                                        </div>
                                        <div>
                                            <div class="font-bold text-slate-900 dark:text-white">{{ $empName }}</div>
                                            <div class="text-[11px] text-slate-500 dark:text-slate-400">
                                                {{ $app->employee?->designation?->name ?? 'Staff' }} &bull; {{ $app->employee?->employee_id_number ?? '' }}
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 font-semibold text-slate-700 dark:text-slate-300">
                                    {{ $app->employee?->department?->name ?? 'General' }}
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="font-semibold text-slate-800 dark:text-slate-200">{{ $app->cycle?->name ? preg_replace('/\bFY\s*(\d{4})\/\d{4}\b/', '$1', $app->cycle->name) : 'N/A' }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $app->template?->title ?? '' }}</div>
                                </td>
                                <td class="py-3.5 px-4 font-semibold text-slate-600 dark:text-slate-400">
                                    {{ $app->self_submitted_at ? $app->self_submitted_at->format('d M Y, h:i A') : '—' }}
                                </td>
                                <td class="py-3.5 px-4">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold {{ $statusBadge['class'] }}">
                                        <span class="w-1.5 h-1.5 rounded-full bg-current"></span>
                                        {{ $statusBadge['label'] }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 font-bold text-slate-800 dark:text-slate-200">
                                    @if($app->total_weighted_score > 0)
                                        {{ number_format($app->total_weighted_score, 2) }} <span class="text-slate-400 font-normal">/ 5.00</span>
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-5 text-right">
                                    <a href="{{ route('appraisal.show', $app->id) }}"
                                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-blue-50 hover:bg-blue-100 text-blue-700 dark:bg-blue-950/60 dark:hover:bg-blue-900/60 dark:text-blue-300 border border-blue-200/70 dark:border-blue-800/60 transition-colors">
                                        <span>Review</span>
                                        <i class="ph ph-arrow-right text-xs"></i>
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Card View -->
        <div x-show="viewMode === 'card'" x-cloak class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($appraisals as $app)
                @php
                    $empName = $app->employee?->user?->name ?? 'Employee';
                    $initials = strtoupper(substr($empName, 0, 2));
                    $cycleTitle = $app->cycle?->name ? preg_replace('/\bFY\s*(\d{4})\/\d{4}\b/', '$1', $app->cycle->name) : 'N/A';
                    $statusBadge = match($app->status) {
                        'submitted_self_eval', 'pending_manager_eval' => ['label' => 'Pending Manager', 'class' => 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300'],
                        'submitted_manager_eval', 'pending_hod_eval' => ['label' => 'Pending HOD', 'class' => 'bg-purple-100 text-purple-800 dark:bg-purple-950/60 dark:text-purple-300'],
                        'completed' => ['label' => 'Finalized', 'class' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300'],
                        default => ['label' => ucwords(str_replace('_', ' ', $app->status)), 'class' => 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300'],
                    };
                @endphp
                <div class="bg-white dark:bg-[#111927] border border-slate-200/90 dark:border-slate-800 rounded-2xl p-4 shadow-xs flex flex-col justify-between space-y-4 hover:border-blue-300 dark:hover:border-blue-700/70 transition-all">
                        <div class="space-y-3">
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex items-center gap-3 min-w-0">
                                    <div class="w-9 h-9 rounded-full bg-blue-600 text-white text-xs font-black flex items-center justify-center shrink-0">
                                        {{ $initials }}
                                    </div>
                                    <div class="min-w-0">
                                        <div class="font-bold text-sm text-slate-900 dark:text-white truncate">{{ $empName }}</div>
                                        <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate">{{ $app->employee?->department?->name ?? 'General' }}</div>
                                    </div>
                                </div>
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold shrink-0 {{ $statusBadge['class'] }}">
                                    <span class="w-1.5 h-1.5 rounded-full bg-current"></span>
                                    {{ $statusBadge['label'] }}
                                </span>
                            </div>

                            <div class="pt-2 border-t border-slate-200/70 dark:border-slate-800 space-y-1.5 text-xs">
                                <div class="font-semibold text-slate-800 dark:text-slate-200 truncate">{{ $cycleTitle }}</div>
                                <div class="flex items-center justify-between text-[11px] text-slate-500 dark:text-slate-400">
                                    <span>Submitted: {{ $app->self_submitted_at ? $app->self_submitted_at->format('d M Y') : '—' }}</span>
                                    <span class="font-bold text-slate-800 dark:text-slate-200">
                                        {{ $app->total_weighted_score > 0 ? number_format($app->total_weighted_score, 2) . ' / 5.00' : '—' }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <a href="{{ route('appraisal.show', $app->id) }}"
                           class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold bg-blue-50 hover:bg-blue-100 text-blue-700 dark:bg-blue-950/60 dark:hover:bg-blue-900/60 dark:text-blue-300 border border-blue-200/70 dark:border-blue-800/60 transition-colors">
                            <span>Review</span>
                            <i class="ph ph-arrow-right text-xs"></i>
                        </a>
                    </div>
                @endforeach
            </div>
        @endif

</div>
@endsection
