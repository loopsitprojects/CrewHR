<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LeaveDashboardController;
use App\Http\Controllers\MyLeavesController;
use App\Http\Controllers\MyUsageRecordsController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\AppraisalController;
use Modules\Employee\Http\Controllers\EmployeeController;
use Modules\Attendance\Http\Controllers\AttendanceController;
use Modules\Payroll\Http\Controllers\PayrollController;
use Modules\Recruitment\Http\Controllers\RecruitmentController;
use Modules\Payroll\Http\Controllers\LoanController;
use Modules\Payroll\Http\Controllers\OvertimeController;
use Modules\Payroll\Http\Controllers\SalaryAdvanceController;

// Web app manifest, so phones can install the portal to the home screen (public: browsers fetch it without cookies).
Route::get('/manifest.webmanifest', function () {
    $name = app_setting('company_name', 'Loops HR');

    return response()->json([
        'name' => $name,
        'short_name' => \Illuminate\Support\Str::words($name, 2, ''),
        'description' => 'Leave, attendance and HR self-service.',
        'id' => '/',
        'start_url' => route('dashboard', [], false),
        'scope' => '/',
        'display' => 'standalone',
        'orientation' => 'portrait',
        'background_color' => '#0b132b',
        'theme_color' => '#0b132b',
        'icons' => [
            ['src' => asset('pwa/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => asset('pwa/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => asset('pwa/icon-maskable-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
            ['src' => asset('pwa/icon-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
        ],
    ])->header('Content-Type', 'application/manifest+json');
})->name('pwa.manifest');

Route::middleware(['auth'])->group(function () {
// Notification System API
Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
Route::post('/notifications/clear-all', [NotificationController::class, 'clearAll'])->name('notifications.clear-all');
Route::delete('/notifications/{id}', [NotificationController::class, 'destroy'])->name('notifications.destroy');

// Homepage redirects to Leave Management Dashboard
Route::get('/', [LeaveDashboardController::class, 'index'])->name('home');
Route::get('/dashboard', [LeaveDashboardController::class, 'index'])->name('dashboard');
Route::get('/leave-management', [LeaveDashboardController::class, 'index'])->name('leave.dashboard');
Route::post('/leave/store', [LeaveDashboardController::class, 'storeLeaveRequest'])->name('leave.store');
Route::post('/leave/company-holiday', [LeaveDashboardController::class, 'storeCompanyLeave'])->name('leave.company_holiday');
Route::post('/lieu-claims/store', [LeaveDashboardController::class, 'storeLieuClaim'])->name('lieu-claims.store');

// My Leaves Module
Route::get('/my-leaves', [MyLeavesController::class, 'index'])->name('my-leaves.index');
Route::post('/my-leaves/{id}/cancel', [MyLeavesController::class, 'cancel'])->name('my-leaves.cancel');

// My Usage Records
Route::get('/my-usage-records', [MyUsageRecordsController::class, 'index'])->name('my-usage-records.index');

// Employees Directory
Route::post('/employees/{employee}/resign', [EmployeeController::class, 'resign'])->name('employee.resign');
Route::post('/employees/{employee}/reactivate', [EmployeeController::class, 'reactivate'])->name('employee.reactivate');
Route::resource('employees', EmployeeController::class)->names('employee');

// Departments Submodule
// Late Attendance policy: month-end late marks and deductions (HR review)
Route::get('/late-marks', [\App\Http\Controllers\LateMarksController::class, 'index'])->name('late_marks.index');
Route::post('/late-marks/calculate', [\App\Http\Controllers\LateMarksController::class, 'calculate'])->name('late_marks.calculate');
Route::post('/late-marks/apply-all', [\App\Http\Controllers\LateMarksController::class, 'applyAll'])->name('late_marks.apply_all');
Route::post('/late-marks/effective-date', [\App\Http\Controllers\LateMarksController::class, 'saveEffectiveDate'])->name('late_marks.effective_date');
Route::put('/late-marks/{deduction}', [\App\Http\Controllers\LateMarksController::class, 'update'])->name('late_marks.update');
Route::post('/late-marks/{deduction}/apply', [\App\Http\Controllers\LateMarksController::class, 'apply'])->name('late_marks.apply');
Route::post('/late-marks/revert-all', [\App\Http\Controllers\LateMarksController::class, 'revertAll'])->name('late_marks.revert_all');
Route::post('/late-marks/{deduction}/revert', [\App\Http\Controllers\LateMarksController::class, 'revert'])->name('late_marks.revert');

Route::get('/departments', [\App\Http\Controllers\DepartmentController::class, 'index'])->name('departments.index');
Route::post('/departments', [\App\Http\Controllers\DepartmentController::class, 'store'])->name('departments.store');
Route::put('/departments/{id}', [\App\Http\Controllers\DepartmentController::class, 'update'])->name('departments.update');
Route::post('/departments/{id}/assign-member', [\App\Http\Controllers\DepartmentController::class, 'assignMember'])->name('departments.assign-member');
Route::delete('/departments/{id}/remove-member/{employeeId}', [\App\Http\Controllers\DepartmentController::class, 'removeMember'])->name('departments.remove-member');
Route::post('/departments/{id}/teams', [\App\Http\Controllers\DepartmentController::class, 'storeTeam'])->name('departments.teams.store');
Route::delete('/departments/{id}/teams/{teamId}', [\App\Http\Controllers\DepartmentController::class, 'destroyTeam'])->name('departments.teams.destroy');
Route::post('/departments/{id}/teams/{teamId}/members', [\App\Http\Controllers\DepartmentController::class, 'addTeamMember'])->name('departments.teams.members.store');
Route::delete('/departments/{id}/teams/{teamId}/members/{employeeId}', [\App\Http\Controllers\DepartmentController::class, 'removeTeamMember'])->name('departments.teams.members.destroy');
Route::delete('/departments/{id}', [\App\Http\Controllers\DepartmentController::class, 'destroy'])->name('departments.destroy');
Route::get('/designations', [App\Http\Controllers\DesignationController::class, 'index'])->name('designations.index');
Route::post('/designations', [App\Http\Controllers\DesignationController::class, 'store'])->name('designations.store');
Route::put('/designations/{id}', [App\Http\Controllers\DesignationController::class, 'update'])->name('designations.update');
Route::delete('/designations/{id}', [App\Http\Controllers\DesignationController::class, 'destroy'])->name('designations.destroy');

// Attendance Tracking & Multi-View Engine
Route::get('/attendances', [AttendanceController::class, 'index'])->name('attendance.index');
Route::get('/attendances/sync-hub', fn () => redirect()->route('attendance.index'));
Route::post('/attendances/sync-hub', [AttendanceController::class, 'syncFromHub'])->name('attendance.sync_hub');
Route::get('/attendances/employee/{employee}', [AttendanceController::class, 'showEmployee'])->name('attendance.employee_show');
Route::post('/attendance/clock', [AttendanceController::class, 'clockToggle'])->name('attendance.clock_toggle');
Route::post('/attendance/manual', [AttendanceController::class, 'storeManual'])->name('attendance.manual_store');
Route::put('/attendance/{id}', [AttendanceController::class, 'update'])->name('attendance.update');
Route::delete('/attendance/{id}', [AttendanceController::class, 'destroy'])->name('attendance.destroy');
Route::post('/attendance/adjustments', [AttendanceController::class, 'storeAdjustment'])->name('attendance.adjustments.store');
Route::post('/attendance/adjustments/{id}/review', [AttendanceController::class, 'reviewAdjustment'])->name('attendance.adjustments.review');
Route::get('/attendance/export-monthly', [AttendanceController::class, 'exportMonthly'])->name('attendance.export_monthly');
Route::get('/attendance/sample-csv', [AttendanceController::class, 'downloadSampleCsv'])->name('attendance.sample_csv');
Route::post('/attendance/import', [AttendanceController::class, 'bulkImport'])->name('attendance.import');
Route::post('/attendance/sync-leaves', [AttendanceController::class, 'syncLeaves'])->name('attendance.sync_leaves');

// Payroll & Payslips
Route::get('/payrolls', [PayrollController::class, 'index'])->name('payroll.index');
Route::post('/payrolls/process', [PayrollController::class, 'process'])->name('payroll.process');
Route::post('/payrolls/advances', [PayrollController::class, 'storeAdvance'])->name('payroll.advances.store');
Route::get('/payrolls/export/{id}', [PayrollController::class, 'exportReport'])->name('payroll.export_report');
Route::get('/payrolls/export-master-register/{id}', [PayrollController::class, 'exportMasterRegister'])->name('payroll.export_master_register');
Route::get('/payrolls/export-epf-cform/{id}', [PayrollController::class, 'exportEpfCForm'])->name('payroll.export_epf_cform');
Route::get('/payrolls/export-journal/{id}', [PayrollController::class, 'exportJournalEntry'])->name('payroll.export_journal');
Route::get('/payrolls/export-bank-advice/{id}', [PayrollController::class, 'exportBankAdvice'])->name('payroll.export_bank_advice');
Route::get('/payrolls/export-cash-denomination/{id}', [PayrollController::class, 'exportCashDenomination'])->name('payroll.export_cash_denomination');
Route::get('/payrolls/payslip-details/{id}', [PayrollController::class, 'getPayslipDetails'])->name('payroll.payslip_details');
Route::get('/my-payslips', [PayrollController::class, 'myPayslips'])->name('payroll.my_payslips');

// Loan Management Sub-Module
Route::get('/payrolls/loans', [LoanController::class, 'index'])->name('payroll.loans.index');
Route::post('/payrolls/loans/apply', [LoanController::class, 'apply'])->name('payroll.loans.apply');
Route::post('/payrolls/loans/{id}/approve', [LoanController::class, 'approve'])->name('payroll.loans.approve');
Route::post('/payrolls/loans/{id}/reject', [LoanController::class, 'reject'])->name('payroll.loans.reject');
Route::post('/payrolls/loans/types', [LoanController::class, 'storeType'])->name('payroll.loans.types.store');
Route::post('/payrolls/loans/{id}/payment', [LoanController::class, 'recordPayment'])->name('payroll.loans.payment');
Route::get('/payrolls/loans/export-report', [LoanController::class, 'exportReport'])->name('payroll.loans.export');

// Overtime Management Sub-Module
Route::get('/payrolls/overtime', [OvertimeController::class, 'index'])->name('payroll.overtime.index');
Route::post('/payrolls/overtime', [OvertimeController::class, 'store'])->name('payroll.overtime.store');
Route::post('/payrolls/overtime/{id}/approve', [OvertimeController::class, 'approve'])->name('payroll.overtime.approve');
Route::post('/payrolls/overtime/{id}/reject', [OvertimeController::class, 'reject'])->name('payroll.overtime.reject');
Route::post('/payrolls/overtime/{id}/cancel', [OvertimeController::class, 'cancel'])->name('payroll.overtime.cancel');
Route::get('/payrolls/overtime/export', [OvertimeController::class, 'export'])->name('payroll.overtime.export');

// Salary Advances Sub-Module
Route::get('/payrolls/advances', [SalaryAdvanceController::class, 'index'])->name('payroll.advances.index');
Route::post('/payrolls/advances/apply', [SalaryAdvanceController::class, 'apply'])->name('payroll.advances.apply');
Route::post('/payrolls/advances/{id}/approve', [SalaryAdvanceController::class, 'approve'])->name('payroll.advances.approve');
Route::post('/payrolls/advances/{id}/reject', [SalaryAdvanceController::class, 'reject'])->name('payroll.advances.reject');
Route::post('/payrolls/advances/{id}/cancel', [SalaryAdvanceController::class, 'cancel'])->name('payroll.advances.cancel');
Route::get('/payrolls/advances/export', [SalaryAdvanceController::class, 'export'])->name('payroll.advances.export');

// Recruitment ATS
Route::get('/recruitments', [RecruitmentController::class, 'index'])->name('recruitment.index');

// Approvals & Workflow
Route::get('/approvals', [ApprovalController::class, 'index'])->name('approvals.index');
Route::post('/approvals/{id}/action', [ApprovalController::class, 'action'])->name('approvals.action');
Route::post('/approvals/lieu-claims/{id}/action', [ApprovalController::class, 'actionLieuClaim'])->name('approvals.lieu-action');

// Analytics & Reports
Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
Route::get('/analytics/export', [AnalyticsController::class, 'export'])->name('analytics.export');

// System Settings
Route::get('/settings/{module?}', [SettingsController::class, 'index'])->name('settings.index');
Route::post('/settings/save', [SettingsController::class, 'save'])->name('settings.save');
Route::post('/settings/logo/reset', [SettingsController::class, 'resetLogo'])->name('settings.logo.reset');
Route::post('/settings/compensation/toggle', [SettingsController::class, 'toggleCompensation'])->name('settings.compensation.toggle');
Route::post('/settings/module/toggle', [SettingsController::class, 'toggleSettingsModule'])->name('settings.module.toggle');
Route::post('/settings/cache-clear', [SettingsController::class, 'clearCache'])->name('settings.cache.clear');
Route::post('/settings/profile', [SettingsController::class, 'updateProfile'])->name('settings.profile.update');
Route::post('/settings/password', [SettingsController::class, 'updatePassword'])->name('settings.password.update');
Route::post('/settings/leave-type', [SettingsController::class, 'storeLeaveType'])->name('settings.leave_type.store');
Route::put('/settings/leave-type/{id}', [SettingsController::class, 'updateLeaveType'])->name('settings.leave_type.update');
Route::post('/settings/leave-type/{id}/toggle', [SettingsController::class, 'toggleLeaveType'])->name('settings.leave_type.toggle');
Route::delete('/settings/leave-type/{id}', [SettingsController::class, 'destroyLeaveType'])->name('settings.leave_type.destroy');

// Holiday & Day Types Calendar Engine
Route::get('/settings/holidays/json', [SettingsController::class, 'getHolidaysJson'])->name('settings.holidays.json');
Route::post('/settings/holidays/assign', [SettingsController::class, 'assignHoliday'])->name('settings.holidays.assign');
Route::delete('/settings/holidays/{id}', [SettingsController::class, 'destroyHoliday'])->name('settings.holidays.destroy');

// Day Types Custom CRUD
Route::get('/settings/day-types/json', [SettingsController::class, 'getDayTypesJson'])->name('settings.day_types.json');
Route::post('/settings/day-types', [SettingsController::class, 'storeDayType'])->name('settings.day_types.store');
Route::put('/settings/day-types/{id}', [SettingsController::class, 'updateDayType'])->name('settings.day_types.update');
Route::delete('/settings/day-types/{id}', [SettingsController::class, 'destroyDayType'])->name('settings.day_types.destroy');

Route::post('/settings/allowance-type', [SettingsController::class, 'storeAllowanceType'])->name('settings.allowance_type.store');
Route::put('/settings/allowance-type/{id}', [SettingsController::class, 'updateAllowanceType'])->name('settings.allowance_type.update');
Route::post('/settings/allowance-type/{id}/toggle', [SettingsController::class, 'toggleAllowanceType'])->name('settings.allowance_type.toggle');
Route::delete('/settings/allowance-type/{id}', [SettingsController::class, 'destroyAllowanceType'])->name('settings.allowance_type.destroy');

Route::get('/settings/department/{id}', [SettingsController::class, 'editDepartment'])->name('settings.department.edit');
Route::post('/settings/department', [SettingsController::class, 'storeDepartment'])->name('settings.department.store');
Route::put('/settings/department/{id}', [SettingsController::class, 'updateDepartment'])->name('settings.department.update');
Route::delete('/settings/department/{id}', [SettingsController::class, 'destroyDepartment'])->name('settings.department.destroy');

Route::post('/settings/designation', [SettingsController::class, 'storeDesignation'])->name('settings.designation.store');
Route::put('/settings/designation/{id}', [SettingsController::class, 'updateDesignation'])->name('settings.designation.update');
Route::delete('/settings/designation/{id}', [SettingsController::class, 'destroyDesignation'])->name('settings.designation.destroy');
Route::post('/settings/module', [SettingsController::class, 'storeModule'])->name('settings.module.store');
Route::put('/settings/module/{key}', [SettingsController::class, 'updateModule'])->name('settings.module.update');
Route::delete('/settings/module/{key}', [SettingsController::class, 'destroyModule'])->name('settings.module.destroy');
Route::post('/role/switch', [SettingsController::class, 'switchRole'])->name('role.switch');

// Appraisal System (closed while a Super Admin has Performance switched off)
Route::middleware(\App\Http\Middleware\EnsurePerformanceEnabled::class)->group(function () {
    Route::get('/appraisal-system', [AppraisalController::class, 'index'])->name('appraisal.index');
    Route::get('/review-appraisals', [AppraisalController::class, 'reviewAppraisals'])->name('appraisal.review');
    Route::get('/appraisal/{id}', [AppraisalController::class, 'show'])->name('appraisal.show');
    Route::post('/appraisal/{id}/draft', [AppraisalController::class, 'saveDraft'])->name('appraisal.draft');
    Route::post('/appraisal/{id}/submit-self', [AppraisalController::class, 'submitSelfEvaluation'])->name('appraisal.submit-self');
    Route::post('/appraisal/{id}/submit-manager', [AppraisalController::class, 'submitManagerEvaluation'])->name('appraisal.submit-manager');
    Route::post('/appraisal/{id}/submit-hod', [AppraisalController::class, 'submitHodEvaluation'])->name('appraisal.submit-hod');
    Route::post('/appraisal/{id}/increment-promotion', [AppraisalController::class, 'updateIncrementPromotion'])->name('appraisal.increment-promotion');
    Route::post('/appraisal/{id}/request-change', [AppraisalController::class, 'requestChange'])->name('appraisal.request-change');
    Route::post('/appraisal/{id}/unlock', [AppraisalController::class, 'unlockAppraisal'])->name('appraisal.unlock');

    // Change Requests Center
    Route::get('/appraisal-change-requests', [AppraisalController::class, 'changeRequestsIndex'])->name('appraisal.change-requests.index');
    Route::post('/appraisal-change-requests/{id}/action', [AppraisalController::class, 'actionChangeRequest'])->name('appraisal.change-requests.action');

    // Templates Management
    Route::get('/appraisal-templates', [AppraisalController::class, 'templatesIndex'])->name('appraisal.templates.index');
    Route::post('/appraisal-templates', [AppraisalController::class, 'storeTemplate'])->name('appraisal.templates.store');
    Route::put('/appraisal-templates/{id}', [AppraisalController::class, 'updateTemplate'])->name('appraisal.templates.update');
    Route::delete('/appraisal-templates/{id}', [AppraisalController::class, 'destroyTemplate'])->name('appraisal.templates.destroy');
    Route::post('/appraisal-templates/{id}/toggle', [AppraisalController::class, 'toggleTemplate'])->name('appraisal.templates.toggle');

    // Cycles Management
    Route::post('/appraisal-cycles', [AppraisalController::class, 'storeCycle'])->name('appraisal.cycles.store');
    Route::post('/appraisal-cycles/quick-send', [AppraisalController::class, 'quickSendCycle'])->name('appraisal.cycles.quick-send');
    Route::post('/appraisal-cycles/{id}/toggle-status', [AppraisalController::class, 'toggleCycleStatus'])->name('appraisal.cycles.toggle-status');

    // Letters & E-Signatures
    Route::post('/appraisal/{id}/generate-letter', [AppraisalController::class, 'generateLetter'])->name('appraisal.generate-letter');
    Route::post('/appraisal-letters/{id}/sign', [AppraisalController::class, 'signLetter'])->name('appraisal.letters.sign');
    Route::post('/appraisal-letters/{id}/acknowledge', [AppraisalController::class, 'acknowledgeLetter'])->name('appraisal.letters.acknowledge');
    Route::get('/appraisal-letters/{id}/pdf', [AppraisalController::class, 'downloadLetterPdf'])->name('appraisal.letters.pdf');

    // Reminders & Analytics
    Route::post('/appraisal/reminders/send', [AppraisalController::class, 'sendReminder'])->name('appraisal.reminders.send');
    Route::get('/appraisal-analytics', [AppraisalController::class, 'analytics'])->name('appraisal.analytics');
});
});

require __DIR__.'/auth.php';
