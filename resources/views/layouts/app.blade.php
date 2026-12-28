<!DOCTYPE html>
<html lang="en" class="h-full bg-[#EEF2F6] dark:bg-[#070B14] overflow-hidden">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title ?? 'Loops HR - Enterprise Portal' }}</title>

    <script>
        if (localStorage.getItem('theme') === 'dark') {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    </script>

    <!-- Favicon & Icons -->
    <link rel="icon" type="image/x-icon" href="{{ app_icon() }}">
    <link rel="icon" type="image/png" href="{{ app_icon() }}">
    @include('partials.pwa-head')

    <!-- Google Fonts: Plus Jakarta Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Tailwind CSS -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <!-- Lucide Icons -->
    <script src="https://unpkg.com/lucide@latest"></script>

    <!-- Phosphor Icons -->
    <script src="https://unpkg.com/@phosphor-icons/web"></script>

    <!-- Canvas Confetti for Celebrations -->
    <script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1.9.3/dist/confetti.browser.min.js"></script>

    <style>
        body { 
            font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", "SF Pro Display", "Plus Jakarta Sans", system-ui, sans-serif;
            letter-spacing: -0.012em;
        }
        [x-cloak] { display: none !important; }
        .tabular-nums { font-variant-numeric: tabular-nums; }
    </style>
    <!-- Speculation Rules API: Instantly prefetch/prerender internal links for zero-latency page transitions -->
    <script type="speculationrules">
    {
      "prefetch": [
        {
          "source": "document",
          "where": {
            "and": [
              { "href_matches": "/*" },
              { "not": { "href_matches": ["*/logout*", "*/delete*", "*/destroy*", "*/action*", "*/export*", "*/download*"] } }
            ]
          },
          "eagerness": "moderate"
        }
      ]
    }
    </script>
</head>
<body class="h-dvh overflow-hidden pl-[env(safe-area-inset-left)] pr-[env(safe-area-inset-right)] antialiased text-slate-800 bg-[#EEF2F6] dark:bg-[#070B14] dark:text-slate-100 transition-colors duration-200"
      x-data="{ 
          role: '{{ session('current_role', 'Super (Admin)') }}', 
          theme: localStorage.getItem('theme') || 'light',
          desktopCollapsed: localStorage.getItem('sidebarCollapsed') === 'true',
          isMobile: window.innerWidth < 1024,
          mobileNavOpen: false,
          // Phones and tablets always get the full-width drawer, never the icon-only rail.
          get sidebarCollapsed() { return this.isMobile ? false : this.desktopCollapsed; },
          onResize() {
              const mobile = window.innerWidth < 1024;
              if (mobile !== this.isMobile) {
                  this.isMobile = mobile;
                  this.mobileNavOpen = false;
                  this.$nextTick(() => { if (window.lucide) lucide.createIcons(); });
              }
          },
          activeContext: '{{ request()->routeIs('dashboard', 'leave.*', 'my-leaves.*', 'attendance.*', 'approvals.index', 'analytics.index') ? 'leave' : (request()->routeIs('appraisal.*') ? 'appraisal' : (request()->routeIs('employee.*', 'departments.*', 'designations.*', 'settings.department.*', 'payroll.*', 'recruitment.*') ? 'employees' : 'none')) }}',
          openModules: {
              leave: {{ request()->routeIs('dashboard', 'leave.*', 'my-leaves.*', 'my-usage-records.*', 'attendance.*', 'approvals.index', 'analytics.index') ? 'true' : 'false' }},
              employees: {{ request()->routeIs('employee.*', 'departments.*', 'designations.*', 'settings.department.*') ? 'true' : 'false' }},
              payroll: {{ request()->routeIs('payroll.*') ? 'true' : 'false' }},
              recruitment: {{ request()->routeIs('recruitment.*') ? 'true' : 'false' }},
              performance: {{ request()->routeIs('appraisal.*') ? 'true' : 'false' }},
              settings: {{ request()->routeIs('settings.*') && !request()->routeIs('settings.department.*') ? 'true' : 'false' }}
          },
          toggleModule(modKey) {
              this.openModules[modKey] = !this.openModules[modKey];
              this.$nextTick(() => { if (window.lucide) lucide.createIcons(); });
          },
          toggleTheme() {
              this.theme = this.theme === 'light' ? 'dark' : 'light';
              localStorage.setItem('theme', this.theme);
              if (this.theme === 'dark') {
                  document.documentElement.classList.add('dark');
              } else {
                  document.documentElement.classList.remove('dark');
              }
              this.$nextTick(() => { if (window.lucide) lucide.createIcons(); });
          },
          toggleSidebar() {
              if (this.isMobile) {
                  this.mobileNavOpen = !this.mobileNavOpen;
                  this.$nextTick(() => { if (window.lucide) lucide.createIcons(); });
                  return;
              }
              this.desktopCollapsed = !this.desktopCollapsed;
              localStorage.setItem('sidebarCollapsed', this.desktopCollapsed);
              this.$nextTick(() => { if (window.lucide) lucide.createIcons(); });
          }
      }"
      x-init="if (theme === 'dark') document.documentElement.classList.add('dark'); else document.documentElement.classList.remove('dark');"
      @resize.window.debounce.150ms="onResize()"
      @keydown.escape.window="mobileNavOpen = false">
@include('partials.pwa-splash')

<div class="h-dvh flex overflow-hidden">

    <!-- Mobile drawer backdrop -->
    <div x-show="isMobile && mobileNavOpen" x-cloak
         x-transition.opacity.duration.200ms
         @click="mobileNavOpen = false"
         class="fixed inset-0 z-40 bg-slate-950/60 backdrop-blur-xs lg:hidden"
         aria-hidden="true"></div>

    <!-- Collapsible Sidebar with Lucide Icons (Dual Theme: Light & Dark Mode Support) -->
    <aside :class="[sidebarCollapsed ? 'lg:w-16' : 'lg:w-64', mobileNavOpen ? 'max-lg:!translate-x-0' : '']"
           @click="if (isMobile && $event.target.closest('a[href]')) mobileNavOpen = false"
           class="fixed inset-y-0 left-0 z-50 w-72 max-w-[85vw] max-lg:-translate-x-full lg:static lg:z-20 lg:max-w-none bg-[#0b132b] dark:bg-[#070e1b] border-r border-slate-800/80 flex flex-col justify-between h-dvh lg:h-screen pb-[env(safe-area-inset-bottom)] shrink-0 shadow-2xl transition-all duration-300 ease-in-out">
        <div class="flex-1 flex flex-col min-h-0 overflow-y-auto">
            <!-- Sidebar Brand Header (Logo Click Navigates to Home Dashboard) -->
            <div class="h-16 flex items-center justify-center px-4 border-b border-slate-800/80 transition-all duration-300">
                <a href="{{ route('dashboard') }}" 
                   class="flex items-center justify-center gap-2.5 w-full cursor-pointer group" 
                   title="Go to Home Dashboard">
                    <!-- Collapsed Mode: Icon Only -->
                    <img x-show="sidebarCollapsed" 
                         src="{{ app_icon() }}" 
                         class="w-8 h-8 rounded-xl object-contain shrink-0 group-hover:scale-105 transition-all mx-auto shadow-sm" 
                         alt="{{ app_setting('company_name', 'Loops HR') }} Icon">

                    <!-- Expanded Mode: Brand Logo -->
                    <div x-show="!sidebarCollapsed" class="flex items-center justify-center w-full">
                        <img src="{{ app_logo('dark') }}" 
                             class="h-9 w-auto max-w-[190px] object-contain shrink-0 group-hover:scale-105 transition-all mx-auto" 
                             alt="{{ app_setting('company_name', 'Loops HR') }} Logo">
                    </div>
                </a>
            </div>

@php
    $statusesPath = base_path('modules_statuses.json');
    $moduleStatuses = file_exists($statusesPath) ? json_decode(file_get_contents($statusesPath), true) : [];
    $isModuleActive = function($modName) use ($moduleStatuses) {
        return isset($moduleStatuses[$modName]) ? (bool)$moduleStatuses[$modName] : true;
    };

    $userSystemRole = session('current_role', Auth::user()?->employee?->system_role ?? 'Employee');
    $normalizedRole = match($userSystemRole) {
        'Manager (Team Approvals)', 'HOD / Manager', 'Reporting Manager' => 'Manager',
        'HR Lead' => 'HR Lead',
        'Employee' => 'Employee',
        default => 'Super Admin',
    };

    $permissionsPath = base_path('role_module_permissions.json');
    $rolePermissions = file_exists($permissionsPath) ? json_decode(file_get_contents($permissionsPath), true) : [];

    $canAccess = function($moduleKey) use ($normalizedRole, $rolePermissions) {
        if (empty($rolePermissions) || !isset($rolePermissions[$normalizedRole])) return true;
        return (bool)($rolePermissions[$normalizedRole][$moduleKey] ?? false);
    };
