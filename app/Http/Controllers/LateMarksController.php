<?php

namespace App\Http\Controllers;

use App\Models\LateMarkDeduction;
use App\Models\Setting;
use App\Services\LateAttendancePolicy;
use App\Services\LateMarkDeductionService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Month-end late marks: HR calculates a month, reviews and adjusts each employee's
 * deduction, then applies it.
 */
class LateMarksController extends Controller
{
    private const HR_ROLES = ['Super Admin', 'Super (Admin)', 'HR Admin', 'HR Manager', 'HR Lead'];

    public function __construct(private LateMarkDeductionService $service)
    {
    }

    private function isSuperAdmin(): bool
    {
        return in_array(session('current_role', auth()->user()?->employee?->system_role ?? 'Employee'), ['Super Admin', 'Super (Admin)'], true);
    }

    private function authorizeHr(): void
    {
        $role = session('current_role', auth()->user()?->employee?->system_role ?? 'Employee');
        abort_unless(in_array($role, self::HR_ROLES, true), 403, 'Only HR and Super Admins can manage late-mark deductions.');
    }

    private function period(Request $request): array
    {
        $default = Carbon::today()->subMonthNoOverflow();
        $month = max(1, min(12, (int) $request->input('month', $default->month)));
        $year = max(2020, min(2100, (int) $request->input('year', $default->year)));

        return [$year, $month];
    }

    public function index(Request $request)
    {
        $this->authorizeHr();
        [$year, $month] = $this->period($request);

        $rows = LateMarkDeduction::with('employee.user')
            ->where(['year' => $year, 'month' => $month])
            ->get()
            ->sortByDesc(fn ($r) => [$r->totalMarks() + $r->half_days, $r->employee?->user?->name])
            ->values();

        return view('pages.late-marks', [
            'rows' => $rows,
            'year' => $year,
            'month' => $month,
            'periodStatus' => LateMarkDeductionService::periodStatus($year, $month),
            'effectiveDate' => LateMarkDeductionService::effectiveDate(),
            'policyEnabled' => LateAttendancePolicy::enabled(),
            'autoDeduct' => Setting::isLateAutoDeductEnabled(),
            'isSuperAdmin' => $this->isSuperAdmin(),
        ]);
    }

    public function calculate(Request $request)
    {
        $this->authorizeHr();
        [$year, $month] = $this->period($request);

        $status = LateMarkDeductionService::periodStatus($year, $month);
        if ($status === 'unset') {
            return back()->with('error', 'Set the policy effective date first.');
        }
        if ($status === 'before') {
            return back()->with('error', 'This month is before the policy effective date: there is nothing to count.');
        }

        $n = $this->service->generate($year, $month);
        $applied = $this->service->autoApply($year, $month);

        $message = 'Late marks counted for ' . Carbon::create($year, $month, 1)->format('F Y') . ": {$n} employee(s)";
        $message .= $applied ? ", {$applied} deduction(s) applied automatically." : '.';

        return redirect()->route('late_marks.index', compact('year', 'month'))->with('success', $message);
    }

    public function update(Request $request, LateMarkDeduction $deduction)
    {
        $this->authorizeHr();
        if ($deduction->isApplied()) {
            return back()->with('error', 'This deduction has already been applied and can no longer be changed.');
        }

        $data = $request->validate([
            'short_leaves' => ['required', 'integer', 'min:0', 'max:10'],
            'casual_days' => ['required', 'numeric', 'min:0', 'max:31', 'multiple_of:0.5'],
            'no_pay_days' => ['required', 'numeric', 'min:0', 'max:31', 'multiple_of:0.5'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $deduction->fill($data + ['adjusted' => true])->save();

        return back()->with('success', 'Deduction updated for ' . ($deduction->employee?->user?->name ?? 'the employee') . '.');
    }

    public function apply(LateMarkDeduction $deduction)
    {
        $this->authorizeHr();
        try {
            $this->service->apply($deduction, auth()->id());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Deduction applied for ' . ($deduction->employee?->user?->name ?? 'the employee') . '.');
    }

    public function applyAll(Request $request)
    {
        $this->authorizeHr();
        [$year, $month] = $this->period($request);

        $applied = 0;
        $rows = LateMarkDeduction::where(['year' => $year, 'month' => $month, 'status' => 'draft', 'record_only' => false])->get();
        foreach ($rows as $row) {
            try {
                $this->service->apply($row, auth()->id());
                $applied++;
            } catch (RuntimeException $e) {
                return back()->with('error', "Stopped after {$applied} applied: {$e->getMessage()}");
            }
        }

        return back()->with('success', "Applied {$applied} deduction(s).");
    }

    public function revert(LateMarkDeduction $deduction)
    {
        abort_unless($this->isSuperAdmin(), 403, 'Only a Super Admin can revert a deduction.');
        try {
            $this->service->revert($deduction, auth()->id());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Deduction reverted for ' . ($deduction->employee?->user?->name ?? 'the employee') . ': the leave was removed and the days returned.');
    }

    public function revertAll(Request $request)
    {
        abort_unless($this->isSuperAdmin(), 403, 'Only a Super Admin can revert deductions.');
        [$year, $month] = $this->period($request);

        $rows = LateMarkDeduction::where(['year' => $year, 'month' => $month, 'status' => 'applied'])->get();
        foreach ($rows as $row) {
            $this->service->revert($row, auth()->id());
        }

        return back()->with('success', "Reverted {$rows->count()} deduction(s) for " . Carbon::create($year, $month, 1)->format('F Y') . '.');
    }

    public function saveEffectiveDate(Request $request)
    {
        $this->authorizeHr();
        $data = $request->validate(['effective_date' => ['required', 'date']]);
        Setting::set('late_policy_effective_date', Carbon::parse($data['effective_date'])->toDateString());

        return back()->with('success', 'Policy effective date saved: ' . Carbon::parse($data['effective_date'])->format('j F Y') . '.');
    }
}
