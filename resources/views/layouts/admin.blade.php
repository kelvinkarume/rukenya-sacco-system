<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel - Rukenya SACCO</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script src="https://unpkg.com/alpinejs" defer></script>

    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <style>
        #admin-sidebar a[aria-current="page"] {
            background-color: rgb(15 23 42 / 35%);
            font-weight: 600;
        }

        @media (prefers-reduced-motion: reduce) {
            #admin-sidebar,
            [x-transition] {
                transition-duration: 0.01ms !important;
            }
        }
    </style>
</head>

<body class="bg-gray-100 overflow-x-hidden">

<a href="#admin-main-content" class="sr-only z-[60] rounded bg-white px-4 py-3 text-blue-900 focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:ring-2 focus:ring-blue-700">
    Skip to main content
</a>

<div
    x-data="{
        menuOpen: false,
        isMobile: window.matchMedia('(max-width: 1023px)').matches,
        memberOpen: @json(request()->routeIs('admin.members*')),
        savingsOpen: @json(request()->routeIs('admin.savings*')),
        loanOpen: @json(request()->routeIs('admin.loans*')),
        paymentOpen: @json(request()->routeIs('admin.payments*')),
        reportOpen: @json(request()->routeIs('admin.reports*')),
        settingsOpen: @json(request()->routeIs('admin.settings*'))
    }"
    @resize.window="isMobile = window.matchMedia('(max-width: 1023px)').matches"
    @keydown.escape.window="if (menuOpen) { menuOpen = false; $nextTick(() => $refs.menuButton.focus()) }"
    class="min-h-screen flex"
