# System Architecture & Codebase Audit Report

**Scope:** End-to-end audit of the HR Management System (Laravel 13 + `nwidart/laravel-modules`), covering core application (`app/`, `routes/`, `bootstrap/`), `Modules/Employee`, `Modules/Attendance`, `Modules/Leave`, `Modules/Payroll`, `Modules/Performance`, `Modules/Recruitment`, and `Modules/Organization`.  
**Test Baseline:** `php artisan test` executed during audit: **92 tests, 81 passed, 11 failed** (410 assertions; failures concentrated in `LeaveManagementFunctionalTest`, `MyUsageRecordsTest`, and `SriLankaCalendarTest`).

---

## 1. System Map & Core Flows

### High-Level Architecture
The application is a **hybrid modular monolith**:
- **Core App (`app/Http/Controllers/`, `app/Services/`, `routes/web.php`)**: Houses Authentication, Settings, Notifications, Approvals, Analytics, Leave Dashboard, My Leaves, Usage Records, and the entire **Appraisal System** (`AppraisalController`).
- **Domain Modules (`Modules/`)**:
  - **Active & Implemented**: `Employee`, `Attendance`, `Leave` (partially in core, policy service in module), `Performance` (scaffolded module; logic lives in `app/Http/Controllers/AppraisalController.php`).
  - **Implemented but Disabled in `modules_statuses.json`**: `Payroll` (`"Payroll": false` in `modules_statuses.json`, yet routes in `routes/web.php` point to `Modules\Payroll\Http\Controllers\*` and 4 controllers, 9 models, 2 services, and 6 migrations exist).
  - **Disabled Scaffolds**: `Recruitment` (mock `$jobs` array in `index()` only), `Organization` (empty `nwidart` scaffold).
  - **Phantom Entries in `modules_statuses.json`**: `Approvals` and `Analytics` are listed as `true` in `modules_statuses.json`, but no corresponding directories exist under `Modules/`.

### Primary Data & Control Boundaries
1. **Authentication & Session**: `routes/auth.php` (Laravel Breeze + Socialite Google Auth) -> `session('current_role')` used for UI/controller role checks.
2. **Leave & Approvals**: `LeaveDashboardController` / `MyLeavesController` -> `LeavePolicyService` (`Modules/Leave`) -> `EmployeeLeaveBalance` & `LeaveRequest` -> `ApprovalController` (Covering Colleague -> Manager/HOD -> HR/Admin).
3. **Attendance & Overtime**: `AttendanceController` / `AttendanceWebhookController` -> `Attendance` & `AttendanceAdjustment` -> `OvertimeRecord` -> `AttendanceAnalyticsService`.
4. **Payroll**: `PayrollController` -> `PayrollCalculationService` (EPF/ETF/APIT, No-Pay, Loans, Overtime, Salary Advances) -> `Payroll` & `Payslip` -> `LoanController`, `OvertimeController`, `SalaryAdvanceController`.
5. **Appraisals**: `AppraisalController` -> `Appraisal` (Self -> Manager -> HOD -> HR/Admin Increment & Promotion -> `AppraisalLetter` PDF & E-Signature).

---

## 2. Functionality & Logic Review

### State Transitions & Business Rules
- **Leave Lifecycle**: `LeaveRequest` flows through covering colleague confirmation, manager approval, and HR approval, with balance deduction happening **upfront at submission** (`LeaveDashboardController::storeLeaveRequest`) and refunded on rejection/cancellation (`LeavePolicyService::refundLeaveBalance`).
  - *Flaw*: `storeLeaveRequest` checks balance outside `DB::transaction()` and `EmployeeLeaveBalance::firstOrCreate` omits `year`, while `refundLeaveBalance` also omits `year` and fails to release linked `LieuLeaveClaim` records.
- **Payroll & Loans**: `PayrollController::process` uses `firstOrCreate` / `updateOrCreate` without checking if the payroll cycle is already `Processed`, causing re-runs to double-deduct `EmployeeLoan` balances. `PayrollCalculationService` only fetches the `first()` active loan, ignoring multiple concurrent loans.
- **Appraisal Lifecycle**: `AppraisalController` lacks actor-ownership checks on `submitSelfEvaluation`, `submitManagerEvaluation`, and `submitHodEvaluation`, and lacks state guards on `submitSelfEvaluation` (allowing completed appraisals to be overwritten).
- **Attendance Adjustments**: `AttendanceController::reviewAdjustment` lacks a `Pending` state guard, allowing already approved/rejected adjustments to be re-applied, and hardcodes `status => 'Present'` regardless of actual hours/lateness.

