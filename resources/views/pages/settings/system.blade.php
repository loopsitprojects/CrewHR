<div class="space-y-6"
     x-data="{
         saving: false,
         toastMsg: '',
         toastType: 'success',
         toggleSetting(key, enabled) {
             this.saving = true;
             fetch('{{ route('settings.module.toggle') }}', {
                 method: 'POST',
                 headers: {
                     'Content-Type': 'application/json',
                     'X-CSRF-TOKEN': '{{ csrf_token() }}',
                     'Accept': 'application/json'
                 },
                 body: JSON.stringify({ module: key, enabled: enabled })
             })
             .then(r => r.json())
             .then(data => {
                 this.saving = false;
                 if (data.success) {
                     this.toastType = 'success';
                     this.toastMsg = data.message || 'Setting updated successfully.';
                     // Instantly update sidebar link visibility without requiring page refresh
                     const navLink = document.querySelector(`[data-settings-nav='${key}']`);
                     if (navLink) {
                         navLink.style.display = enabled ? '' : 'none';
                     }
                     // The Performance section lives in the sidebar and menus, so reload to show or hide it everywhere.
                     if (key === 'performance_module') {
                         setTimeout(() => window.location.reload(), 900);
                     }
                 } else {
                     this.toastType = 'error';
                     this.toastMsg = data.message || 'Failed to update setting.';
                 }
                 setTimeout(() => { this.toastMsg = ''; }, 3000);
             })
             .catch(err => {
                 this.saving = false;
                 this.toastType = 'error';
                 this.toastMsg = 'Network error while updating setting.';
                 setTimeout(() => { this.toastMsg = ''; }, 3000);
             });
         }
     }">

    <!-- Live Status Toast Banner -->
    <div x-show="toastMsg" x-cloak x-transition class="p-3.5 rounded-xl text-xs font-bold flex items-center justify-between shadow-sm"
         :class="toastType === 'success' ? 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-800 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800' : 'bg-rose-50 dark:bg-rose-950/60 text-rose-800 dark:text-rose-300 border border-rose-200 dark:border-rose-800'">
        <div class="flex items-center gap-2">
            <i class="ph text-base" :class="toastType === 'success' ? 'ph-check-circle text-emerald-600 dark:text-emerald-400' : 'ph-warning-circle text-rose-600 dark:text-rose-400'"></i>
            <span x-text="toastMsg"></span>
        </div>
        <button type="button" @click="toastMsg = ''" class="hover:opacity-75 cursor-pointer"><i class="ph ph-x text-sm"></i></button>
    </div>



    @php
        $isSuperAdminUser = in_array(session('current_role', auth()->user()?->employee?->system_role ?? 'Employee'), ['Super (Admin)', 'Super Admin']);
        $featureSwitches = [
            [
                'key' => 'google_login',
                'name' => 'Sign in with Google',
                'desc' => 'Show the "Sign in with Google" button on the login page. When off, the Google sign-in links stop working too.',
                'icon' => 'ph-google-logo',
                'color' => 'blue',
                'enabled' => is_google_login_enabled(),
            ],
            [
                'key' => 'performance_module',
                'name' => 'Performance & Appraisal',
                'desc' => 'Show the Performance section (appraisals, templates, change requests, analytics) to everyone. When off, its pages are closed.',
                'icon' => 'ph-award',
                'color' => 'orange',
                'enabled' => is_performance_enabled(),
            ],
            [
                'key' => 'late_policy',
                'name' => 'Late Attendance policy',
                'desc' => 'Mark days by the first fingerprint: on time by 9:30, a late mark until 10:30, a half day after. Approved short leave, duty leave and night-shift concessions cancel the late mark. When off, the old late rules apply.',
                'icon' => 'ph-alarm',
                'color' => 'amber',
                'enabled' => is_late_policy_enabled(),
            ],
            [
                'key' => 'late_auto_deduct',
                'name' => 'Automatic late-mark deductions',
                'desc' => 'When a month ends, take its late-mark deductions from short, casual and no-pay leave without HR pressing Apply. A Super Admin can revert any of them on the Late Marks page. When off, HR applies each month by hand.',
                'icon' => 'ph-lightning',
                'color' => 'rose',
                'enabled' => is_late_auto_deduct_enabled(),
            ],
        ];
    @endphp

    @if($isSuperAdminUser)
    <!-- 1. Super Admin Feature Switches -->
    <div class="bg-white dark:bg-[#152038] rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-sm space-y-5">
        <div class="flex items-center justify-between gap-3 border-b border-slate-100 dark:border-slate-800 pb-3">
            <div class="flex items-center gap-2.5 min-w-0">
                <div class="w-8 h-8 rounded-xl bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400 flex items-center justify-center border border-blue-100 dark:border-blue-900/60 shrink-0">
                    <i class="ph ph-sliders-horizontal text-lg"></i>
                </div>
                <div class="min-w-0">
                    <h2 class="text-sm font-black text-slate-900 dark:text-white">Feature Switches</h2>
                    <p class="text-[11px] font-semibold text-slate-400">Turn sign-in options and whole sections on or off for everyone. Only Super Admins can see and change these.</p>
                </div>
            </div>
            <span class="hidden sm:inline-block shrink-0 bg-blue-50 dark:bg-blue-950/60 text-blue-700 dark:text-blue-300 text-[10px] font-extrabold px-2.5 py-1 rounded-full border border-blue-200/60 dark:border-blue-900/60">Super Admin</span>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
            @foreach($featureSwitches as $feature)
                <div class="p-4 rounded-xl border border-slate-200/90 dark:border-slate-800 bg-slate-50/50 dark:bg-[#101726]/60 flex items-start justify-between gap-3">
                    <div class="flex items-start gap-3 min-w-0">
                        <div class="w-9 h-9 rounded-xl bg-{{ $feature['color'] }}-50 dark:bg-{{ $feature['color'] }}-950/60 text-{{ $feature['color'] }}-600 dark:text-{{ $feature['color'] }}-400 flex items-center justify-center shrink-0">
                            <i class="ph {{ $feature['icon'] }} text-lg"></i>
                        </div>
                        <div class="space-y-1 min-w-0">
                            <h4 class="text-xs font-black text-slate-900 dark:text-white">{{ $feature['name'] }}</h4>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 font-medium leading-relaxed">{{ $feature['desc'] }}</p>
                        </div>
                    </div>
                    <div class="shrink-0 pt-0.5">
                        <label class="relative inline-flex items-center cursor-pointer"
                               x-data="{ isChecked: {{ $feature['enabled'] ? 'true' : 'false' }} }">
                            <input type="checkbox" value="1"
                                   aria-label="{{ $feature['name'] }}"
                                   {{ $feature['enabled'] ? 'checked' : '' }}
                                   @change="isChecked = $el.checked; toggleSetting('{{ $feature['key'] }}', $el.checked)"
                                   class="sr-only">
                            <div class="w-11 h-6 rounded-full transition-colors duration-200 relative p-0.5 shadow-inner cursor-pointer"
                                 :class="isChecked ? 'bg-blue-600' : 'bg-slate-300 dark:bg-slate-700'">
                                <div class="w-5 h-5 bg-white rounded-full transition-transform duration-200 shadow-xs"
                                     :class="isChecked ? 'translate-x-5' : 'translate-x-0'"></div>
                            </div>
                        </label>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    @endif

    <!-- 2. Settings Modules & Navigation Switcher -->
    <div class="bg-white dark:bg-[#152038] rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-sm space-y-5">
        <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center border border-indigo-100 dark:border-indigo-900/60">
                    <i class="ph ph-toggle-left text-lg"></i>
                </div>
                <div>
                    <h2 class="text-sm font-black text-slate-900 dark:text-white">Settings Modules & Navigation Visibility</h2>
                    <p class="text-[11px] font-semibold text-slate-400">Switch on or off individual settings modules. Switched-off modules are hidden from sidebar navigation and direct administrative menus.</p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <span x-show="saving" x-cloak class="text-[11px] font-bold text-blue-600 dark:text-blue-400 flex items-center gap-1">
                    <i class="ph ph-circle-notch animate-spin text-sm"></i> Saving...
                </span>
                <span class="bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 text-[10px] font-extrabold px-2.5 py-1 rounded-full border border-indigo-200/60 dark:border-indigo-900/60">Module Switcher</span>
            </div>
        </div>

        <!-- Grid of 8 Modules -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
            @php
                $settingsModules = [
                    [
                        'key' => 'organization',
                        'name' => 'Organization & System',
                        'desc' => 'Company profile, branding logos, departments structure, and core diagnostics',
                        'icon' => 'ph-buildings',
                        'color' => 'blue',
                        'is_core' => true,
                        'enabled' => true,
                    ],
                    [
                        'key' => 'leave',
                        'name' => 'Leave Management',
                        'desc' => 'Annual, casual, medical, short leave quotas, calendar holidays & leave rules',
                        'icon' => 'ph-calendar-check',
                        'color' => 'emerald',
                        'is_core' => false,
                        'enabled' => is_settings_module_enabled('leave'),
                    ],
                    [
                        'key' => 'roles',
                        'name' => 'Roles & Access Control',
                        'desc' => 'System access roles, permission matrices, and security policy overrides',
                        'icon' => 'ph-shield-check',
                        'color' => 'purple',
                        'is_core' => false,
                        'enabled' => is_settings_module_enabled('roles'),
                    ],
                    [
                        'key' => 'attendance',
                        'name' => 'Attendance & Shifts',
                        'desc' => 'Shift schedules, grace periods, OT rate multipliers & standard work hours',
                        'icon' => 'ph-clock-countdown',
                        'color' => 'cyan',
                        'is_core' => false,
                        'enabled' => is_settings_module_enabled('attendance'),
                    ],
                    [
                        'key' => 'payroll',
                        'name' => 'Payroll & Tax',
                        'desc' => 'Sri Lanka statutory EPF/ETF contributions, APIT tax brackets & cutoff days',
                        'icon' => 'ph-money',
                        'color' => 'amber',
                        'is_core' => false,
                        'enabled' => is_settings_module_enabled('payroll'),
                    ],
                    [
                        'key' => 'recruitment',
                        'name' => 'Recruitment & ATS',
                        'desc' => 'Candidate hiring pipelines, portal job posts & interview feedback deadlines',
                        'icon' => 'ph-briefcase',
                        'color' => 'pink',
                        'is_core' => false,
                        'enabled' => is_settings_module_enabled('recruitment'),
                    ],
                    [
                        'key' => 'performance',
                        'name' => 'Performance & Appraisal',
                        'desc' => 'Evaluation appraisal cycles, KPI templates, rating scales & increment policies',
                        'icon' => 'ph-award',
                        'color' => 'orange',
                        'is_core' => false,
                        'enabled' => is_settings_module_enabled('performance'),
                    ],
                    [
                        'key' => 'profile',
                        'name' => 'My Account & Security',
                        'desc' => 'Personal user credentials, staff avatar, password reset & profile information',
                        'icon' => 'ph-user-gear',
                        'color' => 'rose',
                        'is_core' => false,
                        'enabled' => is_settings_module_enabled('profile'),
                    ],
                ];
            @endphp

            @foreach($settingsModules as $mod)
                <div class="p-4 rounded-xl border border-slate-200/90 dark:border-slate-800 bg-slate-50/50 dark:bg-[#101726]/60 flex items-start justify-between gap-3 transition-all hover:border-slate-300 dark:hover:border-slate-700">
                    <div class="flex items-start gap-3 min-w-0">
                        <div class="w-9 h-9 rounded-xl bg-{{ $mod['color'] }}-50 dark:bg-{{ $mod['color'] }}-950/60 text-{{ $mod['color'] }}-600 dark:text-{{ $mod['color'] }}-400 flex items-center justify-center shrink-0 border border-{{ $mod['color'] }}-100 dark:border-{{ $mod['color'] }}-900/60 shadow-2xs mt-0.5">
                            <i class="ph {{ $mod['icon'] }} text-lg"></i>
                        </div>
                        <div class="space-y-1 min-w-0">
                            <div class="flex items-center gap-2">
                                <h4 class="text-xs font-black text-slate-900 dark:text-white truncate">{{ $mod['name'] }}</h4>
                                @if($mod['is_core'])
                                    <span class="text-[9px] font-black px-1.5 py-0.2 rounded-full bg-blue-100 dark:bg-blue-950 text-blue-800 dark:text-blue-300 border border-blue-200 dark:border-blue-800 shrink-0">Core Engine</span>
                                @endif
                            </div>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 font-medium leading-relaxed">{{ $mod['desc'] }}</p>
                        </div>
                    </div>

                    <div class="shrink-0 pt-0.5">
                        @if($mod['is_core'])
                            <div class="flex items-center gap-1.5 opacity-60 cursor-not-allowed" title="Core module cannot be switched off">
                                <div class="w-11 h-6 bg-blue-600 rounded-full relative p-0.5">
                                    <div class="w-5 h-5 bg-white rounded-full translate-x-5 shadow-xs"></div>
                                </div>
                            </div>
                        @else
                            <label class="relative inline-flex items-center cursor-pointer"
                                   x-data="{ isChecked: {{ $mod['enabled'] ? 'true' : 'false' }} }">
                                <input type="checkbox" 
                                       name="settings_module_{{ $mod['key'] }}" 
                                       value="1" 
                                       {{ $mod['enabled'] ? 'checked' : '' }}
                                       @change="isChecked = $el.checked; toggleSetting('{{ $mod['key'] }}', $el.checked)"
                                       class="sr-only">
                                <div class="w-11 h-6 rounded-full transition-colors duration-200 relative p-0.5 shadow-inner cursor-pointer"
                                     :class="isChecked ? 'bg-blue-600' : 'bg-slate-300 dark:bg-slate-700'">
                                    <div class="w-5 h-5 bg-white rounded-full transition-transform duration-200 shadow-xs"
                                         :class="isChecked ? 'translate-x-5' : 'translate-x-0'"></div>
                                </div>
                            </label>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <!-- 2. Cache Flush & Maintenance Tools -->
    <div class="bg-white dark:bg-[#152038] rounded-2xl border border-slate-200/80 dark:border-slate-800 p-6 shadow-sm space-y-4">
        <div class="flex items-center gap-2 border-b border-slate-100 dark:border-slate-800 pb-3">
            <i class="ph ph-broom text-rose-600 dark:text-rose-400 text-lg"></i>
            <h2 class="text-sm font-black text-slate-900 dark:text-white">Maintenance Operations & Cache Engine</h2>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="p-4 rounded-xl bg-rose-50/50 dark:bg-rose-950/30 border border-rose-100 dark:border-rose-900/40 space-y-2">
                <h3 class="text-xs font-black text-rose-900 dark:text-rose-300 flex items-center gap-1.5">
                    <i class="ph ph-arrows-clockwise text-rose-600"></i> Clear Application & Template Cache
                </h3>
                <p class="text-[11px] text-rose-700 dark:text-rose-400 font-semibold">
                    Flushes Laravel compiled Blade views, configuration caches, and application state memory.
                </p>
                <form action="{{ route('settings.cache.clear') }}" method="POST" onsubmit="return confirm('Flush application and template cache now?')">
                    @csrf
                    <button type="submit" class="bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold px-4 py-2 rounded-lg flex items-center gap-1.5 shadow-sm transition-all cursor-pointer">
                        <i class="ph ph-trash text-sm"></i>
                        <span>Flush System Cache</span>
                    </button>
                </form>
            </div>

            <!-- Diagnostics Summary -->
            <div class="p-4 rounded-xl bg-slate-50 dark:bg-[#1e2d4d] border border-slate-200 dark:border-slate-700 space-y-2 text-xs font-semibold">
                <h3 class="font-black text-slate-900 dark:text-white">System Diagnostics</h3>
                <div class="space-y-1 text-[11px] text-slate-600 dark:text-slate-400">
                    <div class="flex justify-between"><span>PHP Version:</span> <span class="font-mono font-bold text-slate-900 dark:text-white">{{ phpversion() }}</span></div>
                    <div class="flex justify-between"><span>Laravel Framework:</span> <span class="font-mono font-bold text-slate-900 dark:text-white">{{ app()->version() }}</span></div>
                    <div class="flex justify-between"><span>Database:</span> <span class="font-mono font-bold text-slate-900 dark:text-white">{{ config('database.default') }}</span></div>
                    <div class="flex justify-between"><span>App Environment:</span> <span class="font-mono font-bold text-slate-900 dark:text-white">{{ app()->environment() }}</span></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Integration & Link Activity -->
    @if(isset($integrationStatus))
    <div class="bg-white dark:bg-[#1a2234] rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-[#1e2d4d]/50 flex items-center justify-between">
            <div class="flex items-center gap-2.5">
                <i class="ph-duotone ph-plugs-connected text-xl text-blue-600"></i>
                <div>
                    <h2 class="text-sm font-black text-slate-900 dark:text-white">Integration & Link Activity</h2>
                    <p class="text-[11px] font-medium text-slate-500">Live connection status for Biometrics Webhook and Lieu Leave Engine.</p>
                </div>
            </div>
        </div>
        <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
            <!-- Biometrics Webhook -->
            <div class="p-4 rounded-xl bg-slate-50 dark:bg-[#1e2d4d] border border-slate-200 dark:border-slate-700 space-y-2.5 text-xs">
                <div class="flex items-center justify-between">
                    <span class="font-black text-slate-900 dark:text-white">Biometrics Attendance Webhook</span>
                    @if($integrationStatus['biometric']['connected'])
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-700">Connected</span>
                    @else
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-700">Idle / No Recent Ping</span>
                    @endif
                </div>
                <div class="space-y-1 text-[11px] text-slate-600 dark:text-slate-400">
                    <div class="flex justify-between"><span>Endpoint:</span> <span class="font-mono font-bold text-slate-800 dark:text-slate-200">/api/attendance-webhook</span></div>
                    <div class="flex justify-between"><span>Last Activity:</span> <span class="font-bold text-slate-800 dark:text-slate-200">{{ $integrationStatus['biometric']['last_ping'] }}</span></div>
                    <div class="flex justify-between"><span>Latest Attendance Date:</span> <span class="font-mono font-bold text-slate-800 dark:text-slate-200">{{ $integrationStatus['biometric']['latest_record_date'] }}</span></div>
                    <div class="flex justify-between"><span>Total Synced Records:</span> <span class="font-mono font-bold text-slate-800 dark:text-slate-200">{{ $integrationStatus['biometric']['total_records'] }}</span></div>
                </div>
            </div>

            <!-- Lieu Leave System -->
            <div class="p-4 rounded-xl bg-slate-50 dark:bg-[#1e2d4d] border border-slate-200 dark:border-slate-700 space-y-2.5 text-xs">
                <div class="flex items-center justify-between">
                    <span class="font-black text-slate-900 dark:text-white">Lieu Leave System (Internal)</span>
                    @if($integrationStatus['lieu']['active'])
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-700">Active</span>
                    @else
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-200 text-slate-600">Disabled</span>
                    @endif
                </div>
                <div class="space-y-1 text-[11px] text-slate-600 dark:text-slate-400">
                    <div class="flex justify-between"><span>Mode:</span> <span class="font-bold text-slate-800 dark:text-slate-200">Internal Workflow</span></div>
                    <div class="flex justify-between"><span>Last Claim Activity:</span> <span class="font-bold text-slate-800 dark:text-slate-200">{{ $integrationStatus['lieu']['last_activity'] }}</span></div>
                    <div class="flex justify-between"><span>Pending / Approved:</span> <span class="font-mono font-bold text-slate-800 dark:text-slate-200">{{ $integrationStatus['lieu']['pending_claims'] }} / {{ $integrationStatus['lieu']['approved_claims'] }}</span></div>
                    <div class="flex justify-between"><span>Total Claims:</span> <span class="font-mono font-bold text-slate-800 dark:text-slate-200">{{ $integrationStatus['lieu']['total_claims'] }}</span></div>
                </div>
            </div>
        </div>
    </div>
    @endif
</div>