>

    <!-- OVERLAY -->
    <div x-show="menuOpen"
         x-transition.opacity
         @click="menuOpen = false; $nextTick(() => $refs.menuButton.focus())"
         aria-hidden="true"
         class="fixed inset-0 bg-black/60 backdrop-blur-sm z-40 lg:hidden">
    </div>

    <!-- SIDEBAR -->
    <aside
        id="admin-sidebar"
        aria-label="Admin sidebar"
        :inert="isMobile && !menuOpen"
        class="fixed lg:fixed top-0 left-0 h-screen overflow-y-auto w-72 bg-gradient-to-b from-amber-700 via-yellow-700 to-orange-800 shadow-2xl z-50 transform transition-all duration-300"
        :class="menuOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
    >

        <!-- LOGO -->
        <div class="px-6 py-6 border-b border-slate-800">

            <div class="flex items-center gap-3">

                <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-emerald-400 to-cyan-500 flex items-center justify-center shadow-lg">
                    <i class="fas fa-user-shield text-xl text-white"></i>
                </div>

                <div>
                    <p class="font-bold text-lg tracking-wide">
                        Admin Panel
                    </p>

                    <p class="text-xs text-emerald-200">
                        Rukenya SACCO
                    </p>
                </div>

            </div>

        </div>

        <!-- NAVIGATION -->
        <nav aria-label="Admin navigation" class="px-4 py-6 space-y-2">

            <p class="text-xs uppercase text-emerald-100 px-3 mb-2 tracking-widest font-semibold">
                Main Menu
            </p>

            <!-- DASHBOARD -->
            <a href="{{ route('admin.dashboard') }}"
               aria-current="{{ request()->routeIs('admin.dashboard') ? 'page' : 'false' }}"
               class="flex items-center gap-3 rounded-2xl px-4 py-3 text-white shadow-lg transition-all duration-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-white {{ request()->routeIs('admin.dashboard') ? 'bg-gradient-to-r from-emerald-500 to-cyan-500' : 'hover:bg-slate-800/40' }}">

                <i class="fas fa-gauge"></i>

                <span class="font-medium">
                    Dashboard
                </span>

            </a>

            <!-- MEMBERS -->
            <div>

                <button
                    type="button"
                    @click="memberOpen = !memberOpen"
                    :aria-expanded="memberOpen.toString()"
                    aria-controls="admin-members-links"
                    class="w-full flex items-center justify-between rounded-2xl px-4 py-3 transition-all duration-300 hover:bg-slate-800/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                >

                    <div class="flex items-center gap-3">

                        <div class="w-10 h-10 rounded-xl bg-blue-500/20 flex items-center justify-center text-blue-200">
                            <i class="fas fa-users"></i>
                        </div>

                        <span class="font-medium">
                            Members
                        </span>

                    </div>

                    <i
                        class="fas fa-chevron-down text-xs transition-transform duration-300"
                        :class="memberOpen ? 'rotate-180' : ''"
                    ></i>

                </button>

                <div
                    id="admin-members-links"
                    x-show="memberOpen"
                    x-transition
                    class="ml-5 mt-2 space-y-2 border-l border-slate-300/30 pl-4"
                >

                    <a href="{{ route('admin.members') }}"
                       aria-current="{{ request()->routeIs('admin.members') || request()->routeIs('admin.members.show') ? 'page' : 'false' }}"
                       class="block rounded-xl px-3 py-2 text-sm text-white transition hover:bg-slate-800/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                        View Members
                    </a>

                </div>

            </div>

            <!-- SAVINGS -->
            <div>

                <button
                    type="button"
                    @click="savingsOpen = !savingsOpen"
                    :aria-expanded="savingsOpen.toString()"
                    aria-controls="admin-savings-links"
                    class="w-full flex items-center justify-between rounded-2xl px-4 py-3 transition-all duration-300 hover:bg-slate-800/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                >

                    <div class="flex items-center gap-3">

                        <div class="w-10 h-10 rounded-xl bg-emerald-500/20 flex items-center justify-center text-emerald-200">
                            <i class="fas fa-piggy-bank"></i>
                        </div>

                        <span class="font-medium">
                            Savings
                        </span>

                    </div>

                    <i
                        class="fas fa-chevron-down text-xs transition-transform duration-300"
                        :class="savingsOpen ? 'rotate-180' : ''"
                    ></i>

                </button>

                <div
                    id="admin-savings-links"
                    x-show="savingsOpen"
                    x-transition
                    class="ml-5 mt-2 space-y-2 border-l border-slate-300/30 pl-4"
                >

                    <a href="{{ route('admin.savings') }}"
                       aria-current="{{ request()->routeIs('admin.savings') || request()->routeIs('admin.savings.show') ? 'page' : 'false' }}"
                       class="block rounded-xl px-3 py-2 text-sm text-white transition hover:bg-slate-800/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                        Savings
                    </a>

                    <a href="{{ route('admin.savings.withdrawals') }}"
                       aria-current="{{ request()->routeIs('admin.savings.withdrawals*') ? 'page' : 'false' }}"
                       class="block rounded-xl px-3 py-2 text-sm text-white transition hover:bg-slate-800/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                        Withdrawals
                    </a>

                </div>

            </div>

            <!-- LOANS -->
            <div>

                <button
                    type="button"
                    @click="loanOpen = !loanOpen"
                    :aria-expanded="loanOpen.toString()"
                    aria-controls="admin-loans-links"
                    class="w-full flex items-center justify-between rounded-2xl px-4 py-3 transition-all duration-300 hover:bg-slate-800/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                >

                    <div class="flex items-center gap-3">

                        <div class="w-10 h-10 rounded-xl bg-cyan-500/20 flex items-center justify-center text-cyan-200">
                            <i class="fas fa-hand-holding-dollar"></i>
                        </div>

                        <span class="font-medium">
                            Loans
                        </span>

                    </div>

                    <i
                        class="fas fa-chevron-down text-xs transition-transform duration-300"
                        :class="loanOpen ? 'rotate-180' : ''"
                    ></i>

                </button>

                <div
                    id="admin-loans-links"
                    x-show="loanOpen"
                    x-transition
                    class="ml-5 mt-2 space-y-2 border-l border-slate-300/30 pl-4"
                >

                    <a href="{{ route('admin.loans.applications') }}"
                       aria-current="{{ request()->routeIs('admin.loans.applications') ? 'page' : 'false' }}"
                       class="block rounded-xl px-3 py-2 text-sm text-white transition hover:bg-slate-800/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                        Loan Applications
                    </a>

                    <a href="{{ route('admin.loans.active') }}"
                       aria-current="{{ request()->routeIs('admin.loans.active') || request()->routeIs('admin.loans.member') ? 'page' : 'false' }}"
                       class="block rounded-xl px-3 py-2 text-sm text-white transition hover:bg-slate-800/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                        Active Loans
                    </a>

                    <a href="{{ route('admin.loans.repayments') }}"
                       aria-current="{{ request()->routeIs('admin.loans.repayments*') ? 'page' : 'false' }}"
                       class="block rounded-xl px-3 py-2 text-sm text-white transition hover:bg-slate-800/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                        Repayment History
                    </a>

                </div>

            </div>

            <!-- PAYMENTS -->
            <div>

                <button
                    type="button"
                    @click="paymentOpen = !paymentOpen"
                    :aria-expanded="paymentOpen.toString()"
                    aria-controls="admin-payments-links"
                    class="w-full flex items-center justify-between rounded-2xl px-4 py-3 transition-all duration-300 hover:bg-slate-800/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                >

                    <div class="flex items-center gap-3">

                        <div class="w-10 h-10 rounded-xl bg-yellow-500/20 flex items-center justify-center text-yellow-200">
                            <i class="fas fa-money-bill"></i>
                        </div>

                        <span class="font-medium">
                            Payments
                        </span>

                    </div>

                    <i
                        class="fas fa-chevron-down text-xs transition-transform duration-300"
                        :class="paymentOpen ? 'rotate-180' : ''"
                    ></i>

                </button>

                <div
                    id="admin-payments-links"
                    x-show="paymentOpen"
                    x-transition
                    class="ml-5 mt-2 space-y-2 border-l border-slate-300/30 pl-4"
                >

                    <a href="{{ route('admin.payments') }}"
                       aria-current="{{ request()->routeIs('admin.payments') ? 'page' : 'false' }}"
                       class="block rounded-xl px-3 py-2 text-sm text-white transition hover:bg-slate-800/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                        All Payments
                    </a>

                    <a href="{{ route('admin.payments.overdue') }}"
                       aria-current="{{ request()->routeIs('admin.payments.overdue') ? 'page' : 'false' }}"
                       class="block rounded-xl px-3 py-2 text-sm text-white transition hover:bg-slate-800/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                        Overdue Loans
                    </a>

                    <a href="{{ route('admin.payments.profit') }}"
                       aria-current="{{ request()->routeIs('admin.payments.profit') ? 'page' : 'false' }}"
                       class="block rounded-xl px-3 py-2 text-sm text-white transition hover:bg-slate-800/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                        Total Profits
                    </a>

                </div>

            </div>

            <!-- REPORTS -->
            <div>

                <button
                    type="button"
                    @click="reportOpen = !reportOpen"
                    :aria-expanded="reportOpen.toString()"
                    aria-controls="admin-reports-links"
                    class="w-full flex items-center justify-between rounded-2xl px-4 py-3 transition-all duration-300 hover:bg-slate-800/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                >

                    <div class="flex items-center gap-3">

                        <div class="w-10 h-10 rounded-xl bg-purple-500/20 flex items-center justify-center text-purple-200">
                            <i class="fas fa-chart-line"></i>
                        </div>

                        <span class="font-medium">
                            Reports
                        </span>

                    </div>

                    <i
                        class="fas fa-chevron-down text-xs transition-transform duration-300"
                        :class="reportOpen ? 'rotate-180' : ''"
                    ></i>

                </button>

                <div
                    id="admin-reports-links"
                    x-show="reportOpen"
                    x-transition
                    class="ml-5 mt-2 space-y-2 border-l border-slate-300/30 pl-4"
                >

                    <a href="{{ route('admin.reports.loans') }}"
                       aria-current="{{ request()->routeIs('admin.reports.loans') ? 'page' : 'false' }}"
                       class="block rounded-xl px-3 py-2 text-sm text-white transition hover:bg-slate-800/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                        <i class="fas fa-hand-holding-dollar mr-2"></i> Loan Reports
                    </a>

                    <a href="{{ route('admin.reports.repayments') }}"
                       aria-current="{{ request()->routeIs('admin.reports.repayments') ? 'page' : 'false' }}"
                       class="block rounded-xl px-3 py-2 text-sm text-white transition hover:bg-slate-800/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                        <i class="fas fa-money-check mr-2"></i> Repayments Reports
                    </a>

                    <a href="{{ route('admin.reports.savings') }}"
                       aria-current="{{ request()->routeIs('admin.reports.savings') ? 'page' : 'false' }}"
                       class="block rounded-xl px-3 py-2 text-sm text-white transition hover:bg-slate-800/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                        <i class="fas fa-piggy-bank mr-2"></i> Savings Report
                    </a>

                    <a href="{{ route('admin.reports.overdue') }}"
                       aria-current="{{ request()->routeIs('admin.reports.overdue') ? 'page' : 'false' }}"
                       class="block rounded-xl px-3 py-2 text-sm text-white transition hover:bg-slate-800/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                        <i class="fas fa-exclamation-triangle mr-2"></i> Overdue Reports
                    </a>

                    <a href="{{ route('admin.reports.profit') }}"
                       aria-current="{{ request()->routeIs('admin.reports.profit') ? 'page' : 'false' }}"
                       class="block rounded-xl px-3 py-2 text-sm text-white transition hover:bg-slate-800/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                        <i class="fas fa-chart-line mr-2"></i> Profit Reports
                    </a>

                    <a href="{{ route('admin.reports.savings-withdrawals') }}"
                       aria-current="{{ request()->routeIs('admin.reports.savings-withdrawals') ? 'page' : 'false' }}"
                       class="block rounded-xl px-3 py-2 text-sm text-white transition hover:bg-slate-800/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                        <i class="fas fa-money-bill-wave mr-2"></i> Savings Withdrawals Reports
                    </a>

                </div>

            </div>

            <a href="{{ route('admin.audit-logs') }}"
               aria-current="{{ request()->routeIs('admin.audit-logs') ? 'page' : 'false' }}"
               class="flex items-center gap-3 rounded-2xl px-4 py-3 font-medium text-white transition hover:bg-slate-800/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                <i class="fas fa-clipboard-list" aria-hidden="true"></i>
                <span>Admin audit log</span>
            </a>

            <!-- SETTINGS -->
            <div>

                <button
                    type="button"
                    @click="settingsOpen = !settingsOpen"
                    :aria-expanded="settingsOpen.toString()"
                    aria-controls="admin-settings-links"
                    class="w-full flex items-center justify-between rounded-2xl px-4 py-3 transition-all duration-300 hover:bg-slate-800/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                >

                    <div class="flex items-center gap-3">

                        <div class="w-10 h-10 rounded-xl bg-orange-500/20 flex items-center justify-center text-orange-200">
                            <i class="fas fa-gear"></i>
                        </div>

                        <span class="font-medium">
                            Settings
                        </span>

                    </div>

                    <i
                        class="fas fa-chevron-down text-xs transition-transform duration-300"
                        :class="settingsOpen ? 'rotate-180' : ''"
                    ></i>

                </button>

                <div
                    id="admin-settings-links"
                    x-show="settingsOpen"
                    x-transition
                    class="ml-5 mt-2 space-y-2 border-l border-slate-300/30 pl-4"
                >

                    <a href="{{ route('admin.settings') }}"
                       aria-current="{{ request()->routeIs('admin.settings') ? 'page' : 'false' }}"
                       class="block rounded-xl px-3 py-2 text-sm text-white transition hover:bg-slate-800/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                        SACCO Settings
                    </a>

                </div>

            </div>

            <!-- LOGOUT -->
            <form method="POST" action="{{ route('logout') }}" class="mt-6">
                @csrf

                <button
                    type="submit"
                    class="w-full rounded-2xl bg-gradient-to-r from-red-500 to-rose-600 py-3 font-semibold shadow-lg transition-all duration-300 hover:opacity-90 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                >
                    <i class="fas fa-right-from-bracket mr-2"></i>
                    Logout
                </button>

            </form>

        </nav>

    </aside>

    <!-- MAIN CONTENT -->
    <div class="flex min-w-0 flex-1 flex-col lg:ml-72">

        <!-- TOP NAVBAR -->
        <header class="sticky top-0 z-30 flex min-h-16 items-center justify-between gap-3 border-b border-blue-800 bg-blue-700 px-3 shadow-lg sm:min-h-20 sm:px-6">
            <!-- MENU BUTTON LEFT -->
            <div class="flex min-w-0 items-center">
                <button
                    type="button"
                    x-ref="menuButton"
                    @click="menuOpen = !menuOpen"
                    :aria-label="menuOpen ? 'Close admin navigation' : 'Open admin navigation'"
                    :aria-expanded="menuOpen.toString()"
                    aria-controls="admin-sidebar"
                    class="mr-3 shrink-0 rounded p-2 text-xl text-white transition hover:text-blue-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-white sm:mr-4 sm:text-2xl lg:hidden"
                >
                    <i class="fas" :class="menuOpen ? 'fa-xmark' : 'fa-bars'" aria-hidden="true"></i>
                </button>

               <h2 class="truncate text-base font-bold tracking-wide text-white sm:text-xl">
                    Rukenya SACCO
                </h2>
            </div>

            <!-- NOTIFICATIONS RIGHT -->
            <div class="flex shrink-0 items-center space-x-2 sm:space-x-4" x-data="{
                notificationOpen: false,
                pendingLoans: @json($pendingLoans ?? []),
                pendingWithdrawals: @json($pendingWithdrawals ?? [])
            }" @keydown.escape.window="if (notificationOpen) { notificationOpen = false; $nextTick(() => $refs.notificationButton.focus()) }">

                <!-- NOTIFICATION BELL -->
                <div class="relative">
                    <button
                        type="button"
                        x-ref="notificationButton"
                        @click="notificationOpen = !notificationOpen"
                        :aria-expanded="notificationOpen.toString()"
                        aria-controls="admin-pending-actions"
                        :aria-label="'Pending admin actions: ' + (pendingLoans.length + pendingWithdrawals.length)"
                        class="relative rounded-lg p-2 text-white transition hover:bg-blue-600 hover:text-blue-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                    >
                        <i class="fas fa-bell text-xl" aria-hidden="true"></i>

                        <!-- NOTIFICATION COUNT BADGE -->
                        <span
                            x-show="pendingLoans.length + pendingWithdrawals.length > 0"
                            aria-hidden="true"
                            class="absolute -top-1 -right-1 bg-red-500 text-white text-xs rounded-full h-5 w-5 flex items-center justify-center font-bold"
                            x-text="pendingLoans.length + pendingWithdrawals.length"
                        ></span>
                    </button>

                    <!-- NOTIFICATION DROPDOWN -->
                    <div
                        id="admin-pending-actions"
                        role="region"
                        aria-label="Pending administrative actions"
                        x-show="notificationOpen"
                        @click.away="notificationOpen = false"
                        x-transition
                        class="absolute right-0 z-50 mt-2 max-h-96 w-72 max-w-[calc(100vw-1.5rem)] overflow-y-auto rounded-lg border bg-white shadow-xl sm:w-80"
                    >

                        <!-- HEADER -->
                        <div class="px-4 py-3 border-b bg-gray-50 rounded-t-lg">
                            <h3 class="font-semibold text-gray-800">Pending Actions</h3>
                        </div>

                        <!-- NO NOTIFICATIONS -->
                        <div
                            x-show="pendingLoans.length === 0 && pendingWithdrawals.length === 0"
                            class="px-4 py-6 text-center text-gray-500"
                        >
                            <i class="fas fa-check-circle text-2xl mb-2" aria-hidden="true"></i>
                            <p>No pending items</p>
                        </div>

                        <!-- PENDING LOANS -->
                        <template x-for="loan in pendingLoans" :key="loan.id">
                            <div class="px-4 py-3 border-b hover:bg-gray-50">
                                <div>
                                    <p class="font-medium text-gray-800">
                                        <i class="fas fa-hand-holding-dollar text-blue-500 mr-2"></i>
                                        Loan Application
                                    </p>
                                    <p class="text-sm text-gray-600">
                                        <span x-text="loan.user.name"></span> - KES <span x-text="loan.amount.toLocaleString()"></span>
                                    </p>
                                    <p class="text-xs text-gray-400" x-text="new Date(loan.created_at).toLocaleDateString()"></p>
                                </div>
                            </div>
                        </template>

                        <!-- PENDING WITHDRAWALS -->
                        <template x-for="withdrawal in pendingWithdrawals" :key="withdrawal.id">
                            <div class="px-4 py-3 border-b hover:bg-gray-50">
                                <div>
                                    <p class="font-medium text-gray-800">
                                        <i class="fas fa-money-bill-wave text-orange-500 mr-2"></i>
                                        Savings Withdrawal
                                    </p>
                                    <p class="text-sm text-gray-600">
                                        <span x-text="withdrawal.user.name"></span> - KES <span x-text="withdrawal.amount.toLocaleString()"></span>
                                    </p>
                                    <p class="text-xs text-gray-400" x-text="new Date(withdrawal.created_at).toLocaleDateString()"></p>
                                </div>
                            </div>
                        </template>

                        <!-- FOOTER -->
                        <div class="px-4 py-3 bg-gray-50 border-t text-center">
                            <a href="{{ route('admin.notifications') }}" class="rounded text-sm font-medium text-blue-700 hover:text-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700">
                                <i class="fas fa-arrow-right mr-1" aria-hidden="true"></i> View all pending actions
                            </a>
                        </div>

                    </div>
                </div>

                <!-- USER MENU -->
                <div class="flex items-center space-x-2">
                    <span class="hidden max-w-32 truncate text-sm text-white sm:inline">{{ auth()->user()->name }}</span>
                    <form method="POST" action="{{ route('logout') }}" class="inline">
                        @csrf
                        <button type="submit" class="rounded px-2 py-1 text-sm text-white transition hover:text-blue-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                            <i class="fas fa-sign-out-alt sm:mr-1"></i><span class="hidden sm:inline">Logout</span>
                        </button>
                    </form>
                </div>

            </div>

        </header>

        <!-- CONTENT -->
        <main id="admin-main-content" tabindex="-1" class="w-full min-w-0 p-3 sm:p-6 focus:outline-none">
            @if(session('success') || session('status'))
                <div role="status" aria-live="polite" class="mb-4 rounded-lg border border-green-300 bg-green-50 p-4 text-sm font-medium text-green-900">
                    {{ session('success') ?? session('status') }}
                </div>
            @endif

            @if(session('error'))
                <div role="alert" class="mb-4 rounded-lg border border-red-300 bg-red-50 p-4 text-sm font-medium text-red-900">
                    {{ session('error') }}
                </div>
            @endif

            @if($errors->any())
                <div role="alert" aria-labelledby="admin-validation-errors" class="mb-4 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-900">
                    <h2 id="admin-validation-errors" class="font-semibold">Please review the following:</h2>
                    <ul class="mt-2 list-inside list-disc">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>

    </div>

</div>

</body>
</html>