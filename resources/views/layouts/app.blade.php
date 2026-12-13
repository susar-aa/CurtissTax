@extends('layouts.base')

@section('body')
@php
    $authUser = auth()->user();
    $businessId = $currentBusiness->id ?? null;
    $canViewInvoices = $authUser->hasPermission('invoices.view', $businessId);
    $canViewCustomers = $authUser->hasPermission('customers.view', $businessId);
    $canViewProducts = $authUser->hasPermission('products.view', $businessId);
    $canViewPayments = $authUser->hasPermission('payments.view', $businessId);
    $canViewSuppliers = $authUser->hasPermission('suppliers.view', $businessId);
    $canViewExpenses = $authUser->hasPermission('expenses.view', $businessId);
    $canViewReports = $authUser->hasPermission('reports.view', $businessId);
    $canViewTeam = $authUser->hasPermission('team.view', $businessId);
    $canViewBusiness = $authUser->hasPermission('business.view', $businessId);
    $canViewSubscription = $authUser->hasPermission('subscription.view', $businessId);
    $canViewAudits = $authUser->hasPermission('audit.view', $businessId);

    $salesModuleSlugs = ['quotations', 'delivery-notes', 'credit-notes', 'debit-notes'];
    $isSalesRoute = request()->routeIs('app.tax-invoices.*') || request()->routeIs('app.commercial-invoices.*') || (request()->routeIs('app.modules.show') && in_array(request()->route('module'), $salesModuleSlugs, true));
    $userRoleLabel = $authUser->roleInBusiness($businessId) ? __('app.role_' . $authUser->roleInBusiness($businessId)) : __('app.role_staff');
@endphp

