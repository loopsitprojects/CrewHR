<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4" x-show="viewMode === 'card' || rosterViewMode === 'card'">
    @foreach($apps as $app)
        @php
            $emp = $app->employee;
            $empUser = $emp?->user;
            $fullName = $empUser?->name ?? 'Staff Employee';
            $initials = strtoupper(substr($fullName, 0, 2));
            $deptName = $emp?->department?->name ?? 'General';
            $desigName = $emp?->designation?->name ?? 'Staff';
            $empIdNum = $emp?->employee_id_number ?? 'EMP-00';
            $searchTarget = strtolower($fullName . ' ' . $empIdNum . ' ' . $desigName . ' ' . $deptName);
            $isActiveAppraisal = (!empty($isSelfView) && $app->cycle?->status === 'Active' && $app->status !== 'completed');
        @endphp
        <div class="bg-white dark:bg-[#111927] rounded-xl p-4 sm:p-5 transition-all flex flex-col justify-between space-y-3 {{ $isActiveAppraisal ? 'border-2 border-blue-500/80 dark:border-blue-400/80 ring-2 ring-blue-500/15 shadow-md' : 'border border-slate-200/90 dark:border-slate-800 shadow-xs hover:border-slate-300 dark:hover:border-slate-700/80' }}"
             x-show="(!searchFilter || '{{ $searchTarget }}'.includes(searchFilter.toLowerCase().trim())) && (!statusFilter || '{{ $app->status }}' === statusFilter) && (!deptFilter || '{{ $deptName }}' === deptFilter)">
            
            <!-- Card Header: Avatar, Name, Designation & Department Pill -->
            <div class="space-y-3">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-center gap-3 min-w-0">
                        @if(($category ?? '') === 'quarterly')
                            @php
                                $quarterLabel = 'Q1';
                                if ($app->cycle && preg_match('/\b(Q[1-4])\b/i', $app->cycle->name ?? '', $qm)) {
                                    $quarterLabel = strtoupper($qm[1]);
                                } elseif ($app->cycle && !$app->cycle->isMidYear()) {
                                    $quarterLabel = 'Q2';
                                }
                            @endphp
                            <div class="w-10 h-10 rounded-xl bg-blue-50 dark:bg-blue-950/50 text-blue-600 dark:text-blue-400 border border-blue-200/70 dark:border-blue-800/60 font-black flex items-center justify-center text-xs shrink-0">
                                {{ $quarterLabel }}
                            </div>
                        @elseif(($category ?? '') === 'biannual')
                            @php
                                $cName = strtolower($app->cycle->name ?? '');
                                $halfLabel = (str_contains($cName, 'h1') || str_contains($cName, 'first half') || ($app->cycle && $app->cycle->isMidYear())) ? 'H1' : 'H2';
                            @endphp
                            <div class="w-10 h-10 rounded-xl bg-blue-50 dark:bg-blue-950/50 text-blue-600 dark:text-blue-400 border border-blue-200/70 dark:border-blue-800/60 font-black flex items-center justify-center text-xs shrink-0">
                                {{ $halfLabel }}
                            </div>
                        @elseif(empty($isSelfView))
                            <div class="w-10 h-10 rounded-full bg-slate-700 dark:bg-slate-700 text-white font-extrabold flex items-center justify-center text-xs shrink-0 shadow-xs">
                                {{ $initials }}
                            </div>
                        @endif
                        @php
                            $cycleObj = $app->cycle;
                            $yearLabel = $cycleObj?->start_date
                                ? \Carbon\Carbon::parse($cycleObj->start_date)->format('Y')
                                : now()->format('Y');

                            if (($category ?? '') === 'quarterly') {
                                $qPart = 'Q1';
                                if ($cycleObj && preg_match('/\b(Q[1-4])\b/i', $cycleObj->name ?? '', $qm)) {
                                    $qPart = strtoupper($qm[1]);
                                } elseif ($cycleObj && !$cycleObj->isMidYear()) {
                                    $qPart = 'Q2';
                                }
                                $formattedCycleTitle = "{$yearLabel} • {$qPart}";
                            } else {
                                $halfPart = ($cycleObj && $cycleObj->isMidYear()) ? 'H1 (First Half)' : 'H2 (Second Half)';
                                $formattedCycleTitle = "{$yearLabel} • {$halfPart}";
                            }
                        @endphp
                        <div class="min-w-0">
                            <a href="{{ route('appraisal.show', $app->id) }}" class="font-extrabold text-sm text-slate-900 dark:text-white hover:text-blue-600 dark:hover:text-blue-400 block truncate transition-colors" title="{{ !empty($isSelfView) ? $formattedCycleTitle : $fullName }}">
                                {{ !empty($isSelfView) ? $formattedCycleTitle : $fullName }}
                            </a>
                            @if(!empty($isSelfView))
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 font-medium truncate mt-0.5">
                                    {{ $app->template?->title ?? 'Evaluation' }}
                                </div>
                            @endif
                            @if(empty($isSelfView) && ($category ?? '') === 'quarterly')
                                <div class="text-[10px] font-bold text-blue-600 dark:text-blue-400 truncate mt-0.5">
                                    {{ $formattedCycleTitle }}
                                </div>
                            @endif
                        </div>
                    </div>
                    @if(($category ?? '') !== 'quarterly')
                    <span class="inline-block px-2 py-0.5 rounded-md font-semibold text-[10px] bg-slate-100 dark:bg-white/[0.04] text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700/60 shrink-0">
                        {{ $deptName }}
                    </span>
                    @endif
                </div>

                <!-- Status & Workflow Sub-row -->
                <div class="pt-2.5 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-between gap-2 text-xs">
                    <div>
                        @if($app->status === 'completed')
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 dark:bg-slate-800/80 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700/60">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 dark:bg-[#10b981] shrink-0"></span>
                                <span>Finalized</span>
                            </span>
                        @elseif($app->status === 'pending_self_eval')
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 dark:bg-slate-800/80 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700/60">
                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500 dark:bg-[#d97706] shrink-0"></span>
                                <span>Pending Self-Eval</span>
                            </span>
                        @elseif($app->status === 'pending_manager_eval' || $app->status === 'submitted_self_eval')
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 dark:bg-slate-800/80 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700/60">
                                <span class="w-1.5 h-1.5 rounded-full bg-blue-500 dark:bg-blue-400 shrink-0"></span>
                                <span>Manager Review</span>
                            </span>
                        @elseif($app->status === 'pending_hod_eval' || $app->status === 'submitted_manager_eval')
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 dark:bg-slate-800/80 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700/60">
                                <span class="w-1.5 h-1.5 rounded-full bg-indigo-500 dark:bg-indigo-400 shrink-0"></span>
                                <span>HOD Review</span>
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 dark:bg-slate-800/80 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700/60">
                                <span class="w-1.5 h-1.5 rounded-full bg-slate-400 shrink-0"></span>
                                <span>In Review</span>
                            </span>
                        @endif
                    </div>

                    @php
                        $dueBadge = null;
                        if ($app->status !== 'completed' && $app->cycle) {
                            $targetDue = $app->status === 'pending_self_eval'
                                ? $app->cycle->self_eval_deadline
                                : ($app->cycle->manager_eval_deadline ?? $app->cycle->end_date);
                            if ($targetDue) {
                                $daysLeft = (int) now()->startOfDay()->diffInDays(\Carbon\Carbon::parse($targetDue)->startOfDay(), false);
                                if ($daysLeft < 0) {
                                    $dueBadge = ['label' => 'Overdue', 'cls' => 'bg-rose-50 dark:bg-rose-950/50 text-rose-600 dark:text-rose-400 border-rose-200 dark:border-rose-800/60'];
                                } elseif ($daysLeft === 0) {
                                    $dueBadge = ['label' => 'Due Today', 'cls' => 'bg-amber-50 dark:bg-amber-950/50 text-amber-600 dark:text-amber-400 border-amber-200 dark:border-amber-800/60'];
                                } elseif ($daysLeft <= 5) {
                                    $dueBadge = ['label' => "Due in {$daysLeft}d", 'cls' => 'bg-amber-50 dark:bg-amber-950/50 text-amber-600 dark:text-amber-400 border-amber-200 dark:border-amber-800/60'];
                                }
                            }
                        }
                    @endphp
                    @if($dueBadge)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $dueBadge['cls'] }} shrink-0">
                            {{ $dueBadge['label'] }}
                        </span>
                    @elseif(($category ?? '') !== 'quarterly')
                    <div class="text-[10px] text-slate-500 dark:text-slate-400 font-medium truncate text-right">
                        @if($app->reportingManager)
                            <span>Mgr: {{ $app->reportingManager->user->name ?? 'Manager' }}</span>
                        @elseif($app->hod)
                            <span>HOD: {{ $app->hod->user->name ?? 'HOD' }}</span>
                        @else
                            <span>Direct HOD</span>
                        @endif
                    </div>
                    @endif
                </div>

                <!-- Score & Review Focus / Increment / Month Range -->
                <div class="grid grid-cols-2 gap-2 pt-2.5 border-t border-slate-100 dark:border-slate-800/80 text-xs">
                    <div>
                        <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500 mb-0.5">Score &amp; Band</span>
                        <div class="flex items-baseline gap-1">
                            <span class="font-black {{ $app->total_weighted_score > 0 ? 'text-blue-600 dark:text-blue-400' : 'text-slate-400 dark:text-slate-500' }} text-lg leading-none">{{ number_format($app->total_weighted_score ?? 0, 2) }}</span>
                            <span class="text-[11px] font-bold text-slate-400 dark:text-slate-500">/ 5.00</span>
                        </div>
                        @if($app->total_weighted_score > 0 && $app->performance_band)
                            <span class="inline-block px-1.5 py-0.5 rounded text-[10px] font-medium bg-slate-100 dark:bg-white/[0.04] text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700/60 mt-0.5 truncate max-w-full">
                                {{ $app->performance_band }}
                            </span>
                        @endif
                    </div>

                    @if(($category ?? '') === 'quarterly')
                        @php
                            $qKey = 'Q1';
                            if ($app->cycle && preg_match('/\b(Q[1-4])\b/i', $app->cycle->name ?? '', $qm)) {
                                $qKey = strtoupper($qm[1]);
                            }
                            $qYear = $app->cycle?->start_date ? \Carbon\Carbon::parse($app->cycle->start_date)->format('Y') : now()->format('Y');
                            $monthRange = match($qKey) {
                                'Q1' => "Apr – Jun {$qYear}",
                                'Q2' => "Jul – Sep {$qYear}",
                                'Q3' => "Oct – Dec {$qYear}",
                                'Q4' => "Jan – Mar {$qYear}",
                                default => $app->cycle?->performance_period ?: "Apr – Jun {$qYear}",
                            };
                        @endphp
                        <div>
                            <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500 mb-0.5">Period</span>
                            <span class="font-bold text-slate-800 dark:text-slate-200 text-xs block tabular-nums">
                                {{ $monthRange }}
                            </span>
                        </div>
                    @else
                    <div>
                        <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500 mb-0.5">
                            {{ $category === 'biannual' ? 'Increment / Promo' : 'Review Focus' }}
                        </span>
                        @if($category === 'biannual')
                            @if($app->increment_percentage > 0)
                                <span class="font-bold text-emerald-600 dark:text-emerald-400 flex items-center gap-1 text-xs">
                                    <i class="ph ph-trend-up"></i>
                                    <span>+{{ number_format($app->increment_percentage, 1) }}% Inc</span>
                                </span>
                            @elseif($app->is_promoted)
                                <span class="font-bold text-blue-600 dark:text-blue-400 flex items-center gap-1 text-xs">
                                    <i class="ph ph-crown"></i>
                                    <span>Promoted</span>
                                </span>
                            @else
                                <span class="text-slate-400 text-xs">—</span>
                            @endif
                        @else
                            <span class="inline-flex items-center gap-1 text-[10px] font-medium text-slate-600 dark:text-slate-400 bg-slate-100 dark:bg-white/[0.04] px-2 py-0.5 rounded-full border border-slate-200 dark:border-slate-700/60">
                                <i class="ph ph-prohibit text-xs text-slate-400"></i> No Inc (Mid-Year)
                            </span>
                        @endif
                    </div>
                    @endif
                </div>
            </div>

            <!-- Card Action Footer -->
            <div class="pt-3 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-end">
                <a href="{{ route('appraisal.show', $app->id) }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-blue-600 hover:text-blue-700 dark:text-blue-400 dark:hover:text-blue-300 transition-colors cursor-pointer">
                    <span>Review Evaluation</span>
                    <i class="ph ph-arrow-right text-xs"></i>
                </a>
            </div>
        </div>
    @endforeach
</div>