@endphp

            <!-- Prominent Grouped Navigation Links -->
            <nav class="p-2.5 space-y-3">
                <!-- Group 1: LEAVE MANAGEMENT SUITE -->
                @if(($isModuleActive('Leave') && $canAccess('Leave')) || $canAccess('Approvals') || $canAccess('Analytics'))
                @php $isLeaveActive = request()->routeIs('dashboard', 'leave.*', 'my-leaves.*', 'my-usage-records.*', 'attendance.*', 'approvals.index', 'analytics.index'); @endphp
                <div>
                    <button type="button" 
                            @click="toggleModule('leave')" 
                            title="Leave Management"
                            :class="{ 'justify-center': sidebarCollapsed }"
                            class="w-full flex items-center justify-between px-2.5 py-2 rounded-xl transition-all text-left group cursor-pointer mb-1 {{ $isLeaveActive ? 'bg-blue-600 text-white shadow-md shadow-blue-600/20' : 'text-slate-300 hover:text-white hover:bg-slate-800/60' }}">
                        <div class="flex items-center gap-2">
                            <i data-lucide="calendar" class="w-4 h-4 shrink-0 {{ $isLeaveActive ? 'text-white' : 'text-blue-400' }}"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="text-[11px] font-bold uppercase tracking-wider {{ $isLeaveActive ? 'text-white' : 'text-slate-300' }}">Leave Management</span>
                        </div>
                        <i x-show="!sidebarCollapsed" x-cloak data-lucide="chevron-down" class="w-3.5 h-3.5 transition-transform duration-200 {{ $isLeaveActive ? 'text-white' : 'text-slate-400' }}" :class="openModules.leave ? 'rotate-180' : ''"></i>
                    </button>
                    <div x-show="openModules.leave" x-collapse x-cloak :class="sidebarCollapsed ? 'space-y-1.5 py-1' : 'space-y-1 pl-2 border-l-2 border-slate-800/80 ml-3.5 mt-1'">
                        @if($isModuleActive('Leave') && $canAccess('Leave'))
                        <a href="{{ route('dashboard') }}" 
                            title="Leave Dashboard"
                            :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                            class="flex items-center font-semibold transition-all duration-200 {{ request()->routeIs('dashboard', 'leave.dashboard') ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                            <i data-lucide="layout-dashboard" class="w-3.5 h-3.5 shrink-0 text-blue-400"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="truncate">Leave Dashboard</span>
                            @if(request()->routeIs('dashboard', 'leave.dashboard'))
                                <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                            @endif
                        </a>
                        <a href="{{ route('my-usage-records.index') }}" 
                            title="My Usage Records"
                            :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                            class="flex items-center font-semibold transition-all duration-200 {{ request()->routeIs('my-usage-records.*') ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                            <i data-lucide="history" class="w-3.5 h-3.5 shrink-0 text-blue-400"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="truncate">My Usage Records</span>
                            @if(request()->routeIs('my-usage-records.*'))
                                <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                            @endif
                        </a>
                        @endif

                        @if($isModuleActive('Attendance') && $canAccess('Attendance'))
                        <a href="{{ route('attendance.index') }}" 
                            title="Attendance Tracking"
                            :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                            class="flex items-center font-semibold transition-all duration-200 {{ request()->routeIs('attendance.*') ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                            <i data-lucide="clock" class="w-3.5 h-3.5 shrink-0 text-indigo-400 dark:text-cyan-400"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="truncate">Attendance Tracking</span>
                            @if(request()->routeIs('attendance.*'))
                                <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                            @endif
                        </a>
                        @endif

                        @if($isModuleActive('Approvals') && $canAccess('Approvals'))
                        <a href="{{ route('approvals.index') }}" 
                            title="Leave Approvals"
                            :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                            class="flex items-center font-semibold transition-all duration-200 {{ request()->routeIs('approvals.index') ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                            <i data-lucide="check-square" class="w-3.5 h-3.5 shrink-0 text-blue-400"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="truncate">Leave Approvals</span>
                            @if(request()->routeIs('approvals.index'))
                                <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                            @endif
                        </a>
                        @endif

                        @if($isModuleActive('Analytics') && $canAccess('Analytics'))
                        <a href="{{ route('analytics.index') }}" 
                            title="Leave Analytics"
                            :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                            class="flex items-center font-semibold transition-all duration-200 {{ request()->routeIs('analytics.index') ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                            <i data-lucide="bar-chart-2" class="w-3.5 h-3.5 shrink-0 text-blue-400"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="truncate">Leave Reports & Analytics</span>
                            @if(request()->routeIs('analytics.index'))
                                <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                            @endif
                        </a>
                        @endif
                    </div>
                </div>
                <div class="border-t border-slate-800/80 mx-2 my-1.5"></div>
                @endif

                <!-- Group 2: EMPLOYEES & WORKFORCE SUITE -->
                @if($isModuleActive('Employee') && $canAccess('Employee'))
                @php $isEmployeesActive = request()->routeIs('employee.*', 'attendance.*'); @endphp
                <div>
                    <button type="button" 
                            @click="toggleModule('employees')" 
                            title="Employees & Workforce"
                            :class="{ 'justify-center': sidebarCollapsed }"
                            class="w-full flex items-center justify-between px-2.5 py-2 rounded-xl transition-all text-left group cursor-pointer mb-1 {{ $isEmployeesActive ? 'bg-blue-600 text-white shadow-md shadow-blue-600/20' : 'text-slate-300 hover:text-white hover:bg-slate-800/60' }}">
                        <div class="flex items-center gap-2">
                            <i data-lucide="users" class="w-4 h-4 shrink-0 {{ $isEmployeesActive ? 'text-white' : 'text-indigo-400 dark:text-cyan-400' }}"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="text-[11px] font-bold uppercase tracking-wider {{ $isEmployeesActive ? 'text-white' : 'text-slate-300' }}">Employees & Workforce</span>
                        </div>
                        <i x-show="!sidebarCollapsed" x-cloak data-lucide="chevron-down" class="w-3.5 h-3.5 transition-transform duration-200 {{ $isEmployeesActive ? 'text-white' : 'text-slate-400' }}" :class="openModules.employees ? 'rotate-180' : ''"></i>
                    </button>
                    <div x-show="openModules.employees" x-collapse x-cloak :class="sidebarCollapsed ? 'space-y-1.5 py-1' : 'space-y-1 pl-2 border-l-2 border-slate-800/80 ml-3.5 mt-1'">
                        @if($isModuleActive('Employee') && $canAccess('Employee'))
                        <a href="{{ route('employee.index') }}" 
                            title="Employee Directory"
                            :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                            class="flex items-center font-semibold transition-all duration-200 {{ request()->routeIs('employee.*') ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                            <i data-lucide="contact" class="w-3.5 h-3.5 shrink-0 text-indigo-400 dark:text-cyan-400"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="truncate">Employee Directory</span>
                            @if(request()->routeIs('employee.*'))
                                <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                            @endif
                        </a>
                        <a href="{{ route('departments.index') }}" 
                            title="Departments"
                            :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                            class="flex items-center font-semibold transition-all duration-200 {{ request()->routeIs('departments.*', 'settings.department.*') ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                            <i data-lucide="building-2" class="w-3.5 h-3.5 shrink-0 text-sky-400"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="truncate">Departments</span>
                            @if(request()->routeIs('departments.*', 'settings.department.*'))
                                <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                            @endif
                        </a>
                        <a href="{{ route('designations.index') }}" 
                            title="Designations"
                            :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                            class="flex items-center font-semibold transition-all duration-200 {{ request()->routeIs('designations.*') ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                            <i data-lucide="briefcase" class="w-3.5 h-3.5 shrink-0 text-indigo-400 dark:text-cyan-400"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="truncate">Designations</span>
                            @if(request()->routeIs('designations.*'))
                                <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                            @endif
                        </a>
                        @endif
                    </div>
                </div>
                <div class="border-t border-slate-800/80 mx-2 my-1.5"></div>
                @endif

                <!-- Group 3: PAYROLL & PAYSLIPS SUITE -->
                @if($isModuleActive('Payroll') && $canAccess('Payroll'))
                @php $isPayrollActive = request()->routeIs('payroll.*'); @endphp
                <div>
                    <button type="button" 
                            @click="toggleModule('payroll')" 
                            title="Payroll & Payslips"
                            :class="{ 'justify-center': sidebarCollapsed }"
                            class="w-full flex items-center justify-between px-2.5 py-2 rounded-xl transition-all text-left group cursor-pointer mb-1 {{ $isPayrollActive ? 'bg-blue-600 text-white shadow-md shadow-blue-600/20' : 'text-slate-300 hover:text-white hover:bg-slate-800/60' }}">
                        <div class="flex items-center gap-2">
                            <i data-lucide="file-text" class="w-4 h-4 shrink-0 {{ $isPayrollActive ? 'text-white' : 'text-blue-400' }}"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="text-[11px] font-bold uppercase tracking-wider {{ $isPayrollActive ? 'text-white' : 'text-slate-300' }}">Payroll & Payslips</span>
                        </div>
                        <i x-show="!sidebarCollapsed" x-cloak data-lucide="chevron-down" class="w-3.5 h-3.5 transition-transform duration-200 {{ $isPayrollActive ? 'text-white' : 'text-slate-400' }}" :class="openModules.payroll ? 'rotate-180' : ''"></i>
                    </button>
                    <div x-show="openModules.payroll" x-collapse x-cloak :class="sidebarCollapsed ? 'space-y-1.5 py-1' : 'space-y-1 pl-2 border-l-2 border-slate-800/80 ml-3.5 mt-1'">
                        @if($normalizedRole !== 'Employee')
                        <a href="{{ route('payroll.index') }}" 
                            title="Monthly Payroll Master Register"
                            :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                            class="flex items-center font-semibold transition-all duration-200 {{ request()->routeIs('payroll.index') ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                            <i data-lucide="file-text" class="w-3.5 h-3.5 shrink-0 text-blue-400"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="truncate">Payroll Master</span>
                            @if(request()->routeIs('payroll.index'))
                                <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                            @endif
                        </a>
                        @endif

                        <a href="{{ route('payroll.my_payslips') }}" 
                            title="My Monthly Payslips"
                            :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                            class="flex items-center font-semibold transition-all duration-200 {{ request()->routeIs('payroll.my_payslips') ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                            <i data-lucide="receipt" class="w-3.5 h-3.5 shrink-0 text-blue-400"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="truncate">My Payslips</span>
                            @if(request()->routeIs('payroll.my_payslips'))
                                <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                            @endif
                        </a>

                        <a href="{{ route('payroll.advances.index') }}" 
                            title="Salary Advances & Applications"
                            :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                            class="flex items-center font-semibold transition-all duration-200 {{ request()->routeIs('payroll.advances.*') ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                            <i data-lucide="hand-coins" class="w-3.5 h-3.5 shrink-0 text-blue-400"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="truncate">Salary Advances</span>
                            @if(request()->routeIs('payroll.advances.*'))
                                <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                            @endif
                        </a>

                        <a href="{{ route('payroll.overtime.index') }}" 
                            title="Overtime Claims & Tracking"
                            :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                            class="flex items-center font-semibold transition-all duration-200 {{ request()->routeIs('payroll.overtime.*') ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                            <i data-lucide="clock" class="w-3.5 h-3.5 shrink-0 text-blue-400"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="truncate">Overtime</span>
                            @if(request()->routeIs('payroll.overtime.*'))
                                <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                            @endif
                        </a>

                        <a href="{{ route('payroll.loans.index') }}" 
                            title="Staff Loans & EMI Schedules"
                            :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                            class="flex items-center font-semibold transition-all duration-200 {{ request()->routeIs('payroll.loans.*') ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                            <i data-lucide="landmark" class="w-3.5 h-3.5 shrink-0 text-blue-400"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="truncate">Loan Management</span>
                            @if(request()->routeIs('payroll.loans.*'))
                                <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                            @endif
                        </a>
                    </div>
                </div>
                <div class="border-t border-slate-800/80 mx-2 my-1.5"></div>
                @endif

                <!-- Group 4: RECRUITMENT ATS SUITE -->
                @if($isModuleActive('Recruitment') && $canAccess('Recruitment'))
                @php $isRecruitmentActive = request()->routeIs('recruitment.*'); @endphp
                <div>
                    <button type="button" 
                            @click="toggleModule('recruitment')" 
                            title="Recruitment (ATS)"
                            :class="{ 'justify-center': sidebarCollapsed }"
                            class="w-full flex items-center justify-between px-2.5 py-2 rounded-xl transition-all text-left group cursor-pointer mb-1 {{ $isRecruitmentActive ? 'bg-blue-600 text-white shadow-md shadow-blue-600/20' : 'text-slate-300 hover:text-white hover:bg-slate-800/60' }}">
                        <div class="flex items-center gap-2">
                            <i data-lucide="briefcase" class="w-4 h-4 shrink-0 {{ $isRecruitmentActive ? 'text-white' : 'text-purple-400 dark:text-fuchsia-400' }}"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="text-[11px] font-bold uppercase tracking-wider {{ $isRecruitmentActive ? 'text-white' : 'text-slate-300' }}">Recruitment (ATS)</span>
                        </div>
                        <i x-show="!sidebarCollapsed" x-cloak data-lucide="chevron-down" class="w-3.5 h-3.5 transition-transform duration-200 {{ $isRecruitmentActive ? 'text-white' : 'text-slate-400' }}" :class="openModules.recruitment ? 'rotate-180' : ''"></i>
                    </button>
                    <div x-show="openModules.recruitment" x-collapse x-cloak :class="sidebarCollapsed ? 'space-y-1.5 py-1' : 'space-y-1 pl-2 border-l-2 border-slate-800/80 ml-3.5 mt-1'">
                        <a href="{{ route('recruitment.index') }}" 
                            title="Recruitment ATS"
                            :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                            class="flex items-center font-semibold transition-all duration-200 {{ request()->routeIs('recruitment.*') ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                            <i data-lucide="briefcase" class="w-3.5 h-3.5 shrink-0 text-purple-400 dark:text-fuchsia-400"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="truncate">Recruitment (ATS)</span>
                            @if(request()->routeIs('recruitment.*'))
                                <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                            @endif
                        </a>
                    </div>
                </div>
                <div class="border-t border-slate-800/80 mx-2 my-1.5"></div>
                @endif

                <!-- Group 5: PERFORMANCE MANAGEMENT SUITE -->
                @if($isModuleActive('Performance') && $canAccess('Performance'))
                @php $isPerformanceActive = request()->routeIs('appraisal.*'); @endphp
                <div>
                    <button type="button" 
                            @click="toggleModule('performance')" 
                            title="Performance"
                            :class="{ 'justify-center': sidebarCollapsed }"
                            class="w-full flex items-center justify-between px-2.5 py-2 rounded-xl transition-all text-left group cursor-pointer mb-1 {{ $isPerformanceActive ? 'bg-blue-600 text-white shadow-md shadow-blue-600/20' : 'text-slate-300 hover:text-white hover:bg-slate-800/60' }}">
                        <div class="flex items-center gap-2">
                            <i data-lucide="award" class="w-4 h-4 shrink-0 {{ $isPerformanceActive ? 'text-white' : 'text-amber-400 dark:text-yellow-400' }}"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="text-[11px] font-bold uppercase tracking-wider {{ $isPerformanceActive ? 'text-white' : 'text-slate-300' }}">Performance</span>
                        </div>
                        <i x-show="!sidebarCollapsed" x-cloak data-lucide="chevron-down" class="w-3.5 h-3.5 transition-transform duration-200 {{ $isPerformanceActive ? 'text-white' : 'text-slate-400' }}" :class="openModules.performance ? 'rotate-180' : ''"></i>
                    </button>
                    <div x-show="openModules.performance" x-collapse x-cloak :class="sidebarCollapsed ? 'space-y-1.5 py-1' : 'space-y-1 pl-2 border-l-2 border-slate-800/80 ml-3.5 mt-1'">
                        @if($normalizedRole === 'Employee')
                            <a href="{{ route('appraisal.index') }}" 
                                title="Evaluation Form"
                                :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                                class="flex items-center font-semibold transition-all duration-200 {{ request()->routeIs('appraisal.index', 'appraisal.show') ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                                <i data-lucide="clipboard-check" class="w-3.5 h-3.5 shrink-0 text-amber-400 dark:text-yellow-400"></i>
                                <span x-show="!sidebarCollapsed" x-cloak class="truncate">Evaluation Form</span>
                                @if(request()->routeIs('appraisal.index', 'appraisal.show'))
                                    <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                                @endif
                            </a>
                            <a href="{{ route('appraisal.change-requests.index') }}" 
                                title="Changes Requested"
                                :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                                class="flex items-center font-semibold transition-all duration-200 {{ request()->routeIs('appraisal.change-requests.*') ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                                <i data-lucide="clock" class="w-3.5 h-3.5 shrink-0 text-rose-400"></i>
                                <span x-show="!sidebarCollapsed" x-cloak class="truncate">Changes Requested</span>
                                @if(request()->routeIs('appraisal.change-requests.*'))
                                    <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                                @endif
                            </a>
                        @else
                            <a href="{{ route('appraisal.index') }}" 
                                title="Appraisals"
                                :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                                class="flex items-center font-semibold transition-all duration-200 {{ request()->routeIs('appraisal.index', 'appraisal.show') ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                                <i data-lucide="award" class="w-3.5 h-3.5 shrink-0 text-amber-400 dark:text-yellow-400"></i>
                                <span x-show="!sidebarCollapsed" x-cloak class="truncate">Appraisals</span>
                                @if(request()->routeIs('appraisal.index', 'appraisal.show'))
                                    <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                                @endif
                            </a>
                            @if(in_array($normalizedRole, ['Super Admin', 'HR Lead']))
                                <a href="{{ route('appraisal.templates.index') }}" 
                                    title="Appraisal Templates"
                                    :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                                    class="flex items-center font-semibold transition-all duration-200 {{ request()->routeIs('appraisal.templates.*') ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                                    <i data-lucide="sliders" class="w-3.5 h-3.5 shrink-0 text-blue-400"></i>
                                    <span x-show="!sidebarCollapsed" x-cloak class="truncate">Appraisal Templates</span>
                                    @if(request()->routeIs('appraisal.templates.*'))
                                        <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                                    @endif
                                </a>
                            @endif
                            <a href="{{ route('appraisal.change-requests.index') }}" 
                                title="Change Requests"
                                :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                                class="flex items-center font-semibold transition-all duration-200 {{ request()->routeIs('appraisal.change-requests.*') ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                                <i data-lucide="lock" class="w-3.5 h-3.5 shrink-0 text-rose-400"></i>
                                <span x-show="!sidebarCollapsed" x-cloak class="truncate">Change Requests</span>
                                @if(request()->routeIs('appraisal.change-requests.*'))
                                    <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                                @endif
                            </a>
                            <a href="{{ route('appraisal.analytics') }}" 
                                title="Analytics & Reports"
                                :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                                class="flex items-center font-semibold transition-all duration-200 {{ request()->routeIs('appraisal.analytics') ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                                <i data-lucide="bar-chart-2" class="w-3.5 h-3.5 shrink-0 text-emerald-400"></i>
                                <span x-show="!sidebarCollapsed" x-cloak class="truncate">Appraisal Analytics</span>
                                @if(request()->routeIs('appraisal.analytics'))
                                    <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                                @endif
                            </a>
                        @endif
                    </div>
                </div>
                @endif

                <div class="border-t border-slate-800/80 mx-2 my-1.5"></div>

                <!-- Group 6: SYSTEM & MODULE SETTINGS SUITE -->
                @php 
                    $isSettingsActive = request()->routeIs('settings.*'); 
                    $currSettingsModule = request()->route('module') ?? request()->query('module', ($normalizedRole === 'Employee' ? 'profile' : 'organization'));
                    $isSettingsAdminOrHr = in_array($normalizedRole, ['HR Lead', 'Super Admin']);
                    $isOrgSystemActive = $isSettingsActive && in_array($currSettingsModule, ['organization', 'general', 'system']);
                @endphp
                <div>
                    <button type="button" 
                            @click="toggleModule('settings')" 
                            title="Settings & System Hub"
                            :class="{ 'justify-center': sidebarCollapsed }"
                            class="w-full flex items-center justify-between px-2.5 py-2 rounded-xl transition-all text-left group cursor-pointer mb-1 text-slate-300 hover:text-white hover:bg-slate-800/60">
                        <div class="flex items-center gap-2">
                            <i data-lucide="settings" class="w-4 h-4 shrink-0 text-slate-400 group-hover:text-white"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="text-[11px] font-bold uppercase tracking-wider text-slate-300 group-hover:text-white">Settings</span>
                        </div>
                        <i x-show="!sidebarCollapsed" x-cloak data-lucide="chevron-down" class="w-3.5 h-3.5 transition-transform duration-200 text-slate-400 group-hover:text-white" :class="openModules.settings ? 'rotate-180' : ''"></i>
                    </button>
                    <div x-show="openModules.settings" x-collapse x-cloak :class="sidebarCollapsed ? 'space-y-1.5 py-1' : 'space-y-1 pl-2 border-l-2 border-slate-800/80 ml-3.5 mt-1'">
                        @if($isSettingsAdminOrHr)
                        <a href="{{ route('settings.index', ['module' => 'leave']) }}" 
                            title="Leave Management"
                            data-settings-nav="leave"
                            style="{{ is_settings_module_enabled('leave') ? '' : 'display: none;' }}"
                            :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                            class="flex items-center font-semibold transition-all duration-200 {{ $isSettingsActive && $currSettingsModule === 'leave' ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                            <i data-lucide="calendar-check" class="w-3.5 h-3.5 shrink-0 text-emerald-400"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="truncate">Leave Management</span>
                            @if($isSettingsActive && $currSettingsModule === 'leave')
                                <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                            @endif
                        </a>

                        <a href="{{ route('settings.index', ['module' => 'attendance']) }}" 
                            title="Attendance & Shifts"
                            data-settings-nav="attendance"
                            style="{{ is_settings_module_enabled('attendance') ? '' : 'display: none;' }}"
                            :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                            class="flex items-center font-semibold transition-all duration-200 {{ $isSettingsActive && $currSettingsModule === 'attendance' ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                            <i data-lucide="clock" class="w-3.5 h-3.5 shrink-0 text-cyan-400"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="truncate">Attendance & Shifts</span>
                            @if($isSettingsActive && $currSettingsModule === 'attendance')
                                <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                            @endif
                        </a>

                        <a href="{{ route('settings.index', ['module' => 'payroll']) }}" 
                            title="Payroll & Tax"
                            data-settings-nav="payroll"
                            style="{{ is_settings_module_enabled('payroll') ? '' : 'display: none;' }}"
                            :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                            class="flex items-center font-semibold transition-all duration-200 {{ $isSettingsActive && $currSettingsModule === 'payroll' ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                            <i data-lucide="banknote" class="w-3.5 h-3.5 shrink-0 text-amber-400"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="truncate">Payroll & Tax</span>
                            @if($isSettingsActive && $currSettingsModule === 'payroll')
                                <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                            @endif
                        </a>

                        <a href="{{ route('settings.index', ['module' => 'recruitment']) }}" 
                            title="Recruitment & ATS"
                            data-settings-nav="recruitment"
                            style="{{ is_settings_module_enabled('recruitment') ? '' : 'display: none;' }}"
                            :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                            class="flex items-center font-semibold transition-all duration-200 {{ $isSettingsActive && $currSettingsModule === 'recruitment' ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                            <i data-lucide="briefcase" class="w-3.5 h-3.5 shrink-0 text-pink-400"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="truncate">Recruitment & ATS</span>
                            @if($isSettingsActive && $currSettingsModule === 'recruitment')
                                <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                            @endif
                        </a>

                        <a href="{{ route('settings.index', ['module' => 'performance']) }}" 
                            title="Performance & Appraisal"
                            data-settings-nav="performance"
                            style="{{ is_settings_module_enabled('performance') ? '' : 'display: none;' }}"
                            :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                            class="flex items-center font-semibold transition-all duration-200 {{ $isSettingsActive && $currSettingsModule === 'performance' ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                            <i data-lucide="award" class="w-3.5 h-3.5 shrink-0 text-orange-400"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="truncate">Performance & Appraisal</span>
                            @if($isSettingsActive && $currSettingsModule === 'performance')
                                <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                            @endif
                        </a>
                        @endif

                        <a href="{{ route('settings.index', ['module' => 'profile']) }}" 
                            title="My Account & Security"
                            data-settings-nav="profile"
                            style="{{ is_settings_module_enabled('profile') ? '' : 'display: none;' }}"
                            :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                            class="flex items-center font-semibold transition-all duration-200 {{ $isSettingsActive && $currSettingsModule === 'profile' ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                            <i data-lucide="user-cog" class="w-3.5 h-3.5 shrink-0 text-rose-400"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="truncate">My Account & Security</span>
                            @if($isSettingsActive && $currSettingsModule === 'profile')
                                <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                            @endif
                        </a>

                        @if($isSettingsAdminOrHr)
                        <a href="{{ route('settings.index', ['module' => 'organization']) }}" 
                            title="Organization & System"
                            data-settings-nav="organization"
                            style="{{ is_settings_module_enabled('organization') ? '' : 'display: none;' }}"
                            :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                            class="flex items-center font-semibold transition-all duration-200 {{ ($isOrgSystemActive && !request()->routeIs('settings.department.*')) ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                            <i data-lucide="building-2" class="w-3.5 h-3.5 shrink-0 text-blue-400"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="truncate">Organization & System</span>
                            @if($isOrgSystemActive)
                                <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                            @endif
                        </a>

                        <a href="{{ route('settings.index', ['module' => 'roles']) }}" 
                            title="Roles & Access Control"
                            data-settings-nav="roles"
                            style="{{ is_settings_module_enabled('roles') ? '' : 'display: none;' }}"
                            :class="sidebarCollapsed ? 'w-9 h-9 mx-auto justify-center p-0 rounded-xl' : 'px-2.5 py-1.5 rounded-lg text-xs gap-2.5'"
                            class="flex items-center font-semibold transition-all duration-200 {{ $isSettingsActive && $currSettingsModule === 'roles' ? 'bg-slate-800 text-white font-bold' : 'text-slate-400 hover:text-white hover:bg-slate-800/60' }}">
                            <i data-lucide="shield-check" class="w-3.5 h-3.5 shrink-0 text-purple-400"></i>
                            <span x-show="!sidebarCollapsed" x-cloak class="truncate">Roles & Access Control</span>
                            @if($isSettingsActive && $currSettingsModule === 'roles')
                                <i x-show="!sidebarCollapsed" x-cloak data-lucide="check" class="w-4 h-4 text-blue-400 ml-auto shrink-0 stroke-[3]"></i>
                            @endif
                        </a>
                        @endif
                    </div>
                </div>
            </nav>
        </div>
    </aside>

    <!-- Main Content Canvas -->
    <div class="flex-1 flex flex-col min-w-0 h-dvh overflow-hidden">
        
