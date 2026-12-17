@extends('layouts.app')

@section('title', __('app.nav_dashboard') . ' – ' . __('app.brand'))

@section('breadcrumbs')
    <x-app-breadcrumbs :items="[['label' => __('app.nav_dashboard')]]" />
@endsection

@section('content')
@php
    $authUser = auth()->user();
    $canViewBusiness = $authUser->hasPermission('business.view', $business->id);
    $canViewTeam = $authUser->hasPermission('team.view', $business->id);
    $canViewSubscription = $authUser->hasPermission('subscription.view', $business->id);
    $canViewInvoices = $authUser->hasPermission('invoices.view', $business->id);
@endphp

<div class="space-y-6">
    @if(!empty($taxInvoiceMissingFields))
        <div class="p-4 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/80 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="flex items-start gap-3">
                <i data-lucide="alert-triangle" class="w-5 h-5 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5"></i>
                <div class="space-y-1 text-xs">
                    <div class="font-bold text-amber-900 dark:text-amber-200">
                        Complete your Business Profile before issuing Tax Invoices
                    </div>
                    <p class="text-amber-800 dark:text-amber-300">
                        Missing required details:
                        <span class="font-semibold">{{ implode(', ', $taxInvoiceMissingFields) }}</span>.
                    </p>
                </div>
            </div>
            @if($canViewBusiness)
                <a href="{{ route('app.settings.index') }}"
                   class="shrink-0 inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-amber-700 hover:bg-amber-800 text-white text-xs font-semibold transition">
                    <i data-lucide="settings" class="w-3.5 h-3.5"></i>
                    <span>Complete Business Settings →</span>
                </a>
            @endif
        </div>
    @endif

    <!-- Business Header & Quick Action Shortcuts -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="flex items-center space-x-3.5">
            @if(!empty($business->logo_path))
                <img src="{{ route('app.settings.logo') }}"
                     alt="{{ $business->name }}"
                     class="w-11 h-11 rounded-xl object-cover border border-neutral-800 bg-neutral-900 flex-shrink-0">
            @else
                <div class="w-11 h-11 rounded-xl bg-neutral-900 border border-neutral-800 flex items-center justify-center text-white font-bold text-lg flex-shrink-0">
                    {{ strtoupper(substr($business->name, 0, 1)) }}
                </div>
            @endif
            <div>
                <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-white">{{ $business->name }}</h1>
                <p class="text-xs text-neutral-400 mt-0.5">
                    {{ __('app.legal_name') }}: <span class="text-neutral-200">{{ $business->legal_name ?: $business->name }}</span>
                    @if($business->registration_number)
                        • BRN: <span class="text-neutral-200 font-mono">{{ $business->registration_number }}</span>
                    @endif
                </p>
            </div>
        </div>

        <!-- Quick Action Shortcuts (Permission & Subscription Aware) -->
        <div class="flex flex-wrap items-center gap-2.5">
            @if($canViewBusiness)
                <a href="{{ route('app.settings.index') }}"
                   class="px-3.5 py-2 rounded-lg bg-neutral-900 border border-neutral-800 text-neutral-300 hover:text-white hover:border-neutral-700 text-xs font-medium transition inline-flex items-center space-x-2">
                    <i data-lucide="settings" class="w-3.5 h-3.5"></i>
                    <span>{{ __('app.nav_business_settings') }}</span>
                </a>
            @endif

            @if($canViewTeam)
                <a href="{{ route('app.team.index') }}"
                   class="px-3.5 py-2 rounded-lg bg-neutral-900 border border-neutral-800 text-neutral-300 hover:text-white hover:border-neutral-700 text-xs font-medium transition inline-flex items-center space-x-2">
                    <i data-lucide="user-plus" class="w-3.5 h-3.5"></i>
                    <span>{{ __('app.nav_team_management') }}</span>
                </a>
            @endif

            @if($canViewSubscription)
                <a href="{{ route('app.subscription.index') }}"
                   class="px-3.5 py-2 rounded-lg bg-white text-neutral-950 hover:bg-neutral-200 text-xs font-semibold transition inline-flex items-center space-x-2 shadow-sm">
                    <i data-lucide="credit-card" class="w-3.5 h-3.5"></i>
                    <span>{{ __('app.nav_subscription_short') }}</span>
                </a>
            @endif
        </div>
    </div>

    <!-- Financial KPIs (Explicitly Labeled Pending Modules — Zero Fake Figures) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
        <x-stat-card
            :label="__('app.dash_total_sales')"
            :value="__('app.dash_not_available')"
            :subtext="__('app.dash_sales_module_pending')"
            icon="trending-up"
            :badge="__('app.nav_upcoming_badge')" />

        <x-stat-card
            :label="__('app.dash_taxable_sales')"
            :value="__('app.dash_not_available')"
            :subtext="__('app.dash_invoicing_module_pending')"
            icon="calculator"
            :badge="__('app.nav_upcoming_badge')" />

        <x-stat-card
            :label="__('app.dash_vat_collected')"
            :value="__('app.dash_not_available')"
            :subtext="__('app.dash_tax_module_pending')"
            icon="file-check-2"
            :badge="__('app.nav_upcoming_badge')" />

        <x-stat-card
            :label="__('app.dash_outstanding_payments')"
            :value="__('app.dash_not_available')"
            :subtext="__('app.dash_payments_module_pending')"
            icon="wallet"
            :badge="__('app.nav_upcoming_badge')" />

        <x-stat-card
            :label="__('app.dash_total_expenses')"
            :value="__('app.dash_not_available')"
            :subtext="__('app.dash_expenses_module_pending')"
            icon="trending-down"
            :badge="__('app.nav_upcoming_badge')" />
    </div>

    <!-- Live Business Context Metrics (Actual Database Data) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <x-stat-card
            :label="__('app.dash_tax_registration')"
            :value="$business->is_vat_registered ? __('app.vat_registered_badge') : __('app.non_vat_badge_short')"
            :subtext="__('app.sample_tin') . ': ' . ($business->tin ?: '—')"
            icon="badge-check" />

        <x-stat-card
            :label="__('app.nav_subscription_short')"
            :value="$business->isTrialActive() ? __('app.free_trial') : ($business->hasActiveSubscription() ? __('app.active') : __('app.expired'))"
            :subtext="$business->isTrialActive() ? __('app.trial_active_badge', ['days' => $business->daysRemainingInTrial()]) : (($business->currentPlan->name ?? __('app.free_trial')))"
            icon="credit-card" />

        <x-stat-card
            :label="__('app.dash_active_team')"
            :value="$activeTeamCount"
            :subtext="'Max: ' . ($business->currentPlan ? $business->currentPlan->max_users : 2)"
            icon="users" />

        <x-stat-card
            :label="__('app.dash_invoice_sequence')"
            :value="$business->settings ? $business->settings->formattedNextInvoiceNumber() : 'INV-1001'"
            :subtext="__('app.invoice_language') . ': ' . strtoupper($business->settings->invoice_locale ?? 'EN')"
            icon="hash" />
    </div>

    <!-- Sales Overview Chart Placeholder -->
    <x-data-card :title="__('app.dash_sales_overview')" icon="bar-chart-3">
        <x-empty-state
            icon="bar-chart-3"
            :badge="__('app.module_not_implemented_badge')"
            :title="__('app.dash_chart_empty_title')"
            :description="__('app.dash_chart_empty_desc')" />
    </x-data-card>

    <!-- Recent Invoices & Recent Payments (Empty States) -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <x-data-card
            :title="__('app.dash_recent_invoices')"
            icon="file-text"
            :actionUrl="$canViewInvoices ? route('app.modules.show', 'tax-invoices') : null"
            :actionLabel="$canViewInvoices ? __('app.nav_tax_invoices') : null">
            <x-empty-state
                icon="file-text"
                :badge="__('app.module_not_implemented_badge')"
                :title="__('app.dash_no_invoices_title')"
                :description="__('app.dash_no_invoices_desc')" />
        </x-data-card>

        <x-data-card
            :title="__('app.dash_recent_payments')"
            icon="wallet"
            :actionUrl="$canViewInvoices ? route('app.modules.show', 'payments') : null"
            :actionLabel="$canViewInvoices ? __('app.nav_payments') : null">
            <x-empty-state
                icon="wallet"
                :badge="__('app.module_not_implemented_badge')"
                :title="__('app.dash_no_payments_title')"
                :description="__('app.dash_no_payments_desc')" />
        </x-data-card>
    </div>

    <!-- Recent Audit Activity (Actual DB Records, Permission-Gated) -->
    @if($canViewAudits)
        <x-data-card
            :title="__('app.dash_recent_audits')"
            icon="history"
            :actionUrl="route('app.audit-logs.index')"
            :actionLabel="__('app.dash_view_all_logs')">
            @if($recentAudits->isEmpty())
                <div class="text-center py-6 text-xs text-neutral-500">
                    {{ __('app.dash_no_audits') }}
                </div>
            @else
                <div class="divide-y divide-neutral-800/60">
                    @foreach($recentAudits as $log)
                        <div class="py-2.5 flex items-center justify-between text-xs gap-4">
                            <div class="flex items-center space-x-3 min-w-0">
                                <span class="px-2 py-0.5 rounded text-[10px] font-mono font-medium bg-neutral-800 text-neutral-300 flex-shrink-0">
                                    {{ $log->event }}
                                </span>
                                <span class="text-neutral-300 truncate">{{ class_basename($log->auditable_type) }}</span>
                                <span class="text-neutral-600 hidden sm:inline">•</span>
                                <span class="text-neutral-400 truncate hidden sm:inline">{{ $log->user_name }}</span>
                            </div>
                            <span class="text-neutral-500 font-mono text-[11px] flex-shrink-0">
                                {{ $log->created_at->diffForHumans() }}
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-data-card>
    @endif
</div>
@endsection