### Mismatches & Dead/Unfinished Paths
- **`modules_statuses.json` vs. Reality**: `Payroll` is `false` in `modules_statuses.json` despite being actively routed in `routes/web.php`. `Approvals` and `Analytics` are `true` in `modules_statuses.json` but do not exist in `Modules/`.
- **API Resource Routes**: `Modules/Employee/routes/api.php` and `Modules/Attendance/routes/api.php` map `apiResource` to web controllers that return Blade views/redirects instead of JSON.
- **Scaffolded Module Controllers**: `Modules/Leave/app/Http/Controllers/LeaveController.php`, `Modules/Performance/app/Http/Controllers/PerformanceController.php`, `Modules/Recruitment/app/Http/Controllers/RecruitmentController.php`, and `Modules/Organization/app/Http/Controllers/OrganizationController.php` are incomplete stubs.

---

## 3. Errors, Bugs & Edge Cases (Ranked by Severity)

### Critical
1. **Missing `auth` Middleware Across All Application Routes**
   - *Location*: `routes/web.php:11-188`, `bootstrap/app.php:9-30`, `Modules/Employee/routes/web.php:6-8`.
   - *Trigger*: Direct unauthenticated HTTP requests to any application route.
   - *Impact*: Unauthenticated access to employee data, payrolls, settings, and approvals. `SettingsController::index()` (`:18`) and `ApprovalController::index()` (`:28, 31-36`) even fall back to `User::first()` / `Employee::first()` when unauthenticated.
2. **Unauthenticated / Unauthorized Privilege Escalation (`switchRole`)**
   - *Location*: `app/Http/Controllers/SettingsController.php:467-473` (`switchRole`), `routes/web.php:151`.
   - *Trigger*: `POST /role/switch` with `role=Super (Admin)`.
   - *Impact*: Any user or unauthenticated visitor can set `session('current_role')` to `Super (Admin)` / `HR Lead`, bypassing `authorizeAdminOrHr()` checks across the app.
3. **Unauthenticated Attendance Webhook**
   - *Location*: `Modules/Attendance/routes/api.php:7-8`, `AttendanceWebhookController::handle` & `createEmployeeFromWebhook` (`:132-161`).
   - *Trigger*: `POST /api/attendance-webhook` with arbitrary JSON.
   - *Impact*: Anyone can inject/overwrite attendance records or auto-create `User` + `Employee` records.
4. **Payroll Double-Processing & Duplicate Loan Repayments**
   - *Location*: `Modules/Payroll/app/Http/Controllers/PayrollController.php:208-343`.
   - *Trigger*: Running `process()` more than once for the same month/year.
   - *Impact*: Creates duplicate `LoanRepayment` records and decrements `EmployeeLoan.remaining_balance` multiple times.
5. **Logout CSRF Exemption & GET Route**
   - *Location*: `bootstrap/app.php:16-18`, `routes/auth.php:67`.
   - *Trigger*: `GET /logout` or cross-site `POST /logout`.
   - *Impact*: Any third-party page can force-logout users.

### High
6. **IDORs in Notifications, Leave Cancellation, Employee Profiles, Payslips, and Appraisal Letters**
   - *Notifications*: `NotificationController::markAsRead` (`:51-57`) and `destroy` (`:119-129`) lack `user_id` ownership checks.
   - *Leave*: `MyLeavesController::cancel` (`:116-136`) lacks `$leaveRequest->employee_id === $employee->id` check and `DB::transaction()`.
   - *Employee*: `EmployeeController::show` (`:271-288`) has no auth/ownership check, exposing salary/bank details.
   - *Payslips*: `PayrollController::getPayslipDetails` (`:821-825`) only restricts `role === 'Employee'`, allowing other non-HR roles to view any payslip.
   - *Appraisal Letters*: `AppraisalController::signLetter` (`:1411-1440`), `acknowledgeLetter` (`:1445-1461`), and `downloadLetterPdf` (`:1466-1485`) lack role/ownership checks.
7. **Unscoped Leave & Lieu Claim Approvals + Non-Idempotent Lieu Approval**
   - *Location*: `app/Http/Controllers/ApprovalController.php:209-340`.
   - *Trigger*: Any Manager/HOD approving/rejecting any employee's leave/lieu claim; double-submitting `actionLieuClaim` (`approve`).
   - *Impact*: Cross-department unauthorized approvals and repeated increments of `EmployeeLeaveBalance.allocated`.
8. **Stored XSS via SVG Logo Upload**
   - *Location*: `app/Http/Controllers/SettingsController.php:334-338, 352, 364, 376`.
   - *Trigger*: Uploading a malicious `.svg` file as company/dark/login logo.
   - *Impact*: Stored XSS executed when viewing `/uploads/logos/...`.
9. **Race Conditions in Leave Submission & Attendance Clock-In/Out**
   - *Location*: `LeaveDashboardController::storeLeaveRequest` (`:629-639, 656-706`), `AttendanceController::clockToggle` (`:474-501`).
   - *Trigger*: Concurrent `POST` requests.
   - *Impact*: Negative leave balances; duplicate daily `Attendance` rows.

