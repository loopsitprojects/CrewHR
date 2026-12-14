@extends('layouts.app', ['title' => 'Loops HR - Leave Management Dashboard', 'breadcrumb' => 'Dashboard'])

@section('content')
@php
    $balancesByCode = collect($leaveBalances ?? [])->keyBy(function($b) {
        return strtoupper($b->leaveType->code ?? '');
    });

    $formatNum = function($n) {
        $whole = floor($n);
        $rem = $n - $whole;
        if ($rem == 0.5) {
            return ($whole > 0 ? $whole . '½' : '½');
        }
        return (string)$n;
    };

    $shortLeftThisMonth = max(0, 2 - (int)($monthlyShortLeavesUsed ?? 0));

    $activeRole = session('current_role', Auth::user()?->employee?->system_role ?? 'Employee');
    $canAddHoliday = in_array($activeRole, ['HR Lead', 'Super (Admin)']);

    // Get all active leave types from DB, excluding HALF_DAY (which is handled as a half-day toggle checkbox)
    $activeDbLeaveTypes = \Modules\Leave\Models\LeaveType::where('is_active', true)
        ->get()
        ->reject(fn($lt) => strtoupper($lt->code ?? '') === 'HALF_DAY');

    $leaveTypeMap = [];
    $leaveCodeMap = [];
    foreach ($activeDbLeaveTypes as $ltObj) {
        $c = strtoupper($ltObj->code ?? ('TYPE_' . $ltObj->id));
        $leaveTypeMap[$c] = (string)$ltObj->id;
        $leaveCodeMap[(string)$ltObj->id] = $c;
    }

    $empMap = collect($allEmployees ?? [])->mapWithKeys(function($emp) {
        return [(string)$emp->id => ($emp->user->name ?? 'Employee') . ' (' . $emp->employee_id_number . ')'];
    })->toArray();

    // Standard ordering preference
    $preferredOrder = ['ANNUAL', 'CASUAL', 'MEDICAL', 'DUTY', 'LIEU', 'SHORT', 'NIGHT_SHIFT_RECOVERY'];

    $sortedLeaveTypes = $activeDbLeaveTypes->sortBy(function($lt) use ($preferredOrder) {
        $code = strtoupper($lt->code ?? '');
        $idx = array_search($code, $preferredOrder);
        return $idx === false ? 999 : $idx;
    });

    $leaveCatalog = [];
    foreach ($sortedLeaveTypes as $lt) {
        $code = strtoupper($lt->code ?? ('TYPE_' . $lt->id));
        $bal = $balancesByCode->get($code);
        $typeId = (string)$lt->id;

        $allocated = (float)($bal->allocated ?? ($lt->days ?? 0));
        $used = (float)($bal->used ?? 0);
        $avail = max(0, $allocated + (float)($bal->carried_forward ?? 0) - $used);

        $subtext = match($code) {
            'CASUAL' => $formatNum($avail) . ' of ' . $formatNum($allocated) . ' left',
            'MEDICAL' => $formatNum($avail) . ' of ' . $formatNum($allocated) . ' left',
            'ANNUAL' => $formatNum($avail) . ' of ' . $formatNum($allocated) . ' left',
            'LIEU' => $formatNum($avail) . ' to use',
            'SHORT' => $shortLeftThisMonth . ' left this month',
            'DUTY' => $formatNum($avail) . ' of ' . $formatNum($allocated) . ' left',
            'NIGHT_SHIFT_RECOVERY' => 'Late stay concession',
            'HOSPITALISATION' => $formatNum($avail) . ' of ' . $formatNum($allocated) . ' left',
            'ELECTION' => 'Half day to vote',
            'RELIGIOUS' => 'With HOD approval',
            'PATERNITY' => $formatNum($allocated) . ' days',
            'MATERNITY' => $formatNum($allocated) . ' working days',
            'NO_PAY' => 'Email HOD, copy HR',
            default => ($allocated > 0 ? $formatNum($avail) . ' of ' . $formatNum($allocated) . ' left' : ($avail > 0 ? $formatNum($avail) . ' left' : ($lt->description ?: 'Available')))
        };

        $dotColor = match($code) {
            'CASUAL' => 'bg-purple-400',
            'MEDICAL' => 'bg-emerald-400',
            'ANNUAL' => 'bg-sky-400',
            'LIEU' => 'bg-teal-400',
            'SHORT' => 'bg-amber-400',
            'DUTY' => 'bg-indigo-400',
            'NIGHT_SHIFT_RECOVERY' => 'bg-indigo-500',
            'HOSPITALISATION' => 'bg-rose-400',
            'ELECTION' => 'bg-violet-400',
            'RELIGIOUS' => 'bg-orange-400',
            'PATERNITY' => 'bg-cyan-400',
            'MATERNITY' => 'bg-pink-400',
            'NO_PAY' => 'bg-slate-400',
            default => 'bg-sky-400'
        };

        $cardName = match($code) {
            'CASUAL' => 'Casual leave',
            'MEDICAL' => 'Medical leave',
            'ANNUAL' => 'Annual leave',
            'LIEU' => 'Lieu leave',
            'SHORT' => 'Short leave',
            'DUTY' => 'Duty leave',
            'NIGHT_SHIFT_RECOVERY' => 'Night Shift Recovery',
            'HOSPITALISATION' => 'Hospitalisation leave',
            'ELECTION' => 'Election leave',
            'RELIGIOUS' => 'Religious holiday',
            'PATERNITY' => 'Paternity leave',
            'MATERNITY' => 'Maternity leave',
            'NO_PAY' => 'No pay leave',
            default => ($lt->name ?? ucfirst(strtolower($code)) . ' leave')
        };

        $leaveCatalog[] = [
            'id' => $typeId,
            'code' => $code,
            'name' => $cardName,
            'subtext' => $subtext,
            'dotColor' => $dotColor,
            'available' => $avail,
            'allocated' => $allocated
        ];
    }
@endphp

