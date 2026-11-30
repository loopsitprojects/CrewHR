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

    $isPrimaryAction = ($app->cycle?->status === 'Active' || ($dueDate && $dueDate->isPast())) && $app->status === 'pending_self_eval';
@endphp

<div class="space-y-3">
    <!-- Section Title Indicator -->
    <div class="flex items-center gap-2">
        <span class="w-2.5 h-2.5 rounded-full bg-blue-500 dark:bg-blue-400 shadow-xs"></span>
        <h3 class="text-xs font-black uppercase tracking-wider text-slate-800 dark:text-slate-200">{{ strtoupper($sectionTitle ?? 'Active Appraisal') }}</h3>
    </div>

    <!-- Active Appraisal Card -->
    <div class="bg-white dark:bg-[#111927] border border-slate-200/90 dark:border-slate-800/90 rounded-2xl p-5 sm:p-6 shadow-xs space-y-5">
        <!-- Top Row: Cycle Title, Badges, Period & Primary Action -->
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="space-y-2.5">
                <div class="flex items-center gap-2.5 flex-wrap">
                    <a href="{{ route('appraisal.show', $app->id) }}" class="font-extrabold text-base sm:text-lg text-slate-900 dark:text-white hover:text-blue-600 dark:hover:text-blue-400 transition-colors">
                        {{ $app->cycle?->name ?? 'FY 2026/2027 Mid-Year Performance Review' }}
                    </a>
                    @if($app->cycle?->status === 'Active')
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800/60">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 shrink-0"></span>
                            <span>Active</span>
                        </span>
                    @endif
                </div>

                <!-- Metadata Pills -->
                <div class="flex items-center gap-2 flex-wrap text-xs font-medium text-slate-600 dark:text-slate-300">
                    @if($app->cycle?->isMidYear())
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800/80 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700/60">
                            <i class="ph ph-calendar-check text-slate-400"></i>
                            <span>Quarter 1 &bull; Mid-Year</span>
                        </span>
                    @elseif($app->cycle?->cycle_type === 'year_end')
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800/80 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700/60">
                            <i class="ph ph-chart-line-up text-slate-400"></i>
                            <span>Quarter 2 &bull; Year-End</span>
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800/80 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700/60">
                            <i class="ph ph-calendar text-slate-400"></i>
                            <span>Annual Review</span>
                        </span>
                    @endif

                    @if($app->cycle?->financial_year)
                        <span class="px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800/80 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700/60 font-semibold">
                            {{ $app->cycle->financial_year }}
                        </span>
                    @endif

                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800/80 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700/60">
                        <i class="ph ph-clock text-slate-400"></i>
                        <span>Period: {{ $app->cycle?->performance_period ?: ($app->cycle?->isMidYear() ? 'April to September' : ($pStart && $pEnd ? $pStart->format('M Y') . ' – ' . $pEnd->format('M Y') : 'Full Period')) }}</span>
                    </span>

                    @if($cStart && $cEnd)
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800/80 text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-slate-700/60">
                            <span>Window: {{ $cStart->format('d M') }} – {{ $cEnd->format('d M Y') }}</span>
                        </span>
                    @endif
                </div>
            </div>

            <!-- Action Button on Right -->
            <div class="shrink-0">
                @if($isPrimaryAction)
                    <a href="{{ route('appraisal.show', $app->id) }}" class="px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 shadow-sm transition-all inline-flex items-center gap-2 cursor-pointer">
                        <span>Complete Form</span>
                        <i class="ph ph-arrow-square-out text-sm"></i>
                    </a>
                @else
                    <a href="{{ route('appraisal.show', $app->id) }}" class="px-5 py-2.5 rounded-xl text-xs font-bold text-slate-800 dark:text-white bg-slate-100 hover:bg-slate-200 dark:bg-slate-800/80 dark:hover:bg-slate-700 border border-slate-300/80 dark:border-slate-700/80 transition-all inline-flex items-center gap-2 cursor-pointer shadow-2xs">
                        <span>View Form</span>
                        <i class="ph ph-arrow-square-out text-sm"></i>
                    </a>
                @endif
            </div>
        </div>

        <!-- Bottom Grid: Evaluators, Status, Due Date, Score & Band -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 pt-4 border-t border-slate-100 dark:border-slate-800/80 text-xs">
            <!-- 1. Workflow Evaluators -->
            <div>
                <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500 mb-1.5">Workflow Evaluators</span>
                <div class="space-y-1">
                    @if($app->reportingManager)
                        <div class="flex items-center gap-1.5 font-semibold text-slate-800 dark:text-slate-200 text-xs">
                            <span class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-[10px] font-extrabold border border-slate-200 dark:border-slate-700">MGR</span>
                            <span>{{ $app->reportingManager->user->name ?? 'Manager' }}</span>
                        </div>
                    @endif
                    @if($app->hod)
                        <div class="flex items-center gap-1.5 font-semibold text-slate-800 dark:text-slate-200 text-xs">
                            <span class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-[10px] font-extrabold border border-slate-200 dark:border-slate-700">HOD</span>
                            <span>{{ $app->hod->user->name ?? 'HOD' }}</span>
                        </div>
                    @endif
                    @if(!$app->reportingManager && !$app->hod)
                        <span class="text-slate-400 dark:text-slate-500 font-semibold text-xs">Direct HOD</span>
                    @endif
                </div>
            </div>

            <!-- 2. Evaluation Status -->
            <div>
                <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500 mb-1.5">Evaluation Status</span>
                @if($app->status === 'completed')
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800/60">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 shrink-0"></span>
                        <span>Finalized</span>
                    </span>
                @elseif($app->status === 'pending_self_eval')
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-400 border border-amber-200 dark:border-amber-800/60">
                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500 shrink-0"></span>
                        <span>Pending Self-Eval</span>
                    </span>
                @elseif($app->status === 'pending_manager_eval' || $app->status === 'submitted_self_eval')
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-400 border border-blue-200 dark:border-blue-800/60">
                        <span class="w-1.5 h-1.5 rounded-full bg-blue-500 shrink-0"></span>
                        <span>Manager Review</span>
                    </span>
                @elseif($app->status === 'pending_hod_eval' || $app->status === 'submitted_manager_eval')
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-800/60">
                        <span class="w-1.5 h-1.5 rounded-full bg-indigo-500 shrink-0"></span>
                        <span>HOD Review</span>
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400 shrink-0"></span>
                        <span>In Review</span>
                    </span>
                @endif
            </div>

            <!-- 3. Due Date -->
            <div>
                <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500 mb-1.5">Due Date</span>
                <span class="font-bold text-slate-900 dark:text-white block text-xs">
                    {{ $dueDate ? $dueDate->format('d M Y') : '—' }}
                </span>
                <span class="text-[11px] block {{ $dueRelativeClass }} mt-0.5">
                    {{ $dueRelativeText }}
                </span>
            </div>

            <!-- 4. Score & Band -->
            <div>
                <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500 mb-1.5">Score &amp; Band</span>
                @if($app->total_weighted_score > 0)
                    <div class="space-y-1">
                        <div class="font-bold text-slate-900 dark:text-white flex items-center gap-1 text-xs">
                            <span>{{ number_format($app->total_weighted_score, 2) }}</span>
                            <span class="text-[10px] text-slate-400 dark:text-slate-500 font-normal">/ 5.00</span>
                        </div>
                        @if($app->performance_band)
                            <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
                                {{ $app->performance_band }}
                            </span>
                        @endif
                    </div>
                @else
                    <span class="text-slate-400 dark:text-slate-500 text-sm font-semibold">—</span>
                @endif
            </div>
        </div>
    </div>
</div>
