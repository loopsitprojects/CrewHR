@php
    $cStart = $app->cycle?->start_date ? \Carbon\Carbon::parse($app->cycle->start_date)->startOfDay() : null;
    $cEnd = $app->cycle?->end_date ? \Carbon\Carbon::parse($app->cycle->end_date)->startOfDay() : null;
    $pStart = $app->cycle?->performance_period_start ? \Carbon\Carbon::parse($app->cycle->performance_period_start) : null;
    $pEnd = $app->cycle?->performance_period_end ? \Carbon\Carbon::parse($app->cycle->performance_period_end) : null;

    $dueDate = $app->self_eval_deadline ? \Carbon\Carbon::parse($app->self_eval_deadline)->startOfDay() : ($cEnd ?: null);
    $today = \Carbon\Carbon::now()->startOfDay();

    $dueRelativeText = '';
    $dueRelativeClass = 'text-slate-400 dark:text-slate-500';

    if ($app->status === 'completed') {
        $dueRelativeText = 'Finalized';
    } elseif ($cStart && $cStart->isFuture()) {
        $dueRelativeText = 'Opens ' . $cStart->format('d M Y');
        $dueRelativeClass = 'text-slate-400 dark:text-slate-400 font-semibold';
    } elseif ($dueDate) {
        if ($dueDate->isPast()) {
            $days = (int) $dueDate->diffInDays($today);
            $dueRelativeText = $days === 0 ? 'Overdue today' : ($days === 1 ? 'Overdue by 1 day' : "Overdue by {$days} days");
            $dueRelativeClass = 'text-rose-600 dark:text-rose-400 font-semibold';
        } elseif ($dueDate->isToday()) {
            $dueRelativeText = 'Due today';
            $dueRelativeClass = 'text-amber-600 dark:text-amber-400 font-semibold';
        } else {
            $days = (int) $today->diffInDays($dueDate);
            $dueRelativeText = $days === 1 ? 'Due tomorrow' : "Due in {$days} days";
            $dueRelativeClass = 'text-amber-600/90 dark:text-amber-400/90 font-semibold';
        }
    } else {
        $dueRelativeText = 'No deadline';
    }

    $evaluatorName = $app->reportingManager?->user?->name 
        ?? $app->hod?->user?->name 
        ?? 'Arosh';
@endphp

<div class="bg-white dark:bg-[#111927] border border-slate-200/90 dark:border-slate-800/90 rounded-2xl p-5 shadow-xs hover:border-slate-300 dark:hover:border-slate-700 transition-all flex flex-col justify-between space-y-4">
    <div class="space-y-3.5">
        <!-- Top Row: Cycle Title & Badges -->
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0 space-y-1.5">
                <a href="{{ route('appraisal.show', $app->id) }}" class="font-extrabold text-sm sm:text-base text-slate-900 dark:text-white hover:text-blue-600 dark:hover:text-blue-400 block truncate transition-colors">
                    {{ $app->cycle?->name ?? 'Performance Review' }}
                </a>
                
                <!-- Period with Clock Icon -->
                <div class="text-xs text-slate-500 dark:text-slate-400 flex items-center gap-1.5 font-medium">
                    <i class="ph ph-clock text-slate-400 text-sm"></i>
                    <span>Period: {{ $app->cycle?->performance_period ?: ($app->cycle?->isMidYear() ? 'April to September' : ($pStart && $pEnd ? $pStart->format('M Y') . ' – ' . $pEnd->format('M Y') : 'Full Period')) }}</span>
                </div>
            </div>

            <!-- Evaluator Pill -->
            <div class="shrink-0 text-right">
                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800 text-[11px] font-bold text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700/60">
                    <span class="text-slate-400 font-medium">Mgr:</span> {{ $evaluatorName }}
                </span>
            </div>
        </div>

        <!-- Middle Details Grid: Status, Due Date, Score & Band -->
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 pt-3 border-t border-slate-100 dark:border-slate-800/80 text-xs">
            <!-- 1. Status Badge -->
            <div>
                <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500 mb-1">Status</span>
                @if($app->status === 'completed')
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800/60">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 shrink-0"></span>
                        <span>Finalized</span>
                    </span>
                @elseif($app->status === 'pending_self_eval')
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-400 border border-amber-200 dark:border-amber-800/60">
                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500 shrink-0"></span>
                        <span>Pending Self-Eval</span>
                    </span>
                @elseif($app->status === 'pending_manager_eval' || $app->status === 'submitted_self_eval')
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-400 border border-blue-200 dark:border-blue-800/60">
                        <span class="w-1.5 h-1.5 rounded-full bg-blue-500 shrink-0"></span>
                        <span>Manager Review</span>
                    </span>
                @elseif($app->status === 'pending_hod_eval' || $app->status === 'submitted_manager_eval')
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-800/60">
                        <span class="w-1.5 h-1.5 rounded-full bg-indigo-500 shrink-0"></span>
                        <span>HOD Review</span>
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400 shrink-0"></span>
                        <span>In Review</span>
                    </span>
                @endif
            </div>

            <!-- 2. Due Date -->
            <div>
                <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500 mb-1">Due Date</span>
                <span class="font-bold text-slate-800 dark:text-slate-200 block text-xs">
                    {{ $dueDate ? $dueDate->format('d M Y') : '—' }}
                </span>
                <span class="text-[10px] block {{ $dueRelativeClass }} font-medium">
                    {{ $dueRelativeText }}
                </span>
            </div>

            <!-- 3. Score & Band -->
            <div class="col-span-2 sm:col-span-1">
                <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500 mb-1">Score &amp; Band</span>
                @if($app->total_weighted_score > 0)
                    <div class="font-bold text-slate-900 dark:text-white text-xs flex items-center gap-1.5 flex-wrap">
                        <span>{{ number_format($app->total_weighted_score, 2) }} / 5.00</span>
                        @if($app->performance_band)
                            <span class="text-slate-400 font-normal">&bull;</span>
                            <span class="text-[11px] font-semibold text-slate-700 dark:text-slate-300">{{ $app->performance_band }}</span>
                        @endif
                    </div>
                @else
                    <span class="text-slate-400 dark:text-slate-500 text-xs font-semibold">—</span>
                @endif
            </div>
        </div>
    </div>

    <!-- Full-Width View Form Action Button -->
    <div class="pt-2">
        <a href="{{ route('appraisal.show', $app->id) }}" class="w-full py-2.5 rounded-xl text-xs font-bold text-center border border-slate-300/80 hover:border-slate-400 dark:border-slate-700 dark:hover:border-slate-600 text-slate-800 dark:text-slate-200 hover:text-slate-950 dark:hover:text-white bg-slate-50 hover:bg-slate-100 dark:bg-slate-800/50 dark:hover:bg-slate-800 transition-all flex items-center justify-center gap-1.5 cursor-pointer shadow-2xs">
            <span>View Form</span>
            <i class="ph ph-arrow-square-out text-sm"></i>
        </a>
    </div>
</div>
