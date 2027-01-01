<?php

namespace Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use Modules\Employee\Models\Employee;
use Modules\Employee\Models\Department;
use Modules\Employee\Models\Designation;
use Modules\Leave\Models\EmployeeLeaveBalance;
use Modules\Leave\Models\LeaveType;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class EmployeeController extends Controller
{
    public function index(Request $request)
    {
        $userRole = session('current_role', auth()->user()?->employee?->system_role ?? 'Employee');
        if (!in_array($userRole, ['Manager (Team Approvals)', 'HOD / Manager', 'HR Lead', 'Super (Admin)'])) {
            return redirect()->route('dashboard')->with('error', 'Access Denied: The Employees Module is restricted to Managers, HR Leads, and Admins.');
        }

        $isHrOrAdmin = in_array($userRole, ['HR Lead', 'Super (Admin)']);
        $currentUserId = auth()->id();

        $search = $request->query('search');
        $deptId = $request->query('department_id');
        $statusFilter = in_array($request->query('status'), ['active', 'resigned', 'all'], true) ? $request->query('status') : 'active';

        $query = Employee::with(['user', 'department', 'designation', 'reportingPerson.user'])
            ->when($statusFilter === 'active', fn ($q) => $q->active())
            ->when($statusFilter === 'resigned', fn ($q) => $q->resigned());
        $resignedCount = Employee::resigned()->count();

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('user', function ($uq) use ($search) {
                    $uq->where('name', 'like', "%{$search}%")
                       ->orWhere('email', 'like', "%{$search}%");
                })
                ->orWhere('employee_id_number', 'like', "%{$search}%")
                ->orWhere('epf_registration_no', 'like', "%{$search}%");
            });
        }

        if ($deptId && $deptId !== 'all') {
            $targetDept = Department::find($deptId);
            if ($targetDept) {
                $matchingDeptIds = Department::where('name', $targetDept->name)->pluck('id')->toArray();
                $query->whereIn('department_id', $matchingDeptIds);
            } else {
                $query->where('department_id', $deptId);
            }
        }

        $employees = $query->latest()->paginate(12)->withQueryString();

        // Deduplicate departments by name and sum counts
        $departments = Department::withCount(['employees' => fn ($q) => $q->active()])
            ->get()
            ->groupBy('name')
            ->map(function ($group) {
                $first = $group->first();
                $first->employees_count = $group->sum('employees_count');
                return $first;
            })
            ->sortBy('name')
            ->values();

        $totalWorkforce = Employee::active()->count();

        // Employees for real-time in-page search and sorting (same status filter as the list)
        $allEmployees = Employee::with(['user', 'department', 'designation'])
            ->when($statusFilter === 'active', fn ($q) => $q->active())
            ->when($statusFilter === 'resigned', fn ($q) => $q->resigned())
            ->get()
            ->map(function ($emp) use ($isHrOrAdmin, $currentUserId) {
                return [
                    'id' => $emp->id,
                    'name' => $emp->user->name ?? 'Employee',
                    'raw_name' => $emp->user->name ?? '',
                    'username' => $emp->user->username ?? '',
                    'emp_no' => $emp->employee_id_number ?? '',
                    'epf_no' => $emp->epf_registration_no ?? '',
                    'designation' => $emp->designation->name ?? 'Staff',
                    'department' => $emp->department->name ?? 'General',
                    'department_id' => $emp->department_id,
                    'avatar' => $emp->profile_picture,
                    'initials' => strtoupper(substr($emp->user->name ?? 'EM', 0, 2)),
                    'url' => route('employee.show', $emp->id),
                    'edit_url' => route('employee.edit', $emp->id),
                    'delete_url' => route('employee.destroy', $emp->id),
                    'can_delete' => $isHrOrAdmin,
                    'can_edit' => $isHrOrAdmin || ($currentUserId === $emp->user_id),
                    'resigned' => $emp->isResigned(),
                ];
            })
            ->values();

        return view('employee::index', compact('employees', 'departments', 'search', 'deptId', 'totalWorkforce', 'allEmployees', 'statusFilter', 'resignedCount', 'isHrOrAdmin'));
    }

    private function authorizeAdminOrHr()
    {
        $userRole = session('current_role', auth()->user()?->employee?->system_role ?? 'Employee');
        if (!in_array($userRole, ['HR Lead', 'Super (Admin)', 'Super Admin'])) {
            abort(403, 'Access Denied: Only HR Lead and Super Admin accounts can create, edit, or delete employee profiles.');
        }
    }

    private function formatEducationInput($input)
    {
        if (empty($input)) return null;
        if (is_array($input)) {
            $filtered = array_values(array_filter($input, function ($item) {
                return !empty(trim($item['qualification'] ?? '')) || 
                       !empty(trim($item['institute'] ?? '')) || 
                       !empty(trim($item['country'] ?? '')) || 
                       !empty(trim($item['duration'] ?? ''));
            }));
            return !empty($filtered) ? json_encode($filtered) : null;
        }
        return $input;
    }

    private function formatExperienceInput($input)
    {
        if (empty($input)) return null;
        if (is_array($input)) {
            $filtered = array_values(array_filter($input, function ($item) {
                return !empty(trim($item['company'] ?? '')) || 
                       !empty(trim($item['designation'] ?? '')) || 
                       !empty(trim($item['duration'] ?? ''));
            }));
            return !empty($filtered) ? json_encode($filtered) : null;
        }
        return $input;
    }

    public function create()
    {
        $this->authorizeAdminOrHr();

        $departments = Department::all();
        $designations = Designation::all();
        $reportingPersons = Employee::with(['user', 'designation', 'department'])->get();
        $allowanceTypes = \Modules\Payroll\Models\AllowanceType::where('status', 'Active')->orderBy('name')->get();
        $employee = new Employee();
        $showCompensation = is_compensation_enabled();

        return view('employee::create', compact('departments', 'designations', 'reportingPersons', 'employee', 'allowanceTypes', 'showCompensation'));
    }

    public function store(Request $request)
    {
        $this->authorizeAdminOrHr();
        $request->validate([
            'full_name' => 'required|string|max:255',
            'company_email' => 'nullable|email|unique:users,email|max:255',
            'personal_email' => 'nullable|email|max:255',
            'email' => 'nullable|email|unique:users,email',
            'employee_id_number' => 'required|string|max:100|unique:employees,employee_id_number',
            'department_id' => 'required|exists:departments,id',
            'designation_id' => 'required',
            'custom_designation' => 'nullable|string|max:255',
            'profile_picture_file' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:2048',
            'password' => 'nullable|string|min:6|confirmed',
            'residential_address' => 'nullable|string|max:1000',
        ]);

        $primaryEmail = $request->company_email ?: ($request->email ?: $request->personal_email);
        if (!$primaryEmail) {
            return back()->withInput()->withErrors(['company_email' => 'Please provide at least a Company Email or Personal Email.']);
        }

        $resolvedHodId = $request->hod_id;
        if (!$resolvedHodId && $request->department_id) {
            $dept = Department::find($request->department_id);
            if ($dept && $dept->hod_name) {
                $resolvedHodId = Employee::whereHas('user', fn ($q) => $q->where('name', $dept->hod_name))->value('id');
            }
            if (!$resolvedHodId) {
                $resolvedHodId = Employee::where('department_id', $request->department_id)->whereNotNull('hod_id')->value('hod_id');
            }
        }

        $designationId = $this->resolveDesignationId($request);

        DB::transaction(function () use ($request, $designationId, $primaryEmail, $resolvedHodId) {
            $user = User::create([
                'name' => $request->full_name,
                'username' => $request->username ?? strtolower(str_replace(' ', '.', $request->full_name)) . rand(10, 99),
                'email' => $primaryEmail,
                'password' => Hash::make($request->password ?? 'password123'),
            ]);

            $profilePicture = $request->profile_picture;
            if ($request->hasFile('profile_picture_file')) {
                $path = $request->file('profile_picture_file')->store('employees', 'public');
                $profilePicture = Storage::url($path);
            }

            $ecName = trim($request->input('emergency_contact_name', ''));
            $ecPhone = trim($request->input('emergency_contact_phone', ''));
            $emergencyContact = ($ecName || $ecPhone)
                ? (($ecName && $ecPhone) ? "{$ecName} - {$ecPhone}" : ($ecName ?: $ecPhone))
                : $request->emergency_contact;

            $emp = Employee::create([
                'user_id' => $user->id,
                'employee_id_number' => $request->employee_id_number,
                'title' => null,
                'gender' => $request->gender,
                'personal_email' => $request->personal_email,
                'company_email' => $request->company_email ?: $primaryEmail,
                'profile_picture' => $profilePicture,
                'date_of_birth' => $request->date_of_birth ?? $request->dob,
                'nic_passport' => $request->nic_passport,
                'phone_number' => $request->phone_number,
                'residential_address' => $request->residential_address,
                'emergency_contact' => $emergencyContact,

                'department_id' => $request->department_id,
                'designation_id' => $designationId,
                'system_role' => $request->system_role ?? $request->role ?? 'Employee',
                'reporting_person_id' => $request->reporting_person_id,
                'hod_id' => $resolvedHodId, // chosen HOD, or the department's
                'joined_date' => $request->joined_date ?? now()->toDateString(),
                'epf_registration_no' => $request->epf_registration_no ?? $request->epf_number,
                'etf_registration_no' => $request->etf_registration_no ?? $request->etf_number,
                'job_category' => $request->job_category ?? $request->employment_status ?? 'Full Time',
                'staff_category' => $request->staff_category ?? $request->job_category ?? 'Executive',
                'cost_classification' => $request->cost_classification ?? $request->cost_center ?? 'Direct',
                'payment_method' => $request->payment_method ?? 'Bank Transfer',

                'increment_amount' => $request->increment_amount ?? 0,
                'promotion_designation' => $request->promotion_designation,
                'promotion_date' => $request->promotion_date,

                'basic_salary' => $request->has('basic_salary') ? ($request->basic_salary ?? 0) : 0,
                'increments_basic' => $request->has('increments_basic') ? ($request->increments_basic ?? 0) : 0,
                'budget_allowance' => $request->has('budget_allowance') ? ($request->budget_allowance ?? 0) : 0,
                'travelling_allowance' => $request->has('travelling_allowance') ? ($request->travelling_allowance ?? 0) : 0,
                'cost_of_living_allowance' => $request->has('cost_of_living_allowance') ? ($request->cost_of_living_allowance ?? 0) : 0,
                'increments_allowance' => $request->has('increments_allowance') ? ($request->increments_allowance ?? 0) : 0,
                'fixed_allowance' => $request->has('fixed_allowance') ? ($request->fixed_allowance ?? 0) : 0,
                'other_allowance' => $request->has('other_allowance') ? ($request->other_allowance ?? 0) : 0,
                'apit_tax' => $request->has('apit_tax') ? ($request->apit_tax ?? 0) : 0,

                'bank_name' => $request->bank_name,
                'bank_branch' => $request->bank_branch,
                'branch_code' => $request->branch_code,
                'account_number' => $request->account_number ?? $request->bank_account_number,
                'account_holder_name' => $request->account_holder_name,

                'higher_education' => $this->formatEducationInput($request->higher_education),
                'working_experience' => $this->formatExperienceInput($request->working_experience ?? $request->professional_qualifications),
                'professional_qualifications' => $this->formatExperienceInput($request->working_experience ?? $request->professional_qualifications),
            ]);

            // Sync dynamic allowances
            if ($request->has('allowances') && is_array($request->allowances)) {
                foreach ($request->allowances as $item) {
                    if (!empty($item['allowance_type_id']) && (float)($item['amount'] ?? 0) > 0) {
                        \Modules\Payroll\Models\EmployeeAllowance::create([
                            'employee_id' => $emp->id,
                            'allowance_type_id' => $item['allowance_type_id'],
                            'amount' => (float)$item['amount'],
                        ]);
                    }
                }
            }

            // Auto-seed default leave balances for the new employee
            $leaveTypes = LeaveType::all();
            foreach ($leaveTypes as $type) {
                EmployeeLeaveBalance::firstOrCreate(
                    ['employee_id' => $emp->id, 'leave_type_id' => $type->id],
                    ['allocated' => $type->days, 'used' => 0, 'carried_forward' => 0]
                );
            }
        });

        return redirect()->route('employee.index')->with('success', 'Employee profile created successfully!');
    }

    public function show($id)
    {
        $employee = Employee::with([
            'user', 
            'department', 
            'designation', 
            'reportingPerson.user',
            'reportingPerson.designation',
            'hod.user',
            'subordinates.user',
            'leaveBalances.leaveType',
            'employeeAllowances.allowanceType',
            'appraisals.cycle'
        ])->findOrFail($id);

        $user = auth()->user();
        $activeEmp = $user ? Employee::where('user_id', $user->id)->first() : null;
        $role = session('current_role', $activeEmp->system_role ?? 'Employee');
        $isAdminOrHr = in_array($role, ['HR Lead', 'Super (Admin)', 'Super Admin']);
        $isSelf = $activeEmp && $activeEmp->id === $employee->id;
        $isManagerOfDept = in_array($role, ['Manager (Team Approvals)', 'HOD / Manager']) && $activeEmp && $activeEmp->department_id === $employee->department_id;

        if (!$isAdminOrHr && !$isSelf && !$isManagerOfDept) {
            abort(403, 'Unauthorized to view this employee profile.');
        }

        $showCompensation = is_compensation_enabled() && ($isAdminOrHr || $isSelf);

        return view('employee::show', compact('employee', 'showCompensation'));
    }

    public function edit($id)
    {
        $this->authorizeAdminOrHr();

        $employee = Employee::with([
            'user', 
            'department', 
            'designation', 
            'reportingPerson.user',
            'reportingPerson.designation',
            'leaveBalances.leaveType',
            'employeeAllowances.allowanceType'
        ])->findOrFail($id);

        $departments = Department::all();
        $designations = Designation::all();
        $reportingPersons = Employee::with(['user', 'designation', 'department'])->where('id', '!=', $id)->get();
        $allowanceTypes = \Modules\Payroll\Models\AllowanceType::where('status', 'Active')->orderBy('name')->get();
        $showCompensation = is_compensation_enabled();

        return view('employee::edit', compact('employee', 'departments', 'designations', 'reportingPersons', 'allowanceTypes', 'showCompensation'));
    }

    public function update(Request $request, $id)
    {
        $this->authorizeAdminOrHr();

        $employee = Employee::with('user')->findOrFail($id);
        $oldJoinedDate = $employee->joined_date ? \Carbon\Carbon::parse($employee->joined_date)->toDateString() : null;

        $request->validate([
            'full_name' => 'required|string|max:255',
            'username' => ['required', 'string', 'max:100', Rule::unique('users', 'username')->ignore($employee->user_id)],
            'company_email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($employee->user_id)],
            'personal_email' => 'nullable|email|max:255',
            'email' => ['nullable', 'email', Rule::unique('users', 'email')->ignore($employee->user_id)],
            'employee_id_number' => ['required', 'string', 'max:100', Rule::unique('employees', 'employee_id_number')->ignore($employee->id)],
            'department_id' => 'required|exists:departments,id',
            'designation_id' => 'required',
            'custom_designation' => 'nullable|string|max:255',
            'profile_picture_file' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:2048',
            'password' => 'nullable|string|min:6|confirmed',
            'residential_address' => 'nullable|string|max:1000',
        ]);

        $resolvedHodId = $request->hod_id;
        if (!$resolvedHodId && $request->department_id) {
            $dept = Department::find($request->department_id);
            if ($dept && $dept->hod_name) {
                $resolvedHodId = Employee::whereHas('user', fn ($q) => $q->where('name', $dept->hod_name))->value('id');
            }
            if (!$resolvedHodId) {
                $resolvedHodId = Employee::where('department_id', $request->department_id)->whereNotNull('hod_id')->value('hod_id');
            }
        }

        $designationId = $this->resolveDesignationId($request);
        $primaryEmail = $request->company_email ?: ($request->email ?: $request->personal_email);

        DB::transaction(function () use ($request, $employee, $designationId, $primaryEmail) {
            // Update User record
            if ($employee->user) {
                $userData = [
                    'name' => $request->full_name,
                    'username' => $request->username,
                    'email' => $primaryEmail ?: $employee->user->email,
                ];
                if ($request->filled('password')) {
                    $userData['password'] = Hash::make($request->password);
                }
                $employee->user->update($userData);
            }

            // File upload fallback
            $profilePicture = $request->profile_picture ?? $employee->profile_picture;
            if ($request->hasFile('profile_picture_file')) {
                $path = $request->file('profile_picture_file')->store('employees', 'public');
                $profilePicture = Storage::url($path);
            }

            $ecName = trim($request->input('emergency_contact_name', ''));
            $ecPhone = trim($request->input('emergency_contact_phone', ''));
            $emergencyContact = ($ecName || $ecPhone)
                ? (($ecName && $ecPhone) ? "{$ecName} - {$ecPhone}" : ($ecName ?: $ecPhone))
                : $request->emergency_contact;

            // Update Employee Profile
            $employee->update([
                'title' => null,
                'gender' => $request->gender,
                'personal_email' => $request->personal_email,
                'company_email' => $request->company_email ?: ($primaryEmail ?: $employee->company_email),
                'profile_picture' => $profilePicture,
                'date_of_birth' => $request->date_of_birth ?? $request->dob ?? $employee->date_of_birth,
                'nic_passport' => $request->nic_passport,
                'phone_number' => $request->phone_number,
                'residential_address' => $request->residential_address,
                'emergency_contact' => $emergencyContact,

                'employee_id_number' => $request->employee_id_number,
                'department_id' => $request->department_id,
                'designation_id' => $designationId,
                'system_role' => $request->system_role ?? $request->role ?? $employee->system_role,
                'reporting_person_id' => $request->reporting_person_id,
                'hod_id' => $request->hod_id ?? $employee->hod_id,
                'joined_date' => $request->joined_date,
                'epf_registration_no' => $request->epf_registration_no ?? $request->epf_number ?? $employee->epf_registration_no,
                'etf_registration_no' => $request->etf_registration_no ?? $request->etf_number ?? $employee->etf_registration_no,
                'job_category' => $request->job_category ?? $request->employment_status ?? ($employee->job_category ?? 'Full Time'),
                'staff_category' => $request->staff_category ?? $request->job_category ?? ($employee->staff_category ?? 'Executive'),
                'cost_classification' => $request->cost_classification ?? $request->cost_center ?? ($employee->cost_classification ?? 'Direct'),
                'payment_method' => $request->payment_method ?? ($employee->payment_method ?? 'Bank Transfer'),

                'increment_amount' => $request->increment_amount ?? 0,
                'promotion_designation' => $request->promotion_designation,
                'promotion_date' => $request->promotion_date,

                'basic_salary' => $request->has('basic_salary') ? ($request->basic_salary ?? 0) : 0,
                'increments_basic' => $request->has('increments_basic') ? ($request->increments_basic ?? 0) : 0,
                'budget_allowance' => $request->has('budget_allowance') ? ($request->budget_allowance ?? 0) : 0,
                'travelling_allowance' => $request->has('travelling_allowance') ? ($request->travelling_allowance ?? 0) : 0,
                'cost_of_living_allowance' => $request->has('cost_of_living_allowance') ? ($request->cost_of_living_allowance ?? 0) : 0,
                'increments_allowance' => $request->has('increments_allowance') ? ($request->increments_allowance ?? 0) : 0,
                'fixed_allowance' => $request->has('fixed_allowance') ? ($request->fixed_allowance ?? 0) : 0,
                'other_allowance' => $request->has('other_allowance') ? ($request->other_allowance ?? 0) : 0,
                'apit_tax' => $request->has('apit_tax') ? ($request->apit_tax ?? 0) : 0,

                'bank_name' => $request->bank_name,
                'bank_branch' => $request->bank_branch,
                'branch_code' => $request->branch_code,
                'account_number' => $request->account_number ?? $request->bank_account_number,
                'account_holder_name' => $request->account_holder_name,

                'higher_education' => $this->formatEducationInput($request->higher_education),
                'working_experience' => $this->formatExperienceInput($request->working_experience ?? $request->professional_qualifications),
                'professional_qualifications' => $this->formatExperienceInput($request->working_experience ?? $request->professional_qualifications),
            ]);

            // Update Leave Balances if passed in request
            if ($request->has('leave_balances') && is_array($request->leave_balances)) {
                foreach ($request->leave_balances as $balanceId => $data) {
                    $balance = EmployeeLeaveBalance::where('employee_id', $employee->id)->find($balanceId);
                    if ($balance) {
                        $allocated = isset($data['allocated']) ? (float)$data['allocated'] : $balance->allocated;
                        $used = isset($data['used']) ? (float)$data['used'] : $balance->used;
                        $balance->update([
                            'allocated' => $allocated,
                            'used' => $used,
                        ]);
                    }
                }
            }

            // Sync dynamic allowances
            if ($request->has('allowances')) {
                \Modules\Payroll\Models\EmployeeAllowance::where('employee_id', $employee->id)->delete();
                if (is_array($request->allowances)) {
                    foreach ($request->allowances as $item) {
                        if (!empty($item['allowance_type_id']) && (float)($item['amount'] ?? 0) > 0) {
                            \Modules\Payroll\Models\EmployeeAllowance::create([
                                'employee_id' => $employee->id,
                                'allowance_type_id' => $item['allowance_type_id'],
                                'amount' => (float)$item['amount'],
                            ]);
                        }
                    }
                }
            }
        });

        $newJoinedDate = $employee->fresh()->joined_date ? \Carbon\Carbon::parse($employee->fresh()->joined_date)->toDateString() : null;

        if ($newJoinedDate !== $oldJoinedDate) {
            $year = now()->year;
            $policy = app(\Modules\Leave\Services\LeavePolicyService::class);
            $freshEmp = $employee->fresh();
            $codeMap = [
                'ANNUAL' => $policy->calculateAnnualLeaveQuota($freshEmp, $year),
                'CASUAL' => $policy->calculateCasualLeaveQuota($freshEmp, $year),
                'MEDICAL' => $policy->calculateMedicalLeaveQuota($freshEmp, $year),
            ];
            foreach ($codeMap as $code => $quota) {
                $ltId = \Modules\Leave\Models\LeaveType::where('code', $code)->value('id');
                if ($ltId) {
                    \Modules\Leave\Models\EmployeeLeaveBalance::updateOrCreate(
                        ['employee_id' => $employee->id, 'leave_type_id' => $ltId, 'year' => $year],
                        ['allocated' => $quota]
                    );
                }
            }
        } elseif ($request->has('leave_quotas') && is_array($request->input('leave_quotas'))) {
            $year = now()->year;
            $carriedForwardInput = $request->input('leave_carried_forward', []);
            $annualTypeId = \Modules\Leave\Models\LeaveType::where('code', 'ANNUAL')->value('id');

            foreach ($request->input('leave_quotas') as $leaveTypeId => $days) {
                if ($days === null || $days === '') {
                    continue;
                }
                $cf = ((int) $leaveTypeId === (int) $annualTypeId)
                    ? min(5.0, max(0.0, (float) ($carriedForwardInput[$leaveTypeId] ?? 0)))
                    : 0.0;

                \Modules\Leave\Models\EmployeeLeaveBalance::updateOrCreate(
                    [
                        'employee_id' => $employee->id,
                        'leave_type_id' => (int) $leaveTypeId,
                        'year' => $year,
                    ],
                    [
                        'allocated' => max(0, (float) $days),
                        'carried_forward' => $cf,
                    ]
                );
            }
        }

        return redirect()->route('employee.edit', $employee->id)->with('success', 'Employee profile updated successfully!');
    }

    /**
     * Mark an employee as resigned: they keep every record (attendance, leave, payroll,
     * appraisals) but can no longer sign in and drop out of the everyday lists.
     */
    public function resign(Request $request, $id)
    {
        $this->authorizeAdminOrHr();
        $employee = Employee::with('user')->findOrFail($id);

        $data = $request->validate([
            'resigned_on' => ['required', 'date'],
            'resignation_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($employee->user_id && $employee->user_id === auth()->id()) {
            return back()->with('error', 'You cannot deactivate your own account.');
        }

        $employee->forceFill([
            'employment_status' => 'resigned',
            'resigned_on' => $data['resigned_on'],
            'resignation_reason' => $data['resignation_reason'] ?? null,
            'deactivated_by' => auth()->id(),
        ])->save();

        return redirect()->route('employee.show', $employee->id)
            ->with('success', ($employee->user->name ?? 'The employee') . ' was marked as resigned. Their records are kept and they can no longer sign in.');
    }

    public function reactivate($id)
    {
        $this->authorizeAdminOrHr();
        $employee = Employee::with('user')->findOrFail($id);

        $employee->forceFill([
            'employment_status' => 'active',
            'resigned_on' => null,
            'resignation_reason' => null,
            'deactivated_by' => null,
        ])->save();

        return redirect()->route('employee.show', $employee->id)
            ->with('success', ($employee->user->name ?? 'The employee') . ' was reactivated and can sign in again.');
    }

    public function destroy($id)
    {
        $this->authorizeAdminOrHr();

        $employee = Employee::findOrFail($id);

        DB::transaction(function () use ($employee) {
            $user = $employee->user;
            $employee->delete();
            if ($user) {
                $user->delete();
            }
        });

        return redirect()->route('employee.index')->with('success', 'Employee profile and associated user account deleted successfully!');
    }

    private function resolveDesignationId(Request $request): int
    {
        $custom = trim($request->input('custom_designation', ''));
        if ($request->input('designation_id') === 'custom' || !empty($custom)) {
            if (!empty($custom)) {
                $desig = Designation::firstOrCreate(
                    ['name' => $custom],
                    ['department_id' => $request->department_id]
                );
                return $desig->id;
            }
        }

        if (is_numeric($request->designation_id)) {
            $existing = Designation::find($request->designation_id);
            if ($existing) return $existing->id;
        }

        return Designation::firstOrCreate(['name' => 'Staff'], ['department_id' => $request->department_id])->id;
    }
}