<div class="flex-1 flex flex-col min-h-0 space-y-4" 
     x-data="{ 
         applyLeaveModal: {{ $errors->any() ? 'true' : 'false' }}, 
         addCompanyLeaveModal: false, 
         dayModalOpen: false, 
         quotaModalOpen: false,
         restrictedLeaveType: null,
         showBirthdayCardInline: true,
         selectedQuota: null,
         allMyHistory: {{ json_encode($myLeaveHistory) }},
         leaveTypesMap: {{ json_encode($leaveTypeMap) }},
         leaveCodeMap: {{ json_encode($leaveCodeMap) }},
         leaveCatalog: {{ json_encode($leaveCatalog) }},
         employeesMap: {{ json_encode($empMap) }},
         selectedLeaveTypeId: '{{ (string)($leaveTypeMap['ANNUAL'] ?? ($leaveCatalog[0]['id'] ?? '')) }}',
         selectedLeaveTypeCode: '{{ isset($leaveTypeMap['ANNUAL']) ? 'ANNUAL' : ($leaveCatalog[0]['code'] ?? '') }}',
         selectedDay: {{ json_encode($todayCell) }}, 
         todayCell: {{ json_encode($todayCell) }}, 
         viewMode: 'grid', 
         targetStartDate: '{{ \Carbon\Carbon::now('Asia/Colombo')->toDateString() }}', 
         targetEndDate: '{{ \Carbon\Carbon::now('Asia/Colombo')->toDateString() }}',
         isHalfDay: false,
         halfDaySlot: 'Morning',
         isShortLeave: false,
         shortLeaveSlot: '08:30 AM – 10:00 AM',
         coveringEmployeeId: '',
         coveringEmployeeName: '',
         handoverNotes: '',
         anythingElse: '',
         projectClientName: '',
         allHolidays: {{ json_encode($allHolidaysList ?? []) }},
         lieuClaimModalOpen: false,
         lieuWorkedDate: '{{ \Carbon\Carbon::now('Asia/Colombo')->subDay()->toDateString() }}',
         lieuWorkedEndDate: '{{ \Carbon\Carbon::now('Asia/Colombo')->subDay()->toDateString() }}',
         lieuWorkedHours: 8,
         lieuStartTime: '09:00',
         lieuEndTime: '17:00',
         lieuReason: '',
         nightSignOutTime: '22:15',

         setQuickShift(type) {
             if (type === 'half') {
                 this.lieuStartTime = '09:00';
                 this.lieuEndTime = '13:00';
                 this.lieuWorkedHours = 4.0;
             } else if (type === 'full') {
                 this.lieuStartTime = '09:00';
                 this.lieuEndTime = '17:00';
                 this.lieuWorkedHours = 8.0;
             }
             this.recalculateLieuHours();
         },

         recalculateLieuHours() {
             if (!this.lieuStartTime || !this.lieuEndTime) return;
             const [sh, sm] = this.lieuStartTime.split(':').map(Number);
             const [eh, em] = this.lieuEndTime.split(':').map(Number);
             let diff = (eh * 60 + em) - (sh * 60 + sm);
             if (diff < 0) diff += 24 * 60;
             const hrs = Math.max(0, diff / 60);
             this.lieuWorkedHours = hrs % 1 === 0 ? hrs : parseFloat(hrs.toFixed(1));
         },

         onStartDateChange() {
             if (!this.lieuWorkedEndDate || this.lieuWorkedEndDate < this.lieuWorkedDate) {
                 this.lieuWorkedEndDate = this.lieuWorkedDate;
             }
         },

         onEndDateChange() {
             if (this.lieuWorkedEndDate && this.lieuWorkedEndDate < this.lieuWorkedDate) {
                 this.lieuWorkedDate = this.lieuWorkedEndDate;
             }
         },

         syncEndTimeFromHours() {
             const hrs = parseFloat(this.lieuWorkedHours);
             if (isNaN(hrs) || hrs <= 0) return;
             if (!this.lieuStartTime) this.lieuStartTime = '09:00';
             const [sh, sm] = this.lieuStartTime.split(':').map(Number);
             const startMins = sh * 60 + sm;
             const addMins = Math.round(hrs * 60);
             const endMins = (startMins + addMins) % (24 * 60);
             const endH = Math.floor(endMins / 60);
             const endM = endMins % 60;
             this.lieuEndTime = String(endH).padStart(2, '0') + ':' + String(endM).padStart(2, '0');
         },

         onStartTimeChange() {
             this.recalculateLieuHours();
         },

         onEndTimeChange() {
             this.recalculateLieuHours();
         },

         onTimeChange() {
             this.recalculateLieuHours();
         },

         get calculatedLieuDuration() {
             const h = parseFloat(this.lieuWorkedHours || 0);
             if (h >= 8) {
                 return {
                     type: 'full_day',
                     credit: 1.0,
                     label: 'Full Day',
                     hoursLabel: '8+ hours worked',
                     creditLabel: '+1.0 Day Credit',
                     valid: true,
                     badgeClass: 'bg-emerald-600 text-white',
                     containerClass: 'border-emerald-500/50 bg-emerald-50/50 dark:bg-emerald-950/20'
                 };
             } else if (h >= 4) {
                 return {
                     type: 'half_day',
                     credit: 0.5,
                     label: 'Half Day',
                     hoursLabel: '4–7 hours worked',
                     creditLabel: '+0.5 Day Credit',
                     valid: true,
                     badgeClass: 'bg-teal-600 text-white',
                     containerClass: 'border-teal-500/50 bg-teal-50/50 dark:bg-teal-950/20'
                 };
             } else {
                 return {
                     type: 'half_day',
                     credit: 0,
                     label: 'Under 4 hours',
                     hoursLabel: 'Insufficient hours',
                     creditLabel: 'No Credit (Min 4 hrs required)',
                     valid: false,
                     badgeClass: 'bg-amber-600 text-white',
                     containerClass: 'border-amber-500/50 bg-amber-50/50 dark:bg-amber-950/20'
                 };
             }
         },

         get lieuDateMeta() {
             if (!this.lieuWorkedDate) return null;
             const parts = this.lieuWorkedDate.split('-').map(Number);
             if (parts.length !== 3) return null;
             const d = new Date(parts[0], parts[1] - 1, parts[2], 12, 0, 0);
             const day = d.getDay();
             const isWeekend = (day === 0 || day === 6);
             const isHoliday = (this.allHolidays || []).includes(this.lieuWorkedDate);
             const dayName = d.toLocaleDateString('en-US', { weekday: 'long' });
             const isEligible = isWeekend || isHoliday;
             return {
                 isWeekend: isWeekend,
                 isHoliday: isHoliday,
                 isEligible: isEligible,
                 dayName: dayName,
                 label: isHoliday ? 'Public Holiday' : (isWeekend ? (day === 6 ? 'Saturday (Weekend)' : 'Sunday (Weekend)') : 'Regular Weekday')
             };
         },

         get nightShiftConcession() {
             if (!this.nightSignOutTime) return null;
             const parts = this.nightSignOutTime.split(':').map(Number);
             if (parts.length !== 2) return null;
             const mins = parts[0] * 60 + parts[1];

             // Concession 1: Sign out Between 9.00 p.m. - 10.30 p.m. (21:00 - 22:30) -> Report at 10.00 a.m.
             if (mins >= 1260 && mins <= 1350) {
                 return {
                     category: 'report_10am',
                     label: 'Report to work at 10:00 AM',
                     reportTime: '10:00:00',
                     days: 0.0,
                     isOff: false,
                     badgeClass: 'text-blue-500 bg-blue-500/10 border-blue-500/30',
                     description: 'Concession: You can report to work at 10:00 AM next day without affecting your attendance.'
                 };
             }
             // Concession 2: Sign out Between 10.31 p.m. – 12.00 p.m. (midnight) (22:31 - 24:00) -> Report at 11.00 a.m.
             if (mins > 1350 || mins === 0) {
                 return {
                     category: 'report_11am',
                     label: 'Report to work at 11:00 AM',
                     reportTime: '11:00:00',
                     days: 0.0,
                     isOff: false,
                     badgeClass: 'text-indigo-500 bg-indigo-500/10 border-indigo-500/30',
                     description: 'Concession: You can report to work at 11:00 AM next day without affecting your attendance.'
                 };
             }
             // Concession 3: Sign out Between 12.01 – 3.00 a.m. (00:01 - 03:00) -> Half day off
             if (mins > 0 && mins <= 180) {
                 return {
                     category: 'half_day_off',
                     label: 'Half Day Off',
                     reportTime: '',
                     days: 0.5,
                     isOff: true,
                     badgeClass: 'text-amber-500 bg-amber-500/10 border-amber-500/30',
                     description: 'Concession: Half day off granted. Report to work at 1:00 PM for afternoon session without penalty.'
                 };
             }
             // Concession 4: Sign out Beyond 3.00 a.m. (03:01 - 11:59 AM) -> Full day off
             if (mins > 180 && mins < 720) {
                 return {
                     category: 'full_day_off',
                     label: 'Full Day Off',
                     reportTime: '',
                     days: 1.0,
                     isOff: true,
                     badgeClass: 'text-emerald-500 bg-emerald-500/10 border-emerald-500/30',
                     description: 'Concession: Full day off granted for next working day to rest & recover without attendance penalty.'
                 };
             }

             return {
                 category: null,
                 label: 'Outside Concession Window',
                 reportTime: '',
                 days: 0.0,
                 isOff: false,
                 invalid: true,
                 badgeClass: 'text-slate-400 bg-slate-500/10 border-slate-500/30',
                 description: 'Night stay concessions apply for sign-outs between 9:00 PM and morning hours.'
             };
         },

         openLieuClaimModal() {
             this.lieuClaimModalOpen = true;
             this.syncEndTimeFromHours();
             this.$nextTick(() => window.lucide && lucide.createIcons());
         },

         selectLeaveType(code, id) {
             this.selectedLeaveTypeCode = code;
             this.selectedLeaveTypeId = String(id || this.leaveTypesMap[code] || '');
             if (code === 'SHORT') {
                 this.isHalfDay = false;
                 this.isShortLeave = true;
                 this.targetEndDate = this.targetStartDate;
             } else if (code === 'NIGHT_SHIFT_RECOVERY') {
                 this.isHalfDay = false;
                 this.isShortLeave = false;
                 this.targetEndDate = this.targetStartDate;
                 this.$nextTick(() => window.lucide && lucide.createIcons());
             } else {
                 this.isShortLeave = false;
             }
         },

         calculateNetWorkingDays() {
             if (this.selectedLeaveTypeCode === 'SHORT') return 0.2;
             if (this.selectedLeaveTypeCode === 'NIGHT_SHIFT_RECOVERY') {
                 return this.nightShiftConcession ? this.nightShiftConcession.days : 0.0;
             }
             if (this.isHalfDay) return 0.5;
             if (!this.targetStartDate || !this.targetEndDate) return 0;
             
             const sParts = this.targetStartDate.split('-').map(Number);
             const eParts = this.targetEndDate.split('-').map(Number);
             if (sParts.length !== 3 || eParts.length !== 3) return 0;

             const start = new Date(sParts[0], sParts[1] - 1, sParts[2], 0, 0, 0, 0);
             const end = new Date(eParts[0], eParts[1] - 1, eParts[2], 0, 0, 0, 0);
             if (start.getTime() > end.getTime()) return 0;

             const holidays = Array.isArray(this.allHolidays) ? this.allHolidays : [];
             let count = 0;
             let curr = new Date(start.getTime());

             while (curr.getTime() <= end.getTime()) {
                 const dayOfWeek = curr.getDay(); // 0 = Sun, 6 = Sat
                 const isWeekend = (dayOfWeek === 0 || dayOfWeek === 6);
                 const y = curr.getFullYear();
                 const m = String(curr.getMonth() + 1).padStart(2, '0');
                 const d = String(curr.getDate()).padStart(2, '0');
                 const dateStr = `${y}-${m}-${d}`;
                 const isHoliday = holidays.includes(dateStr);

                 if (!isWeekend && !isHoliday) {
                     count++;
                 }
                 curr.setDate(curr.getDate() + 1);
             }
             return count;
         },

         formatDateRangeSummary() {
             const dur = this.calculateNetWorkingDays();
             const durText = dur === 0.2 ? 'Short leave (0.2 d)' : (dur === 0.5 ? 'Half day (0.5 d)' : (dur + (dur === 1 ? ' working day' : ' working days')));
             const item = (this.leaveCatalog || []).find(l => l.code === this.selectedLeaveTypeCode);
             const typeName = (item?.name || 'Leave').toLowerCase();
             
             if (!this.targetStartDate) return `${durText} · ${typeName}`;
             
             const sParts = this.targetStartDate.split('-').map(Number);
             const startDate = new Date(sParts[0], sParts[1] - 1, sParts[2]);
             const sMonth = startDate.toLocaleDateString('en-US', { month: 'short' });
             const sDay = startDate.getDate();
             const sWeekday = startDate.toLocaleDateString('en-US', { weekday: 'short' });
             
             if (this.selectedLeaveTypeCode === 'NIGHT_SHIFT_RECOVERY') {
                 const conc = this.nightShiftConcession;
                 const concLabel = conc ? conc.label : 'Night Shift Concession';
                 return `${concLabel} · ${typeName} ${sWeekday} ${sDay} ${sMonth}`;
             }

             if (this.isHalfDay || this.selectedLeaveTypeCode === 'SHORT' || this.targetStartDate === this.targetEndDate) {
                 return `${durText} · ${typeName} ${sWeekday} ${sDay} ${sMonth}`;
             }
             
             if (!this.targetEndDate) {
                 return `${durText} · ${typeName} ${sDay} ${sMonth}`;
             }
             
             const eParts = this.targetEndDate.split('-').map(Number);
             const endDate = new Date(eParts[0], eParts[1] - 1, eParts[2]);
             const eMonth = endDate.toLocaleDateString('en-US', { month: 'short' });
             const eDay = endDate.getDate();
             const eWeekday = endDate.toLocaleDateString('en-US', { weekday: 'short' });
             
             if (sMonth === eMonth) {
                 return `${durText} · ${typeName} ${sDay} ${sMonth} – ${eWeekday} ${eDay} ${eMonth}`;
             } else {
                 return `${durText} · ${typeName} ${sDay} ${sMonth} – ${eWeekday} ${eDay} ${eMonth}`;
             }
         },

         formatFinalResultDuration() {
             if (this.selectedLeaveTypeCode === 'SHORT') return '0.2 Day (Short Leave)';
             if (this.isHalfDay) return '0.5 Day (Half Day)';
             if (this.selectedLeaveTypeCode === 'NIGHT_SHIFT_RECOVERY') {
                 return this.nightShiftConcession ? `${this.nightShiftConcession.days} Days (${this.nightShiftConcession.label})` : 'Concession';
             }
             if (!this.targetStartDate || !this.targetEndDate) return 'Select dates';
             const days = this.calculateNetWorkingDays();
             return `${days} ${days === 1 ? 'Working Day' : 'Working Days'}`;
         },

         formatFinalResultTimeSlot() {
             if (this.isHalfDay) {
                 return this.halfDaySlot === 'Morning' ? 'Morning (9:00 AM – 1:00 PM)' : 'Afternoon (1:00 PM – 5:00 PM)';
             }
             if (this.selectedLeaveTypeCode === 'SHORT') {
                 if (this.shortLeaveSlot && (this.shortLeaveSlot.includes('10:00') || this.shortLeaveSlot.includes('9:30') || this.shortLeaveSlot.includes('8:30'))) return 'Morning (8:30 AM – 10:00 AM)';
                 if (this.shortLeaveSlot && (this.shortLeaveSlot.includes('3:30') || this.shortLeaveSlot.includes('5:00'))) return 'Evening (3:30 PM – 5:00 PM)';
                 return this.shortLeaveSlot ? this.shortLeaveSlot : '1.5 Hours Slot';
             }
             if (this.selectedLeaveTypeCode === 'NIGHT_SHIFT_RECOVERY') {
                 if (this.nightShiftConcession?.reportTime) {
                     return `Report at ${this.nightShiftConcession.reportTime}`;
                 }
                 return this.nightShiftConcession ? this.nightShiftConcession.label : 'Standard Shift';
             }
             return '';
         },

         formatFinalResultDate() {
             if (!this.targetStartDate) return 'Select date';
             const sParts = this.targetStartDate.split('-').map(Number);
             const startDate = new Date(sParts[0], sParts[1] - 1, sParts[2]);
             const sMonth = startDate.toLocaleDateString('en-US', { month: 'short' });
             const sDay = startDate.getDate();
             const sWeekday = startDate.toLocaleDateString('en-US', { weekday: 'short' });
             const sYear = startDate.getFullYear();

             if (this.isHalfDay || this.selectedLeaveTypeCode === 'SHORT' || this.selectedLeaveTypeCode === 'NIGHT_SHIFT_RECOVERY' || !this.targetEndDate || this.targetStartDate === this.targetEndDate) {
                 return `${sWeekday}, ${sDay} ${sMonth} ${sYear}`;
             }

             const eParts = this.targetEndDate.split('-').map(Number);
             const endDate = new Date(eParts[0], eParts[1] - 1, eParts[2]);
             const eMonth = endDate.toLocaleDateString('en-US', { month: 'short' });
             const eDay = endDate.getDate();
             const eWeekday = endDate.toLocaleDateString('en-US', { weekday: 'short' });
             const eYear = endDate.getFullYear();

             if (sYear === eYear) {
                 return `${sWeekday}, ${sDay} ${sMonth} – ${eWeekday}, ${eDay} ${eMonth} ${sYear}`;
             }
             return `${sDay} ${sMonth} ${sYear} – ${eDay} ${eMonth} ${eYear}`;
         },

         checkClash() {
             if (!this.targetStartDate || !this.targetEndDate) {
                 return { pass: true, message: 'Clash check — choose dates to verify schedule.' };
             }
             const s = this.targetStartDate;
             const e = this.targetEndDate;
             
             const isNewHalfDay = Boolean(this.isHalfDay || (this.selectedLeaveTypeCode === 'NIGHT_SHIFT_RECOVERY' && this.nightShiftConcession?.category === 'half_day_off'));
             const newHalfDaySlot = this.halfDaySlot || 'Morning';
             const isNewShortLeave = Boolean(this.selectedLeaveTypeCode === 'SHORT' || this.isShortLeave);
             const newShortLeaveSlot = this.shortLeaveSlot || '';
             const newIsFullDay = !isNewHalfDay && !isNewShortLeave && !(this.selectedLeaveTypeCode === 'NIGHT_SHIFT_RECOVERY' && ['report_10am', 'report_11am'].includes(this.nightShiftConcession?.category));

             const clash = (this.allMyHistory || []).find(r => {
                 const st = (r.status || '').toLowerCase();
                 if (st === 'rejected' || st === 'canceled' || st === 'cancelled') return false;
                 if (!(s <= r.end_date && e >= r.start_date)) return false;

                 const rTypeCode = (r.leave_type?.code || '').toUpperCase();
                 const rIsHalfDay = Boolean(r.is_half_day || r.concession_category === 'half_day_off' || (Number(r.duration) === 0.5 && !r.is_short_leave));
                 const rHalfDaySlot = r.half_day_slot || 'Morning';
                 const rIsShortLeave = Boolean(r.is_short_leave || rTypeCode === 'SHORT' || (Number(r.duration) < 0.5 && Number(r.duration) > 0));
                 const rShortLeaveSlot = r.short_leave_slot || '';
                 const rIsFullDay = !rIsHalfDay && !rIsShortLeave && !['report_10am', 'report_11am'].includes(r.concession_category);

                 // Rule 1: Existing is full day -> cannot add any other leave on this day
                 if (rIsFullDay) return true;

                 // Rule 2: New is full day -> cannot add to any existing leave on this day
                 if (newIsFullDay) return true;

                 // Rule 3: Both are half days
                 if (isNewHalfDay && rIsHalfDay) {
                     return (newHalfDaySlot === rHalfDaySlot);
                 }

                 // Rule 4: Both are short leaves
                 if (isNewShortLeave && rIsShortLeave) {
                     const norm = str => (str || '').toLowerCase().includes('10:00') || (str || '').toLowerCase().includes('morning') || (str || '').includes('8:30') || (str || '').includes('9:30') ? 'morning' : 'evening';
                     return norm(newShortLeaveSlot) === norm(rShortLeaveSlot);
                 }

                 return false;
             });

             if (clash) {
                 const typeName = clash.leave_type?.name || 'Leave';
                 const slotInfo = clash.is_half_day ? ` (${clash.half_day_slot || 'Half Day'})` : (clash.is_short_leave ? ` (${clash.short_leave_slot || 'Short Leave'})` : '');
                 return { 
                     pass: false, 
                     message: `Clash check — conflict with booked ${typeName}${slotInfo} on ${clash.start_date}.` 
                 };
             }
             return { pass: true, message: 'Clash check — schedule is clear and valid.' };
         },

         checkNoticePeriod() {
             if (!this.targetStartDate) return { pass: true, message: 'Notice period check pending.' };
             
             if (this.selectedLeaveTypeCode === 'ANNUAL') {
                 const today = new Date();
                 today.setHours(0,0,0,0);
                 const sParts = this.targetStartDate.split('-').map(Number);
                 const start = new Date(sParts[0], sParts[1] - 1, sParts[2], 0, 0, 0, 0);
                 const diffDays = Math.round((start.getTime() - today.getTime()) / (1000 * 60 * 60 * 24));
                 
                 const earliest = new Date(today.getTime());
                 earliest.setDate(earliest.getDate() + 14);
                 const earliestFormatted = earliest.toLocaleDateString('en-US', { weekday: 'short', day: 'numeric', month: 'short' });

                 if (diffDays >= 14) {
                     return { pass: true, message: `Notice period — 14 days required for annual leave. Earliest: ${earliestFormatted}` };
                 } else {
                     return { pass: false, message: `Notice period — 14 days required for annual leave. Earliest date allowed: ${earliestFormatted}` };
                 }
             }
             
             if (this.selectedLeaveTypeCode === 'CASUAL') {
                 const dur = this.calculateNetWorkingDays();
                 if (dur > 3) {
                     return { pass: false, message: `Casual leave — cannot exceed 3 consecutive working days (${dur} requested).` };
                 }
                 return { pass: true, message: 'Casual leave — within 3 consecutive working day limit.' };
             }

             if (this.selectedLeaveTypeCode === 'SHORT') {
                 return { pass: true, message: 'Short leave — max 2 per calendar month, up to 1.5 hours.' };
             }

             if (this.selectedLeaveTypeCode === 'NIGHT_SHIFT_RECOVERY') {
                 return { pass: true, message: 'Night Shift Recovery — subject to prior approval from Head of Department (HOD).' };
             }

             return { pass: true, message: 'Notice period — standard leave guidelines met.' };
         },

         checkBalance() {
             const dur = this.calculateNetWorkingDays();
             if (this.selectedLeaveTypeCode === 'NO_PAY') {
                 return { pass: true, message: `No pay leave — ${dur} day(s) requested. Will deduct from payroll.` };
             }
             if (this.selectedLeaveTypeCode === 'DUTY') {
                 return { pass: true, message: `Duty leave — ${dur} day(s) official company duty.` };
             }
             if (this.selectedLeaveTypeCode === 'NIGHT_SHIFT_RECOVERY') {
                 const conc = this.nightShiftConcession;
                 const text = conc ? conc.label : 'concession';
                 return { pass: true, message: `Night shift concession granted (${text}) — non-deductible from standard leave quotas.` };
             }
             if (this.selectedLeaveTypeCode === 'SHORT') {
                 let usedThisMonth = 0;
                 if (this.targetStartDate) {
                     const parts = this.targetStartDate.split('-').map(Number);
                     const targetYear = parts[0];
                     const targetMonth = parts[1];
                     usedThisMonth = (this.allMyHistory || []).filter(r => {
                         const st = (r.status || '').toLowerCase();
                         if (st === 'rejected' || st === 'canceled' || st === 'cancelled') return false;
                         const isShort = Boolean(r.is_short_leave || (r.leave_type?.code || '').toUpperCase() === 'SHORT' || (Number(r.duration) < 0.5 && Number(r.duration) > 0));
                         if (!isShort || !r.start_date) return false;
                         const rParts = r.start_date.split('-').map(Number);
                         return (rParts[0] === targetYear && rParts[1] === targetMonth);
                     }).length;
                 } else {
                     usedThisMonth = {{ (int)($monthlyShortLeavesUsed ?? 0) }};
                 }
                 if (usedThisMonth >= 2) {
                     return { pass: false, message: 'Short leave monthly quota exceeded (2/2 already used for this month).' };
                 }
                 const leftAfter = Math.max(0, 2 - usedThisMonth - 1);
                 return { pass: true, message: `Balance — uses 1 short leave. ${leftAfter} left for this month.` };
             }
             
             const item = (this.leaveCatalog || []).find(c => c.code === this.selectedLeaveTypeCode);
             const avail = item ? Number(item.available) : 0;
             
             if (dur <= avail) {
                 const remaining = (avail - dur);
                 const remStr = remaining % 1 === 0.5 ? Math.floor(remaining) + '½' : (remaining === 0.5 ? '½' : remaining);
                 return { pass: true, message: `Balance — uses ${dur} day${dur === 1 ? '' : 's'}. ${remStr} left after this.` };
             } else {
                 return { pass: false, message: `Balance — insufficient quota: requested ${dur} day${dur === 1 ? '' : 's'}, only ${avail} available.` };
             }
         },

         checkConsecutiveDays() {
             if (this.selectedLeaveTypeCode === 'NIGHT_SHIFT_RECOVERY') {
                 const conc = this.nightShiftConcession;
                 const label = conc ? conc.label : 'Night Shift Concession';
                 return { pass: true, message: `Working schedule adjusted: ${label}. Attendance record preserved.` };
             }
             const dur = this.calculateNetWorkingDays();
             if (dur <= 0) {
                 return { pass: false, message: 'Working days — selected period contains no working days.' };
             }
             if (this.selectedLeaveTypeCode === 'CASUAL' && dur > 3) {
                 return { pass: false, message: `Consecutive days — casual leave limited to 3 days (${dur} requested).` };
             }
             if (this.selectedLeaveTypeCode === 'ANNUAL') {
                 const annualItem = (this.leaveCatalog || []).find(l => l.code === 'ANNUAL');
                 const avail = annualItem ? parseFloat(annualItem.available ?? 0) : 0;
                 if (avail >= 4 && dur < 4) {
                     return { pass: false, message: `Annual leave — minimum 4 consecutive working days required (${dur} selected).` };
                 }
                 if (avail > 0 && avail < 4 && dur < avail) {
                     return { pass: false, message: `Annual leave — remaining balance is ${avail} day(s); must take all ${avail} at once.` };
                 }
             }
             const daysLabel = dur === 0.2 ? '0.2 days (Short leave)' : (dur === 0.5 ? '0.5 days (Half day)' : `${dur} working day${dur === 1 ? '' : 's'}`);
             return { pass: true, message: `Consecutive working days — ${daysLabel} calculated.` };
         },

         checkCovering() {
             if (this.coveringEmployeeId && this.coveringEmployeeId !== '') {
                 const empName = this.employeesMap[this.coveringEmployeeId] || 'Assigned colleague';
                 return { pass: true, message: `Covering colleague — ${empName}` };
             }
             return { pass: false, message: 'Covering colleague — choose who will cover for you.' };
         },

         checkHandoverNotes() {
             const hasNotes = Boolean(this.handoverNotes && this.handoverNotes.trim().length > 0);
             if (hasNotes) {
                 return { pass: true, hasNotes: true, message: 'Reason / Handover notes — provided.' };
             }
             return { pass: false, hasNotes: false, message: 'Reason / Handover notes — mandatory (please provide details).' };
         },

         allChecksPass() {
             return this.checkClash().pass &&
                    this.checkNoticePeriod().pass &&
                    this.checkBalance().pass &&
                    this.checkConsecutiveDays().pass &&
                    this.checkCovering().pass &&
                    this.checkHandoverNotes().pass;
         },

         openApplyModal(code, isSpecific = false) {
             let targetCode = (code || this.selectedLeaveTypeCode || 'ANNUAL').toUpperCase();
             this.restrictedLeaveType = isSpecific ? targetCode : null;
             const targetItem = (this.leaveCatalog || []).find(l => l.code === targetCode);
             if (targetItem) {
                 this.selectLeaveType(targetCode, targetItem.id);
             } else {
                 this.selectLeaveType(targetCode, this.leaveTypesMap[targetCode] || '');
             }
             this.applyLeaveModal = true;
             this.$nextTick(() => { 
                 if (window.lucide) lucide.createIcons(); 
             });
         },

         get displayedLeaveTypes() {
             if (this.restrictedLeaveType) {
                 const matched = (this.leaveCatalog || []).filter(l => l.code === this.restrictedLeaveType);
                 if (matched.length > 0) return matched;
             }
             return this.leaveCatalog || [];
         },

         getLeaveTypeColor(nameOrCode) {
             return { 
                 text: 'text-slate-800 dark:text-slate-200', 
                 badge: 'bg-slate-100 dark:bg-white/[0.05] text-slate-700 dark:text-slate-300 border border-slate-200/80 dark:border-white/[0.08]', 
                 avatar: 'bg-blue-600 text-white' 
             };
         },

         openQuotaModal(code, name, icon, color, total, used, available, carryForward, unit) {
             let targetCode = (code || '').toUpperCase();
             this.selectedQuota = {
                 code: targetCode,
                 name: name,
                 icon: icon,
                 color: color,
                 total: total,
                 used: used,
                 available: available,
                 carryForward: carryForward,
                 unit: unit,
                 records: this.allMyHistory.filter(r => (r.leave_type?.code || '').toUpperCase() === targetCode || (targetCode === 'SHORT' && (r.is_short_leave || (r.leave_type?.code || '').toUpperCase() === 'SHORT')))
             };
             this.quotaModalOpen = true;
             this.$nextTick(() => { if (window.lucide) lucide.createIcons(); });
         },

         getSelectedDayLeaves() {
             if (!this.selectedDay || !this.selectedDay.leaves) return [];
             if (Array.isArray(this.selectedDay.leaves)) return this.selectedDay.leaves;
             return Object.values(this.selectedDay.leaves);
         },

         getWhoIsOnLeaveText(lv) {
             if (!lv) return 'Full Day';
             const isShort = lv.is_short_leave || 
                 ((lv.leave_type?.code || lv.leaveType?.code || '').toUpperCase() === 'SHORT') ||
                 ((lv.leave_type?.name || lv.leaveType?.name || lv.leave_type_name || '').toLowerCase().includes('short'));
             if (isShort) {
                 const rawSlot = String(lv.short_leave_slot || '').toLowerCase();
                 const isEvening = rawSlot.includes('evening') || rawSlot.includes('afternoon') || rawSlot.includes('3:30') || rawSlot.includes('5:00') || (rawSlot.includes('pm') && !rawSlot.includes('am'));
                 return isEvening ? 'Short Leave (Evening)' : 'Short Leave (Morning)';
             }
             const isHalf = lv.is_half_day || (Number(lv.duration) === 0.5);
             if (isHalf) {
                 const rawSlot = String(lv.half_day_slot || '').toLowerCase();
                 const isEvening = rawSlot.includes('evening') || rawSlot.includes('afternoon') || rawSlot.includes('pm');
                 return isEvening ? 'Half Day (Evening)' : 'Half Day (Morning)';
             }
             return 'Full Day';
         },

         hasEventsOrBirthdays() {
             if (!this.selectedDay) return false;
             const hasBdays = Array.isArray(this.selectedDay.birthdays) && this.selectedDay.birthdays.length > 0;
             const hasHoli = Boolean(this.selectedDay.holiday) || (Array.isArray(this.selectedDay.holidays) && this.selectedDay.holidays.length > 0);
             return hasBdays || hasHoli;
         }
     }">


@php
    $balancesByCode = collect($leaveBalances ?? [])->keyBy(function($b) {
        return strtoupper($b->leaveType->code ?? '');
    });

    $getQuotaData = function($code, $defaultAllocated = 0, $defaultUnit = 'days') use ($balancesByCode) {
        $bal = $balancesByCode->get(strtoupper($code));
        $allocated = (float)($bal->allocated ?? $defaultAllocated);
        $cf = (float)($bal->carried_forward ?? 0);
        $total = $allocated + $cf;
        $used = (float)($bal->used ?? 0);
        $available = max(0, $total - $used);
        $pct = $total > 0 ? min(100, round(($available / $total) * 100)) : 100;
        
        return [
            'total' => $total,
            'allocated' => $allocated,
            'cf' => $cf,
            'used' => $used,
            'available' => $available,
            'pct' => $pct,
            'unit' => $defaultUnit
        ];
    };

    $annualData = $getQuotaData('ANNUAL', 14, 'days');
    $casualData = $getQuotaData('CASUAL', 7, 'days');
    $medicalData = $getQuotaData('MEDICAL', 7, 'days');

    // Short Leave Quota (2 per calendar month, reset monthly)
    $shortTotal = 2;
    $shortUsed = (int)($monthlyShortLeavesUsed ?? 0);
    $shortAvailable = max(0, $shortTotal - $shortUsed);
    $shortPct = min(100, round(($shortAvailable / $shortTotal) * 100));
    $shortData = [
        'total' => $shortTotal,
        'allocated' => $shortTotal,
        'cf' => 0,
        'used' => $shortUsed,
        'available' => $shortAvailable,
        'pct' => $shortPct,
        'unit' => 'per month'
    ];

    $dutyData = $getQuotaData('DUTY', 30, 'days');
    $lieuData = $getQuotaData('LIEU', 0, 'days');

    $lieuDaysList = $lieuDaysList ?? [];

    $getLeaveTypeMeta = function($nameOrCode) {
        $s = strtoupper($nameOrCode ?? '');
        if (str_contains($s, 'ANNUAL') || str_contains($s, 'VACATION')) {
            return [
                'dot' => 'bg-sky-500',
                'badge' => 'bg-sky-100/90 dark:bg-sky-950/70 text-sky-900 dark:text-sky-200 border-sky-300 dark:border-sky-800',
                'label' => 'Annual'
            ];
        }
        if (str_contains($s, 'CASUAL')) {
            return [
                'dot' => 'bg-purple-500',
                'badge' => 'bg-purple-100/90 dark:bg-purple-950/70 text-purple-900 dark:text-purple-200 border-purple-300 dark:border-purple-800',
                'label' => 'Casual'
            ];
        }
        if (str_contains($s, 'MED') || str_contains($s, 'SICK')) {
            return [
                'dot' => 'bg-emerald-500',
                'badge' => 'bg-emerald-100/90 dark:bg-emerald-950/70 text-emerald-900 dark:text-emerald-200 border-emerald-300 dark:border-emerald-800',
                'label' => 'Medical'
            ];
        }
        if (str_contains($s, 'SHORT')) {
            return [
                'dot' => 'bg-amber-500',
                'badge' => 'bg-amber-100/90 dark:bg-amber-950/70 text-amber-950 dark:text-amber-200 border-amber-300 dark:border-amber-800',
                'label' => 'Short'
            ];
        }
        if (str_contains($s, 'DUTY')) {
            return [
                'dot' => 'bg-indigo-500',
                'badge' => 'bg-indigo-100/90 dark:bg-indigo-950/70 text-indigo-950 dark:text-indigo-200 border-indigo-300 dark:border-indigo-800',
                'label' => 'Duty'
            ];
        }
        if (str_contains($s, 'LIEU') || str_contains($s, 'HALF')) {
            return [
                'dot' => 'bg-teal-500',
                'badge' => 'bg-teal-100/90 dark:bg-teal-950/70 text-teal-950 dark:text-teal-200 border-teal-300 dark:border-teal-800',
                'label' => 'Lieu'
            ];
        }
        return [
            'dot' => 'bg-slate-500',
            'badge' => 'bg-slate-200 dark:bg-slate-800 text-slate-800 dark:text-slate-200 border-slate-300 dark:border-slate-700',
            'label' => 'Leave'
        ];
    };
