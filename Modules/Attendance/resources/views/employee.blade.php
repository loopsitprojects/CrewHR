@extends('layouts.app')

@section('title', ($employee->user->name ?? 'Employee') . ' - Attendance')
@section('page_title', 'Employee Attendance')

@section('content')
<div class="space-y-5">
    <!-- Header & Back -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-2xs">
        <div>
            <div class="flex items-center gap-2.5">
                <h1 class="text-lg font-extrabold text-slate-900">{{ $employee->user->name ?? 'Employee' }}</h1>
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-blue-50 text-blue-700 border border-blue-200">{{ $employee->employee_id_number }}</span>
                @if($employee->biometric_id)
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600">Bio ID: {{ $employee->biometric_id }}</span>
                @endif
            </div>
            <p class="text-xs text-slate-500 mt-1 font-medium">
                {{ $employee->designation->name ?? 'Staff' }} • {{ $employee->department->name ?? 'General' }}
            </p>
        </div>

        <a href="{{ route('attendance.index', ['tab' => 'monthly', 'month' => $month, 'year' => $year]) }}"
           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors self-start sm:self-auto">
            <i class="ph ph-arrow-left text-sm"></i>
            <span>Back to Monthly Timesheet</span>
        </a>
    </div>

    <!-- Month/Year Filter & Summary -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 space-y-4 shadow-2xs">
        <form method="GET" action="{{ route('attendance.employee_show', $employee->id) }}" class="flex flex-wrap items-center gap-3 text-xs font-bold text-slate-600">
            <div class="flex items-center gap-1.5">
                <span class="text-slate-400 font-semibold">Month:</span>
                <select name="month" onchange="this.form.submit()" class="border-slate-200 rounded-xl text-xs font-extrabold bg-slate-50 py-1.5 pl-3.5 pr-9 min-w-[120px] cursor-pointer">
                    @foreach($monthsList as $mNum => $mName)
                        <option value="{{ $mNum }}" {{ $month == $mNum ? 'selected' : '' }}>{{ $mName }}</option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-center gap-1.5">
                <span class="text-slate-400 font-semibold">Year:</span>
                <select name="year" onchange="this.form.submit()" class="border-slate-200 rounded-xl text-xs font-extrabold bg-slate-50 py-1.5 pl-3.5 pr-9 min-w-[88px] tabular-nums cursor-pointer">
                    @foreach($yearsList as $yNum)
                        <option value="{{ $yNum }}" {{ $year == $yNum ? 'selected' : '' }}>{{ $yNum }}</option>
                    @endforeach
                </select>
            </div>
        </form>

        <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
            <div class="p-3 rounded-xl bg-emerald-50/70 border border-emerald-100">
                <div class="text-[11px] font-bold text-emerald-700">Present Days</div>
                <div class="text-xl font-black text-emerald-900 mt-0.5">{{ $presentDays }}</div>
            </div>
            <div class="p-3 rounded-xl bg-amber-50/70 border border-amber-100">
                <div class="text-[11px] font-bold text-amber-700">Late Days</div>
                <div class="text-xl font-black text-amber-900 mt-0.5">{{ $lateDays }}</div>
            </div>
            <div class="p-3 rounded-xl bg-rose-50/70 border border-rose-100">
                <div class="text-[11px] font-bold text-rose-700">Absent Days</div>
                <div class="text-xl font-black text-rose-900 mt-0.5">{{ $absentDays }}</div>
            </div>
            <div class="p-3 rounded-xl bg-blue-50/70 border border-blue-100">
                <div class="text-[11px] font-bold text-blue-700">Total Hours</div>
                <div class="text-xl font-black text-blue-900 mt-0.5">{{ $totalHours }}h</div>
            </div>
            <div class="p-3 rounded-xl bg-indigo-50/70 border border-indigo-100">
                <div class="text-[11px] font-bold text-indigo-700">Total OT</div>
                <div class="text-xl font-black text-indigo-900 mt-0.5">{{ $totalOtHours }}h</div>
            </div>
        </div>
    </div>

    <!-- Daily Attendance Table -->
    <div class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden shadow-2xs">
        <div class="overflow-x-auto">
            <table class="w-full text-xs border-collapse">
                <thead>
                    <tr class="bg-slate-50 text-slate-500 uppercase text-[10px] font-extrabold border-b border-slate-200">
                        <th class="py-3 px-4 text-left">Date</th>
                        <th class="py-3 px-4 text-left">Day</th>
                        <th class="py-3 px-4 text-left">Status</th>
                        <th class="py-3 px-4 text-center">Clock In</th>
                        <th class="py-3 px-4 text-center">Clock Out</th>
                        <th class="py-3 px-4 text-right">Regular</th>
                        <th class="py-3 px-4 text-right">Early OT</th>
                        <th class="py-3 px-4 text-right">Late OT</th>
                        <th class="py-3 px-4 text-right">Total Hours</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($records as $rec)
                        <tr class="hover:bg-slate-50/70">
                            <td class="py-2.5 px-4 font-bold text-slate-800">{{ \Carbon\Carbon::parse($rec->date)->format('d M Y') }}</td>
                            <td class="py-2.5 px-4 text-slate-500 font-medium">{{ \Carbon\Carbon::parse($rec->date)->format('l') }}</td>
                            <td class="py-2.5 px-4">
                                <span class="px-2 py-0.5 rounded-md font-bold text-[10px] border {{ $rec->status_badge_class }}">
                                    {{ $rec->status }}
                                </span>
                            </td>
                            <td class="py-2.5 px-4 text-center font-mono font-semibold text-slate-800">
                                {{ $rec->clock_in ? \Carbon\Carbon::parse($rec->clock_in)->format('H:i') : '—' }}
                            </td>
                            <td class="py-2.5 px-4 text-center font-mono font-semibold text-slate-800">
                                {{ $rec->clock_out ? \Carbon\Carbon::parse($rec->clock_out)->format('H:i') : '—' }}
                            </td>
                            <td class="py-2.5 px-4 text-right font-semibold text-slate-700">{{ number_format((float) $rec->regular_hours, 2) }}h</td>
                            <td class="py-2.5 px-4 text-right font-semibold text-slate-500">{{ number_format((float) $rec->early_ot_hours, 2) }}h</td>
                            <td class="py-2.5 px-4 text-right font-semibold text-indigo-600">{{ number_format((float) $rec->late_ot_hours, 2) }}h</td>
                            <td class="py-2.5 px-4 text-right font-extrabold text-slate-900">{{ number_format((float) $rec->total_hours, 2) }}h</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-10 text-center text-slate-400 font-semibold">
                                No attendance records found for {{ $monthsList[$month] ?? $month }} {{ $year }}.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