@php
    $currentRouteName = request()->route()?->getName() ?? '';
    $currentPath = trim(request()->path(), '/');

    // Modules configuration with root pages and inner pages/paths
    $moduleConfig = [
        'employee' => [
            'roots' => ['employee.index'],
            'root_paths' => ['employees'],
            'inner' => ['employee.show', 'employee.edit', 'employee.create', 'attendance.index', 'shifts.index'],
            'inner_prefixes' => ['employees/', 'attendance', 'shifts'],
            'fallback' => route('employee.index'),
        ],
        'leave' => [
            'roots' => ['dashboard', 'home'],
            'root_paths' => ['', 'dashboard'],
            'inner' => ['leave.create', 'leave.index', 'leave.show', 'my-leaves.index', 'my-usage-records.index', 'approvals.index', 'analytics.index', 'leave.calendar'],
            'inner_prefixes' => ['leave', 'leaves', 'my-leaves', 'my-usage-records', 'approvals', 'analytics'],
            'fallback' => route('dashboard'),
        ],
        'settings' => [
            'roots' => [],
            'root_paths' => ['settings'],
            'inner' => ['settings.index'],
            'inner_prefixes' => ['settings/'],
            'fallback' => url('/settings'),
        ],
        'payroll' => [
            'roots' => ['payroll.index'],
            'root_paths' => ['payrolls'],
            'inner' => ['payroll.my_payslips', 'payroll.advances.index', 'payroll.loans.index', 'payroll.overtime.index', 'payroll.statutory', 'payroll.payslip_details'],
            'inner_prefixes' => ['payrolls/'],
            'fallback' => route('payroll.index'),
        ],
        'performance' => [
            'roots' => ['performance.index', 'appraisal.index'],
            'root_paths' => ['performances', 'appraisal-system'],
            'inner' => ['appraisal.show', 'appraisal.templates.index', 'appraisal.change-requests.index', 'appraisal.analytics'],
            'inner_prefixes' => ['appraisal/', 'appraisal-templates', 'appraisal-change-requests', 'appraisal-analytics'],
            'fallback' => route('appraisal.index'),
        ],
        'recruitment' => [
            'roots' => ['recruitment.index'],
            'root_paths' => ['recruitments'],
            'inner' => ['recruitment.candidates', 'recruitment.pipeline'],
            'inner_prefixes' => ['recruitments/'],
            'fallback' => route('recruitment.index'),
        ],
    ];

    $isInnerPage = false;
    $moduleBackFallbackUrl = '';

    foreach ($moduleConfig as $modKey => $conf) {
        $isRoot = in_array($currentRouteName, $conf['roots']) || in_array($currentPath, $conf['root_paths']);
        
        // Settings: bare /settings is root, /settings/{module} is inner
        if ($modKey === 'settings') {
            if ($currentPath === 'settings') {
                $isRoot = true;
            } elseif (str_starts_with($currentPath, 'settings/')) {
                $isRoot = false;
            }
        }

        if ($isRoot) {
            continue;
        }

        $isInner = in_array($currentRouteName, $conf['inner']);
        if (!$isInner) {
            foreach ($conf['inner_prefixes'] as $prefix) {
                if (str_starts_with($currentPath, $prefix)) {
                    $isInner = true;
                    break;
                }
            }
        }

        if ($isInner) {
            $isInnerPage = true;
            $moduleBackFallbackUrl = $conf['fallback'];

            // Nested fallback for employee edit: back to employee profile show view
            if ($currentRouteName === 'employee.edit') {
                $empParam = request()->route('employee');
                $empId = is_object($empParam) ? $empParam->id : $empParam;
                if ($empId) {
                    $moduleBackFallbackUrl = route('employee.show', $empId);
                }
            }
            break;
        }
    }