<div class="min-h-screen flex bg-neutral-950 text-neutral-100"
     x-data="{
         sidebarOpen: false,
         sidebarCollapsed: localStorage.getItem('ct_sidebar_collapsed') === 'true',
         salesOpen: {{ $isSalesRoute ? 'true' : 'false' }},
         profileMenuOpen: false,
         toggleCollapse() {
             this.sidebarCollapsed = !this.sidebarCollapsed;
             localStorage.setItem('ct_sidebar_collapsed', this.sidebarCollapsed);
         }
     }">

    <!-- Mobile Sidebar Backdrop -->
    <div x-show="sidebarOpen"
         x-transition.opacity
         @click="sidebarOpen = false"
         class="fixed inset-0 z-30 bg-black/70 backdrop-blur-sm md:hidden"
         style="display: none;"></div>

    <!-- Sidebar Navigation -->
    <aside class="fixed inset-y-0 left-0 z-40 bg-neutral-900/95 border-r border-neutral-800 flex flex-col transition-all duration-200 md:translate-x-0"
           :class="[
               sidebarOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0',
               sidebarCollapsed ? 'md:w-20 w-64' : 'w-64'
           ]">

        <!-- Business Brand & Logo Header -->
        <div class="h-16 px-4 border-b border-neutral-800 flex items-center justify-between gap-2">
            <a href="{{ route('app.dashboard') }}" class="flex items-center space-x-3 overflow-hidden min-w-0">
                @if(!empty($currentBusiness->logo_path))
                    <img src="{{ route('app.settings.logo') }}"
                         alt="{{ $currentBusiness->name }}"
                         class="w-8 h-8 rounded-lg object-cover border border-neutral-700 flex-shrink-0 bg-neutral-800">
                @else
                    <div class="w-8 h-8 rounded-lg bg-white flex items-center justify-center text-neutral-950 font-bold text-sm flex-shrink-0">
                        {{ strtoupper(substr($currentBusiness->name ?? 'C', 0, 1)) }}
                    </div>
                @endif
                <div class="truncate" x-show="!sidebarCollapsed">
                    <div class="font-bold text-sm tracking-tight text-white leading-tight truncate">{{ $currentBusiness->name ?? __('app.brand') }}</div>
                    <div class="text-[11px] text-neutral-400 truncate">{{ __('app.brand') }}</div>
                </div>
            </a>

            <button @click="sidebarOpen = false" type="button" class="md:hidden text-neutral-400 hover:text-white p-1" aria-label="Close Sidebar">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>

        <!-- Navigation Links -->
        <nav class="flex-1 px-3 py-4 space-y-1 overflow-y-auto text-xs">
            <!-- Dashboard -->
            <a href="{{ route('app.dashboard') }}"
               title="{{ __('app.nav_dashboard') }}"
               class="flex items-center space-x-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('app.dashboard') ? 'bg-neutral-800 text-white font-semibold' : 'text-neutral-400 hover:text-white hover:bg-neutral-800/60' }}"
               :class="sidebarCollapsed ? 'md:justify-center md:px-2' : ''">
                <i data-lucide="layout-dashboard" class="w-4 h-4 flex-shrink-0"></i>
                <span x-show="!sidebarCollapsed" class="truncate">{{ __('app.nav_dashboard') }}</span>
            </a>

            @if($canViewInvoices)
                <!-- Sales Collapsible Group -->
                <div class="pt-1">
                    <button type="button"
                            @click="sidebarCollapsed ? (sidebarCollapsed = false, salesOpen = true) : (salesOpen = !salesOpen)"
                            title="{{ __('app.nav_sales') }}"
                            class="w-full flex items-center justify-between px-3 py-2 rounded-lg font-medium transition {{ $isSalesRoute ? 'bg-neutral-800/80 text-white' : 'text-neutral-400 hover:text-white hover:bg-neutral-800/60' }}"
                            :class="sidebarCollapsed ? 'md:justify-center md:px-2' : ''">
                        <span class="flex items-center space-x-3 min-w-0">
                            <i data-lucide="file-text" class="w-4 h-4 flex-shrink-0"></i>
                            <span x-show="!sidebarCollapsed" class="truncate">{{ __('app.nav_sales') }}</span>
                        </span>
                        <i x-show="!sidebarCollapsed"
                           data-lucide="chevron-down"
                           class="w-3.5 h-3.5 text-neutral-500 transition-transform duration-150 flex-shrink-0"
                           :class="{ 'rotate-180': salesOpen }"></i>
                    </button>

                    <div x-show="salesOpen && !sidebarCollapsed"
                         class="mt-1 ml-4 pl-3 border-l border-neutral-800 space-y-0.5"
                         style="display: none;">
                        @php
                            $salesLinks = [
                                ['slug' => 'tax-invoices', 'route' => route('app.tax-invoices.index'), 'active' => request()->routeIs('app.tax-invoices.*'), 'upcoming' => false, 'label' => __('app.nav_tax_invoices'), 'icon' => 'file-text'],
                                ['slug' => 'commercial-invoices', 'route' => route('app.commercial-invoices.index'), 'active' => request()->routeIs('app.commercial-invoices.*'), 'upcoming' => false, 'label' => __('app.nav_commercial_invoices'), 'icon' => 'file-spreadsheet'],
                                ['slug' => 'quotations', 'route' => route('app.modules.show', 'quotations'), 'active' => request()->routeIs('app.modules.show') && request()->route('module') === 'quotations', 'upcoming' => true, 'label' => __('app.nav_quotations'), 'icon' => 'file-check-2'],
                                ['slug' => 'delivery-notes', 'route' => route('app.modules.show', 'delivery-notes'), 'active' => request()->routeIs('app.modules.show') && request()->route('module') === 'delivery-notes', 'upcoming' => true, 'label' => __('app.nav_delivery_notes'), 'icon' => 'truck'],
                                ['slug' => 'credit-notes', 'route' => route('app.modules.show', 'credit-notes'), 'active' => request()->routeIs('app.modules.show') && request()->route('module') === 'credit-notes', 'upcoming' => true, 'label' => __('app.nav_credit_notes'), 'icon' => 'file-minus'],
                                ['slug' => 'debit-notes', 'route' => route('app.modules.show', 'debit-notes'), 'active' => request()->routeIs('app.modules.show') && request()->route('module') === 'debit-notes', 'upcoming' => true, 'label' => __('app.nav_debit_notes'), 'icon' => 'file-plus'],
                            ];
                        @endphp
                        @foreach($salesLinks as $item)
                            <a href="{{ $item['route'] }}"
                               class="flex items-center justify-between px-2.5 py-1.5 rounded-md transition {{ $item['active'] ? 'bg-neutral-800 text-white font-semibold' : 'text-neutral-400 hover:text-white hover:bg-neutral-800/50' }}">
                                <span class="truncate">{{ $item['label'] }}</span>
                                @if($item['upcoming'])
                                    <span class="text-[9px] uppercase tracking-wider px-1.5 py-0.5 rounded bg-neutral-800/80 text-neutral-500">{{ __('app.nav_upcoming_badge') }}</span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            @if($canViewCustomers)
                <!-- Customers -->
                <a href="{{ route('app.customers.index') }}"
                   title="{{ __('app.nav_customers') }}"
                   class="flex items-center space-x-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('app.customers.*') ? 'bg-neutral-800 text-white font-semibold' : 'text-neutral-400 hover:text-white hover:bg-neutral-800/60' }}"
                   :class="sidebarCollapsed ? 'md:justify-center md:px-2' : ''">
                    <i data-lucide="users" class="w-4 h-4 flex-shrink-0"></i>
                    <span x-show="!sidebarCollapsed" class="truncate">{{ __('app.nav_customers') }}</span>
                </a>
            @endif

            @if($canViewProducts)
                <!-- Products & Services -->
                <a href="{{ route('app.products.index') }}"
                   title="{{ __('app.nav_products') }}"
                   class="flex items-center space-x-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('app.products.*') ? 'bg-neutral-800 text-white font-semibold' : 'text-neutral-400 hover:text-white hover:bg-neutral-800/60' }}"
                   :class="sidebarCollapsed ? 'md:justify-center md:px-2' : ''">
                    <i data-lucide="package" class="w-4 h-4 flex-shrink-0"></i>
                    <span x-show="!sidebarCollapsed" class="truncate">{{ __('app.nav_products') }}</span>
                </a>
            @endif

            @if($canViewPayments)
                <!-- Payments & Receipts -->
                <a href="{{ route('app.modules.show', 'payments') }}"
                   title="{{ __('app.nav_payments') }}"
                   class="flex items-center justify-between px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('app.modules.show') && request()->route('module') === 'payments' ? 'bg-neutral-800 text-white font-semibold' : 'text-neutral-400 hover:text-white hover:bg-neutral-800/60' }}"
                   :class="sidebarCollapsed ? 'md:justify-center md:px-2' : ''">
                    <span class="flex items-center space-x-3 min-w-0">
                        <i data-lucide="wallet" class="w-4 h-4 flex-shrink-0"></i>
                        <span x-show="!sidebarCollapsed" class="truncate">{{ __('app.nav_payments') }}</span>
                    </span>
                    <span x-show="!sidebarCollapsed" class="text-[9px] uppercase tracking-wider px-1.5 py-0.5 rounded bg-neutral-800/80 text-neutral-500">{{ __('app.nav_upcoming_badge') }}</span>
                </a>
            @endif

            @if($canViewSuppliers)
                <!-- Suppliers -->
                <a href="{{ route('app.modules.show', 'suppliers') }}"
                   title="{{ __('app.nav_suppliers') }}"
                   class="flex items-center justify-between px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('app.modules.show') && request()->route('module') === 'suppliers' ? 'bg-neutral-800 text-white font-semibold' : 'text-neutral-400 hover:text-white hover:bg-neutral-800/60' }}"
                   :class="sidebarCollapsed ? 'md:justify-center md:px-2' : ''">
                    <span class="flex items-center space-x-3 min-w-0">
                        <i data-lucide="shopping-bag" class="w-4 h-4 flex-shrink-0"></i>
                        <span x-show="!sidebarCollapsed" class="truncate">{{ __('app.nav_suppliers') }}</span>
                    </span>
                    <span x-show="!sidebarCollapsed" class="text-[9px] uppercase tracking-wider px-1.5 py-0.5 rounded bg-neutral-800/80 text-neutral-500">{{ __('app.nav_upcoming_badge') }}</span>
                </a>
            @endif

            @if($canViewExpenses)
                <!-- Expenses -->
                <a href="{{ route('app.modules.show', 'expenses') }}"
                   title="{{ __('app.nav_expenses') }}"
                   class="flex items-center justify-between px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('app.modules.show') && request()->route('module') === 'expenses' ? 'bg-neutral-800 text-white font-semibold' : 'text-neutral-400 hover:text-white hover:bg-neutral-800/60' }}"
                   :class="sidebarCollapsed ? 'md:justify-center md:px-2' : ''">
                    <span class="flex items-center space-x-3 min-w-0">
                        <i data-lucide="receipt" class="w-4 h-4 flex-shrink-0"></i>
                        <span x-show="!sidebarCollapsed" class="truncate">{{ __('app.nav_expenses') }}</span>
                    </span>
                    <span x-show="!sidebarCollapsed" class="text-[9px] uppercase tracking-wider px-1.5 py-0.5 rounded bg-neutral-800/80 text-neutral-500">{{ __('app.nav_upcoming_badge') }}</span>
                </a>
            @endif

            @if($canViewReports)
                <!-- Reports -->
                <a href="{{ route('app.modules.show', 'reports') }}"
                   title="{{ __('app.nav_reports') }}"
                   class="flex items-center justify-between px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('app.modules.show') && request()->route('module') === 'reports' ? 'bg-neutral-800 text-white font-semibold' : 'text-neutral-400 hover:text-white hover:bg-neutral-800/60' }}"
                   :class="sidebarCollapsed ? 'md:justify-center md:px-2' : ''">
                    <span class="flex items-center space-x-3 min-w-0">
                        <i data-lucide="bar-chart-3" class="w-4 h-4 flex-shrink-0"></i>
                        <span x-show="!sidebarCollapsed" class="truncate">{{ __('app.nav_reports') }}</span>
                    </span>
                    <span x-show="!sidebarCollapsed" class="text-[9px] uppercase tracking-wider px-1.5 py-0.5 rounded bg-neutral-800/80 text-neutral-500">{{ __('app.nav_upcoming_badge') }}</span>
                </a>
            @endif

            @if($canViewTeam || $canViewBusiness || $canViewSubscription || $canViewAudits)
                <div class="pt-3 mt-3 border-t border-neutral-800/80 space-y-1">
                    @if($canViewTeam)
                        <a href="{{ route('app.team.index') }}"
                           title="{{ __('app.nav_team_management') }}"
                           class="flex items-center space-x-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('app.team.*') ? 'bg-neutral-800 text-white font-semibold' : 'text-neutral-400 hover:text-white hover:bg-neutral-800/60' }}"
                           :class="sidebarCollapsed ? 'md:justify-center md:px-2' : ''">
                            <i data-lucide="user-plus" class="w-4 h-4 flex-shrink-0"></i>
                            <span x-show="!sidebarCollapsed" class="truncate">{{ __('app.nav_team_management') }}</span>
                        </a>
                    @endif

                    @if($canViewBusiness)
                        <a href="{{ route('app.settings.index') }}"
                           title="{{ __('app.nav_business_settings') }}"
                           class="flex items-center space-x-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('app.settings.*') ? 'bg-neutral-800 text-white font-semibold' : 'text-neutral-400 hover:text-white hover:bg-neutral-800/60' }}"
                           :class="sidebarCollapsed ? 'md:justify-center md:px-2' : ''">
                            <i data-lucide="building-2" class="w-4 h-4 flex-shrink-0"></i>
                            <span x-show="!sidebarCollapsed" class="truncate">{{ __('app.nav_business_settings') }}</span>
                        </a>
                    @endif

                    @if($canViewSubscription)
                        <a href="{{ route('app.subscription.index') }}"
                           title="{{ __('app.nav_subscription_short') }}"
                           class="flex items-center space-x-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('app.subscription.*') ? 'bg-neutral-800 text-white font-semibold' : 'text-neutral-400 hover:text-white hover:bg-neutral-800/60' }}"
                           :class="sidebarCollapsed ? 'md:justify-center md:px-2' : ''">
                            <i data-lucide="credit-card" class="w-4 h-4 flex-shrink-0"></i>
                            <span x-show="!sidebarCollapsed" class="truncate">{{ __('app.nav_subscription_short') }}</span>
                        </a>
                    @endif

                    @if($canViewAudits)
                        <a href="{{ route('app.audit-logs.index') }}"
                           title="{{ __('app.nav_audit_logs') }}"
                           class="flex items-center space-x-3 px-3 py-2 rounded-lg font-medium transition {{ request()->routeIs('app.audit-logs.*') ? 'bg-neutral-800 text-white font-semibold' : 'text-neutral-400 hover:text-white hover:bg-neutral-800/60' }}"
                           :class="sidebarCollapsed ? 'md:justify-center md:px-2' : ''">
                            <i data-lucide="shield-check" class="w-4 h-4 flex-shrink-0"></i>
                            <span x-show="!sidebarCollapsed" class="truncate">{{ __('app.nav_audit_logs') }}</span>
                        </a>
                    @endif
                </div>
            @endif
        </nav>

        <!-- Sidebar Collapse Toggle (Desktop) & User Summary -->
        <div class="p-3 border-t border-neutral-800 bg-neutral-900/60 space-y-2">
            <button type="button"
                    @click="toggleCollapse()"
                    class="hidden md:flex w-full items-center justify-center space-x-2 px-2.5 py-1.5 rounded-lg text-xs text-neutral-400 hover:text-white hover:bg-neutral-800 transition"
                    :title="sidebarCollapsed ? '{{ __('app.nav_expand_sidebar') }}' : '{{ __('app.nav_collapse_sidebar') }}'">
                <i x-show="!sidebarCollapsed" data-lucide="panel-left-close" class="w-4 h-4"></i>
                <i x-show="sidebarCollapsed" data-lucide="panel-left-open" class="w-4 h-4" style="display: none;"></i>
                <span x-show="!sidebarCollapsed">{{ __('app.nav_collapse_sidebar') }}</span>
            </button>
        </div>
    </aside>

    <!-- Main Layout Container -->
    <div class="flex-1 flex flex-col min-w-0 transition-all duration-200"
         :class="sidebarCollapsed ? 'md:pl-20' : 'md:pl-64'">

        <!-- Top Navigation Bar -->
        <header class="h-16 border-b border-neutral-800 bg-neutral-950/95 backdrop-blur sticky top-0 z-30 px-4 sm:px-6 flex items-center justify-between gap-4">
            <!-- Left: Mobile Trigger & Business Context -->
            <div class="flex items-center space-x-3 min-w-0">
                <button @click="sidebarOpen = true" type="button" class="md:hidden text-neutral-400 hover:text-white p-1.5 rounded-lg hover:bg-neutral-900" aria-label="Open Navigation">
                    <i data-lucide="menu" class="w-5 h-5"></i>
                </button>

                <div class="flex items-center space-x-2.5 min-w-0">
                    @if($currentBusiness->is_vat_registered)
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-emerald-950 text-emerald-400 border border-emerald-800/60 flex-shrink-0">
                            {{ __('app.vat_registered_badge') }}
                        </span>
                    @else
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-neutral-800 text-neutral-300 border border-neutral-700 flex-shrink-0">
                            {{ __('app.non_vat_badge_short') }}
                        </span>
                    @endif

                    <span class="text-xs text-neutral-600 hidden sm:inline">|</span>
                    <span class="text-xs text-neutral-400 hidden sm:inline truncate">
                        {{ __('app.sample_tin') }}: <strong class="text-neutral-200 font-mono">{{ $currentBusiness->tin ?: '—' }}</strong>
                    </span>

                    <!-- Future-ready Branch Indicator (non-interactive until branch switching stage) -->
                    <span class="text-xs text-neutral-600 hidden lg:inline">|</span>
                    <span class="hidden lg:inline-flex items-center space-x-1 text-xs text-neutral-400">
                        <i data-lucide="map-pin" class="w-3.5 h-3.5 text-neutral-500"></i>
                        <span>{{ $defaultBranch->name ?? __('app.main_branch') }}</span>
                    </span>
                </div>
            </div>

            <!-- Right: Subscription Indicator, Language Selector & User Profile Menu -->
            <div class="flex items-center space-x-3 sm:space-x-4 flex-shrink-0">
                <!-- Trial / Subscription Status Pill -->
                @if($currentBusiness->isTrialActive())
                    <a href="{{ $canViewSubscription ? route('app.subscription.index') : '#' }}"
                       class="hidden sm:inline-flex items-center space-x-1.5 px-2.5 py-1 rounded-full text-xs font-medium bg-amber-950/60 text-amber-300 border border-amber-800/60 hover:bg-amber-900/60 transition">
                        <i data-lucide="clock" class="w-3.5 h-3.5"></i>
                        <span>{{ __('app.trial_active_badge', ['days' => $currentBusiness->daysRemainingInTrial()]) }}</span>
                    </a>
                @elseif($currentBusiness->isTrialExpired() && !$currentBusiness->hasActiveSubscription())
                    <a href="{{ $canViewSubscription ? route('app.subscription.index') : '#' }}"
                       class="inline-flex items-center space-x-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-red-950/70 text-red-400 border border-red-800/80">
                        <i data-lucide="alert-triangle" class="w-3.5 h-3.5"></i>
                        <span class="hidden sm:inline">{{ __('app.subscription_expired_title') }}</span>
                        <span class="sm:hidden">{{ __('app.read_only') }}</span>
                    </a>
                @elseif($currentBusiness->hasActiveSubscription())
                    <a href="{{ $canViewSubscription ? route('app.subscription.index') : '#' }}"
                       class="hidden sm:inline-flex items-center space-x-1.5 px-2.5 py-1 rounded-full text-xs font-medium bg-emerald-950/60 text-emerald-400 border border-emerald-800/60">
                        <i data-lucide="check-circle" class="w-3.5 h-3.5"></i>
                        <span>{{ $currentBusiness->currentPlan->name ?? __('app.active') }}</span>
                    </a>
                @endif

                <!-- Theme Switcher -->
                @include('components.theme-toggle')

                <!-- Language Switcher -->
                @include('components.language-selector')

                <!-- User Profile Dropdown -->
                <div class="relative" @click.away="profileMenuOpen = false">
                    <button type="button"
                            @click="profileMenuOpen = !profileMenuOpen"
                            class="flex items-center space-x-2 p-1 rounded-lg hover:bg-neutral-900 transition focus:outline-none"
                            aria-label="User Profile Menu">
                        <div class="w-8 h-8 rounded-full bg-neutral-800 border border-neutral-700 flex items-center justify-center text-xs font-semibold text-white">
                            {{ strtoupper(substr($authUser->name, 0, 2)) }}
                        </div>
                        <div class="hidden lg:block text-left">
                            <div class="text-xs font-medium text-white leading-tight max-w-[120px] truncate">{{ $authUser->name }}</div>
                            <div class="text-[10px] text-neutral-400 leading-tight">{{ $userRoleLabel }}</div>
                        </div>
                        <i data-lucide="chevron-down" class="w-3.5 h-3.5 text-neutral-400 hidden sm:block"></i>
                    </button>

                    <div x-show="profileMenuOpen"
                         x-transition
                         class="absolute right-0 mt-2 w-56 rounded-xl bg-neutral-900 border border-neutral-800 shadow-2xl py-2 z-50 text-xs"
                         style="display: none;">
                        <div class="px-4 py-2 border-b border-neutral-800">
                            <div class="font-semibold text-white truncate">{{ $authUser->name }}</div>
                            <div class="text-[11px] text-neutral-400 truncate">{{ $authUser->email }}</div>
                            <div class="mt-1 inline-block px-2 py-0.5 rounded text-[10px] font-medium bg-neutral-800 text-neutral-300">
                                {{ $userRoleLabel }}
                            </div>
                        </div>

                        @if($canViewBusiness)
                            <a href="{{ route('app.settings.index') }}" class="flex items-center space-x-2.5 px-4 py-2 text-neutral-300 hover:text-white hover:bg-neutral-800 transition">
                                <i data-lucide="settings" class="w-3.5 h-3.5"></i>
                                <span>{{ __('app.nav_business_settings') }}</span>
                            </a>
                        @endif

                        @if($canViewSubscription)
                            <a href="{{ route('app.subscription.index') }}" class="flex items-center space-x-2.5 px-4 py-2 text-neutral-300 hover:text-white hover:bg-neutral-800 transition">
                                <i data-lucide="credit-card" class="w-3.5 h-3.5"></i>
                                <span>{{ __('app.nav_subscription_short') }}</span>
                            </a>
                        @endif

                        <div class="border-t border-neutral-800 mt-1 pt-1">
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="w-full flex items-center space-x-2.5 px-4 py-2 text-red-400 hover:text-red-300 hover:bg-neutral-800 transition text-left">
                                    <i data-lucide="log-out" class="w-3.5 h-3.5"></i>
                                    <span>{{ __('app.nav_logout') }}</span>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <!-- Trial or Expired Alert Banner -->
        @include('components.trial-banner')

        <!-- Breadcrumb Bar -->
        @hasSection('breadcrumbs')
            <div class="border-b border-neutral-900 bg-neutral-950/60 px-4 sm:px-6 lg:px-8 py-2.5">
                <div class="max-w-7xl mx-auto">
                    @yield('breadcrumbs')
                </div>
            </div>
        @endif

        <!-- Page Content -->
        <main class="flex-1 p-4 sm:p-6 lg:p-8 max-w-7xl w-full mx-auto">
            @if(session('success'))
                <div class="mb-6 p-4 rounded-lg bg-emerald-950/60 border border-emerald-800/80 text-emerald-300 text-sm flex items-center space-x-3">
                    <i data-lucide="check-circle" class="w-5 h-5 flex-shrink-0"></i>
                    <span>{{ session('success') }}</span>
                </div>
            @endif

            @if(session('error'))
                <div class="mb-6 p-4 rounded-lg bg-red-950/60 border border-red-800/80 text-red-300 text-sm flex items-center space-x-3">
                    <i data-lucide="alert-octagon" class="w-5 h-5 flex-shrink-0"></i>
                    <span>{{ session('error') }}</span>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</div>
@endsection
