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

                    <!-- Status Pill -->
                    @if($app->status === 'completed')
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800/60 font-semibold">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 shrink-0"></span>
                            <span>Finalized</span>
                        </span>
                    @elseif($app->status === 'pending_self_eval')
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-400 border border-amber-200 dark:border-amber-800/60 font-semibold">
                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500 shrink-0"></span>
                            <span>Pending Self-Eval</span>
                        </span>
                    @elseif($app->status === 'pending_manager_eval' || $app->status === 'submitted_self_eval')
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-400 border border-blue-200 dark:border-blue-800/60 font-semibold">
                            <span class="w-1.5 h-1.5 rounded-full bg-blue-500 shrink-0"></span>
                            <span>Manager Review</span>
                        </span>
                    @elseif($app->status === 'pending_hod_eval' || $app->status === 'submitted_manager_eval')
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-800/60 font-semibold">
                            <span class="w-1.5 h-1.5 rounded-full bg-indigo-500 shrink-0"></span>
                            <span>HOD Review</span>
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700 font-semibold">
                            <span class="w-1.5 h-1.5 rounded-full bg-slate-400 shrink-0"></span>
                            <span>In Review</span>
                        </span>
                    @endif

                    <!-- Due Date Pill -->
                    @if($dueDate)
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800/80 border border-slate-200 dark:border-slate-700/60">
                            <i class="ph ph-calendar-blank text-slate-400"></i>
                            <span>Due: {{ $dueDate->format('d M Y') }}</span>
                            @if($dueRelativeText)
                                <span class="{{ $dueRelativeClass }}">({{ $dueRelativeText }})</span>
                            @endif
                        </span>
                    @endif

                    <!-- Score Pill -->
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800/80 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700/60 font-semibold">
                        <i class="ph ph-star text-slate-400"></i>
                        <span>Score: {{ $app->overall_score ? number_format($app->overall_score, 2) . ' / 5.00' : '—' }}</span>
                    </span>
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

    </div>
</div>