@endphp

        <!-- Header Bar (Apple Liquid Glass Header) -->
        <header class="h-16 bg-white/95 dark:bg-[#0B101D]/85 backdrop-blur-xl border-b border-slate-200/90 dark:border-white/[0.08] px-2.5 sm:px-5 gap-2 flex items-center justify-between shrink-0 z-10 transition-colors duration-200 shadow-[0_1px_3px_0_rgba(15,23,42,0.04)] dark:shadow-none">
            <!-- Left Controls: Sidebar Toggle Button & Page Title -->
            <div class="flex items-center gap-2 sm:gap-3.5 min-w-0">
                <button @click="toggleSidebar()" :aria-expanded="isMobile ? mobileNavOpen.toString() : (!sidebarCollapsed).toString()" aria-label="Open menu" class="p-2 text-slate-500 hover:text-slate-900 hover:bg-slate-100/80 dark:text-slate-400 dark:hover:text-white dark:hover:bg-white/10 rounded-xl transition-all active:scale-95 cursor-pointer shrink-0" title="Toggle Sidebar">
                    <i data-lucide="panel-left" class="w-5 h-5 hidden lg:block"></i>
                    <i data-lucide="menu" class="w-5 h-5 lg:hidden"></i>
                </button>

                @if($isInnerPage)
                    <div class="h-5 w-px bg-slate-200 dark:bg-white/10 shrink-0"></div>
                    <a href="{{ $moduleBackFallbackUrl }}"
                       onclick="handleModuleBack(event, '{{ $moduleBackFallbackUrl }}')"
                       class="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-bold text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/10 rounded-xl border border-slate-200/80 dark:border-white/10 transition-all active:scale-95 cursor-pointer shrink-0 shadow-2xs group"
                       title="Back to previous page">
                        <i data-lucide="arrow-left" class="w-4 h-4 text-slate-500 dark:text-slate-400 group-hover:text-blue-600 dark:group-hover:text-blue-400 transition-colors"></i>
                        <span class="hidden sm:inline">Back</span>
                    </a>
                @endif

                @hasSection('header_left')
                    @yield('header_left')
                @elseif(isset($pageTitle) || isset($breadcrumb))
                    <div class="h-5 w-px bg-slate-200 dark:bg-white/10 hidden sm:block shrink-0"></div>
                    <h1 class="text-base sm:text-lg font-bold text-slate-900 dark:text-white tracking-tight leading-none truncate">
                        {{ $pageTitle ?? $breadcrumb }}
                    </h1>
                @endif
            </div>

            <!-- Right Toolbar Controls: User Avatar + Bell + Theme + Sign Out -->
            <div class="flex items-center gap-1 sm:gap-2.5 shrink-0">
                @hasSection('header_actions')
                    <div class="flex items-center gap-1.5 sm:gap-2.5 border-r border-slate-200 dark:border-white/[0.08] pr-2 mr-1 sm:pr-4 sm:mr-4">
                        @yield('header_actions')
                    </div>
                @endif
                <!-- Notification Bell Component with Slide-Over Panel -->
                <div class="relative" x-data="{ 
                    notificationsOpen: false, 
                    unreadCount: 0, 
                    notifications: [],
                    filterTab: 'all',
                    async loadNotifications() {
                        try {
                            const res = await fetch('{{ route('notifications.index') }}');
                            const data = await res.json();
                            this.unreadCount = data.unread_count;
                            this.notifications = data.notifications;
                        } catch (e) {}
                    },
                    async markAsRead(id, link) {
                        try {
                            await fetch(`/notifications/${id}/read`, {
                                method: 'POST',
                                headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' }
                            });
                            await this.loadNotifications();
                            if (link) window.location.href = link;
                        } catch (e) {}
                    },
                    async markAllAsRead() {
                        try {
                            await fetch('{{ route('notifications.read-all') }}', {
                                method: 'POST',
                                headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' }
                            });
                            await this.loadNotifications();
                        } catch (e) {}
                    },
                    async clearAll() {
                        try {
                            await fetch('{{ route('notifications.clear-all') }}', {
                                method: 'POST',
                                headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' }
                            });
                            await this.loadNotifications();
                        } catch (e) {}
                    },
                    async clearNotification(id) {
                        try {
                            await fetch(`/notifications/${id}`, {
                                method: 'DELETE',
                                headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' }
                            });
                            await this.loadNotifications();
                        } catch (e) {}
                    }
                }" x-init="loadNotifications()">
                    <button @click="notificationsOpen = true; loadNotifications(); $nextTick(() => lucide.createIcons())" 
                            class="p-2 text-slate-500 hover:text-slate-900 hover:bg-slate-100/80 dark:text-slate-400 dark:hover:text-white dark:hover:bg-white/10 rounded-xl transition-all relative cursor-pointer active:scale-95"
                            title="Open Notifications Drawer">
                        <i data-lucide="bell" class="w-5 h-5"></i>
                        <template x-if="unreadCount > 0">
                            <span class="absolute top-1 right-1 bg-[#FF3B30] text-white font-black text-[9px] w-4 h-4 rounded-full flex items-center justify-center shadow-xs" x-text="unreadCount"></span>
                        </template>
                    </button>

                    <!-- Slide-Over Panel Teleported to Body Root for Full Viewport Drawer -->
                    <template x-teleport="body">
                        <div>
                            <!-- Slide-Over Backdrop Overlay -->
                            <div x-show="notificationsOpen" 
                                 x-transition:enter="transition opacity ease-out duration-300"
                                 x-transition:enter-start="opacity-0"
                                 x-transition:enter-end="opacity-100"
                                 x-transition:leave="transition opacity ease-in duration-200"
                                 x-transition:leave-start="opacity-100"
                                 x-transition:leave-end="opacity-0"
                                 @click="notificationsOpen = false" x-cloak
                                 class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs z-[999]"></div>

                            <!-- Slide-Over Drawer (Sliding Smoothly from Right Edge) -->
                            <div x-show="notificationsOpen" 
                                 x-transition:enter="transition transform ease-out duration-300"
                                 x-transition:enter-start="translate-x-full max-sm:translate-x-0 max-sm:translate-y-full"
                                 x-transition:enter-end="translate-x-0 max-sm:translate-y-0"
                                 x-transition:leave="transition transform ease-in duration-200"
                                 x-transition:leave-start="translate-x-0 max-sm:translate-y-0"
                                 x-transition:leave-end="translate-x-full max-sm:translate-x-0 max-sm:translate-y-full"
                                 x-cloak 
                                 class="sheet-side fixed inset-y-0 right-0 max-sm:top-auto max-sm:h-[88dvh] max-sm:rounded-t-3xl max-sm:border-l-0 w-full max-w-[420px] sm:w-[420px] bg-white dark:bg-[#111827] shadow-2xl z-[1000] flex flex-col border-l border-slate-200/90 dark:border-white/[0.08] overflow-hidden">
                                
                                <!-- Drawer Top Header -->
                                <div class="px-5 py-4 bg-slate-50 dark:bg-[#0B101D] text-slate-900 dark:text-white flex items-center justify-between shrink-0 border-b border-slate-200/80 dark:border-white/[0.08]">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-xl bg-blue-500/15 border border-blue-500/25 text-[#007AFF] dark:text-[#0A84FF] flex items-center justify-center font-bold">
                                            <i data-lucide="bell" class="w-5 h-5"></i>
                                        </div>
                                        <div>
                                            <h2 class="text-sm font-bold tracking-tight text-slate-900 dark:text-white">Notifications</h2>
                                            <template x-if="unreadCount > 0">
                                                <span class="text-[10px] text-blue-600 dark:text-blue-400 font-bold" x-text="unreadCount + ' Unread'"></span>
                                            </template>
                                            <template x-if="unreadCount === 0">
                                                <span class="text-[10px] text-slate-400 dark:text-slate-500 font-medium">All caught up</span>
                                            </template>
                                        </div>
                                    </div>
                                    <button @click="notificationsOpen = false" class="p-1.5 text-slate-400 hover:text-slate-800 dark:hover:text-white rounded-lg hover:bg-slate-100 dark:hover:bg-white/10 transition-colors cursor-pointer">
                                        <i data-lucide="x" class="w-5 h-5"></i>
                                    </button>
                                </div>

                                <!-- Filter Tabs & Quick Action Bar -->
                                <div class="p-3 bg-slate-50/50 dark:bg-slate-900/50 border-b border-slate-200/80 dark:border-white/[0.08] flex items-center justify-between shrink-0 text-xs">
                                    <div class="flex items-center gap-1 bg-slate-200/70 dark:bg-white/10 p-0.5 rounded-xl border border-black/[0.04] dark:border-white/[0.06]">
                                        <button @click="filterTab = 'all'" :class="filterTab === 'all' ? 'bg-white dark:bg-[#1A2338] text-slate-900 dark:text-white shadow-xs font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white font-medium'" class="px-3 py-1 rounded-lg transition-all text-[11px] cursor-pointer">All</button>
                                        <button @click="filterTab = 'unread'" :class="filterTab === 'unread' ? 'bg-white dark:bg-[#1A2338] text-slate-900 dark:text-white shadow-xs font-bold' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white font-medium'" class="px-3 py-1 rounded-lg transition-all text-[11px] cursor-pointer">Unread</button>
                                    </div>

                                    <div class="flex items-center gap-3">
                                        <button @click="markAllAsRead()" class="text-[11px] font-semibold text-[#007AFF] dark:text-[#0A84FF] hover:underline flex items-center gap-1 cursor-pointer transition-colors" title="Mark all as read">
                                            <i data-lucide="check-check" class="w-3.5 h-3.5"></i>
                                            <span>Mark read</span>
                                        </button>

                                        <button @click="clearAll()" 
                                                x-show="notifications.length > 0"
                                                class="text-[11px] font-semibold text-slate-400 hover:text-rose-600 dark:hover:text-rose-400 flex items-center gap-1 hover:underline cursor-pointer transition-colors" 
                                                title="Clear all notifications">
                                            <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                            <span>Clear</span>
                                        </button>
                                    </div>
                                </div>

                                <!-- Drawer Body: Notification Items List -->
                                <div class="flex-1 overflow-y-auto divide-y divide-slate-100 dark:divide-white/[0.06] p-3 space-y-1">
                                    <template x-for="item in notifications.filter(n => filterTab === 'all' || (filterTab === 'unread' && !n.is_read))" :key="item.id">
                                        <div @click="markAsRead(item.id, item.link)" 
                                             class="p-3.5 rounded-xl hover:bg-slate-50 dark:hover:bg-white/[0.04] cursor-pointer transition-all border border-transparent hover:border-slate-200/80 dark:hover:border-white/10 flex items-start gap-3 relative group"
                                             :class="!item.is_read ? 'bg-blue-50/50 dark:bg-blue-950/20 font-semibold border-blue-100/80 dark:border-blue-900/40 shadow-xs' : 'opacity-80'">
                                            
                                            <div class="w-2 h-2 rounded-full mt-1.5 shrink-0" :class="!item.is_read ? 'bg-[#007AFF] ring-4 ring-blue-100 dark:ring-blue-900/40' : 'bg-slate-300 dark:bg-slate-600'"></div>

                                            <div class="flex-1 space-y-1 min-w-0">
                                                <div class="flex items-center justify-between gap-1">
                                                    <span class="text-xs font-bold text-slate-900 dark:text-white truncate" x-text="item.title"></span>
                                                    <div class="flex items-center gap-1.5 shrink-0">
                                                        <span class="text-[10px] text-slate-400 font-medium tabular-nums" x-text="new Date(item.created_at).toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'})"></span>
                                                        <button @click.stop="clearNotification(item.id)" 
                                                                class="opacity-0 group-hover:opacity-100 p-0.5 text-slate-400 hover:text-rose-500 rounded hover:bg-slate-200/50 dark:hover:bg-slate-700/50 transition-all cursor-pointer" 
                                                                title="Delete notification">
                                                            <i data-lucide="x" class="w-3 h-3"></i>
                                                        </button>
                                                    </div>
                                                </div>
                                                <p class="text-[11px] text-slate-600 dark:text-slate-300 leading-snug" x-text="item.message"></p>
                                            </div>
                                        </div>
                                    </template>

                                    <template x-if="notifications.filter(n => filterTab === 'all' || (filterTab === 'unread' && !n.is_read)).length === 0">
                                        <div class="py-20 text-center space-y-2">
                                            <div class="w-12 h-12 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center mx-auto">
                                                <i data-lucide="bell-off" class="w-6 h-6"></i>
                                            </div>
                                            <h4 class="text-xs font-bold text-slate-700 dark:text-slate-300">No Notifications</h4>
                                            <p class="text-[11px] text-slate-400">You are all caught up with your updates.</p>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>

                @php
                    $fullName = Auth::user()->name ?? 'User';
                    $firstName = explode(' ', trim($fullName))[0] ?? $fullName;
                    $userAvatar = Auth::user()?->employee?->profile_picture;
                @endphp

                <!-- User Profile: Profile Picture & First Name Only -->
                <div class="hidden sm:flex items-center gap-2 pl-2 border-l border-slate-200 dark:border-white/10" title="{{ $fullName }}">
                    @if($userAvatar)
                        <img src="{{ str_starts_with($userAvatar, 'http') ? $userAvatar : asset($userAvatar) }}" 
                             class="w-8 h-8 rounded-full object-cover ring-2 ring-blue-500/20 shrink-0 shadow-xs" 
                             alt="{{ $firstName }}">
                    @else
                        <div class="w-8 h-8 rounded-full bg-gradient-to-tr from-blue-500 to-indigo-600 text-white flex items-center justify-center font-bold text-xs ring-2 ring-blue-500/20 shrink-0 shadow-xs">
                            {{ strtoupper(substr($firstName, 0, 2)) }}
                        </div>
                    @endif
                    <span class="hidden sm:inline-block text-xs font-bold uppercase text-slate-900 dark:text-white leading-none truncate max-w-[120px]">
                        {{ strtoupper($firstName) }}
                    </span>
                </div>

                <!-- Refresh: only in the installed desktop app, which has no browser reload button
                     (phones and tablets pull the page down instead) -->
                <button type="button"
                        x-data="{ show: (window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true) && !window.matchMedia('(pointer: coarse)').matches, spinning: false }"
                        x-show="show" x-cloak
                        @click="spinning = true; window.location.reload()"
                        class="inline-flex items-center p-2 text-slate-500 hover:text-slate-700 hover:bg-slate-100 dark:text-slate-400 dark:hover:text-slate-200 dark:hover:bg-slate-800 rounded-xl transition-all cursor-pointer active:scale-95"
                        title="Refresh (Ctrl+R / ⌘R)" aria-label="Refresh page">
                    <span class="inline-flex" :class="spinning && 'animate-spin'"><i data-lucide="rotate-cw" class="w-4 h-4"></i></span>
                </button>

                <!-- Install as an app (shown only when the browser offers it) -->
                <button type="button"
                        x-data="{ canInstall: !!window.__pwaInstallPrompt }"
                        x-show="canInstall" x-cloak
                        @pwa-installable.window="canInstall = true"
                        @pwa-installed.window="canInstall = false"
                        @click="const p = window.__pwaInstallPrompt; if (!p) return; p.prompt(); p.userChoice.finally(() => { window.__pwaInstallPrompt = null; canInstall = false; })"
                        class="inline-flex items-center gap-1.5 p-2 sm:px-3 text-blue-600 hover:bg-blue-50 dark:text-blue-400 dark:hover:bg-blue-500/10 rounded-xl text-xs font-bold transition-all cursor-pointer active:scale-95"
                        title="Install Loops HR as an app" aria-label="Install app">
                    <i data-lucide="download" class="w-4 h-4"></i>
                    <span class="hidden sm:inline">Install app</span>
                </button>

                <!-- Dark / Light Mode Toggle Button -->
                <button @click="toggleTheme()" 
                        class="p-2 text-slate-500 hover:text-slate-900 hover:bg-slate-100/80 dark:text-slate-400 dark:hover:text-white dark:hover:bg-white/10 rounded-xl transition-all cursor-pointer active:scale-95" 
                        title="Toggle Light/Dark Theme">
                    <i data-lucide="moon" class="w-4 h-4" x-show="theme === 'light'"></i>
                    <i data-lucide="sun" class="w-4 h-4 text-amber-400" x-show="theme === 'dark'" x-cloak></i>
                </button>

                <!-- Sign Out Button -->
                <form method="POST" action="{{ route('logout') }}" class="inline">
                    @csrf
                    <button type="submit" 
                            class="p-2 text-slate-500 hover:text-rose-600 hover:bg-rose-50 dark:text-slate-400 dark:hover:text-rose-400 dark:hover:bg-rose-950/30 rounded-xl transition-all cursor-pointer active:scale-95"
                            title="Sign Out of Portal">
                        <i data-lucide="log-out" class="w-4 h-4"></i>
                    </button>
                </form>
            </div>
        </header>

        <!-- Notification Banner -->
        @if(session('success'))
            <div x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition.opacity.duration.300ms class="bg-gradient-to-r from-emerald-500 to-teal-600 text-white px-3 sm:px-6 py-2.5 text-xs font-extrabold flex items-center justify-between shrink-0 shadow-sm">
                <div class="flex items-center gap-2">
                    <i data-lucide="check-circle" class="w-5 h-5"></i>
                    <span>{{ session('success') }}</span>
                </div>
                <button @click="show = false" class="text-white/80 hover:text-white cursor-pointer"><i data-lucide="x" class="w-5 h-5"></i></button>
            </div>
        @endif

        @if(session('error'))
            <div x-data="{ show: true }" x-init="setTimeout(() => show = false, 5000)" x-show="show" x-transition.opacity.duration.300ms class="bg-gradient-to-r from-rose-500 to-red-600 text-white px-3 sm:px-6 py-2.5 text-xs font-extrabold flex items-center justify-between shrink-0 shadow-sm">
                <div class="flex items-center gap-2">
                    <i data-lucide="alert-circle" class="w-5 h-5"></i>
                    <span>{{ session('error') }}</span>
                </div>
                <button @click="show = false" class="text-white/80 hover:text-white cursor-pointer"><i data-lucide="x" class="w-5 h-5"></i></button>
            </div>
        @endif

        <!-- Main Content Body (Instant Zero-Lag Entrance) -->
        <main class="flex-1 overflow-y-auto overflow-x-hidden p-3 sm:p-3.5 md:p-5 pb-[calc(0.75rem+env(safe-area-inset-bottom))] sm:pb-[calc(0.875rem+env(safe-area-inset-bottom))] md:pb-[calc(1.25rem+env(safe-area-inset-bottom))] min-h-0 flex flex-col">
            {{ $slot ?? '' }}
            @yield('content')
        </main>
    </div>

</div>

<!-- Auto-initialize Lucide Icons & Instant Page Navigation Engine -->
<script>
    // Universal back button handler within module
    window.handleModuleBack = function(event, fallbackUrl) {
        if (event) {
            event.preventDefault();
        }

        // Check if history is available and referrer is from this same site and not identical to current page
        if (window.history.length > 1 && document.referrer) {
            try {
                const refUrl = new URL(document.referrer);
                const currentUrl = new URL(window.location.href);

                if (refUrl.origin === currentUrl.origin && (refUrl.pathname !== currentUrl.pathname || refUrl.search !== currentUrl.search)) {
                    // If returning from form submit, avoid going back into the form if we are not editing
                    const isFormReturn = (refUrl.pathname.endsWith('/edit') || refUrl.pathname.endsWith('/create')) && !currentUrl.pathname.endsWith('/edit');
                    if (!isFormReturn) {
                        window.history.back();
                        return false;
                    }
                }
            } catch (e) {}
        }

        // Fallback navigation
        if (fallbackUrl) {
            window.location.href = fallbackUrl;
            return false;
        }

        window.history.back();
        return false;
    };

    document.addEventListener("DOMContentLoaded", () => {
        if (window.lucide) { lucide.createIcons(); }
    });

    // Instant Page Navigation Engine (Zero-Delay Prefetching on Hover / Touch / Idle)
    (function () {
        const prefetchedUrls = new Set();

        function isPrefetchable(href) {
            if (!href) return false;
            try {
                const url = new URL(href, window.location.origin);
                if (url.origin !== window.location.origin) return false;
                if (url.pathname === window.location.pathname && url.search === window.location.search) return false;
                const path = url.pathname.toLowerCase();
                // Exclude mutation actions, logout, and file downloads
                if (path.includes('logout') || path.includes('delete') || path.includes('destroy') || path.includes('action') || path.includes('export') || path.includes('download')) {
                    return false;
                }
                return true;
            } catch (err) {
                return false;
            }
        }

        function prefetch(url) {
            if (!isPrefetchable(url) || prefetchedUrls.has(url)) return;
            prefetchedUrls.add(url);

            const link = document.createElement('link');
            link.rel = 'prefetch';
            link.href = url;
            link.as = 'document';
            document.head.appendChild(link);
        }

        // 1. Prefetch immediately on mouse hover or pointer down
        document.addEventListener('pointerover', (e) => {
            const anchor = e.target.closest('a');
            if (anchor && anchor.href) {
                prefetch(anchor.href);
            }
        }, { passive: true });

        // 2. Prefetch on mobile touchstart
        document.addEventListener('touchstart', (e) => {
            const anchor = e.target.closest('a');
            if (anchor && anchor.href) {
                prefetch(anchor.href);
            }
        }, { passive: true });

        // 3. Background idle prefetch for primary navigation links (Sidebar & Header)
        function prefetchCoreNavigation() {
            const coreLinks = document.querySelectorAll('aside a[href], header a[href]');
            coreLinks.forEach((a) => {
                if (a.href) prefetch(a.href);
            });
        }

        if ('requestIdleCallback' in window) {
            requestIdleCallback(prefetchCoreNavigation, { timeout: 1200 });
        } else {
            setTimeout(prefetchCoreNavigation, 800);
        }
    })();

    // Global auto-expanding input fields & textareas
    function autoExpandField(el) {
        if (!el || el.tagName !== 'TEXTAREA') return;
        el.style.height = 'auto';
        el.style.height = Math.max(38, el.scrollHeight) + 'px';
    }

    document.addEventListener('input', (e) => {
        if (e.target && (e.target.matches('textarea.auto-expand') || e.target.classList.contains('auto-expand'))) {
            autoExpandField(e.target);
        }
    });

    document.addEventListener('focusin', (e) => {
        if (e.target && (e.target.matches('textarea.auto-expand') || e.target.classList.contains('auto-expand'))) {
            autoExpandField(e.target);
        }
    });

    window.addEventListener('load', () => {
        document.querySelectorAll('textarea.auto-expand').forEach(autoExpandField);
    });
</script>

<!-- Global Delete Confirmation Modal -->
<div id="globalDeleteConfirmModal" class="sheet-backdrop hidden fixed inset-0 z-[100] bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="sheet bg-white dark:bg-[#1a2234] rounded-2xl border border-slate-200 dark:border-slate-700/80 w-full max-w-sm p-5 space-y-4 shadow-2xl">
        <div class="flex items-start gap-3">
            <div class="w-9 h-9 rounded-xl bg-rose-100 dark:bg-rose-950/60 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0">
                <i data-lucide="trash-2" class="w-4 h-4"></i>
            </div>
            <div>
                <h3 class="text-sm font-black text-slate-900 dark:text-white">Confirm Deletion</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Are you sure you want to delete this record? This action cannot be undone.</p>
            </div>
        </div>
        <div class="flex items-center justify-end gap-2 pt-2">
            <button type="button" id="globalDeleteCancelBtn" class="px-3.5 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 text-xs font-bold hover:bg-slate-200 dark:hover:bg-slate-700 cursor-pointer">
                Cancel
            </button>
            <button type="button" id="globalDeleteConfirmBtn" class="px-3.5 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-xs cursor-pointer">
                Delete
            </button>
        </div>
    </div>
</div>

<script>
(() => {
    let pendingDeleteForm = null;
    const modal = document.getElementById('globalDeleteConfirmModal');
    const cancelBtn = document.getElementById('globalDeleteCancelBtn');
    const confirmBtn = document.getElementById('globalDeleteConfirmBtn');

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('button, input[type="submit"]');
        if (!btn) return;
        const form = btn.closest('form');
        if (!form) return;
        const methodInput = form.querySelector('input[name="_method"][value="DELETE"]');
        if (methodInput) {
            e.preventDefault();
            e.stopImmediatePropagation();
            pendingDeleteForm = form;
            modal.classList.remove('hidden');
        }
    }, true);

    cancelBtn.addEventListener('click', () => {
        pendingDeleteForm = null;
        modal.classList.add('hidden');
    });

    confirmBtn.addEventListener('click', () => {
        if (pendingDeleteForm) {
            const formToSubmit = pendingDeleteForm;
            pendingDeleteForm = null;
            modal.classList.add('hidden');
            formToSubmit.submit();
        }
    });
})();
</script>
<script>
(() => {
    let activePopup = null;
    let activeInput = null;
    const months = ['January','February','March','April','May','June','July','August','September','October','November','December'];

    function closePopup() {
        if (activePopup) { activePopup.remove(); activePopup = null; }
        activeInput = null;
    }

    function renderCalendar(input, year, month) {
        if (activePopup) activePopup.remove();
        const rect = input.getBoundingClientRect();
        const popup = document.createElement('div');
        popup.className = 'fixed z-[9999] w-72 rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-[#111927] p-4 shadow-2xl text-slate-800 dark:text-slate-100';
        popup.style.top = Math.min(window.innerHeight - 340, rect.bottom + 6) + 'px';
        popup.style.left = Math.min(window.innerWidth - 300, Math.max(8, rect.left)) + 'px';

        const firstDay = (new Date(year, month, 1).getDay() + 6) % 7;
        const daysInMonth = new Date(year, month + 1, 0).getDate();
        const prevDays = new Date(year, month, 0).getDate();
        const selected = input.value || '';

        let html = `<div class="flex items-center justify-between mb-3">
            <button type="button" data-nav="-1" class="w-7 h-7 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-sm font-bold cursor-pointer">&lsaquo;</button>
            <span class="text-xs font-bold">${months[month]} ${year}</span>
            <button type="button" data-nav="1" class="w-7 h-7 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-sm font-bold cursor-pointer">&rsaquo;</button>
        </div>
        <div class="grid grid-cols-7 gap-1 text-center text-[11px] font-semibold text-slate-400 mb-1.5">
            <span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span><span>Su</span>
        </div>
        <div class="grid grid-cols-7 gap-1 text-center text-xs tabular-nums">`;

        for (let i = firstDay - 1; i >= 0; i--) {
            html += `<span class="h-8 w-8 mx-auto flex items-center justify-center text-slate-300 dark:text-slate-600">${prevDays - i}</span>`;
        }
        for (let d = 1; d <= daysInMonth; d++) {
            const mm = String(month + 1).padStart(2, '0');
            const dd = String(d).padStart(2, '0');
            const iso = `${year}-${mm}-${dd}`;
            const isSel = selected === iso;
            html += `<button type="button" data-date="${iso}" class="h-8 w-8 mx-auto rounded-lg flex items-center justify-center transition-colors cursor-pointer ${isSel ? 'bg-indigo-600 text-white font-bold shadow-sm' : 'hover:bg-slate-100 dark:hover:bg-slate-800'}">${d}</button>`;
        }
        const total = firstDay + daysInMonth;
        for (let i = 1; total + i <= 42; i++) {
            html += `<span class="h-8 w-8 mx-auto flex items-center justify-center text-slate-300 dark:text-slate-600">${i}</span>`;
        }
        html += '</div>';
        popup.innerHTML = html;

        popup.addEventListener('click', (e) => {
            e.stopPropagation();
            const nav = e.target.closest('[data-nav]');
            if (nav) {
                const delta = parseInt(nav.dataset.nav, 10);
                let nm = month + delta, ny = year;
                if (nm < 0) { nm = 11; ny--; }
                if (nm > 11) { nm = 0; ny++; }
                renderCalendar(input, ny, nm);
                return;
            }
            const btn = e.target.closest('[data-date]');
            if (btn) {
                input.value = btn.dataset.date;
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.dispatchEvent(new Event('change', { bubbles: true }));
                closePopup();
            }
        });

        document.body.appendChild(popup);
        activePopup = popup;
        activeInput = input;
    }

    document.addEventListener('click', (e) => {
        const input = e.target.closest('input[type="date"]');
        if (input) {
            e.preventDefault();
            const ref = input.value ? new Date(input.value + 'T00:00:00') : new Date();
            renderCalendar(input, ref.getFullYear(), ref.getMonth());
            return;
        }
        if (activePopup && !activePopup.contains(e.target)) closePopup();
    });
})();
</script>
<script>
(() => {
    let timePopup = null;
    function closeTime() { if (timePopup) { timePopup.remove(); timePopup = null; } }

    function renderTime(input) {
        closeTime();
        const rect = input.getBoundingClientRect();
        const popup = document.createElement('div');
        const isDark = document.documentElement.classList.contains('dark');
        popup.className = 'rounded-2xl border p-3 shadow-2xl';
        popup.style.position = 'fixed';
        popup.style.zIndex = '999999';
        popup.style.width = '240px';
        popup.style.backgroundColor = isDark ? '#111927' : '#ffffff';
        popup.style.borderColor = isDark ? '#334155' : '#e2e8f0';
        popup.style.color = isDark ? '#f1f5f9' : '#1e293b';
        popup.style.top = Math.min(window.innerHeight - 260, rect.bottom + 6) + 'px';
        popup.style.left = Math.min(window.innerWidth - 250, Math.max(8, rect.left)) + 'px';

        const [h24Str, mStr] = (input.value || '09:00').split(':');
        let h24 = parseInt(h24Str || '9', 10);
        let m = parseInt(mStr || '0', 10);
        let ampm = h24 >= 12 ? 'PM' : 'AM';
        let h12 = h24 % 12 || 12;

        function updateVal() {
            let finalH = h12 % 12 + (ampm === 'PM' ? 12 : 0);
            input.value = String(finalH).padStart(2, '0') + ':' + String(m).padStart(2, '0');
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function draw() {
            let hrs = '';
            for (let i = 1; i <= 12; i++) {
                hrs += `<button type="button" data-h="${i}" class="w-full py-1.5 rounded-lg text-xs font-semibold cursor-pointer ${h12 === i ? 'bg-indigo-600 text-white font-bold shadow-sm' : 'hover:bg-slate-100 dark:hover:bg-slate-800'}">${String(i).padStart(2, '0')}</button>`;
            }
            let mins = '';
            for (let i = 0; i < 60; i += 1) {
                mins += `<button type="button" data-m="${i}" class="w-full py-1.5 rounded-lg text-xs font-semibold cursor-pointer ${m === i ? 'bg-indigo-600 text-white font-bold shadow-sm' : 'hover:bg-slate-100 dark:hover:bg-slate-800'}">${String(i).padStart(2, '0')}</button>`;
            }
            popup.innerHTML = `<div class="grid grid-cols-3 gap-2 text-center">
                <div style="max-height:192px;overflow-y:auto;" class="space-y-1 pr-1">${hrs}</div>
                <div style="max-height:192px;overflow-y:auto;" class="space-y-1 pr-1">${mins}</div>
                <div class="space-y-1">
                    <button type="button" data-ap="AM" class="w-full py-1.5 rounded-lg text-xs font-semibold cursor-pointer ${ampm === 'AM' ? 'bg-indigo-600 text-white font-bold shadow-sm' : 'hover:bg-slate-100 dark:hover:bg-slate-800'}">AM</button>
                    <button type="button" data-ap="PM" class="w-full py-1.5 rounded-lg text-xs font-semibold cursor-pointer ${ampm === 'PM' ? 'bg-indigo-600 text-white font-bold shadow-sm' : 'hover:bg-slate-100 dark:hover:bg-slate-800'}">PM</button>
                </div>
            </div>`;
        }
        draw();

        popup.addEventListener('click', (e) => {
            e.stopPropagation();
            const hb = e.target.closest('[data-h]');
            const mb = e.target.closest('[data-m]');
            const ap = e.target.closest('[data-ap]');
            if (hb) { h12 = parseInt(hb.dataset.h, 10); updateVal(); draw(); }
            if (mb) { m = parseInt(mb.dataset.m, 10); updateVal(); draw(); }
            if (ap) { ampm = ap.dataset.ap; updateVal(); draw(); }
        });

        document.body.appendChild(popup);
        timePopup = popup;
    }

    document.addEventListener('click', (e) => {
        const input = e.target.closest('input[type="time"]');
        if (input) { e.preventDefault(); renderTime(input); return; }
        if (timePopup && !timePopup.contains(e.target)) closeTime();
    });
})();
</script>
@include('partials.pwa-pull-refresh')
</body>
</html>