### Medium
10. **Undefined `$employee` in `EmployeeController::store()`** (`Modules/Employee/app/Http/Controllers/EmployeeController.php:224-232`) when optional compensation fields are omitted.
11. **Hardcoded Fallback Basic Salaries**: `150000` in `PayrollCalculationService::calculateEmployeePayroll` (`:20`) vs `180000` in `OvertimeController::store` (`:107`), `AttendanceController::clockToggle` (`:552`), and `bulkImport` (`:1404`).
12. **Loan Interest & Max Repayment Months Ignored**: `LoanController::apply` (`:92, 106, 119`) saves `interest_rate` but computes `monthly_installment = round($principal / $months, 2)` with 0% interest and ignores `$loanType->max_repayment_months`.
13. **Misleading Advance Status/Flash**: `PayrollController::storeAdvance` (`:873-882`) creates `Pending` advance while flashing `"approved & queued"`.
14. **CSV Formula Injection & Overnight Shift Bug**: `AttendanceController::exportMonthly` (`:943-988`) does not sanitize `=`, `+`, `-`, `@`; `bulkImport` (`:1280-1290`) mishandles `clock_out < clock_in`.
15. **Runtime DDL in Controller**: `AttendanceController::ensureAdjustmentsTableExists()` (`:22-45`) runs `Schema::create` during web requests.
16. **Hard Delete of Employees**: `EmployeeController::destroy` (`:449-464`) hard-deletes `Employee` and `User` without `SoftDeletes`, risking orphaned historical records.

### Low
17. **Timezone Inconsistency**: `AttendanceController::showEmployee` (`:1484-1485, 1505`) and `AttendanceWebhookController` (`:166-178`) omit `'Asia/Colombo'`, unlike the rest of `AttendanceController`.
18. **`AttendanceAnalyticsService::getExecutiveSummary` Null `clock_out`**: `app/Services/AttendanceAnalyticsService.php:86` parses `null` `clock_out` as current time.
19. **N+1 Queries**: `AttendanceController::syncLeaves` (`:1458-1477`), `bulkImport` (`:1305-1432`), and `EmployeeController::index` (`:73-95`).

---

## 4. Architectural & Codebase Recommendations (Ordered by ROI)

1. **Enforce Global `auth` Middleware & Remove Unauthenticated Fallbacks (Immediate / Highest ROI)**
   - Wrap all application routes in `routes/web.php` (and module `web.php` files) in `Route::middleware(['auth'])`.
   - Remove `User::first()` / `Employee::first()` fallbacks in `SettingsController` and `ApprovalController`.
   - Remove `GET /logout` and remove `'logout'` from CSRF exceptions in `bootstrap/app.php`.
   - Restrict or remove `SettingsController::switchRole()` in production; enforce `role_module_permissions.json` via middleware/Policies.
2. **Add Authorization Policies & Ownership Checks (High ROI)**
   - Implement Laravel Policies for `LeaveRequest`, `Employee`, `Payslip`, `HrNotification`, `Appraisal`, and `AppraisalLetter` to eliminate all IDORs and cross-department approval bypasses.
3. **Harden Financial & State-Machine Transactions (High ROI)**
   - Wrap `storeLeaveRequest`, `cancel`, `action`, `actionLieuClaim`, `clockToggle`, `reviewAdjustment`, `PayrollController::process`, and `LoanController::recordPayment` in `DB::transaction()` with `lockForUpdate()` and strict state guards (`status === 'Pending'`, `payroll->status !== 'Processed'`).
   - Filter `EmployeeLeaveBalance` by `year` consistently in both deduction and refund paths, and release `LieuLeaveClaim` on refund.
4. **Fix Existing Test Suite & Add Security/Concurrency Tests (Medium-High ROI)**
   - Investigate and fix the 11 failing tests in `LeaveManagementFunctionalTest`, `MyUsageRecordsTest`, and `SriLankaCalendarTest` (mostly validation/UI contract mismatches around `reason` and `covering_employee_id`).
5. **Clean Up Module Boundaries & Dead Code (Medium ROI)**
   - Sync `modules_statuses.json` with actual modules (`Payroll: true`, remove `Approvals`/`Analytics` or move them to `Modules/`).
   - Remove `Schema::create` from `AttendanceController` into proper migrations; remove mock/stub API routes or return proper JSON.

---

## 5. Open Questions & Missing Context
1. **Intended Role-Switching Behavior**: Is `POST /role/switch` meant to be a dev-only impersonation tool, or a multi-role feature for admins? If dev-only, it must be gated behind `app()->environment('local')` or explicit Super Admin authorization.
2. **Attendance Webhook Integration**: What external biometric/device system calls `/api/attendance-webhook`, and does it support HMAC signatures, Bearer tokens, or static IP allowlisting?
3. **Loan Interest Formula**: Should `LoanController::apply` use flat-rate or reducing-balance interest based on `interest_rate_annual`, or is 0% interest intentional?
4. **11 Failing Feature Tests**: Were `reason` and `covering_employee_id` made required in `LeaveDashboardController::storeLeaveRequest` after `LeaveManagementFunctionalTest` was written?
