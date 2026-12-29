@extends('layouts.app')

@section('title', 'Late Marks')

@php
    $monthLabel = \Carbon\Carbon::create($year, $month, 1)->format('F Y');
    $drafts = $rows->where('status', 'draft');
    $canApplyAll = $periodStatus === 'deductions' && $drafts->count() > 0;
    $appliedRows = $rows->where('status', 'applied');
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
    $dayList = fn (array $dates) => collect($dates)->map(fn ($d) => \Carbon\Carbon::parse($d)->format('j M'))->implode(', ');
    $reviewPayload = fn ($row) => \Illuminate\Support\Js::from([
        'url' => route('late_marks.update', $row),
        'name' => $row->employee?->user?->name,
        'short' => $row->short_leaves,
        'casual' => $row->casual_days,
        'nopay' => $row->no_pay_days,
        'note' => $row->note,
        'late' => $dayList($row->details['late'] ?? []),
        'missed' => $dayList($row->details['missed'] ?? []),
        'half' => $dayList($row->details['half'] ?? []),
    ]);
@endphp

@section('content')
<div class="space-y-4" x-data="{ edit: null }">
    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3">
        <div>
            <a href="{{ route('attendance.index', ['tab' => 'monthly', 'month' => $month, 'year' => $year]) }}" class="text-[11px] font-bold text-blue-600 hover:underline">&larr; Attendance</a>
            <h1 class="text-lg font-black text-slate-900 dark:text-white">Late marks &middot; {{ $monthLabel }}</h1>
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Count the month, check each person's deduction, then apply it to their leave.</p>
        </div>
        <form method="GET" action="{{ route('late_marks.index') }}" class="flex items-center gap-2">
            <select name="month" class="flex-1 sm:flex-none rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-[#111927] text-xs font-bold px-3 py-2">
                @for($m = 1; $m <= 12; $m++)
                    <option value="{{ $m }}" @selected($m === $month)>{{ \Carbon\Carbon::create(2000, $m, 1)->format('F') }}</option>
                @endfor
            </select>
            <select name="year" class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-[#111927] text-xs font-bold px-3 py-2">
                @for($y = now()->year - 1; $y <= now()->year + 1; $y++)
                    <option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>
                @endfor
            </select>
            <button class="px-3.5 py-2 rounded-xl bg-slate-900 dark:bg-slate-700 text-white text-xs font-bold cursor-pointer">Show</button>
        </form>
    </div>

    {{-- Status / setup --}}
    @if(!$policyEnabled)
        <div class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-900 text-amber-800 dark:text-amber-300 text-xs font-bold">
            The Late Attendance policy is switched off, so days aren't being marked by its rules. A Super Admin can switch it on in Settings &rarr; System &rarr; Feature Switches.
        </div>
    @endif

    <div class="p-3 rounded-xl border text-xs font-bold flex items-start gap-2 {{ $autoDeduct ? 'bg-rose-50 dark:bg-rose-950/40 border-rose-200 dark:border-rose-900 text-rose-800 dark:text-rose-300' : 'bg-slate-50 dark:bg-[#111927] border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-300' }}">
        <i class="ph {{ $autoDeduct ? 'ph-lightning' : 'ph-hand-pointing' }} text-base shrink-0"></i>
        <span>
            @if($autoDeduct)
                Automatic deduction is on: late marks are counted every night, and when a month ends its deductions are taken from leave automatically.
                @if($isSuperAdmin) You can revert any of them below. @else A Super Admin can revert them. @endif
            @else
                Late marks are counted every night. Deductions wait for HR to press Apply.
                @if($isSuperAdmin) Automatic deduction can be switched on in Settings &rarr; System &rarr; Feature Switches. @endif
            @endif
        </span>
    </div>

    <div class="bg-white dark:bg-[#1a2234] rounded-2xl border border-slate-200 dark:border-slate-800 p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <form method="POST" action="{{ route('late_marks.effective_date') }}" class="flex flex-wrap items-center gap-2">
            @csrf
            <label for="effective_date" class="text-xs font-black text-slate-700 dark:text-slate-200">Policy effective date</label>
            <input id="effective_date" type="date" name="effective_date" required value="{{ $effectiveDate?->toDateString() }}"
                   class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-[#111927] text-xs font-bold px-3 py-2">
            <button class="px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-bold hover:bg-slate-50 dark:hover:bg-slate-800 cursor-pointer">Save</button>
        </form>
        <div class="text-xs font-bold">
            @switch($periodStatus)
                @case('unset')
                    <span class="text-rose-600">Set the effective date HR confirmed before counting.</span>
                    @break
                @case('before')
                    <span class="text-slate-500">{{ $monthLabel }} is before the effective date: nothing to count.</span>
                    @break
                @case('record_only')
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-blue-50 dark:bg-blue-950/50 text-blue-700 dark:text-blue-300">
                        <i class="ph ph-info"></i> First month: late marks are recorded and shared, nothing is deducted (policy &sect;8).
                    </span>
                    @break
                @default
                    <span class="text-emerald-600">Deductions apply for {{ $monthLabel }}.</span>
            @endswitch
        </div>
    </div>

    {{-- Actions --}}
    <div class="flex flex-col sm:flex-row gap-2 sm:items-center sm:justify-between">
        <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">
            1&ndash;3 marks: nothing &middot; 4th &amp; 5th: a short leave each (0.5 day casual if none left) &middot; every 2 after: 0.5 day casual &middot; each arrival after 10:30: 0.5 day casual &middot; no casual left: no-pay
        </p>
        <div class="flex gap-2 shrink-0">
            @if(in_array($periodStatus, ['record_only', 'deductions'], true))
                <form method="POST" action="{{ route('late_marks.calculate', ['year' => $year, 'month' => $month]) }}" class="flex-1 sm:flex-none">
                    @csrf
                    <button class="w-full px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-[#111927] text-xs font-bold hover:bg-slate-50 dark:hover:bg-slate-800 cursor-pointer inline-flex items-center justify-center gap-1.5">
                        <i class="ph ph-arrows-clockwise"></i> {{ $rows->isEmpty() ? 'Count late marks' : 'Recount' }}
                    </button>
                </form>
            @endif
            @if($canApplyAll)
                <form method="POST" action="{{ route('late_marks.apply_all', ['year' => $year, 'month' => $month]) }}" class="flex-1 sm:flex-none"
                      onsubmit="return confirm('Apply all {{ $drafts->count() }} reviewed deduction(s) for {{ $monthLabel }}? This records the leave and cannot be undone here.')">
                    @csrf
                    <button class="w-full px-3.5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold cursor-pointer inline-flex items-center justify-center gap-1.5">
                        <i class="ph ph-check-circle"></i> Apply all ({{ $drafts->count() }})
                    </button>
                </form>
            @endif
            @if($isSuperAdmin && $appliedRows->count() > 0)
                <form method="POST" action="{{ route('late_marks.revert_all', ['year' => $year, 'month' => $month]) }}" class="flex-1 sm:flex-none"
                      onsubmit="return confirm('Revert all {{ $appliedRows->count() }} applied deduction(s) for {{ $monthLabel }}? The leave they recorded is removed and the days go back to the balances.')">
                    @csrf
                    <button class="w-full px-3.5 py-2 rounded-xl border border-rose-200 dark:border-rose-900 text-rose-700 dark:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-950/40 text-xs font-bold cursor-pointer inline-flex items-center justify-center gap-1.5">
                        <i class="ph ph-arrow-counter-clockwise"></i> Revert all ({{ $appliedRows->count() }})
                    </button>
                </form>
            @endif
        </div>
    </div>

    {{-- Table --}}
    <div class="bg-white dark:bg-[#1a2234] rounded-2xl border border-slate-200 dark:border-slate-800 overflow-hidden">
        @if($rows->isEmpty())
            <div class="p-8 text-center text-xs font-semibold text-slate-500">
                @if(in_array($periodStatus, ['record_only', 'deductions'], true))
                    Nothing counted for {{ $monthLabel }} yet. Press <b>Count late marks</b>.
                @else
                    Nothing to show for {{ $monthLabel }}.
                @endif
            </div>
        @else
            {{-- Phones: one card per person --}}
            <ul class="sm:hidden divide-y divide-slate-100 dark:divide-slate-800">
                @foreach($rows as $row)
                    <li class="p-4 space-y-3">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="font-black text-sm text-slate-900 dark:text-white truncate">{{ $row->employee?->user?->name ?? 'Employee #' . $row->employee_id }}</div>
                                <div class="text-[11px] font-semibold text-slate-500">
                                    {{ $row->totalMarks() }} mark(s): {{ $row->late_marks }} late, {{ $row->missed_clockins }} no clock-in
                                    @if($row->half_days) &middot; {{ $row->half_days }} after 10:30 @endif
                                </div>
                            </div>
                            @if($row->isApplied())
                                <span class="shrink-0 px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300 font-black text-[10px]">{{ $row->applied_by ? 'Applied' : 'Auto-applied' }}</span>
                            @elseif($row->isReverted())
                                <span class="shrink-0 px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 dark:bg-rose-950/50 dark:text-rose-300 font-black text-[10px]">Reverted</span>
                            @elseif($row->record_only)
                                <span class="shrink-0 px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 dark:bg-blue-950/50 dark:text-blue-300 font-black text-[10px]">Record only</span>
                            @else
                                <span class="shrink-0 px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300 font-black text-[10px]">{{ $row->adjusted ? 'Adjusted' : 'To review' }}</span>
                            @endif
                        </div>
                        <div class="grid grid-cols-3 gap-2 text-center">
                            <div class="rounded-xl bg-slate-50 dark:bg-[#111927] py-2"><div class="text-sm font-black">{{ $row->short_leaves }}</div><div class="text-[10px] font-bold text-slate-500">Short leave</div></div>
                            <div class="rounded-xl bg-slate-50 dark:bg-[#111927] py-2"><div class="text-sm font-black">{{ $fmt($row->casual_days) }}</div><div class="text-[10px] font-bold text-slate-500">Casual</div></div>
                            <div class="rounded-xl bg-slate-50 dark:bg-[#111927] py-2"><div class="text-sm font-black {{ $row->no_pay_days > 0 ? 'text-rose-600' : '' }}">{{ $fmt($row->no_pay_days) }}</div><div class="text-[10px] font-bold text-slate-500">No-pay</div></div>
                        </div>
                        @if($row->note)
                            <div class="text-[11px] font-semibold text-slate-500 italic">&ldquo;{{ $row->note }}&rdquo;</div>
                        @endif
                        @if(!$row->isApplied())
                            <div class="flex gap-2">
                                <button type="button" @click="edit = {{ $reviewPayload($row) }}" class="flex-1 px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-bold cursor-pointer">Review</button>
                                @unless($row->record_only)
                                    <form method="POST" action="{{ route('late_marks.apply', $row) }}" class="flex-1"
                                          onsubmit="return confirm('Apply this deduction? It records the leave and cannot be undone here.')">
                                        @csrf
                                        <button class="w-full px-3 py-2 rounded-xl bg-blue-600 text-white text-xs font-bold cursor-pointer">Apply</button>
                                    </form>
                                @endunless
                            </div>
                        @elseif($isSuperAdmin)
                            <form method="POST" action="{{ route('late_marks.revert', $row) }}"
                                  onsubmit="return confirm('Revert this deduction? The leave it recorded is removed and the days go back to the balances.')">
                                @csrf
                                <button class="w-full px-3 py-2 rounded-xl border border-rose-200 dark:border-rose-900 text-rose-700 dark:text-rose-300 text-xs font-bold cursor-pointer">Revert</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>

            {{-- Tablets and up: table --}}
            <div class="hidden sm:block overflow-x-auto">
                <table class="w-full text-xs min-w-[760px]">
                    <thead class="bg-slate-50 dark:bg-[#111927] text-[10px] uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="text-left px-4 py-2.5 font-black">Employee</th>
                            <th class="text-center px-2 py-2.5 font-black" title="Arrived 9:31–10:30">Late</th>
                            <th class="text-center px-2 py-2.5 font-black" title="No clock-in and not reported the same day (§6)">No clock-in</th>
                            <th class="text-center px-2 py-2.5 font-black">Total marks</th>
                            <th class="text-center px-2 py-2.5 font-black" title="Arrived after 10:30">After 10:30</th>
                            <th class="text-center px-2 py-2.5 font-black">Short leave</th>
                            <th class="text-center px-2 py-2.5 font-black">Casual</th>
                            <th class="text-center px-2 py-2.5 font-black">No-pay</th>
                            <th class="text-left px-2 py-2.5 font-black">Status</th>
                            <th class="px-4 py-2.5"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach($rows as $row)
                            @php $d = $row->details ?? []; $payload = $reviewPayload($row); @endphp
                            <tr class="align-top">
                                <td class="px-4 py-3">
                                    <div class="font-black text-slate-900 dark:text-white">{{ $row->employee?->user?->name ?? 'Employee #' . $row->employee_id }}</div>
                                    <div class="text-[10px] font-semibold text-slate-400">{{ $row->employee?->employee_id_number }}</div>
                                    @if($row->note)
                                        <div class="mt-1 text-[10px] font-semibold text-slate-500 italic">&ldquo;{{ $row->note }}&rdquo;</div>
                                    @endif
                                </td>
                                <td class="text-center px-2 py-3 font-bold" title="{{ $dayList($d['late'] ?? []) }}">{{ $row->late_marks }}</td>
                                <td class="text-center px-2 py-3 font-bold {{ $row->missed_clockins ? 'text-rose-600' : '' }}" title="{{ $dayList($d['missed'] ?? []) }}">{{ $row->missed_clockins }}</td>
                                <td class="text-center px-2 py-3"><span class="inline-block min-w-[2rem] px-2 py-0.5 rounded-full font-black {{ $row->totalMarks() > 5 ? 'bg-rose-50 text-rose-700 dark:bg-rose-950/50 dark:text-rose-300' : ($row->totalMarks() > 3 ? 'bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300') }}">{{ $row->totalMarks() }}</span></td>
                                <td class="text-center px-2 py-3 font-bold" title="{{ $dayList($d['half'] ?? []) }}">{{ $row->half_days }}</td>
                                <td class="text-center px-2 py-3 font-bold">{{ $row->short_leaves }}</td>
                                <td class="text-center px-2 py-3 font-bold">{{ $fmt($row->casual_days) }}</td>
                                <td class="text-center px-2 py-3 font-bold {{ $row->no_pay_days > 0 ? 'text-rose-600' : '' }}">{{ $fmt($row->no_pay_days) }}</td>
                                <td class="px-2 py-3">
                                    @if($row->isApplied())
                                        <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300 font-black text-[10px]">{{ $row->applied_by ? 'Applied' : 'Auto-applied' }}</span>
                                        <div class="text-[10px] text-slate-400 mt-0.5">{{ $row->applied_at?->format('j M') }}</div>
                                    @elseif($row->isReverted())
                                        <span class="px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 dark:bg-rose-950/50 dark:text-rose-300 font-black text-[10px]">Reverted</span>
                                        <div class="text-[10px] text-slate-400 mt-0.5">{{ $row->reverted_at?->format('j M') }}</div>
                                    @elseif($row->record_only)
                                        <span class="px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 dark:bg-blue-950/50 dark:text-blue-300 font-black text-[10px]">Record only</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300 font-black text-[10px]">To review</span>
                                        @if($row->adjusted)<div class="text-[10px] text-amber-600 font-bold mt-0.5">Adjusted by HR</div>@endif
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    @if(!$row->isApplied())
                                        <button type="button" class="px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 text-[11px] font-bold hover:bg-slate-50 dark:hover:bg-slate-800 cursor-pointer"
                                                @click="edit = {{ $payload }}">Review</button>
                                        @unless($row->record_only)
                                            <form method="POST" action="{{ route('late_marks.apply', $row) }}" class="inline"
                                                  onsubmit="return confirm('Apply this deduction? It records the leave and cannot be undone here.')">
                                                @csrf
                                                <button class="px-2.5 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-[11px] font-bold cursor-pointer">Apply</button>
                                            </form>
                                        @endunless
                                    @elseif($isSuperAdmin)
                                        <form method="POST" action="{{ route('late_marks.revert', $row) }}" class="inline"
                                              onsubmit="return confirm('Revert this deduction? The leave it recorded is removed and the days go back to the balances.')">
                                            @csrf
                                            <button class="px-2.5 py-1.5 rounded-lg border border-rose-200 dark:border-rose-900 text-rose-700 dark:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-950/40 text-[11px] font-bold cursor-pointer">Revert</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Review / adjust (bottom sheet on phones) --}}
    <div x-show="edit" x-cloak class="sheet-backdrop fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4" @click.self="edit = null" @keydown.escape.window="edit = null">
        <form method="POST" :action="edit?.url" class="sheet bg-white dark:bg-[#1a2234] rounded-2xl border border-slate-200 dark:border-slate-800 w-full max-w-md p-5 space-y-4 shadow-xl">
            @csrf
            @method('PUT')
            <div>
                <h3 class="text-sm font-black text-slate-900 dark:text-white" x-text="'Review: ' + (edit?.name ?? '')"></h3>
                <p class="text-[11px] text-slate-500 font-medium">Change the deduction if something should be excused. Your numbers are kept when the month is recounted.</p>
            </div>
            <dl class="text-[11px] space-y-1 bg-slate-50 dark:bg-[#111927] rounded-xl p-3">
                <div><dt class="inline font-black">Late:</dt> <dd class="inline" x-text="edit?.late || 'none'"></dd></div>
                <div><dt class="inline font-black">No clock-in:</dt> <dd class="inline" x-text="edit?.missed || 'none'"></dd></div>
                <div><dt class="inline font-black">After 10:30:</dt> <dd class="inline" x-text="edit?.half || 'none'"></dd></div>
            </dl>
            <div class="grid grid-cols-3 gap-2">
                <label class="text-[11px] font-black space-y-1">Short leave
                    <input type="number" name="short_leaves" min="0" max="10" step="1" :value="edit?.short" required class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-[#111927] px-2.5 py-2 font-bold">
                </label>
                <label class="text-[11px] font-black space-y-1">Casual (days)
                    <input type="number" name="casual_days" min="0" max="31" step="0.5" :value="edit?.casual" required class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-[#111927] px-2.5 py-2 font-bold">
                </label>
                <label class="text-[11px] font-black space-y-1">No-pay (days)
                    <input type="number" name="no_pay_days" min="0" max="31" step="0.5" :value="edit?.nopay" required class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-[#111927] px-2.5 py-2 font-bold">
                </label>
            </div>
            <label class="block text-[11px] font-black space-y-1">Note (optional)
                <textarea name="note" rows="2" maxlength="500" x-text="edit?.note ?? ''" placeholder="e.g. 12 Dec excused: machine fault reported to HR" class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-[#111927] px-2.5 py-2 font-medium"></textarea>
            </label>
            <div class="flex justify-end gap-2">
                <button type="button" @click="edit = null" class="px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-bold cursor-pointer">Cancel</button>
                <button class="px-3.5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold cursor-pointer">Save</button>
            </div>
        </form>
    </div>
</div>
@endsection