@endphp

    <!-- DASHBOARD MAIN VIEW (Hidden when Apply for leave is open) -->
    <div x-show="!applyLeaveModal" class="space-y-4">
    <!-- Top Leave Summary Cards (Dynamic from active leave_types) -->
    <div class="shrink-0 grid grid-cols-2 md:grid-cols-3 lg:grid-flow-col lg:auto-cols-fr gap-3">
        @foreach($sortedLeaveTypes as $lt)
            @php
                $code = strtoupper($lt->code ?? ('TYPE_' . $lt->id));
                $cardData = $code === 'SHORT'
                    ? $shortData
                    : $getQuotaData($code, (int)($lt->days ?? 0), 'days');
                $unitLabel = $code === 'SHORT' ? '/ month' : 'days left';
                $cardTitle = $code === 'MEDICAL' ? 'Medical Leave' : $lt->name;

                $theme = match($code) {
                    'ANNUAL' => [
                        'icon' => 'plane',
                        'border' => 'border-sky-300 dark:!border-sky-500/70',
                        'iconBox' => 'bg-sky-50 dark:bg-sky-500/20 text-sky-600 dark:text-sky-300 border-sky-100 dark:border-sky-500/30',
                        'badge' => 'text-[#1E3A8A] dark:text-sky-300 bg-[#E0F2FE] dark:bg-sky-500/20 border-sky-200/80 dark:border-sky-400/30',
                        'bar' => 'bg-sky-400 dark:bg-sky-500',
                    ],
                    'CASUAL' => [
                        'icon' => 'calendar-check',
                        'border' => 'border-purple-300 dark:!border-purple-500/70',
                        'iconBox' => 'bg-purple-50 dark:bg-purple-500/20 text-purple-600 dark:text-purple-300 border-purple-100 dark:border-purple-500/30',
                        'badge' => 'text-[#581C87] dark:text-purple-300 bg-[#F3E8FF] dark:bg-purple-500/20 border-purple-200/80 dark:border-purple-400/30',
                        'bar' => 'bg-purple-400 dark:bg-purple-500',
                    ],
                    'MEDICAL' => [
                        'icon' => 'activity',
                        'border' => 'border-emerald-300 dark:!border-emerald-500/70',
                        'iconBox' => 'bg-emerald-50 dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-300 border-emerald-100 dark:border-emerald-500/30',
                        'badge' => 'text-[#064E3B] dark:text-emerald-300 bg-[#D1FAE5] dark:bg-emerald-500/20 border-emerald-200/80 dark:border-emerald-400/30',
                        'bar' => 'bg-emerald-400 dark:bg-emerald-500',
                    ],
                    'SHORT' => [
                        'icon' => 'clock',
                        'border' => 'border-amber-300 dark:!border-amber-500/70',
                        'iconBox' => 'bg-amber-50 dark:bg-amber-500/20 text-amber-600 dark:text-amber-300 border-amber-100 dark:border-amber-500/30',
                        'badge' => 'text-[#78350F] dark:text-amber-200 bg-[#FEF3C7] dark:bg-amber-500/20 border-amber-200/80 dark:border-amber-400/30',
                        'bar' => 'bg-amber-400 dark:bg-amber-500',
                    ],
                    'DUTY' => [
                        'icon' => 'briefcase',
                        'border' => 'border-indigo-300 dark:!border-indigo-500/70',
                        'iconBox' => 'bg-indigo-50 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-300 border-indigo-100 dark:border-indigo-500/30',
                        'badge' => 'text-[#312E81] dark:text-indigo-300 bg-[#E0E7FF] dark:bg-indigo-500/20 border-indigo-200/80 dark:border-indigo-400/30',
                        'bar' => 'bg-indigo-400 dark:bg-indigo-500',
                    ],
                    'LIEU' => [
                        'icon' => 'refresh-cw',
                        'border' => 'border-teal-300 dark:!border-teal-500/70',
                        'iconBox' => 'bg-teal-50 dark:bg-teal-500/20 text-teal-600 dark:text-teal-300 border-teal-100 dark:border-teal-500/30',
                        'badge' => 'text-[#134E4A] dark:text-teal-300 bg-[#CCFBF1] dark:bg-teal-500/20 border-teal-200/80 dark:border-teal-400/30',
                        'bar' => 'bg-teal-400 dark:bg-teal-500',
                    ],
                    'MATERNITY' => [
                        'icon' => 'heart',
                        'border' => 'border-pink-300 dark:!border-pink-500/70',
                        'iconBox' => 'bg-pink-50 dark:bg-pink-500/20 text-pink-600 dark:text-pink-300 border-pink-100 dark:border-pink-500/30',
                        'badge' => 'text-[#831843] dark:text-pink-300 bg-[#FCE7F3] dark:bg-pink-500/20 border-pink-200/80 dark:border-pink-400/30',
                        'bar' => 'bg-pink-400 dark:bg-pink-500',
                    ],
                    'PATERNITY' => [
                        'icon' => 'users',
                        'border' => 'border-cyan-300 dark:!border-cyan-500/70',
                        'iconBox' => 'bg-cyan-50 dark:bg-cyan-500/20 text-cyan-600 dark:text-cyan-300 border-cyan-100 dark:border-cyan-500/30',
                        'badge' => 'text-[#164E63] dark:text-cyan-300 bg-[#CFFAFE] dark:bg-cyan-500/20 border-cyan-200/80 dark:border-cyan-400/30',
                        'bar' => 'bg-cyan-400 dark:bg-cyan-500',
                    ],
                    default => [
                        'icon' => 'calendar',
                        'border' => 'border-slate-300 dark:!border-slate-500/70',
                        'iconBox' => 'bg-slate-50 dark:bg-slate-500/20 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-500/30',
                        'badge' => 'text-slate-700 dark:text-slate-300 bg-slate-100 dark:bg-slate-500/20 border-slate-200 dark:border-slate-400/30',
                        'bar' => 'bg-slate-400 dark:bg-slate-500',
                    ],
                };
            @endphp

            <div @click="openApplyModal('{{ $code }}', true)"
                 class="group bg-white dark:bg-[#111927] p-4 rounded-2xl border {{ $theme['border'] }} shadow-[0_4px_16px_-2px_rgba(15,23,42,0.08),0_2px_4px_-1px_rgba(15,23,42,0.04)] hover:shadow-[0_8px_24px_-4px_rgba(15,23,42,0.12)] flex flex-col justify-between transition-all duration-300 ease-out cursor-pointer hover:-translate-y-1 hover:shadow-xl hover:shadow-slate-900/10 dark:hover:shadow-black/50 active:scale-[0.99]">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl {{ $theme['iconBox'] }} flex items-center justify-center shrink-0 border shadow-2xs">
                        <i data-lucide="{{ $theme['icon'] }}" class="w-4 h-4"></i>
                    </div>
                    <span class="text-xs font-bold text-slate-800 dark:text-slate-100 truncate leading-none">{{ $cardTitle }}</span>
                </div>

                <div class="my-2.5 flex items-center gap-2">
                    <span class="text-2xl sm:text-3xl font-black text-slate-900 dark:text-white leading-none tracking-tight">{{ $cardData['available'] }}</span>
                    <span class="text-[10px] font-bold {{ $theme['badge'] }} px-2 py-0.5 rounded-full border leading-none inline-flex items-center shadow-xs">{{ $unitLabel }}</span>
                </div>

                <div class="space-y-1.5 pt-0.5">
                    <div class="py-1.5">
                        <div class="h-1.5 w-full bg-slate-100 dark:bg-slate-800/90 rounded-full overflow-hidden shadow-inner">
                            <div class="h-full {{ $theme['bar'] }} rounded-full transition-all duration-500" style="width: {{ $cardData['pct'] }}%"></div>
                        </div>
                    </div>
                    <div class="flex items-center justify-between text-[11px] leading-none">
                        <span class="font-bold text-slate-800 dark:text-slate-100">{{ $cardData['used'] }} <span class="text-[10px] font-semibold text-slate-500 dark:text-slate-300">used</span></span>
                        <span class="font-bold text-slate-800 dark:text-slate-100">{{ $cardData['pct'] }}% <span class="text-[10px] font-semibold text-slate-500 dark:text-slate-300">left</span></span>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <!-- Main Grid Section -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mt-2">

        <!-- Left 2 Cols: Monthly Calendar View -->
        <div class="lg:col-span-2 bg-white dark:bg-[#111927] rounded-2xl border border-slate-200/90 dark:border-slate-800 p-4 sm:p-5 shadow-[0_6px_24px_-4px_rgba(15,23,42,0.08),0_2px_6px_-1px_rgba(15,23,42,0.04)] flex flex-col justify-between">
            <div class="flex flex-col">
                
                <!-- Calendar Top Controls Bar (Clean Modern SaaS Header) -->
                <div class="flex flex-wrap items-center justify-between pb-3.5 border-b border-slate-100 dark:border-slate-800 gap-3">
                    <!-- Month Title & Quick Nav -->
                    <div class="flex items-center gap-3">
                        <div class="flex items-center gap-2">
                            <h2 class="text-base sm:text-lg font-bold text-slate-900 dark:text-slate-100 tracking-tight">{{ $selectedDate->format('F Y') }}</h2>
                        </div>
                        <div class="flex items-center gap-1 bg-slate-100 dark:bg-slate-800/80 p-0.5 rounded-lg border border-slate-200/60 dark:border-slate-700/60">
                            <a href="{{ route('dashboard', ['year' => $prevMonthDate->year, 'month' => $prevMonthDate->month]) }}" class="w-7 h-7 text-slate-600 dark:text-slate-300 hover:text-blue-600 dark:hover:text-blue-400 hover:bg-white dark:hover:bg-slate-700/70 rounded-md flex items-center justify-center transition-all duration-150 active:scale-95 cursor-pointer" title="Previous Month">
                                <i data-lucide="chevron-left" class="w-4 h-4"></i>
                            </a>
                            <a href="{{ route('dashboard', ['year' => $nextMonthDate->year, 'month' => $nextMonthDate->month]) }}" class="w-7 h-7 text-slate-600 dark:text-slate-300 hover:text-blue-600 dark:hover:text-blue-400 hover:bg-white dark:hover:bg-slate-700/70 rounded-md flex items-center justify-center transition-all duration-150 active:scale-95 cursor-pointer" title="Next Month">
                                <i data-lucide="chevron-right" class="w-4 h-4"></i>
                            </a>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 flex-wrap">
                        <!-- Month & Year Jump Selectors -->
                        <form action="{{ route('dashboard') }}" method="GET" class="flex items-center gap-1.5">
                            <div class="relative flex items-center">
                                <select name="month" onchange="this.form.submit()" class="appearance-none [background-image:none]! h-8 bg-slate-100 hover:bg-slate-200/70 dark:bg-slate-800 dark:hover:bg-slate-700/80 border border-slate-200/80 dark:border-slate-700 rounded-lg text-xs font-semibold text-slate-800 dark:text-slate-200 py-1 pl-2.5 pr-7 focus:outline-none focus:ring-2 focus:ring-blue-500/30 cursor-pointer">
                                    @foreach($monthsList as $num => $mName)
                                        <option value="{{ $num }}" {{ $num == $month ? 'selected' : '' }} class="bg-white dark:bg-[#111927] text-slate-900 dark:text-slate-200">{{ $mName }}</option>
                                    @endforeach
                                </select>
                                <i data-lucide="chevron-down" class="w-3.5 h-3.5 text-slate-400 absolute right-2 pointer-events-none"></i>
                            </div>
                            <div class="relative flex items-center">
                                <select name="year" onchange="this.form.submit()" class="appearance-none [background-image:none]! h-8 bg-slate-100 hover:bg-slate-200/70 dark:bg-slate-800 dark:hover:bg-slate-700/80 border border-slate-200/80 dark:border-slate-700 rounded-lg text-xs font-semibold text-slate-800 dark:text-slate-200 py-1 pl-2.5 pr-7 focus:outline-none focus:ring-2 focus:ring-blue-500/30 cursor-pointer">
                                    @foreach($yearsList as $y)
                                        <option value="{{ $y }}" {{ $y == $year ? 'selected' : '' }} class="bg-white dark:bg-[#111927] text-slate-900 dark:text-slate-200">{{ $y }}</option>
                                    @endforeach
                                </select>
                                <i data-lucide="chevron-down" class="w-3.5 h-3.5 text-slate-400 absolute right-2 pointer-events-none"></i>
                            </div>
                        </form>

                        <!-- View Toggle (Month / Agenda) -->
                        <div class="flex items-center gap-1 bg-slate-100 dark:bg-[#0c1424] p-1 rounded-xl border border-slate-200/80 dark:border-slate-800 text-xs font-semibold shadow-inner">
                            <button @click="viewMode = 'grid'" 
                                    :class="viewMode === 'grid' ? 'bg-white dark:bg-[#1a2538] text-blue-600 dark:text-blue-400 shadow-sm font-extrabold border border-slate-200/60 dark:border-slate-700/60' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'" 
                                    class="px-3 py-1 rounded-lg transition-all duration-150 cursor-pointer active:scale-95">Month</button>
                            <button @click="viewMode = 'agenda'" 
                                    :class="viewMode === 'agenda' ? 'bg-white dark:bg-[#1a2538] text-blue-600 dark:text-blue-400 shadow-sm font-extrabold border border-slate-200/60 dark:border-slate-700/60' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'" 
                                    class="px-3 py-1 rounded-lg transition-all duration-150 cursor-pointer active:scale-95">Agenda</button>
                        </div>
                    </div>
                </div>

                <!-- MODE 1: UNIFIED SAAS GRID VIEW -->
                <div x-show="viewMode === 'grid'" 
                     x-transition:enter="transition ease-out duration-250 transform"
                     x-transition:enter-start="opacity-0 -translate-y-1"
                     x-transition:enter-end="opacity-100 translate-y-0"
                     class="mt-3.5">
                    <div class="border border-slate-200/90 dark:border-slate-800 rounded-2xl overflow-hidden bg-slate-100/90 dark:bg-[#080d19] shadow-inner p-2.5">
                        <!-- Weekday Headers -->
                        <div class="grid grid-cols-7 mb-2 text-[11px] font-extrabold uppercase tracking-wider py-1 text-center select-none">
                            <div class="text-[#4a5568] dark:text-slate-300">Mon</div>
                            <div class="text-[#4a5568] dark:text-slate-300">Tue</div>
                            <div class="text-[#4a5568] dark:text-slate-300">Wed</div>
                            <div class="text-[#4a5568] dark:text-slate-300">Thu</div>
                            <div class="text-[#4a5568] dark:text-slate-300">Fri</div>
                            <div class="text-rose-600 dark:text-rose-400 font-black">Sat</div>
                            <div class="text-rose-600 dark:text-rose-400 font-black">Sun</div>
                        </div>

                        <!-- Days Grid (Sleek SaaS elevated cards with clean outlines and drop shadows) -->
                        <div class="grid grid-cols-7 gap-1.5">
                            @foreach($calendarDays as $cell)
                                <div @click="selectedDay = {{ json_encode($cell) }}; $nextTick(() => window.lucide && lucide.createIcons())"
                                     @dblclick="dayModalOpen = true"
                                     :class="selectedDay && selectedDay.date === '{{ $cell['date'] }}' ? '!border-blue-500 dark:!border-blue-400 ring-2 ring-blue-500/20 shadow-md z-10' : ''"
                                     class="min-h-[92px] sm:min-h-[100px] p-2 rounded-xl flex flex-col justify-between transition-all duration-150 cursor-pointer relative group border shadow-[0_1px_3px_rgba(15,23,42,0.06)] hover:shadow-md hover:-translate-y-0.5
                                     {{ !$cell['is_current_month'] ? 'bg-slate-100/50 dark:bg-[#090e1c]/50 border-slate-200/60 dark:border-slate-800/50 shadow-none' : '' }}
                                     {{ $cell['is_current_month'] && $cell['is_today'] ? 'bg-white dark:bg-[#111927] border-blue-500/60 dark:border-blue-400/50 ring-1 ring-blue-500/20 shadow-xs' : '' }}
                                     {{ $cell['is_current_month'] && !$cell['is_today'] && $cell['is_weekend'] ? 'bg-slate-50/90 dark:bg-[#0d1526] border-slate-200/80 dark:border-[#1a2947] hover:bg-slate-100 dark:hover:bg-[#121c32]' : '' }}
                                     {{ $cell['is_current_month'] && !$cell['is_today'] && !$cell['is_weekend'] ? 'bg-white dark:bg-[#111927] border-slate-200/90 dark:border-slate-800 hover:bg-slate-50/80 dark:hover:bg-[#162544] hover:border-blue-300 dark:hover:border-blue-500/70' : '' }}
                                ">
                                    <!-- Day Header: Date Number & Badges -->
                                    <div class="flex items-center justify-between mb-1.5">
                                        @if($cell['is_today'] && $cell['is_current_month'])
                                            <span class="w-6 h-6 rounded-full bg-blue-600 text-white flex items-center justify-center font-bold text-xs shadow-xs">{{ $cell['day'] }}</span>
                                            <span class="text-[9px] font-bold text-blue-600 dark:text-blue-400 uppercase tracking-wider">Today</span>
                                        @elseif(!$cell['is_current_month'])
                                            <span class="text-xs font-semibold text-slate-500 dark:text-slate-400 pl-0.5">{{ $cell['day'] }}</span>
                                        @elseif($cell['is_weekend'])
                                            <span class="text-xs sm:text-sm font-semibold text-rose-500 dark:text-rose-400 pl-0.5">{{ $cell['day'] }}</span>
                                        @else
                                            <span class="text-xs sm:text-sm font-semibold text-slate-800 dark:text-slate-200 pl-0.5">{{ $cell['day'] }}</span>
                                        @endif
                                    </div>

                                     <!-- Events Stack (Unified Minimal Chips with Category Indicator Dots) -->
                                     <div class="flex-1 flex flex-col justify-end gap-1 overflow-hidden">
                                         @if($cell['is_current_month'])
                                             <!-- Holiday Pill -->
                                             @if($cell['holiday'])
                                                 @php
                                                     $isCompany = $cell['holiday']->type === 'Company';
                                                     $hTitle = $cell['holiday']->title;
                                                 @endphp
                                                 <div class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-white/[0.05] border border-slate-200/60 dark:border-white/[0.08] text-[10px] font-medium text-slate-700 dark:text-[#E2E8F0] flex items-center gap-1.5 leading-tight min-w-0" title="{{ $hTitle }} ({{ $cell['holiday']->category ?? $cell['holiday']->type }})">
                                                     <span class="w-1.5 h-1.5 rounded-full {{ $isCompany ? 'bg-rose-500' : 'bg-amber-400' }} shrink-0"></span>
                                                     <span class="truncate block min-w-0 font-medium">{{ $hTitle }}</span>
                                                 </div>
                                             @endif

                                             <!-- Birthday Pill -->
                                             @if(isset($cell['birthdays']) && count($cell['birthdays']) > 0)
                                                 @foreach($cell['birthdays'] as $bdayName)
                                                     <div class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-white/[0.05] border border-slate-200/60 dark:border-white/[0.08] text-[10px] font-medium text-slate-700 dark:text-[#E2E8F0] flex items-center gap-1.5 leading-tight min-w-0 tracking-tight" title="🎂 {{ $bdayName }}'s Birthday">
                                                         <i data-lucide="cake" class="w-3 h-3 text-purple-500 dark:text-purple-400 shrink-0"></i>
                                                         <span class="truncate block min-w-0 font-medium">{{ $bdayName }}</span>
                                                     </div>
                                                 @endforeach
                                             @endif

                                             <!-- My Leaves Pill in Calendar Cell (Only show logged-in employee's leaves) -->
                                             @php
                                                 $currentEmpId = $employee->id ?? null;
                                                 $currentUserId = Auth::id();
                                                 $myCellLeaves = collect($cell['leaves'] ?? [])->filter(function($l) use ($currentEmpId, $currentUserId) {
                                                     $empId = is_array($l) ? ($l['employee_id'] ?? null) : ($l->employee_id ?? null);
                                                     $userId = is_array($l) ? ($l['employee']['user_id'] ?? null) : ($l->employee?->user_id ?? null);
                                                     return ($currentEmpId && $empId == $currentEmpId) || ($currentUserId && $userId == $currentUserId);
                                                 })->values();
                                             @endphp
                                             @if($myCellLeaves->count() > 0)
                                                 @php
                                                     $myFirstLeave = $myCellLeaves->first();
                                                     $myLeaveTitle = is_array($myFirstLeave) 
                                                         ? ($myFirstLeave['employee_name'] ?? 'My Leave') 
                                                         : ($myFirstLeave->employee?->user?->name ?? 'My Leave');
                                                 @endphp
                                                 <div class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-white/[0.05] border border-slate-200/60 dark:border-white/[0.08] text-[10px] font-medium text-slate-700 dark:text-[#E2E8F0] flex items-center gap-1.5 leading-tight min-w-0" title="{{ $myLeaveTitle }} (On Leave)">
                                                     <span class="w-1.5 h-1.5 rounded-full bg-blue-500 shrink-0"></span>
                                                     <span class="truncate block min-w-0 font-medium">{{ $myLeaveTitle }}</span>
                                                 </div>
                                             @endif
                                         @endif
                                     </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <!-- MODE 2: AGENDA / LIST VIEW -->
                <div x-show="viewMode === 'agenda'" 
                     x-cloak 
                     x-transition:enter="transition ease-out duration-250 transform"
                     x-transition:enter-start="opacity-0 translate-y-1"
                     x-transition:enter-end="opacity-100 translate-y-0"
                     class="mt-4 space-y-3">
                    <h3 class="text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Upcoming Holidays & Scheduled Events ({{ $selectedDate->format('F Y') }})</h3>
                    
                    <!-- Holidays List -->
                    <div class="space-y-2">
                        @forelse($monthHolidays as $h)
                            <div class="p-3 bg-slate-50 dark:bg-[#111927] rounded-xl border border-slate-200/80 dark:border-slate-800 flex items-center justify-between text-xs">
                                <div class="flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-xl font-bold text-xs flex items-center justify-center {{ str_contains(strtolower($h->title), 'poya') ? 'bg-amber-50 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300 border border-amber-200/80 dark:border-amber-900/60' : 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-800 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-900/60' }}">
                                        {{ \Carbon\Carbon::parse($h->date)->format('d') }}
                                    </div>
                                    <div>
                                        <div class="font-bold text-slate-900 dark:text-slate-100 flex items-center gap-1.5">
                                            <span>{{ $h->title }}</span>
                                            @if(str_contains(strtolower($h->title), 'poya')) <span>🌕</span> @endif
                                        </div>
                                        <div class="text-[10px] text-slate-400 dark:text-slate-500 font-medium">{{ \Carbon\Carbon::parse($h->date)->format('l, d F Y') }} • {{ $h->category }}</div>
                                    </div>
                                </div>
                                <span class="bg-white dark:bg-[#1a294b] border border-slate-200/80 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-[10px] font-bold px-2.5 py-1 rounded-lg">
                                    {{ $h->type }} Holiday
                                </span>
                            </div>
                        @empty
                            <div class="p-4 text-center text-xs text-slate-400 italic bg-slate-50 dark:bg-[#111927] rounded-xl border border-slate-200/80 dark:border-slate-800">No holidays scheduled for this month.</div>
                        @endforelse
                    </div>
                </div>

            </div>

            <!-- Legend Bar (Clean SaaS Minimal Legend for Event Categories) -->
            <div class="mt-4 pt-3 border-t border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between text-[11px] font-medium text-slate-500 dark:text-slate-400 shrink-0 gap-y-2 gap-x-4">
                <div class="flex items-center gap-3.5 flex-wrap">
                    <span class="flex items-center gap-1.5"><span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span> <span class="font-medium text-slate-600 dark:text-slate-300">Employee Leave</span></span>
                    <span class="flex items-center gap-1.5"><span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span> <span class="font-medium text-slate-600 dark:text-slate-300">Public / Mercantile Holiday</span></span>
                    <span class="flex items-center gap-1.5"><span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span> <span class="font-medium text-slate-600 dark:text-slate-300">Company Holiday</span></span>
                    <span class="flex items-center gap-1.5"><i data-lucide="cake" class="w-3.5 h-3.5 text-purple-500 dark:text-purple-400 shrink-0"></i> <span class="font-medium text-slate-600 dark:text-slate-300">Birthday</span></span>
                </div>
                <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400 flex items-center gap-1">
                    <i data-lucide="info" class="w-3.5 h-3.5 text-slate-400 dark:text-slate-400"></i>
                    <span>Select any date to view who's on leave</span>
                </div>
            </div>
        </div>

        <!-- Right 1 Col: Action Buttons & Right Rail Cards (Matching Reference Mockup) -->
        <div class="flex flex-col gap-3">
            <!-- Action Button: Apply Leave -->
            <div class="shrink-0">
                <button @click="openApplyModal(null, false)" class="w-full btn-primary py-2.5 px-4 rounded-xl font-extrabold text-xs flex items-center justify-center gap-2 cursor-pointer group">
                    <i data-lucide="plus" class="w-4 h-4 stroke-[2.5] text-white transition-transform duration-200 group-hover:rotate-90"></i>
                    <span>Apply Leave</span>
                </button>
            </div>

            <!-- Who's on Leave Card (Shows Today by default, updates when date selected on calendar) -->
            <div class="bg-white dark:bg-[#111927] rounded-2xl border border-slate-200/90 dark:border-slate-800 p-4 shadow-[0_4px_20px_-2px_rgba(15,23,42,0.08),0_2px_4px_-1px_rgba(15,23,42,0.04)] flex flex-col space-y-3">
                <div class="flex items-center justify-between shrink-0">
                    <div class="flex items-center gap-2">
                        <div class="w-7 h-7 rounded-lg bg-blue-50 dark:bg-blue-500/10 text-blue-600 dark:text-blue-400 flex items-center justify-center border border-blue-100 dark:border-blue-500/20">
                            <i data-lucide="users" class="w-3.5 h-3.5"></i>
                        </div>
                        <div>
                            <h3 class="text-xs font-bold text-slate-800 dark:text-slate-100">Who's on Leave</h3>
                            <p class="text-[10px] text-slate-500 dark:text-slate-300 font-medium" 
                               x-text="selectedDay ? (selectedDay.is_today ? ('Today • ' + selectedDay.formatted_date) : selectedDay.formatted_date) : 'Today'"></p>
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <template x-if="selectedDay && !selectedDay.is_today">
                            <button type="button" 
                                    @click="selectedDay = todayCell; $nextTick(() => window.lucide && lucide.createIcons())" 
                                    title="Reset view to Today"
                                    class="text-[10px] font-bold text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 hover:underline px-2 py-0.5 rounded-md bg-blue-50 dark:bg-blue-500/10 border border-blue-200/80 dark:border-blue-500/20 transition-all cursor-pointer">
                                Today
                            </button>
                        </template>
                        <span class="bg-blue-50 dark:bg-blue-500/10 text-blue-600 dark:text-blue-400 border border-blue-200/80 dark:border-blue-500/20 text-[10px] font-bold px-2 py-0.5 rounded-full" 
                              x-text="getSelectedDayLeaves().length"></span>
                        <button type="button" 
                                @click="dayModalOpen = true; $nextTick(() => window.lucide && lucide.createIcons())" 
                                title="View Day Summary Details" 
                                class="p-1 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors cursor-pointer">
                            <i data-lucide="maximize-2" class="w-3.5 h-3.5"></i>
                        </button>
                    </div>
                </div>

                <!-- Leaves List for Selected Day / Today -->
                <div class="space-y-2 max-h-72 overflow-y-auto pr-1 [scrollbar-width:thin]">
                    <template x-if="getSelectedDayLeaves().length > 0">
                        <div class="space-y-2">
                            <template x-for="lv in getSelectedDayLeaves()" :key="'day-' + lv.id">
                                <div class="bg-slate-50/80 hover:bg-slate-100/80 dark:bg-[#0f172a] dark:hover:bg-[#182338] border border-slate-200/70 dark:border-slate-800 p-2.5 rounded-xl flex items-center justify-between gap-2 text-xs transition-all shadow-xs dark:shadow-none">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <!-- Avatar with Pastel Leave Type Color -->
                                        <div class="w-8 h-8 rounded-full text-white font-black text-xs flex items-center justify-center shrink-0 shadow-xs uppercase"
                                             :class="getLeaveTypeColor(lv.leave_type?.code || lv.leave_type?.name || lv.leaveType?.code || lv.leaveType?.name).avatar"
                                             x-text="lv.employee?.user?.name ? lv.employee.user.name.charAt(0) : (lv.employee_name ? lv.employee_name.charAt(0) : 'E')">
                                        </div>
                                        
                                        <div class="min-w-0">
                                            <span class="font-bold text-slate-900 dark:text-slate-100 truncate text-xs block" x-text="lv.employee?.user?.name || lv.employee_name || 'Employee'"></span>
                                        </div>
                                    </div>

                                    <!-- Leave Badge: Pending if not approved, otherwise Full Day / Half Day / Short Leave -->
                                    <span class="text-[10px] font-bold px-2.5 py-1 rounded-md border shrink-0 whitespace-nowrap shadow-2xs"
                                          :class="(lv.status && lv.status !== 'Approved') ? 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-800/60' : getLeaveTypeColor(lv.leave_type?.code || lv.leave_type?.name || lv.leaveType?.code || lv.leaveType?.name).badge"
                                          x-text="(lv.status && lv.status !== 'Approved') ? 'Pending' : getWhoIsOnLeaveText(lv)">
                                    </span>
                                </div>
                            </template>
                        </div>
                    </template>

                    <template x-if="getSelectedDayLeaves().length === 0">
                        <div class="text-xs text-slate-600 dark:text-slate-300 font-medium py-6 text-center bg-slate-100/70 dark:bg-[#0f172a] rounded-xl border border-dashed border-slate-300 dark:border-slate-700 flex flex-col items-center justify-center gap-1.5 shadow-2xs">
                            <i data-lucide="user-check" class="w-5 h-5 text-slate-500 dark:text-slate-400"></i>
                            <span x-text="selectedDay?.is_today ? 'No employees on leave today.' : 'No employees on leave on this day.'"></span>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Pending Appraisals Card (Shown if employee has pending self-evaluations) -->
            @if(isset($pendingSelfAppraisals) && $pendingSelfAppraisals->isNotEmpty())
                <div class="bg-white dark:bg-[#111927] rounded-2xl border border-slate-200/90 dark:border-slate-800 p-4 shadow-[0_4px_20px_-2px_rgba(15,23,42,0.08),0_2px_4px_-1px_rgba(15,23,42,0.04)] flex flex-col space-y-3">
                    <div class="flex items-center justify-between shrink-0">
                        <div class="flex items-center gap-2">
                            <div class="w-7 h-7 rounded-lg bg-blue-50 dark:bg-blue-500/10 text-blue-600 dark:text-blue-400 flex items-center justify-center border border-blue-100 dark:border-blue-500/20">
                                <i data-lucide="clipboard-check" class="w-3.5 h-3.5"></i>
                            </div>
                            <div>
                                <h3 class="text-xs font-bold text-slate-800 dark:text-slate-100">Pending Appraisals</h3>
                                <p class="text-[10px] text-slate-500 dark:text-slate-300 font-medium">Self-evaluations due</p>
                            </div>
                        </div>
                        <span class="bg-blue-50 dark:bg-blue-500/10 text-blue-600 dark:text-blue-400 border border-blue-200/80 dark:border-blue-500/20 text-[10px] font-bold px-2 py-0.5 rounded-full">
                            {{ $pendingSelfAppraisals->count() }}
                        </span>
                    </div>

                    <div class="space-y-2">
                        @foreach($pendingSelfAppraisals as $pendingAppraisal)
                            <div class="bg-slate-50/80 hover:bg-slate-100/80 dark:bg-[#0f172a] dark:hover:bg-[#182338] border border-slate-200/70 dark:border-slate-800 p-2.5 rounded-xl flex items-center justify-between gap-2 text-xs transition-all">
                                <div class="min-w-0">
                                    <div class="font-bold text-slate-900 dark:text-slate-100 truncate text-xs">
                                        {{ $pendingAppraisal->cycle->name ?? 'Performance Review' }}
                                    </div>
                                    @if(!empty($pendingAppraisal->cycle?->self_eval_deadline))
                                        <div class="text-[10px] text-slate-500 dark:text-slate-400 font-medium mt-0.5">
                                            Due: {{ \Carbon\Carbon::parse($pendingAppraisal->cycle->self_eval_deadline)->format('d M Y') }}
                                        </div>
                                    @endif
                                </div>
                                <a href="{{ route('appraisal.show', $pendingAppraisal->id) }}"
                                   class="shrink-0 px-2.5 py-1 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-[10px] font-bold transition-colors">
                                    View &rarr;
                                </a>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- Events & Birthdays Card (Shown only if there are events, holidays, or birthdays) -->
            <div x-show="hasEventsOrBirthdays()" 
                 x-cloak
                 class="bg-white dark:bg-[#111927] rounded-2xl border border-slate-200/90 dark:border-slate-800 p-4 shadow-[0_4px_20px_-2px_rgba(15,23,42,0.08),0_2px_4px_-1px_rgba(15,23,42,0.04)] flex flex-col space-y-3">
                <div class="flex items-center justify-between shrink-0">
                    <div class="flex items-center gap-2">
                        <i data-lucide="sparkles" class="w-4 h-4 text-amber-500 dark:text-amber-400"></i>
                        <h3 class="text-xs font-bold text-slate-800 dark:text-slate-100">Events & Birthdays</h3>
                    </div>
                    <span class="bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 text-[10px] font-bold px-2.5 py-0.5 rounded-full border border-slate-200/80 dark:border-slate-700" x-text="selectedDay ? selectedDay.formatted_date : '{{ \Carbon\Carbon::now('Asia/Colombo')->format('M d, Y') }}'"></span>
                </div>

                <!-- Selected Day Event & Birthday Details -->
                <div class="space-y-3">
                    <!-- 1. Employee Birthdays (Interactive & Animated Celebration Card) -->
                    <template x-if="selectedDay?.birthdays && selectedDay?.birthdays.length > 0">
                        <div class="space-y-3">
                            <template x-for="bday in selectedDay.birthdays" :key="bday">
                                <div class="space-y-2">
                                    <!-- Compact Summary Pill Banner (Matching Reference Design) -->
                                    <div class="p-3 bg-gradient-to-r from-purple-50 via-pink-50 to-amber-50 dark:from-[#181126] dark:via-[#221226] dark:to-[#1f1917] rounded-xl border border-purple-200/80 dark:border-purple-800/60 flex items-center justify-between gap-2.5">
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            <div class="w-8 h-8 rounded-full bg-[#4834d4] text-white flex items-center justify-center shrink-0 shadow-xs text-sm">
                                                🎂
                                            </div>
                                            <div class="min-w-0">
                                                <div class="font-extrabold text-xs text-slate-900 dark:text-slate-100 truncate" x-text="bday + '\'s Birthday'"></div>
                                                <div class="text-[10px] text-purple-600 dark:text-purple-300 font-bold truncate" x-text="bday + ' celebrates her birthday today 🎉'"></div>
                                            </div>
                                        </div>
                                        <button type="button" 
                                                @click="showBirthdayCardInline = !showBirthdayCardInline" 
                                                class="btn-secondary px-2.5 py-1 rounded-lg text-[10px] font-bold text-purple-600 dark:text-purple-300 hover:text-purple-700 shrink-0 cursor-pointer flex items-center gap-1 transition-all">
                                            <span x-text="showBirthdayCardInline ? 'Hide Card ✕' : 'View Card 🎈'"></span>
                                        </button>
                                    </div>

                                    <!-- The Rich Animated Birthday Celebration Card (Rendered Inside Events & Birthdays) -->
                                    <div x-show="showBirthdayCardInline" x-collapse>
                                        <x-birthday-wish-card :isAlpine="true" class="w-full shadow-md" />
                                    </div>
                                </div>
                            </template>
                        </div>
                    </template>

                    <!-- 2. Holidays / Events Scheduled Today -->
                    <template x-if="selectedDay?.holiday">
                        <div class="p-3 bg-slate-50 dark:bg-white/[0.04] rounded-xl border border-slate-200/70 dark:border-white/[0.08] space-y-1.5">
                            <div class="text-[10px] font-semibold uppercase text-amber-600 dark:text-amber-400 tracking-wider flex items-center gap-1.5">
                                <i data-lucide="landmark" class="w-3.5 h-3.5 text-amber-500 dark:text-amber-400"></i>
                                <span>Holiday Scheduled Today</span>
                            </div>
                            <div class="font-bold text-xs text-slate-800 dark:text-slate-100" x-text="selectedDay?.holiday?.title"></div>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Lieu Days Card (Shown only if lieu days are added) -->
            @if(!empty($lieuDaysList) && count($lieuDaysList) > 0)
            <div class="bg-white dark:bg-[#111927] rounded-2xl border border-slate-200/90 dark:border-slate-800 p-4 sm:p-5 shadow-[0_4px_20px_-2px_rgba(15,23,42,0.08),0_2px_4px_-1px_rgba(15,23,42,0.04)] flex flex-col space-y-3.5">
                <!-- Header -->
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-sm sm:text-base font-extrabold text-slate-900 dark:text-slate-100 tracking-tight leading-snug">Lieu Days &amp; Night Shift Recovery</h3>
                        <p class="text-[11px] text-slate-600 dark:text-slate-300 mt-0.5 leading-relaxed">
                            Added when weekend, holiday, or night shift recovery is approved. Expire after 30 days.
                        </p>
                    </div>
                    <button type="button" 
                            @click="openLieuClaimModal()" 
                            class="text-xs font-bold text-teal-700 dark:text-teal-300 hover:text-teal-800 dark:hover:text-teal-200 flex items-center gap-1 px-2.5 py-1 rounded-lg bg-teal-50 dark:bg-teal-900/40 border border-teal-200 dark:border-teal-700/60 hover:bg-teal-100 transition-all cursor-pointer">
                        <i data-lucide="plus" class="w-3.5 h-3.5 stroke-[2.5]"></i>
                        <span>Claim</span>
                    </button>
                </div>

                <!-- Lieu Days List -->
                <div class="divide-y divide-slate-100 dark:divide-slate-800/80">
                    @foreach($lieuDaysList as $item)
                        <div class="py-3 first:pt-1 last:pb-1 flex items-center justify-between gap-3 text-xs">
                            <div class="flex items-center gap-3 min-w-0">
                                <!-- Left Indicator (Ring for Active, Clock for Pending, Dash for Used/Expired) -->
                                @if($item['status'] === 'available')
                                    <div class="relative w-10 h-10 shrink-0 flex items-center justify-center">
                                        <svg class="w-10 h-10 -rotate-90" viewBox="0 0 36 36">
                                            <!-- Background Track -->
                                            <circle cx="18" cy="18" r="14" fill="none" class="stroke-slate-100 dark:stroke-slate-800" stroke-width="2.5" />
                                            <!-- Progress Ring -->
                                            <circle cx="18" cy="18" r="14" fill="none" 
                                                    class="{{ $item['days_left'] <= 7 ? 'stroke-rose-400' : 'stroke-teal-500' }}" 
                                                    stroke-width="2.5" 
                                                    stroke-dasharray="88" 
                                                    stroke-dashoffset="{{ round(88 - (88 * ($item['days_left'] / 30))) }}" 
                                                    stroke-linecap="round" />
                                        </svg>
                                        <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none">
                                            <span class="text-[11px] font-black text-slate-900 dark:text-slate-100 leading-none">{{ $item['days_left'] }}</span>
                                            <span class="text-[7.5px] font-extrabold text-slate-500 dark:text-slate-300 leading-none mt-0.5 uppercase tracking-wide">days</span>
                                        </div>
                                    </div>
                                @elseif($item['status'] === 'pending')
                                    <div class="w-10 h-10 rounded-full bg-amber-50 dark:bg-amber-950/40 border border-amber-200/70 dark:border-amber-800 flex items-center justify-center text-amber-500 font-bold shrink-0">
                                        <i data-lucide="clock" class="w-4 h-4"></i>
                                    </div>
                                @else
                                    <div class="w-10 h-10 rounded-full bg-slate-100 dark:bg-[#161f30] border border-slate-200/70 dark:border-slate-800 flex items-center justify-center text-slate-400 dark:text-slate-400 font-bold text-sm shrink-0">
                                        <span>—</span>
                                    </div>
                                @endif

                                <!-- Details -->
                                <div class="min-w-0">
                                    <div class="font-extrabold text-slate-900 dark:text-slate-100 text-xs truncate">
                                        <span>{{ $item['type'] }}</span>
                                        <span class="text-slate-300 dark:text-slate-500 font-normal mx-0.5">•</span>
                                        <span class="font-bold text-slate-700 dark:text-slate-200">{{ $item['worked'] }}</span>
                                    </div>
                                    <div class="text-[10.5px] text-slate-600 dark:text-slate-300 mt-0.5 font-medium">
                                        @if($item['status'] === 'used')
                                            <span class="text-slate-600 dark:text-slate-300">{{ $item['subtext'] }}</span>
                                        @elseif($item['status'] === 'pending')
                                            <span class="text-amber-600 dark:text-amber-400 font-semibold">Awaiting Manager Approval</span>
                                            <span class="text-slate-300 dark:text-slate-500 mx-0.5">•</span>
                                            <span class="font-semibold text-slate-500 dark:text-slate-400">{{ $item['code'] }}</span>
                                        @elseif($item['status'] === 'rejected')
                                            <span class="text-rose-600 dark:text-rose-400 font-semibold">Claim Rejected</span>
                                        @elseif($item['status'] === 'expired')
                                            <span class="text-slate-500 dark:text-slate-400 font-medium">{{ $item['subtext'] }}</span>
                                        @else
                                            <span class="text-slate-600 dark:text-slate-300">Use by {{ $item['expiry_date'] }}</span>
                                            <span class="text-slate-300 dark:text-slate-500 mx-0.5">•</span>
                                            <span class="font-semibold text-slate-600 dark:text-slate-300">{{ $item['code'] }}</span>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <!-- Right Action / Status Badge -->
                            <div class="shrink-0">
                                @if($item['status'] === 'used')
                                    <span class="bg-slate-100 dark:bg-white/[0.05] text-slate-500 dark:text-slate-400 border border-slate-200/80 dark:border-white/[0.08] text-[11px] font-medium px-2.5 py-1 rounded-lg">
                                        Used
                                    </span>
                                @elseif($item['status'] === 'pending')
                                    <span class="bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200/80 dark:border-amber-800/60 text-[11px] font-semibold px-2.5 py-1 rounded-lg">
                                        Pending
                                    </span>
                                @elseif($item['status'] === 'rejected')
                                    <span class="bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200/80 dark:border-rose-800/60 text-[11px] font-semibold px-2.5 py-1 rounded-lg">
                                        Rejected
                                    </span>
                                @elseif($item['status'] === 'expired')
                                    <span class="bg-slate-100 dark:bg-white/[0.05] text-slate-500 dark:text-slate-400 border border-slate-200/80 dark:border-white/[0.08] text-[11px] font-medium px-2.5 py-1 rounded-lg">
                                        Expired
                                    </span>
                                @else
                                    <button type="button" 
                                            @click="openApplyModal('LIEU')" 
                                            class="bg-blue-50/80 hover:bg-blue-100 dark:bg-blue-500/10 dark:hover:bg-blue-500/20 text-blue-600 dark:text-blue-400 border border-blue-200 dark:border-blue-500/30 active:scale-95 font-semibold text-xs px-3 py-1.5 rounded-lg transition-all cursor-pointer shadow-none">
                                        Book it
                                    </button>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            @endif

        </div>

    </div>



    <!-- INTERACTIVE DAY DETAIL MODAL -->
        <template x-teleport="body">
    <div x-show="dayModalOpen" 
         x-cloak 
         class="fixed inset-0 !m-0 z-50 flex items-center justify-center p-4 bg-slate-950/70 dark:bg-black/80 backdrop-blur-md overflow-hidden"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @keydown.escape.window="dayModalOpen = false">
        <div @click.away="dayModalOpen = false" 
             class="bg-white dark:bg-[#161b22] rounded-2xl max-w-lg w-full p-6 shadow-2xl space-y-5 border border-slate-100 dark:border-[#30363d]"
             x-transition:enter="transition cubic-bezier(0.16, 1, 0.3, 1) duration-300 transform"
             x-transition:enter-start="opacity-0 scale-95 translate-y-3"
             x-transition:enter-end="opacity-100 scale-100 translate-y-0"
             x-transition:leave="transition ease-in duration-200 transform"
             x-transition:leave-start="opacity-100 scale-100 translate-y-0"
             x-transition:leave-end="opacity-0 scale-95 translate-y-3">
            <template x-if="selectedDay">
                <div class="space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 dark:border-[#21262d] pb-3">
                        <div>
                            <div class="flex items-center gap-2">
                                <h3 class="text-base font-black text-slate-900 dark:text-slate-100" x-text="selectedDay.formatted_date"></h3>
                                <template x-if="selectedDay.is_today">
                                    <span class="bg-blue-600 text-white text-[10px] font-bold px-2 py-0.5 rounded-full">Today</span>
                                </template>
                            </div>
                            <span class="text-xs text-slate-400 dark:text-slate-500 font-semibold" x-text="selectedDay.is_weekend ? 'Weekend (Non-Working Day)' : 'Standard Working Day'"></span>
                        </div>
                        <button @click="dayModalOpen = false" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200"><i class="ph ph-x text-lg"></i></button>
                    </div>

                    <!-- Holiday Information Card -->
                    <template x-if="selectedDay.holiday">
                        <div class="p-4 rounded-xl border space-y-2.5" :class="selectedDay.is_poya ? 'bg-amber-50 dark:bg-[#2a1f0e] border-amber-200 dark:border-amber-700 text-amber-950 dark:text-amber-200' : 'bg-emerald-50 dark:bg-[#0f2318] border-emerald-200 dark:border-emerald-700 text-emerald-950 dark:text-emerald-200'">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-black uppercase tracking-wider flex items-center gap-1.5">
                                    <i data-lucide="landmark" class="w-4 h-4 text-amber-700 dark:text-amber-400"></i>
                                    <span>Holiday Details</span>
                                </span>
                                <span class="text-[10px] font-extrabold px-2 py-0.5 rounded bg-white dark:bg-[#21262d] text-slate-900 dark:text-slate-200 border border-slate-200 dark:border-[#30363d]" x-text="selectedDay.holiday.category || selectedDay.holiday.type || 'Holiday'"></span>
                            </div>
                            <h4 class="text-sm font-black" x-text="selectedDay.holiday.title"></h4>
                            <p class="text-xs font-medium opacity-80" x-text="selectedDay.holiday.description || (selectedDay.holiday.category ? selectedDay.holiday.category + ' Holiday' : 'Holiday')"></p>

                            <!-- Mercantile Coverage Badge -->
                            <div class="pt-2 border-t border-slate-200 dark:border-[#30363d] flex items-center justify-between text-xs font-extrabold">
                                <span>Mercantile Holiday Status:</span>
                                <span class="px-2.5 py-1 rounded-lg text-[10px] font-black flex items-center gap-1"
                                      :class="(selectedDay.holiday.category || '').includes('Mercantile') ? 'bg-emerald-600 text-white' : 'bg-slate-200 dark:bg-[#21262d] text-slate-700 dark:text-slate-300 border border-slate-300 dark:border-[#30363d]'">
                                    <template x-if="(selectedDay.holiday.category || '').includes('Mercantile')">
                                        <span>✓ Mercantile Holiday (Paid Off Day)</span>
                                    </template>
                                    <template x-if="!(selectedDay.holiday.category || '').includes('Mercantile')">
                                        <span>Public & Bank Only (Non-Mercantile)</span>
                                    </template>
                                </span>
                            </div>
                        </div>
                    </template>

                    <!-- Birthday Celebration Banners (compact, no card popup) -->
                    <template x-if="selectedDay.birthdays && selectedDay.birthdays.length > 0">
                        <div class="space-y-2">
                            <h4 class="text-xs font-black text-slate-700 dark:text-slate-200 uppercase tracking-wider">🎂 Birthdays Today</h4>
                            <template x-for="bday in selectedDay.birthdays" :key="bday">
                                <div class="p-3 bg-gradient-to-r from-purple-50 via-pink-50 to-amber-50 dark:from-[#181126] dark:via-[#221226] dark:to-[#1f1917] rounded-xl border border-purple-200/80 dark:border-purple-800/60 flex items-center gap-2.5">
                                    <div class="w-8 h-8 rounded-full bg-[#4834d4] text-white flex items-center justify-center shrink-0 shadow-xs text-sm">🎂</div>
                                    <div class="min-w-0">
                                        <div class="font-extrabold text-xs text-slate-900 dark:text-slate-100 truncate" x-text="bday + '\'s Birthday'"></div>
                                        <div class="text-[10px] text-purple-600 dark:text-purple-300 font-bold truncate" x-text="bday + ' celebrates their birthday today 🎉'"></div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </template>

                    <!-- Staff on Leave Card -->
                    <div class="space-y-2">
                        <h4 class="text-xs font-black text-slate-700 dark:text-slate-200 uppercase tracking-wider">Employees Scheduled on Leave</h4>
                        <template x-if="getSelectedDayLeaves().length > 0">
                            <div class="space-y-2">
                                <template x-for="lv in getSelectedDayLeaves()" :key="lv.id">
                                    <div class="p-3 bg-slate-50 dark:bg-[#1c2128] rounded-xl border border-slate-200 dark:border-[#30363d] flex items-center justify-between gap-2 text-xs">
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            <div class="w-8 h-8 rounded-full text-white flex items-center justify-center font-bold shrink-0"
                                                 :class="getLeaveTypeColor(lv.leave_type?.code || lv.leave_type?.name || lv.leaveType?.code || lv.leaveType?.name).avatar"
                                                 x-text="lv.employee?.user?.name ? lv.employee.user.name.charAt(0) : (lv.employee_name ? lv.employee_name.charAt(0) : 'E')"></div>
                                            <div class="font-bold text-slate-900 dark:text-slate-100 truncate" x-text="lv.employee?.user?.name || lv.employee_name || 'Employee'"></div>
                                        </div>
                                        <span class="text-[10px] font-bold px-2.5 py-1 rounded-lg border shadow-2xs shrink-0 whitespace-nowrap"
                                              :class="getLeaveTypeColor(lv.leave_type?.code || lv.leave_type?.name || lv.leaveType?.code || lv.leaveType?.name).badge"
                                              x-text="getWhoIsOnLeaveText(lv)"></span>
                                    </div>
                                </template>
                            </div>
                        </template>
                        <template x-if="getSelectedDayLeaves().length === 0">
                            <div class="p-3 text-xs text-slate-500 dark:text-slate-400 italic bg-slate-50 dark:bg-[#1c2128] rounded-xl border border-slate-200 dark:border-[#30363d]">No employees scheduled on leave for this date.</div>
                        </template>
                    </div>

                    <!-- Actions -->
                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-[#21262d]">
                        <button type="button" @click="dayModalOpen = false" class="btn-secondary px-4 py-2 text-xs font-bold rounded-xl cursor-pointer">Close</button>
                    </div>
                </div>
            </template>
        </div>
    </div>
    </template>

    </div>
    <!-- END DASHBOARD MAIN VIEW -->

    <!-- APPLY FOR LEAVE VIEW (FULL WORKSPACE PAGE, DOES NOT OVERLAP NAVBAR) -->
    <div x-show="applyLeaveModal" 
         x-init="if (window.location.hash === '#apply-leave') applyLeaveModal = true; $watch('applyLeaveModal', val => { if (val) { history.replaceState(null, '', '#apply-leave'); } else if (window.location.hash === '#apply-leave') { history.replaceState(null, '', window.location.pathname + window.location.search); } });"
         x-cloak 
         class="w-full"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @keydown.escape.window="applyLeaveModal = false">
        <div class="bg-white dark:bg-[#111622] text-slate-800 dark:text-slate-100 w-full rounded-2xl border border-slate-200/90 dark:border-slate-800 p-5 sm:p-6 lg:p-8 relative flex flex-col shadow-sm" 
             x-transition:enter="transition ease-out duration-200 transform"
             x-transition:enter-start="opacity-0 translate-y-2"
             x-transition:enter-end="opacity-100 translate-y-0"
             x-transition:leave="transition ease-in duration-150 transform"
             x-transition:leave-start="opacity-100 translate-y-0"
             x-transition:leave-end="opacity-0 translate-y-2">
            
            <!-- Close Button Top Right -->
            <button @click="applyLeaveModal = false" class="absolute top-4 right-4 text-slate-400 hover:text-slate-700 dark:hover:text-white transition-colors p-1 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800/60 z-20">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>

            <!-- Error Banner -->
            @if($errors->any())
                <div class="mb-2 bg-rose-50 dark:bg-rose-950/80 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 p-2 rounded-lg text-xs space-y-0.5">
                    @foreach($errors->all() as $err)
                        <div class="flex items-center gap-1.5"><i data-lucide="alert-circle" class="w-3.5 h-3.5 text-rose-500 dark:text-rose-400 shrink-0"></i> <span>{{ $err }}</span></div>
                    @endforeach
                </div>
            @endif

            <!-- Modal Form with 2-Column Layout (Scrollbar hidden) -->
            <form action="{{ route('leave.store') }}" method="POST" enctype="multipart/form-data" 
                  @submit="if (!allChecksPass()) { $event.preventDefault(); return false; }"
                  class="flex-1 min-h-0 flex flex-col justify-between overflow-visible">
                @csrf
                
                <!-- Hidden inputs to submit all needed data -->
                <input type="hidden" name="leave_type_id" :value="selectedLeaveTypeId">
                <input type="hidden" name="end_date" :value="targetEndDate || targetStartDate">
                <input type="hidden" name="is_half_day" :value="isHalfDay || (selectedLeaveTypeCode === 'NIGHT_SHIFT_RECOVERY' && nightShiftConcession?.category === 'half_day_off') ? '1' : '0'">
                <input type="hidden" name="half_day_slot" :value="selectedLeaveTypeCode === 'NIGHT_SHIFT_RECOVERY' && nightShiftConcession?.category === 'half_day_off' ? 'Morning' : halfDaySlot">
                <input type="hidden" name="is_short_leave" :value="isShortLeave || selectedLeaveTypeCode === 'SHORT' ? '1' : '0'">
                <input type="hidden" name="short_leave_slot" :value="shortLeaveSlot">
                <input type="hidden" name="night_sign_out_time" :value="selectedLeaveTypeCode === 'NIGHT_SHIFT_RECOVERY' ? nightSignOutTime : ''">
                <input type="hidden" name="night_report_time" :value="selectedLeaveTypeCode === 'NIGHT_SHIFT_RECOVERY' && nightShiftConcession ? (nightShiftConcession.reportTime || '') : ''">
                <input type="hidden" name="concession_category" :value="selectedLeaveTypeCode === 'NIGHT_SHIFT_RECOVERY' && nightShiftConcession ? (nightShiftConcession.category || '') : ''">

                <div class="flex flex-col lg:flex-row gap-5 pb-1">
                    
                    <!-- Left Column: Form Details (8 cols) -->
                    <div class="lg:col-span-7 xl:col-span-8 space-y-3">
                        
                        <!-- Header -->
                        <div>
                            <h2 class="text-lg sm:text-xl font-bold text-slate-900 dark:text-white tracking-tight leading-tight">Apply for leave</h2>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">Every rule is checked as you fill this in.</p>
                        </div>

                        <!-- Reference Image 1 Top Grid: Fields (9 cols) + No Days Counter (3 cols) -->
                        <div class="rounded-xl border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-[#131c2d] grid grid-cols-1 sm:grid-cols-12">
                            <div class="sm:col-span-9 p-3.5 space-y-2.5 sm:border-r border-slate-200 dark:border-slate-700/80">
                                <!-- Row 1: Leave Year & Leave Type -->
                                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5">
                                    <div class="sm:col-span-4">
                                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1">Leave Year</label>
                                        <div class="w-full bg-slate-50 dark:bg-[#182030] border border-slate-200 dark:border-slate-700/80 rounded-lg px-2.5 py-1.5 text-xs font-bold text-slate-700 dark:text-slate-200 tabular-nums">
                                            {{ now()->year }}
                                        </div>
                                    </div>
                                    <div class="sm:col-span-8">
                                        <div class="flex items-center justify-between mb-1">
                                            <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Leave Type <span class="text-rose-500 font-black">*</span></label>
                                            <template x-if="restrictedLeaveType">
                                                <button type="button" @click="restrictedLeaveType = null" class="text-[10px] font-semibold text-blue-600 dark:text-blue-400 hover:underline cursor-pointer">
                                                    Show all
                                                </button>
                                            </template>
                                        </div>
                                        <template x-if="restrictedLeaveType">
                                            <div class="w-full bg-slate-50 dark:bg-[#182030] border border-slate-200 dark:border-slate-700/80 rounded-lg px-2.5 py-1.5 text-xs font-bold text-slate-800 dark:text-white"
                                                 x-text="((leaveCatalog || []).find(l => l.code === selectedLeaveTypeCode)?.name || 'Leave') + ' (' + ((leaveCatalog || []).find(l => l.code === selectedLeaveTypeCode)?.subtext || '') + ')'">
                                            </div>
                                        </template>
                                        <template x-if="!restrictedLeaveType">
                                            <select x-model="selectedLeaveTypeCode"
                                                    @change="const found = (leaveCatalog || []).find(l => l.code === selectedLeaveTypeCode); if (found) selectLeaveType(found.code, found.id);"
                                                    class="w-full bg-slate-50 dark:bg-[#182030] border border-slate-200 dark:border-slate-700/80 rounded-lg px-2.5 py-1.5 text-xs font-bold text-slate-800 dark:text-white focus:outline-none focus:ring-1 focus:ring-blue-500 cursor-pointer">
                                                <template x-for="item in displayedLeaveTypes" :key="item.code">
                                                    <option :value="item.code" x-text="item.name + ' (' + item.subtext + ')'"></option>
                                                </template>
                                            </select>
                                        </template>
                                    </div>
                                </div>

                                <!-- Row 2: From Date & To Date -->
                                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5">
                                    <div class="sm:col-span-6 relative" x-data="{
                                        open: false,
                                        viewYear: new Date().getFullYear(),
                                        viewMonth: new Date().getMonth(),
                                        init() {
                                            this.$watch('open', v => {
                                                if (v && targetStartDate) {
                                                    const [y, m] = targetStartDate.split('-').map(Number);
                                                    if (y && m) { this.viewYear = y; this.viewMonth = m - 1; }
                                                }
                                            });
                                        },
                                        get monthLabel() {
                                            return new Date(this.viewYear, this.viewMonth, 1).toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
                                        },
                                        get daysGrid() {
                                            const firstDay = (new Date(this.viewYear, this.viewMonth, 1).getDay() + 6) % 7;
                                            const daysInMonth = new Date(this.viewYear, this.viewMonth + 1, 0).getDate();
                                            const prevDays = new Date(this.viewYear, this.viewMonth, 0).getDate();
                                            const cells = [];
                                            for (let i = firstDay - 1; i >= 0; i--) {
                                                cells.push({ day: prevDays - i, current: false, date: null });
                                            }
                                            for (let d = 1; d <= daysInMonth; d++) {
                                                const mm = String(this.viewMonth + 1).padStart(2, '0');
                                                const dd = String(d).padStart(2, '0');
                                                cells.push({ day: d, current: true, date: `${this.viewYear}-${mm}-${dd}` });
                                            }
                                            while (cells.length < 42) {
                                                cells.push({ day: cells.length - (firstDay + daysInMonth) + 1, current: false, date: null });
                                            }
                                            return cells;
                                        },
                                        prevMonth() { if (this.viewMonth === 0) { this.viewMonth = 11; this.viewYear--; } else { this.viewMonth--; } },
                                        nextMonth() { if (this.viewMonth === 11) { this.viewMonth = 0; this.viewYear++; } else { this.viewMonth++; } },
                                        formatDisplay(val) {
                                            if (!val) return 'Select date';
                                            const [y, m, d] = val.split('-');
                                            return `${m}/${d}/${y}`;
                                        }
                                    }" @click.outside="open = false">
                                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1">From <span class="text-rose-500 font-black">*</span></label>
                                        <input type="hidden" name="start_date" :value="targetStartDate" required>
                                        <button type="button" @click="open = !open"
                                                class="w-full flex items-center justify-between bg-slate-50 dark:bg-[#182030] border border-slate-200 dark:border-slate-700/80 hover:border-blue-400 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-800 dark:text-white focus:outline-none focus:ring-1 focus:ring-blue-500 tabular-nums cursor-pointer">
                                            <span x-text="formatDisplay(targetStartDate)"></span>
                                            <i data-lucide="calendar" class="w-3.5 h-3.5 text-slate-400"></i>
                                        </button>

                                        <!-- Big Clean Calendar Popover -->
                                        <div x-show="open" x-transition
                                             class="absolute left-0 top-full mt-2 z-50 w-72 p-4 rounded-2xl bg-white dark:bg-[#162032] border border-slate-200 dark:border-slate-700 shadow-2xl">
                                            <div class="flex items-center justify-between mb-3">
                                                <button type="button" @click="prevMonth()" class="w-7 h-7 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-600 dark:text-slate-300 cursor-pointer">&lsaquo;</button>
                                                <span class="text-xs font-bold text-slate-800 dark:text-white" x-text="monthLabel"></span>
                                                <button type="button" @click="nextMonth()" class="w-7 h-7 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-600 dark:text-slate-300 cursor-pointer">&rsaquo;</button>
                                            </div>
                                            <div class="grid grid-cols-7 gap-1 text-center text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1.5">
                                                <span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span><span>Su</span>
                                            </div>
                                            <div class="grid grid-cols-7 gap-1 text-center text-xs tabular-nums">
                                                <template x-for="(cell, idx) in daysGrid" :key="idx">
                                                    <button type="button"
                                                            :disabled="!cell.current"
                                                            @click="if (cell.date) { targetStartDate = cell.date; if (selectedLeaveTypeCode === 'SHORT' || isHalfDay || !targetEndDate || targetEndDate < targetStartDate) { targetEndDate = targetStartDate; } }"
                                                            :class="!cell.current ? 'text-slate-300 dark:text-slate-600 cursor-default' : (targetStartDate === cell.date ? 'bg-indigo-600 text-white font-bold shadow-sm' : 'text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer')"
                                                            class="h-8 w-8 mx-auto rounded-lg flex items-center justify-center transition-colors"
                                                            x-text="cell.day"></button>
                                                </template>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="sm:col-span-6 relative" x-data="{
                                        open: false,
                                        viewYear: new Date().getFullYear(),
                                        viewMonth: new Date().getMonth(),
                                        init() {
                                            this.$watch('open', v => {
                                                const ref = targetEndDate || targetStartDate;
                                                if (v && ref) {
                                                    const [y, m] = ref.split('-').map(Number);
                                                    if (y && m) { this.viewYear = y; this.viewMonth = m - 1; }
                                                }
                                            });
                                        },
                                        get monthLabel() {
                                            return new Date(this.viewYear, this.viewMonth, 1).toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
                                        },
                                        get daysGrid() {
                                            const firstDay = (new Date(this.viewYear, this.viewMonth, 1).getDay() + 6) % 7;
                                            const daysInMonth = new Date(this.viewYear, this.viewMonth + 1, 0).getDate();
                                            const prevDays = new Date(this.viewYear, this.viewMonth, 0).getDate();
                                            const cells = [];
                                            for (let i = firstDay - 1; i >= 0; i--) {
                                                cells.push({ day: prevDays - i, current: false, date: null });
                                            }
                                            for (let d = 1; d <= daysInMonth; d++) {
                                                const mm = String(this.viewMonth + 1).padStart(2, '0');
                                                const dd = String(d).padStart(2, '0');
                                                cells.push({ day: d, current: true, date: `${this.viewYear}-${mm}-${dd}` });
                                            }
                                            while (cells.length < 42) {
                                                cells.push({ day: cells.length - (firstDay + daysInMonth) + 1, current: false, date: null });
                                            }
                                            return cells;
                                        },
                                        prevMonth() { if (this.viewMonth === 0) { this.viewMonth = 11; this.viewYear--; } else { this.viewMonth--; } },
                                        nextMonth() { if (this.viewMonth === 11) { this.viewMonth = 0; this.viewYear++; } else { this.viewMonth++; } },
                                        formatDisplay(val) {
                                            if (!val) return 'Select date';
                                            const [y, m, d] = val.split('-');
                                            return `${m}/${d}/${y}`;
                                        }
                                    }" @click.outside="open = false">
                                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1">To <span class="text-rose-500 font-black">*</span></label>
                                        <input type="hidden"
                                               :name="(selectedLeaveTypeCode === 'SHORT' || selectedLeaveTypeCode === 'NIGHT_SHIFT_RECOVERY' || isHalfDay) ? 'end_date_view' : 'end_date'"
                                               :value="targetEndDate">
                                        <button type="button"
                                                :disabled="selectedLeaveTypeCode === 'SHORT' || selectedLeaveTypeCode === 'NIGHT_SHIFT_RECOVERY' || isHalfDay"
                                                @click="open = !open"
                                                class="w-full flex items-center justify-between bg-slate-50 dark:bg-[#182030] border border-slate-200 dark:border-slate-700/80 hover:border-blue-400 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-800 dark:text-white focus:outline-none focus:ring-1 focus:ring-blue-500 tabular-nums cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed">
                                            <span x-text="formatDisplay(targetEndDate)"></span>
                                            <i data-lucide="calendar" class="w-3.5 h-3.5 text-slate-400"></i>
                                        </button>

                                        <!-- Big Clean Calendar Popover -->
                                        <div x-show="open" x-transition
                                             class="absolute left-0 top-full mt-2 z-50 w-72 p-4 rounded-2xl bg-white dark:bg-[#162032] border border-slate-200 dark:border-slate-700 shadow-2xl">
                                            <div class="flex items-center justify-between mb-3">
                                                <button type="button" @click="prevMonth()" class="w-7 h-7 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-600 dark:text-slate-300 cursor-pointer">&lsaquo;</button>
                                                <span class="text-xs font-bold text-slate-800 dark:text-white" x-text="monthLabel"></span>
                                                <button type="button" @click="nextMonth()" class="w-7 h-7 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-600 dark:text-slate-300 cursor-pointer">&rsaquo;</button>
                                            </div>
                                            <div class="grid grid-cols-7 gap-1 text-center text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1.5">
                                                <span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span><span>Su</span>
                                            </div>
                                            <div class="grid grid-cols-7 gap-1 text-center text-xs tabular-nums">
                                                <template x-for="(cell, idx) in daysGrid" :key="idx">
                                                    <button type="button"
                                                            :disabled="!cell.current"
                                                            @click="if (cell.date) { targetEndDate = cell.date; }"
                                                            :class="!cell.current ? 'text-slate-300 dark:text-slate-600 cursor-default' : (idx % 7 < 5 && (targetStartDate === cell.date || targetEndDate === cell.date) ? 'bg-indigo-600 text-white font-bold shadow-sm' : (idx % 7 < 5 && targetStartDate && targetEndDate && cell.date > targetStartDate && cell.date < targetEndDate ? 'bg-indigo-100 dark:bg-indigo-900/50 text-indigo-700 dark:text-indigo-200 font-semibold cursor-pointer' : 'text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer'))"
                                                            class="h-8 w-8 mx-auto rounded-lg flex items-center justify-center transition-colors"
                                                            x-text="cell.day"></button>
                                                </template>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Row 3: Duration (Full Day / Half Day) -->
                                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5" x-show="selectedLeaveTypeCode !== 'SHORT' && selectedLeaveTypeCode !== 'NIGHT_SHIFT_RECOVERY' && selectedLeaveTypeCode !== 'ANNUAL'">
                                    <div class="sm:col-span-6">
                                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1">Duration</label>
                                        <select :value="isHalfDay ? 'half' : 'full'"
                                                x-effect="if (selectedLeaveTypeCode === 'ANNUAL' && isHalfDay) isHalfDay = false;"
                                                @change="isHalfDay = ($event.target.value === 'half'); if (isHalfDay) targetEndDate = targetStartDate;"
                                                class="w-full bg-slate-50 dark:bg-[#182030] border border-slate-200 dark:border-slate-700/80 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-800 dark:text-white focus:outline-none focus:ring-1 focus:ring-blue-500 cursor-pointer">
                                            <option value="full">Full Day</option>
                                            <template x-if="selectedLeaveTypeCode !== 'ANNUAL'">
                                                <option value="half">Half Day (0.5 days)</option>
                                            </template>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <!-- Right 3 cols: Leave Application Result / No Days -->
                            <div class="sm:col-span-3 p-4 flex flex-col items-center justify-center text-center bg-slate-50/80 dark:bg-[#162032]/80 border-t sm:border-t-0 border-slate-200 dark:border-slate-700/80 rounded-b-xl sm:rounded-b-none sm:rounded-r-xl space-y-2">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Leave Application Result</span>
                                <span class="text-lg sm:text-xl font-black tracking-tight tabular-nums leading-tight"
                                      :class="isHalfDay || selectedLeaveTypeCode === 'SHORT' ? 'text-amber-600 dark:text-amber-400' : 'text-blue-600 dark:text-blue-400'"
                                      x-text="formatFinalResultDuration()"></span>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-md bg-blue-500/10 text-blue-600 dark:text-blue-400 border border-blue-500/20"
                                      x-text="(leaveCatalog || []).find(l => l.code === selectedLeaveTypeCode)?.name || 'Leave'"></span>
                                <span class="text-[11px] text-slate-500 dark:text-slate-400 font-semibold leading-tight" x-text="formatFinalResultDate()"></span>
                            </div>
                        </div>

                        <div class="space-y-2">
                            <!-- Night Shift Recovery: Morning or Evening Session -->
                            <div x-show="selectedLeaveTypeCode === 'NIGHT_SHIFT_RECOVERY'" class="p-2.5 bg-indigo-50/70 dark:bg-indigo-950/30 rounded-lg border border-indigo-200/80 dark:border-indigo-800/50 space-y-1.5">
                                <div class="flex items-center justify-between">
                                    <span class="text-[10px] font-bold uppercase tracking-wider text-indigo-700 dark:text-indigo-300">Recovery Session</span>
                                    <span class="text-[10px] text-slate-500 dark:text-slate-400 font-semibold">Select Morning or Evening</span>
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <label class="flex items-center gap-1.5 p-1.5 rounded-lg border text-[11px] cursor-pointer transition-all"
                                           :class="halfDaySlot === 'Morning' ? 'bg-indigo-500/15 border-indigo-500/70 text-indigo-900 dark:text-indigo-200 font-semibold' : 'bg-white dark:bg-[#141b29] border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-300'">
                                        <input type="radio" x-model="halfDaySlot" value="Morning" class="text-indigo-600 w-3 h-3">
                                        <span class="font-semibold">Morning</span>
                                    </label>
                                    <label class="flex items-center gap-1.5 p-1.5 rounded-lg border text-[11px] cursor-pointer transition-all"
                                           :class="halfDaySlot === 'Evening' ? 'bg-indigo-500/15 border-indigo-500/70 text-indigo-900 dark:text-indigo-200 font-semibold' : 'bg-white dark:bg-[#141b29] border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-300'">
                                        <input type="radio" x-model="halfDaySlot" value="Evening" class="text-indigo-600 w-3 h-3">
                                        <span class="font-semibold">Evening</span>
                                    </label>
                                </div>
                            </div>

                            <div x-show="selectedLeaveTypeCode !== 'SHORT' && selectedLeaveTypeCode !== 'NIGHT_SHIFT_RECOVERY' && isHalfDay" class="p-2 bg-slate-50/80 dark:bg-[#182030]/60 rounded-lg border border-slate-200/90 dark:border-slate-800 space-y-1.5">
                                <div class="flex items-center justify-between">
                                    <span class="text-[10px] text-slate-500 dark:text-slate-400 font-semibold">Single date application</span>
                                </div>

                                <div x-show="isHalfDay" class="grid grid-cols-2 gap-2 pt-0.5">
                                    <label class="flex items-center gap-1.5 p-1.5 rounded-lg border text-[11px] cursor-pointer transition-all"
                                           :class="halfDaySlot === 'Morning' ? 'bg-amber-500/10 border-amber-500/70 text-amber-900 dark:text-amber-300 font-semibold' : 'bg-white dark:bg-[#141b29] border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-300 hover:border-slate-300 dark:hover:border-slate-700'">
                                        <input type="radio" x-model="halfDaySlot" value="Morning" class="text-amber-500 w-3 h-3">
                                        <span class="font-semibold">Morning (9:00 AM – 1:00 PM)</span>
                                    </label>
                                    <label class="flex items-center gap-1.5 p-1.5 rounded-lg border text-[11px] cursor-pointer transition-all"
                                           :class="halfDaySlot === 'Afternoon' ? 'bg-amber-500/10 border-amber-500/70 text-amber-900 dark:text-amber-300 font-semibold' : 'bg-white dark:bg-[#141b29] border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-300 hover:border-slate-300 dark:hover:border-slate-700'">
                                        <input type="radio" x-model="halfDaySlot" value="Afternoon" class="text-amber-500 w-3 h-3">
                                        <span class="font-semibold">Afternoon (1:00 PM – 5:00 PM)</span>
                                    </label>
                                </div>
                            </div>

                            <!-- Short Leave Slot Selector -->
                            <div x-show="selectedLeaveTypeCode === 'SHORT'" class="p-2 bg-amber-50/70 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30 rounded-lg space-y-1.5">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-bold text-amber-900 dark:text-amber-300 flex items-center gap-1.5">
                                        <i data-lucide="clock" class="w-3.5 h-3.5"></i> Short Leave Slot Selection
                                    </span>
                                    <span class="text-[10px] font-black text-amber-800 dark:text-amber-400 bg-amber-100 dark:bg-amber-500/20 px-2 py-0.5 rounded-full border border-amber-200 dark:border-amber-500/30">0.2 Days · Max 2 / Month</span>
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <label class="flex items-center gap-1.5 p-1.5 rounded-lg border text-[11px] cursor-pointer transition-all"
                                           :class="shortLeaveSlot.includes('10:00') ? 'bg-amber-500/20 border-amber-500 text-amber-950 dark:text-white font-bold' : 'bg-white dark:bg-[#141b29] border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-300 hover:border-slate-300 dark:hover:border-slate-700'">
                                        <input type="radio" x-model="shortLeaveSlot" value="08:30 AM – 10:00 AM" class="text-amber-500 w-3 h-3">
                                        <span class="font-semibold">Morning (8:30 AM – 10:00 AM)</span>
                                    </label>
                                    <label class="flex items-center gap-1.5 p-1.5 rounded-lg border text-[11px] cursor-pointer transition-all"
                                           :class="shortLeaveSlot.includes('3:30') || shortLeaveSlot.includes('03:30') ? 'bg-amber-500/20 border-amber-500 text-amber-950 dark:text-white font-bold' : 'bg-white dark:bg-[#141b29] border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-300 hover:border-slate-300 dark:hover:border-slate-700'">
                                        <input type="radio" x-model="shortLeaveSlot" value="03:30 PM – 05:00 PM" class="text-amber-500 w-3 h-3">
                                        <span class="font-semibold">Evening (3:30 PM – 5:00 PM)</span>
                                    </label>
                                </div>
                            </div>

                            <!-- Duty Leave Project/Client Input -->
                            <div x-show="selectedLeaveTypeCode === 'DUTY'" class="space-y-1">
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Project / Client Name *</label>
                                <input type="text" name="project_client_name" x-model="projectClientName" placeholder="e.g. Dialog Enterprise Offsite Client Meeting" class="w-full bg-slate-50 dark:bg-[#182030] border border-slate-200 dark:border-slate-700/80 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-800 dark:text-white focus:outline-none focus:border-amber-500 dark:focus:border-amber-400">
                            </div>

                            <!-- Medical Certificate Upload -->
                            <div x-show="selectedLeaveTypeCode === 'MEDICAL'" class="p-2 bg-slate-50/80 dark:bg-[#182030]/60 rounded-lg border border-slate-200/90 dark:border-slate-800 space-y-1">
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Upload Medical Certificate</label>
                                <p class="text-[10px] text-slate-500 dark:text-slate-400">Required if sick leave exceeds 3 consecutive working days (PDF, JPG, PNG).</p>
                                <input type="file" name="medical_certificate_file" class="w-full text-xs text-slate-700 dark:text-slate-300 file:mr-2 file:py-0.5 file:px-2.5 file:rounded-md file:border-0 file:text-[11px] file:font-bold file:bg-amber-500 file:text-slate-950 hover:file:bg-amber-400">
                            </div>

                            <!-- Night Shift Recovery Concession Section -->
                            @php
                            $nrClaims = isset($employee) ? \Modules\Leave\Models\LieuLeaveClaim::where('employee_id', $employee->id)
                                ->where('status', 'Approved')
                                ->whereNull('leave_request_id')
                                ->where(fn($q) => $q->where('reason', 'like', '%night%')->orWhere('reason', 'like', '%recovery%'))
                                ->get() : collect();
                            $nrBuckets = [
                                '1h' => $nrClaims->filter(fn($c) => (float)$c->days_earned <= 0.15)->count(),
                                '2h' => $nrClaims->filter(fn($c) => (float)$c->days_earned > 0.15 && (float)$c->days_earned <= 0.30)->count(),
                                'half' => $nrClaims->filter(fn($c) => (float)$c->days_earned > 0.30 && (float)$c->days_earned <= 0.60)->count(),
                                'full' => $nrClaims->filter(fn($c) => (float)$c->days_earned > 0.60)->count(),
                            ];
                        @endphp
                        <div x-show="selectedLeaveTypeCode === 'NIGHT_SHIFT_RECOVERY'" class="p-3 bg-indigo-50/70 dark:bg-indigo-950/30 border border-indigo-200 dark:border-indigo-800/60 rounded-xl space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-[11px] font-bold text-indigo-800 dark:text-indigo-200">Select Allocation</span>
                                <select name="night_recovery_tier" class="bg-white dark:bg-[#111927] border border-indigo-200 dark:border-indigo-800 rounded-lg px-2.5 py-1 text-xs font-semibold text-slate-800 dark:text-white">
                                    <option value="1h">1 Hour Off ({{ $nrBuckets['1h'] }} available)</option>
                                    <option value="2h">2 Hours Off ({{ $nrBuckets['2h'] }} available)</option>
                                    <option value="half">Half Day Off ({{ $nrBuckets['half'] }} available)</option>
                                    <option value="full">Full Day Off ({{ $nrBuckets['full'] }} available)</option>
                                </select>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[11px] font-bold text-indigo-800 dark:text-indigo-200">Preferred Session</span>
                                <div class="inline-flex items-center p-0.5 rounded-lg bg-white dark:bg-[#111927] border border-indigo-200 dark:border-indigo-800">
                                    <button type="button" @click="halfDaySlot = 'Morning'"
                                            :class="halfDaySlot === 'Morning' ? 'bg-indigo-600 text-white' : 'text-slate-600 dark:text-slate-300'"
                                            class="px-3 py-1 rounded-md text-[11px] font-bold transition-all cursor-pointer">Morning</button>
                                    <button type="button" @click="halfDaySlot = 'Evening'"
                                            :class="halfDaySlot === 'Evening' ? 'bg-indigo-600 text-white' : 'text-slate-600 dark:text-slate-300'"
                                            class="px-3 py-1 rounded-md text-[11px] font-bold transition-all cursor-pointer">Evening</button>
                                </div>
                            </div>
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-bold text-indigo-950 dark:text-indigo-200 flex items-center gap-1.5">
                                        <i data-lucide="moon" class="w-4 h-4 text-indigo-500"></i> Night Work Concession Policy
                                    </span>
                                    <span class="text-[10px] font-bold text-indigo-700 dark:text-indigo-300 bg-indigo-100 dark:bg-indigo-900/50 px-2 py-0.5 rounded-full border border-indigo-200 dark:border-indigo-800">
                                        HOD Approval Required
                                    </span>
                                </div>

                                <!-- Policy Concessions Grid -->
                                <div class="grid grid-cols-2 gap-1.5 text-[10px]">
                                    <div class="p-1.5 rounded-lg bg-white/80 dark:bg-[#141b29]/80 border border-indigo-100 dark:border-indigo-900/40">
                                        <span class="text-slate-500 dark:text-slate-400 block font-medium">9.00 p.m. – 10.30 p.m.</span>
                                        <span class="font-bold text-indigo-900 dark:text-indigo-300">1 Hour Off (Morning / Evening)</span>
                                    </div>
                                    <div class="p-1.5 rounded-lg bg-white/80 dark:bg-[#141b29]/80 border border-indigo-100 dark:border-indigo-900/40">
                                        <span class="text-slate-500 dark:text-slate-400 block font-medium">10.31 p.m. – 12.00 p.m.</span>
                                        <span class="font-bold text-indigo-900 dark:text-indigo-300">2 Hours Off (Morning / Evening)</span>
                                    </div>
                                    <div class="p-1.5 rounded-lg bg-white/80 dark:bg-[#141b29]/80 border border-indigo-100 dark:border-indigo-900/40">
                                        <span class="text-slate-500 dark:text-slate-400 block font-medium">12.01 a.m. – 3.00 a.m.</span>
                                        <span class="font-bold text-emerald-700 dark:text-emerald-400">Half day off</span>
                                    </div>
                                    <div class="p-1.5 rounded-lg bg-white/80 dark:bg-[#141b29]/80 border border-indigo-100 dark:border-indigo-900/40">
                                        <span class="text-slate-500 dark:text-slate-400 block font-medium">Beyond 3.00 a.m.</span>
                                        <span class="font-bold text-emerald-700 dark:text-emerald-400">Full day off</span>
                                    </div>
                                </div>

                                <!-- Sign Out Time Input -->
                                <div class="space-y-1">
                                    <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-400">
                                        Sign Out Time (Late Night / Early Morning) *
                                    </label>
                                    <div class="flex items-center gap-2">
                                        <input type="time" name="night_sign_out_time" x-model="nightSignOutTime"
                                               class="w-full bg-white dark:bg-[#141b29] border border-slate-300 dark:border-slate-700 rounded-lg px-2.5 py-1.5 text-xs font-bold text-slate-800 dark:text-white focus:outline-none focus:ring-1 focus:ring-indigo-400"
                                               :required="selectedLeaveTypeCode === 'NIGHT_SHIFT_RECOVERY'">
                                        <div class="flex gap-1 shrink-0">
                                            <button type="button" @click="nightSignOutTime = '21:45'" class="btn-secondary px-2.5 py-1 text-[10px] font-bold rounded-lg cursor-pointer">9:45 PM</button>
                                            <button type="button" @click="nightSignOutTime = '23:15'" class="btn-secondary px-2.5 py-1 text-[10px] font-bold rounded-lg cursor-pointer">11:15 PM</button>
                                            <button type="button" @click="nightSignOutTime = '01:30'" class="btn-secondary px-2.5 py-1 text-[10px] font-bold rounded-lg cursor-pointer">1:30 AM</button>
                                            <button type="button" @click="nightSignOutTime = '04:00'" class="btn-secondary px-2.5 py-1 text-[10px] font-bold rounded-lg cursor-pointer">4:00 AM</button>
                                        </div>
                                    </div>
                                </div>

                                <!-- Concession Summary Badge -->
                                <template x-if="nightShiftConcession">
                                    <div class="p-2.5 rounded-lg border text-xs"
                                         :class="nightShiftConcession.isOff ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-900 dark:text-emerald-200' : (nightShiftConcession.invalid ? 'bg-amber-500/10 border-amber-500/30 text-amber-900 dark:text-amber-200' : 'bg-blue-500/10 border-blue-500/30 text-blue-900 dark:text-blue-200')">
                                        <div class="flex items-start gap-2">
                                            <i data-lucide="sparkles" class="w-4 h-4 mt-0.5 text-indigo-500 shrink-0"></i>
                                            <div class="space-y-0.5">
                                                <div class="font-bold flex items-center gap-2">
                                                    <span>Granted Concession:</span>
                                                    <span class="px-2 py-0.5 rounded bg-white dark:bg-[#111927] border text-xs font-black"
                                                          :class="nightShiftConcession.isOff ? 'text-emerald-600 dark:text-emerald-400 border-emerald-300 dark:border-emerald-700' : 'text-blue-600 dark:text-blue-400 border-blue-300 dark:border-blue-700'"
                                                          x-text="nightShiftConcession.label"></span>
                                                </div>
                                                <p class="text-[11px] opacity-90" x-text="nightShiftConcession.description"></p>
                                                <p class="text-[10px] text-slate-500 dark:text-slate-400 font-medium pt-0.5">
                                                    ✓ Automatically accommodated in attendance so you will not be penalized for late arrival or absence.
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <!-- Approver Selection (Ask user if Reporting Manager exists; otherwise auto-route to HOD) -->
                        @php
                            $teamMgrRow = $employee ? \Illuminate\Support\Facades\DB::table('department_team_members')
                                ->join('department_teams', 'department_teams.id', '=', 'department_team_members.department_team_id')
                                ->where('department_team_members.employee_id', $employee->id)
                                ->whereNotNull('department_teams.manager_employee_id')
                                ->select('department_teams.manager_employee_id')
                                ->first() : null;
                            $reportingMgrId = $teamMgrRow?->manager_employee_id ?? $employee?->reporting_person_id;
                            $reportingMgrEmp = $reportingMgrId ? \Modules\Employee\Models\Employee::with('user')->find($reportingMgrId) : null;

                            $hodEmp = $employee?->hod_id ? \Modules\Employee\Models\Employee::with('user')->find($employee->hod_id) : null;
                            if (!$hodEmp && $employee?->department?->hod_name) {
                                $hodEmp = \Modules\Employee\Models\Employee::with('user')
                                    ->whereHas('user', fn($q) => $q->where('name', $employee->department->hod_name))
                                    ->first();
                            }
                        @endphp
                        @if($reportingMgrEmp && $hodEmp && (int)$reportingMgrEmp->id !== (int)$hodEmp->id)
                            <div class="space-y-1">
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Send Approval To <span class="text-rose-500 font-black">*</span></label>
                                <select name="approver_id" required
                                        class="w-full bg-slate-50 dark:bg-[#182030] border border-slate-200 dark:border-slate-700/80 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1 focus:ring-blue-500 cursor-pointer">
                                    <option value="{{ $reportingMgrEmp->id }}">Reporting Manager: {{ $reportingMgrEmp->user?->name ?? 'Manager' }}</option>
                                    <option value="{{ $hodEmp->id }}">Head of Department (HOD): {{ $hodEmp->user?->name ?? 'HOD' }}</option>
                                </select>
                            </div>
                        @elseif($reportingMgrEmp)
                            <input type="hidden" name="approver_id" value="{{ $reportingMgrEmp->id }}">
                        @elseif($hodEmp)
                            <input type="hidden" name="approver_id" value="{{ $hodEmp->id }}">
                        @endif

                        <!-- Covering Colleague -->
                        <div class="space-y-1">
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Covering for you <span class="text-rose-500 font-black">*</span></label>
                            <div class="relative">
                                <select name="covering_employee_id" x-model="coveringEmployeeId" required
                                        @change="coveringEmployeeName = employeesMap[coveringEmployeeId] || ''"
                                        class="w-full appearance-none bg-slate-50 dark:bg-[#182030] border border-slate-200 dark:border-slate-700/80 hover:border-slate-300 dark:hover:border-slate-600 focus:border-amber-500 dark:focus:border-amber-400 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1 focus:ring-amber-400 cursor-pointer">
                                    <option value="" class="bg-white dark:bg-[#141b29] text-slate-400">Choose colleague...</option>
                                    @php
                                        $otherEmployees = ($allEmployees ?? collect())->where('id', '!=', $employee->id ?? null);
                                        $deptColleagues = $otherEmployees->where('department_id', $employee->department_id ?? null);
                                        $coveringOptions = $deptColleagues->isNotEmpty() ? $deptColleagues : $otherEmployees;
                                    @endphp
                                    @foreach($coveringOptions as $empOpt)
                                        <option value="{{ $empOpt->id }}" class="bg-white dark:bg-[#141b29] text-slate-800 dark:text-white">
                                            {{ $empOpt->user->name ?? 'Employee' }} ({{ $empOpt->employee_id_number }})
                                        </option>
                                    @endforeach
                                </select>
                                <i data-lucide="chevron-down" class="w-3.5 h-3.5 text-slate-400 absolute right-2.5 top-2.5 pointer-events-none"></i>
                            </div>
                        </div>

                        <!-- Single Reason / Handover Notes Field (Mandatory) -->
                        <div class="space-y-1">
                            <div class="flex items-center justify-between">
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Reason / Handover Notes <span class="text-rose-500 font-black">*</span></label>
                            </div>
                            <textarea name="handover_notes" x-model="handoverNotes" rows="2" required
                                      @input="$el.style.height = 'auto'; $el.style.height = Math.max(52, $el.scrollHeight) + 'px'"
                                      x-init="$watch('handoverNotes', () => { $nextTick(() => { $el.style.height = 'auto'; $el.style.height = Math.max(52, $el.scrollHeight) + 'px'; }) }); $nextTick(() => { $el.style.height = 'auto'; $el.style.height = Math.max(52, $el.scrollHeight) + 'px'; })"
                                      placeholder="Reason for leave, brief details, live jobs, deadlines, file locations or context for your manager..."
                                      class="auto-expand w-full bg-slate-50 dark:bg-[#182030] border border-slate-200 dark:border-slate-700/80 hover:border-slate-300 dark:hover:border-slate-600 focus:border-amber-500 dark:focus:border-amber-400 rounded-lg p-2 text-xs font-medium text-slate-800 dark:text-white placeholder:text-slate-400 dark:placeholder:text-slate-500 focus:outline-none focus:ring-1 focus:ring-amber-400 resize-y min-h-[52px] overflow-hidden transition-[border-color,box-shadow]"></textarea>
                        </div>

                    </div>

                    <!-- Right Column: Policy Check (4 cols) -->
                    <div class="lg:col-span-5 xl:col-span-4 flex flex-col justify-between space-y-3 pt-1 lg:pt-0 lg:border-l lg:border-slate-200/90 dark:lg:border-slate-800 lg:pl-5">
                        
                        <div class="space-y-3">
                            <!-- Policy Check Header -->
                            <div>
                                <h3 class="text-xs font-bold text-slate-800 dark:text-slate-200 uppercase tracking-wider">Policy check</h3>
                            </div>

                            <!-- Policy Checklist Items (Dynamic Checkmarks & Crosses) -->
                            <div class="space-y-2 text-[11px]">
                                
                                <!-- 1. Clash Check -->
                                <div class="flex items-start gap-2">
                                    <span class="w-3.5 h-3.5 rounded-full flex items-center justify-center text-[9px] font-black shrink-0 mt-0.5 border"
                                          :class="checkClash().pass ? 'bg-emerald-500/10 dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 border-emerald-500/30 dark:border-emerald-500/40' : 'bg-rose-500/10 dark:bg-rose-500/20 text-rose-600 dark:text-rose-400 border-rose-500/30 dark:border-rose-500/40'"
                                          x-text="checkClash().pass ? '✓' : '✕'"></span>
                                    <span class="font-medium leading-snug" 
                                          :class="checkClash().pass ? 'text-slate-700 dark:text-slate-300' : 'text-rose-600 dark:text-rose-300 font-semibold'" 
                                          x-text="checkClash().message"></span>
                                </div>

                                <!-- 2. Notice Period -->
                                <div class="flex items-start gap-2">
                                    <span class="w-3.5 h-3.5 rounded-full flex items-center justify-center text-[9px] font-black shrink-0 mt-0.5 border"
                                          :class="checkNoticePeriod().pass ? 'bg-emerald-500/10 dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 border-emerald-500/30 dark:border-emerald-500/40' : 'bg-rose-500/10 dark:bg-rose-500/20 text-rose-600 dark:text-rose-400 border-rose-500/30 dark:border-rose-500/40'"
                                          x-text="checkNoticePeriod().pass ? '✓' : '✕'"></span>
                                    <span class="font-medium leading-snug" 
                                          :class="checkNoticePeriod().pass ? 'text-slate-700 dark:text-slate-300' : 'text-rose-600 dark:text-rose-300 font-semibold'" 
                                          x-text="checkNoticePeriod().message"></span>
                                </div>

                                <!-- 3. Balance Check -->
                                <div class="flex items-start gap-2">
                                    <span class="w-3.5 h-3.5 rounded-full flex items-center justify-center text-[9px] font-black shrink-0 mt-0.5 border"
                                          :class="checkBalance().pass ? 'bg-emerald-500/10 dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 border-emerald-500/30 dark:border-emerald-500/40' : 'bg-rose-500/10 dark:bg-rose-500/20 text-rose-600 dark:text-rose-400 border-rose-500/30 dark:border-rose-500/40'"
                                          x-text="checkBalance().pass ? '✓' : '✕'"></span>
                                    <span class="font-medium leading-snug" 
                                          :class="checkBalance().pass ? 'text-slate-700 dark:text-slate-300' : 'text-rose-600 dark:text-rose-300 font-semibold'" 
                                          x-text="checkBalance().message"></span>
                                </div>

                                <!-- 4. Consecutive Working Days -->
                                <div class="flex items-start gap-2">
                                    <span class="w-3.5 h-3.5 rounded-full flex items-center justify-center text-[9px] font-black shrink-0 mt-0.5 border"
                                          :class="checkConsecutiveDays().pass ? 'bg-emerald-500/10 dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 border-emerald-500/30 dark:border-emerald-500/40' : 'bg-rose-500/10 dark:bg-rose-500/20 text-rose-600 dark:text-rose-400 border-rose-500/30 dark:border-rose-500/40'"
                                          x-text="checkConsecutiveDays().pass ? '✓' : '✕'"></span>
                                    <span class="font-medium leading-snug" 
                                          :class="checkConsecutiveDays().pass ? 'text-slate-700 dark:text-slate-300' : 'text-rose-600 dark:text-rose-300 font-semibold'" 
                                          x-text="checkConsecutiveDays().message"></span>
                                </div>

                                <!-- 5. Covering Colleague -->
                                <div class="flex items-start gap-2">
                                    <span class="w-3.5 h-3.5 rounded-full flex items-center justify-center text-[9px] font-black shrink-0 mt-0.5 border"
                                          :class="checkCovering().pass ? 'bg-emerald-500/10 dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 border-emerald-500/30 dark:border-emerald-500/40' : 'bg-rose-500/10 dark:bg-rose-500/20 text-rose-600 dark:text-rose-400 border-rose-500/30 dark:border-rose-500/40'"
                                          x-text="checkCovering().pass ? '✓' : '✕'"></span>
                                    <span class="font-medium leading-snug" 
                                          :class="checkCovering().pass ? 'text-slate-700 dark:text-slate-300' : 'text-rose-600 dark:text-rose-300 font-semibold'" 
                                          x-text="checkCovering().message"></span>
                                </div>

                                <!-- 6. Reason / Handover Notes (Mandatory) -->
                                <div class="flex items-start gap-2">
                                    <span class="w-3.5 h-3.5 rounded-full flex items-center justify-center text-[9px] font-black shrink-0 mt-0.5 border"
                                          :class="checkHandoverNotes().pass 
                                              ? 'bg-emerald-500/10 dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 border-emerald-500/30 dark:border-emerald-500/40' 
                                              : 'bg-rose-500/10 dark:bg-rose-500/20 text-rose-600 dark:text-rose-400 border-rose-500/30 dark:border-rose-500/40'"
                                          x-text="checkHandoverNotes().pass ? '✓' : '✕'"></span>
                                    <span class="font-medium leading-snug" 
                                          :class="checkHandoverNotes().pass 
                                              ? 'text-slate-700 dark:text-slate-300' 
                                              : 'text-rose-600 dark:text-rose-300 font-semibold'" 
                                          x-text="checkHandoverNotes().message"></span>
                                </div>

                            </div>
                        </div>

                        <!-- Action Submit Section -->
                        @php
                            $repMgrName = $employee?->reportingPerson?->user?->name ?? null;
                            $deptHodName = $employee?->hod?->user?->name ?? null;
                            $hasBothApprovers = $repMgrName && $deptHodName && $employee->reporting_person_id !== $employee->hod_id;
                        @endphp
                        <div class="space-y-2.5 pt-2">
                            @if($hasBothApprovers)
                                <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-[#141c2c] border border-slate-200 dark:border-slate-800 space-y-1.5">
                                    <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Send Approval To</div>
                                    <div class="grid grid-cols-2 gap-1.5 text-[11px]">
                                        <label class="flex items-center gap-1.5 p-1.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-[#182030] cursor-pointer">
                                            <input type="radio" name="approval_target" value="manager" checked class="text-blue-600">
                                            <span class="truncate font-semibold text-slate-700 dark:text-slate-200">{{ $repMgrName }}</span>
                                        </label>
                                        <label class="flex items-center gap-1.5 p-1.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-[#182030] cursor-pointer">
                                            <input type="radio" name="approval_target" value="hod" class="text-blue-600">
                                            <span class="truncate font-semibold text-slate-700 dark:text-slate-200">{{ $deptHodName }}</span>
                                        </label>
                                    </div>
                                </div>
                            @endif
                            <button type="submit"
                                    :disabled="!allChecksPass()"
                                    :class="!allChecksPass() 
                                        ? 'bg-slate-100 dark:bg-[#141c2c] text-slate-400 dark:text-slate-500 border border-slate-200 dark:border-slate-800 cursor-not-allowed shadow-none' 
                                        : 'btn-primary border-blue-400/40 cursor-pointer shadow-lg shadow-blue-600/30'"
                                    class="w-full py-2.5 px-4 font-black text-xs rounded-xl flex items-center justify-center gap-2 group transition-all">
                                <span>Submit</span>
                                <i data-lucide="arrow-right" class="w-4 h-4 btn-icon-slide"></i>
                            </button>

                            <template x-if="allChecksPass()">
                                <p class="text-[10px] text-center font-bold text-emerald-600 dark:text-emerald-400 flex items-center justify-center gap-1">
                                    <i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i> All checks verified. Ready to send.
                                </p>
                            </template>
                            <template x-if="!allChecksPass()">
                                <p class="text-[10px] text-center font-bold text-slate-500 dark:text-slate-400">
                                    Fix the items marked ✕ to send.
                                </p>
                            </template>
                        </div>

                    </div>

                </div>
            </form>
        </div>
    </div>


    <!-- Add Company Holiday Modal -->
    @if($canAddHoliday)
        <template x-teleport="body">
    <div x-show="addCompanyLeaveModal" 
         x-cloak 
         class="fixed inset-0 !m-0 z-50 flex items-center justify-center p-4 bg-slate-950/70 dark:bg-black/80 backdrop-blur-md overflow-hidden"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @keydown.escape.window="addCompanyLeaveModal = false">
        <div class="bg-white dark:bg-[#161b22] rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4 border border-slate-100 dark:border-[#30363d]" 
             @click.away="addCompanyLeaveModal = false"
             x-transition:enter="transition cubic-bezier(0.16, 1, 0.3, 1) duration-300 transform"
             x-transition:enter-start="opacity-0 scale-95 translate-y-3"
             x-transition:enter-end="opacity-100 scale-100 translate-y-0"
             x-transition:leave="transition ease-in duration-200 transform"
             x-transition:leave-start="opacity-100 scale-100 translate-y-0"
             x-transition:leave-end="opacity-0 scale-95 translate-y-3">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-[#21262d] pb-3">
                <h3 class="text-sm font-black text-slate-900 dark:text-slate-100">Add Holiday</h3>
                <button @click="addCompanyLeaveModal = false" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200"><i class="ph ph-x text-base"></i></button>
            </div>

            <form action="{{ route('leave.company_holiday') }}" method="POST" class="space-y-3 text-xs font-semibold">
                @csrf
                <div>
                    <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Holiday Title *</label>
                    <input type="text" name="title" placeholder="e.g. Special Corporate Holiday" class="w-full border border-slate-200 dark:border-[#30363d] bg-slate-50 dark:bg-[#21262d] text-slate-900 dark:text-slate-200 rounded-xl text-xs font-bold p-2.5 focus:outline-none focus:ring-2 focus:ring-blue-500/30" required>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Date *</label>
                        <input type="date" name="date" x-model="targetStartDate" class="w-full border border-slate-200 dark:border-[#30363d] bg-slate-50 dark:bg-[#21262d] text-slate-900 dark:text-slate-200 rounded-xl text-xs font-bold p-2.5 focus:outline-none focus:ring-2 focus:ring-blue-500/30" required>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Category *</label>
                        <select name="category" class="w-full border border-slate-200 dark:border-[#30363d] bg-slate-50 dark:bg-[#21262d] text-slate-900 dark:text-slate-200 rounded-xl text-xs font-bold p-2.5 focus:outline-none focus:ring-2 focus:ring-blue-500/30">
                            <option value="Public & Bank" class="bg-white dark:bg-[#1c2128] text-slate-900 dark:text-slate-200">Public & Bank</option>
                            <option value="Public, Bank & Mercantile" class="bg-white dark:bg-[#1c2128] text-slate-900 dark:text-slate-200">Public, Bank & Mercantile</option>
                            <option value="Company Holiday" class="bg-white dark:bg-[#1c2128] text-slate-900 dark:text-slate-200">Company Holiday</option>
                            <option value="Special Leave" class="bg-white dark:bg-[#1c2128] text-slate-900 dark:text-slate-200">Special Leave</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Description</label>
                    <textarea name="description" rows="2" class="w-full border border-slate-200 dark:border-[#30363d] bg-slate-50 dark:bg-[#21262d] text-slate-900 dark:text-slate-200 rounded-xl text-xs font-medium p-2.5 focus:outline-none focus:ring-2 focus:ring-blue-500/30" placeholder="Additional details..."></textarea>
                </div>

                <div class="pt-2 flex justify-end gap-2">
                    <button type="button" @click="addCompanyLeaveModal = false" class="btn-secondary px-4 py-2 text-xs font-bold rounded-xl cursor-pointer">Cancel</button>
                    <button type="submit" class="btn-rose px-5 py-2 text-xs font-bold rounded-xl cursor-pointer">Save Holiday</button>
                </div>
            </form>
        </div>
    </div>
    </template>

    @endif

    <!-- QUOTA BREAKDOWN & USAGE HISTORY MODAL -->
        <template x-teleport="body">
    <div x-show="quotaModalOpen" 
         x-cloak 
         class="fixed inset-0 !m-0 z-50 flex items-center justify-center p-4 bg-slate-950/70 dark:bg-black/80 backdrop-blur-md overflow-hidden"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @keydown.escape.window="quotaModalOpen = false">
        <div @click.away="quotaModalOpen = false" 
             class="bg-white dark:bg-[#161b22] rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-slate-200 dark:border-[#30363d] space-y-5 overflow-hidden flex flex-col"
             x-transition:enter="transition cubic-bezier(0.16, 1, 0.3, 1) duration-300 transform"
             x-transition:enter-start="opacity-0 scale-95 translate-y-3"
             x-transition:enter-end="opacity-100 scale-100 translate-y-0"
             x-transition:leave="transition ease-in duration-200 transform"
             x-transition:leave-start="opacity-100 scale-100 translate-y-0"
             x-transition:leave-end="opacity-0 scale-95 translate-y-3">
            
            <!-- Modal Header -->
            <div class="flex items-center justify-between pb-4 border-b border-slate-100 dark:border-[#21262d] shrink-0">
                <div class="flex items-center gap-3">
                    <div class="p-2.5 rounded-xl bg-blue-50 dark:bg-blue-950 text-blue-600 dark:text-blue-400 border border-blue-100 dark:border-blue-900">
                        <i :data-lucide="selectedQuota?.icon || 'calendar'" class="w-6 h-6"></i>
                    </div>
                    <div>
                        <h3 class="text-lg font-black text-slate-900 dark:text-slate-100" x-text="selectedQuota?.name"></h3>
                    </div>
                </div>
                <button @click="quotaModalOpen = false" class="p-1.5 text-slate-400 hover:text-slate-800 dark:hover:text-slate-200 rounded-lg hover:bg-slate-100 dark:hover:bg-[#21262d] transition-colors">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <!-- Stats Overview Cards -->
            <div class="grid grid-cols-3 gap-3 shrink-0">
                <!-- Card 1: Total Entitlement -->
                <div class="p-3 bg-slate-50 dark:bg-[#1c2128] rounded-xl border border-slate-200 dark:border-[#30363d] flex flex-col justify-between">
                    <span class="text-[9px] font-black text-slate-700 dark:text-slate-300 uppercase tracking-wider">Total Entitlement</span>
                    <div class="flex items-baseline gap-1 mt-1">
                        <span class="text-xl font-black text-slate-900 dark:text-slate-100" x-text="selectedQuota?.total"></span>
                        <span class="text-xs font-black text-slate-700 dark:text-slate-400" x-text="selectedQuota?.unit"></span>
                    </div>
                    <template x-if="selectedQuota?.carryForward > 0">
                        <span class="text-[8px] font-extrabold text-amber-700 dark:text-amber-300 bg-amber-50 dark:bg-amber-950 px-1.5 py-0.5 rounded border border-amber-200 dark:border-amber-800 inline-block mt-1" x-text="'+' + selectedQuota?.carryForward + ' Carry Forward Included'"></span>
                    </template>
                </div>

                <!-- Card 2: Used / Taken -->
                <div class="p-3 bg-amber-50 dark:bg-amber-950 rounded-xl border border-amber-200 dark:border-amber-800 flex flex-col justify-between">
                    <span class="text-[9px] font-black text-amber-900 dark:text-amber-300 uppercase tracking-wider">Used / Taken</span>
                    <div class="flex items-baseline gap-1 mt-1">
                        <span class="text-xl font-black text-amber-950 dark:text-amber-100" x-text="selectedQuota?.used"></span>
                        <span class="text-xs font-black text-amber-900 dark:text-amber-300" x-text="selectedQuota?.unit"></span>
                    </div>
                    <span class="text-[8px] font-extrabold text-amber-800 dark:text-amber-400 mt-1" x-text="(selectedQuota?.total > 0 ? Math.round((selectedQuota?.used / selectedQuota?.total) * 100) : 0) + '% Consumed'"></span>
                </div>

                <!-- Card 3: Available Balance -->
                <div class="p-3 bg-emerald-50 dark:bg-emerald-950 rounded-xl border border-emerald-200 dark:border-emerald-800 flex flex-col justify-between">
                    <span class="text-[9px] font-black text-emerald-900 dark:text-emerald-300 uppercase tracking-wider">Available Balance</span>
                    <div class="flex items-baseline gap-1 mt-1">
                        <span class="text-xl font-black text-emerald-950 dark:text-emerald-100" x-text="selectedQuota?.available"></span>
                        <span class="text-xs font-black text-emerald-900 dark:text-emerald-300" x-text="selectedQuota?.unit"></span>
                    </div>
                </div>
            </div>

            <!-- Link to My Usage Records Tab -->
            <div class="p-3 bg-slate-50 dark:bg-[#1c2128] rounded-xl border border-slate-200/80 dark:border-[#30363d] flex items-center justify-between text-xs">
                <div class="flex items-center gap-2 text-slate-600 dark:text-slate-300">
                    <i data-lucide="info" class="w-4 h-4 text-blue-500 shrink-0"></i>
                    <span class="font-medium">View itemized leave history and breakdown in</span>
                </div>
                <a href="{{ route('my-usage-records.index') }}" class="inline-flex items-center gap-1 font-bold text-blue-600 dark:text-blue-400 hover:underline shrink-0">
                    My Usage Records <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                </a>
            </div>

            <!-- Modal Footer -->
            <div class="pt-3 border-t border-slate-100 dark:border-[#21262d] flex items-center justify-between shrink-0">
                <button @click="quotaModalOpen = false" class="btn-secondary px-4 py-2 font-black text-xs rounded-xl cursor-pointer">
                    Close
                </button>
                <div class="flex items-center gap-2">
                    <template x-if="selectedQuota?.code === 'LIEU'">
                        <div class="flex items-center gap-2">
                            <!-- Primary Button: Request Lieu Leave (Employee enters work hours and sends to manager) -->
                            <button type="button" @click="quotaModalOpen = false; openLieuClaimModal()" class="btn-teal px-4 py-2 font-bold text-xs rounded-xl flex items-center gap-1.5 cursor-pointer">
                                <i data-lucide="clock" class="w-4 h-4 text-white"></i>
                                <span>Request Lieu Leave</span>
                            </button>

                            <!-- If employee already has approved available days, allow booking -->
                            <template x-if="parseFloat(selectedQuota?.available || 0) > 0">
                                <button type="button" @click="quotaModalOpen = false; openApplyModal('LIEU', true)" class="btn-primary px-4 py-2 font-black text-xs rounded-xl flex items-center gap-1.5 cursor-pointer">
                                    <i data-lucide="calendar" class="w-4 h-4"></i>
                                    <span>Book Lieu Leave</span>
                                </button>
                            </template>
                        </div>
                    </template>

                    <template x-if="selectedQuota?.code !== 'LIEU'">
                        <button @click="quotaModalOpen = false; openApplyModal(selectedQuota?.code, true)" class="btn-primary px-4 py-2 font-black text-xs rounded-xl flex items-center gap-1.5 cursor-pointer">
                            <i data-lucide="plus" class="w-4 h-4"></i> Apply for <span x-text="selectedQuota?.name"></span>
                        </button>
                    </template>
                </div>
            </div>

        </div>
    </div>
    </template>


    <!-- REQUEST LIEU LEAVE MODAL -->
        <template x-teleport="body">
    <div x-show="lieuClaimModalOpen" 
         x-cloak 
         class="fixed inset-0 !m-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-950/70 dark:bg-black/80 backdrop-blur-md overflow-hidden"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @keydown.escape.window="lieuClaimModalOpen = false">
        
        <div @click.away="lieuClaimModalOpen = false" 
             class="bg-white dark:bg-[#111927] rounded-2xl max-w-lg w-full border border-slate-200/90 dark:border-slate-800 shadow-2xl overflow-hidden flex flex-col max-h-[90vh]"
             x-transition:enter="transition cubic-bezier(0.16, 1, 0.3, 1) duration-300 transform"
             x-transition:enter-start="opacity-0 scale-95 translate-y-3"
             x-transition:enter-end="opacity-100 scale-100 translate-y-0"
             x-transition:leave="transition ease-in duration-200 transform"
             x-transition:leave-start="opacity-100 scale-100 translate-y-0"
             x-transition:leave-end="opacity-0 scale-95 translate-y-3">
            
            <!-- Modal Header -->
            <div class="px-5 py-3.5 border-b border-slate-100 dark:border-slate-800/80 flex items-center justify-between shrink-0 bg-white dark:bg-[#111927]">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-lg bg-teal-50 dark:bg-teal-500/10 text-teal-600 dark:text-teal-400 flex items-center justify-center border border-teal-200/80 dark:border-teal-500/20 shrink-0">
                        <i data-lucide="clock" class="w-4 h-4 stroke-[2.5]"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100 leading-tight">Request Lieu Leave</h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">Claim credit for weekend or holiday work</p>
                    </div>
                </div>
                <button type="button" @click="lieuClaimModalOpen = false" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors cursor-pointer">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <!-- Modal Form -->
            <form action="{{ route('lieu-claims.store') }}" method="POST" class="flex-1 min-h-0 flex flex-col overflow-hidden">
                @csrf

                <!-- Body -->
                <div class="p-5 space-y-3.5 overflow-y-auto flex-1 [scrollbar-width:thin]">

                    <!-- Dates Worked (First Day & Last Day) -->
                    <div class="space-y-1.5">
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-200">
                            Dates Worked <span class="text-rose-500">*</span>
                        </label>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-1">First Date Worked</label>
                                <div class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-2.5 flex items-center pointer-events-none text-slate-400">
                                        <i data-lucide="calendar" class="w-3.5 h-3.5"></i>
                                    </div>
                                    <input type="date" 
                                           name="worked_date" 
                                           x-model="lieuWorkedDate" 
                                           @change="onStartDateChange()"
                                           max="{{ \Carbon\Carbon::now('Asia/Colombo')->toDateString() }}" 
                                           required 
                                           class="w-full pl-8 pr-2.5 py-1.5 bg-slate-50 dark:bg-[#161f30] border border-slate-200 dark:border-slate-700/80 rounded-lg text-xs font-semibold text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-1 focus:ring-teal-500 transition-all cursor-pointer">
                                </div>
                            </div>
                            <div>
                                <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Last Date Worked (Optional)</label>
                                <div class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-2.5 flex items-center pointer-events-none text-slate-400">
                                        <i data-lucide="calendar" class="w-3.5 h-3.5"></i>
                                    </div>
                                    <input type="date" 
                                           name="worked_date_end" 
                                           x-model="lieuWorkedEndDate" 
                                           @change="onEndDateChange()"
                                           max="{{ \Carbon\Carbon::now('Asia/Colombo')->toDateString() }}" 
                                           class="w-full pl-8 pr-2.5 py-1.5 bg-slate-50 dark:bg-[#161f30] border border-slate-200 dark:border-slate-700/80 rounded-lg text-xs font-semibold text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-1 focus:ring-teal-500 transition-all cursor-pointer">
                                </div>
                            </div>
                        </div>

                        <!-- Date Status (One-liner badge/alert with pills) -->
                        <template x-if="lieuDatesMeta">
                            <div class="pt-0.5 space-y-1">
                                <template x-if="!lieuDatesMeta.isEligible">
                                    <div class="py-1 px-2.5 rounded-md bg-amber-500/10 border border-amber-300 dark:border-amber-700/60 flex items-center gap-1.5 text-[11px] text-amber-800 dark:text-amber-300">
                                        <i data-lucide="alert-triangle" class="w-3.5 h-3.5 text-amber-500 shrink-0"></i>
                                        <span><strong>Weekday selected:</strong> Lieu Leave requires weekend or public holiday work.</span>
                                    </div>
                                </template>

                                <template x-if="lieuDatesMeta.isEligible">
                                    <div class="py-1 px-2.5 rounded-md bg-emerald-500/10 border border-emerald-300 dark:border-emerald-800/60 flex items-center justify-between text-[11px] text-emerald-800 dark:text-emerald-300 flex-wrap gap-1">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="font-bold">✓ <span x-text="lieuDatesMeta.eligibleCount"></span> Eligible Day<span x-text="lieuDatesMeta.eligibleCount > 1 ? 's' : ''"></span>:</span>
                                            <template x-for="ed in lieuDatesMeta.eligibleDates" :key="ed.date">
                                                <span class="px-1.5 py-0.5 bg-emerald-600/15 border border-emerald-500/30 rounded text-[10px] font-semibold" x-text="ed.formatted + ' (' + ed.label + ')'"></span>
                                            </template>
                                        </div>
                                        <template x-if="lieuDatesMeta.weekdayCount > 0">
                                            <span class="text-[10px] text-slate-500 italic">(<span x-text="lieuDatesMeta.weekdayCount"></span> weekday<span x-text="lieuDatesMeta.weekdayCount > 1 ? 's' : ''"></span> skipped)</span>
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>

                    <!-- Time Range & Hours Worked (Automated) -->
                    <div class="space-y-1.5 pt-0.5">
                        <div class="flex items-center justify-between">
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-200">
                                Shift Working Hours <span class="text-rose-500">*</span>
                            </label>
                            <div class="flex items-center gap-1.5">
                                <span class="text-[10px] text-slate-400 font-medium">Presets:</span>
                                <button type="button" 
                                        @click="setQuickShift('half')" 
                                        class="px-2 py-0.5 rounded text-[10px] font-bold bg-teal-50 dark:bg-teal-900/40 text-teal-700 dark:text-teal-300 border border-teal-200 dark:border-teal-700 hover:bg-teal-100 cursor-pointer transition-colors">
                                    Half Day (4h)
                                </button>
                                <button type="button" 
                                        @click="setQuickShift('full')" 
                                        class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-700 hover:bg-emerald-100 cursor-pointer transition-colors">
                                    Full Day (8h)
                                </button>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-start">
                            <!-- 1. Time Range (First, Wider for Start & End Time) -->
                            <div class="sm:col-span-8 space-y-1">
                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-0.5">Start Time</label>
                                        <input type="time" 
                                               name="start_time" 
                                               x-model="lieuStartTime" 
                                               @input="onStartTimeChange()" 
                                               required
                                               class="w-full px-2.5 py-1.5 bg-slate-50 dark:bg-[#161f30] border border-slate-200 dark:border-slate-700/80 rounded-lg text-xs font-semibold text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-1 focus:ring-teal-500">
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-0.5">End Time</label>
                                        <input type="time" 
                                               name="end_time" 
                                               x-model="lieuEndTime" 
                                               @input="onEndTimeChange()" 
                                               required
                                               class="w-full px-2.5 py-1.5 bg-slate-50 dark:bg-[#161f30] border border-slate-200 dark:border-slate-700/80 rounded-lg text-xs font-semibold text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-1 focus:ring-teal-500">
                                    </div>
                                </div>
                            </div>

                            <!-- 2. Hours Worked (Second, Automated Compact Display) -->
                            <div class="sm:col-span-4 space-y-1">
                                <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-0.5">
                                    Daily Hours <span class="text-[9px] text-teal-600 dark:text-teal-400 font-medium">(Auto-calc)</span>
                                </label>
                                <div class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-2.5 flex items-center pointer-events-none text-slate-400">
                                        <i data-lucide="timer" class="w-3.5 h-3.5"></i>
                                    </div>
                                    <input type="number" 
                                           name="hours_worked" 
                                           x-model.number="lieuWorkedHours" 
                                           @input="syncEndTimeFromHours()"
                                           min="1" 
                                           max="24" 
                                           step="0.5" 
                                           required 
                                           class="w-full pl-8 pr-8 py-1.5 bg-slate-50 dark:bg-[#161f30] border border-slate-200 dark:border-slate-700/80 rounded-lg text-xs font-bold text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-1 focus:ring-teal-500">
                                    <span class="absolute right-2.5 top-1/2 -translate-y-1/2 text-[10.5px] font-semibold text-slate-400">hrs</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Clean Granted Duration & Allocation Card -->
                    <div class="p-3 rounded-xl border flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 text-xs transition-all" :class="calculatedLieuDuration.containerClass">
                        <input type="hidden" name="duration_type" :value="calculatedLieuDuration.type">
                        <div class="flex items-center gap-2.5">
                            <div class="w-7 h-7 rounded-lg bg-teal-500/10 text-teal-600 dark:text-teal-400 flex items-center justify-center shrink-0">
                                <i data-lucide="award" class="w-4 h-4"></i>
                            </div>
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="font-black text-slate-900 dark:text-slate-100" x-text="calculatedLieuDuration.label"></span>
                                    <span class="text-slate-500 dark:text-slate-400 text-[11px]" x-text="'(' + calculatedLieuDuration.hoursLabel + ')'"></span>
                                </div>
                                <p class="text-[10px] text-slate-500 dark:text-slate-400 font-medium">
                                    Standard rule: 4h to &lt;8h = 0.5 day credit • 8h+ = 1.0 day credit per eligible date
                                </p>
                            </div>
                        </div>
                        <div class="shrink-0 flex items-center gap-1.5 self-end sm:self-center">
                            <span class="px-2.5 py-1 rounded-lg text-xs font-black shadow-xs" :class="calculatedLieuDuration.badgeClass" x-text="calculatedLieuDuration.creditLabel"></span>
                        </div>
                    </div>

                    <!-- Tasks Completed -->
                    <div class="space-y-1">
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-200">
                            Tasks Completed <span class="text-rose-500">*</span>
                        </label>
                        <textarea name="reason" 
                                  x-model="lieuReason" 
                                  rows="2" 
                                  required 
                                  @input="$el.style.height = 'auto'; $el.style.height = Math.max(52, $el.scrollHeight) + 'px'"
                                  x-init="$watch('lieuReason', () => { $nextTick(() => { $el.style.height = 'auto'; $el.style.height = Math.max(52, $el.scrollHeight) + 'px'; }) }); $nextTick(() => { $el.style.height = 'auto'; $el.style.height = Math.max(52, $el.scrollHeight) + 'px'; })"
                                  placeholder="Briefly describe work completed..." 
                                  class="auto-expand w-full p-2.5 bg-slate-50 dark:bg-[#161f30] border border-slate-200 dark:border-slate-700/80 rounded-lg text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-teal-500 resize-y min-h-[52px] overflow-hidden transition-[border-color,box-shadow]"></textarea>
                    </div>

                </div>

                <!-- Modal Actions Footer -->
                <div class="px-5 py-3 border-t border-slate-100 dark:border-slate-800/80 bg-slate-50/70 dark:bg-[#0e1522] flex items-center justify-between gap-3 shrink-0">
                    <span class="text-[10.5px] text-slate-400 font-medium">30-day validity upon approval</span>
                    <div class="flex items-center gap-2">
                        <button type="button" 
                                @click="lieuClaimModalOpen = false" 
                                class="btn-secondary px-3.5 py-1.5 rounded-lg text-xs font-semibold cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit" 
                                :disabled="!lieuDateMeta || !lieuDateMeta.isEligible || !calculatedLieuDuration.valid"
                                :class="(!lieuDateMeta || !lieuDateMeta.isEligible || !calculatedLieuDuration.valid) ? 'opacity-50 cursor-not-allowed bg-slate-300 dark:bg-slate-700 text-slate-500 shadow-none' : 'btn-teal cursor-pointer shadow-md shadow-teal-600/30'"
                                class="px-4 py-1.5 rounded-lg text-xs font-bold transition-all flex items-center gap-1.5 group">
                            <i data-lucide="send" class="w-3.5 h-3.5 btn-icon-slide"></i>
                            <span>Send to Manager for Approval</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    </template>



</div>
@endsection
