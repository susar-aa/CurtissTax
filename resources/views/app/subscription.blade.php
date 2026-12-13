@extends('layouts.app')

@section('title', __('app.nav_subscription') . ' – ' . __('app.brand'))

@section('breadcrumbs')
    <x-app-breadcrumbs :items="[['label' => __('app.nav_subscription_short')]]" />
@endsection

@section('content')
@php
    $bankMap = $activeBankAccounts->mapWithKeys(fn ($b) => [$b->id => [
        'bank_name' => $b->bank_name,
        'account_holder_name' => $b->account_holder_name,
        'account_number' => $b->account_number,
        'branch_name' => $b->branch_name,
    ]]);

    $renewalStatusLabel = match ($renewalStatus) {
        'pending_review' => __('app.sub_renewal_pending_review'),
        'expiring_soon' => __('app.sub_renewal_expiring_soon'),
        'expired' => __('app.sub_renewal_expired'),
        default => __('app.sub_renewal_active'),
    };
@endphp

<div class="space-y-8"
     x-data="{
         banks: @js($bankMap),
         selectedPlanId: '{{ old('subscription_plan_id', $availablePlans->first()?->id ?? '') }}',
         selectedBankId: '{{ old('platform_bank_account_id', $activeBankAccounts->first()?->id ?? '') }}'
     }">
    <div class="border-b border-neutral-200 dark:border-neutral-800 pb-4">
        <h1 class="text-2xl font-bold tracking-tight text-neutral-900 dark:text-white">{{ __('app.nav_subscription') }}</h1>
        <p class="text-xs text-neutral-500 dark:text-neutral-400 mt-1">{{ __('app.sub_page_subtitle') }}</p>
    </div>

    @if(session('status'))
        <div class="p-3.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-900 text-xs text-emerald-700 dark:text-emerald-300">
            {{ session('status') }}
        </div>
    @endif

    @if(session('error'))
        <div class="p-3.5 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-900 text-xs text-red-700 dark:text-red-300">
            {{ session('error') }}
        </div>
    @endif

    @if($errors->any())
        <div class="p-3.5 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-900 text-xs text-red-700 dark:text-red-300 space-y-1">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <!-- Expired-Subscription Restriction Banner -->
    @if($isExpired)
        <div class="p-5 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-300 dark:border-red-800 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="space-y-1 text-xs text-red-900 dark:text-red-200">
                <div class="font-bold text-sm">{{ __('app.sub_expired_banner_title') }}</div>
                <div>{{ __('app.sub_expired_banner_desc') }}</div>
            </div>
            @if($canManageSubscription && !$pendingPaymentRequest)
                <a href="#payment-submission-section"
                   class="shrink-0 inline-flex items-center justify-center px-4 py-2 rounded-lg bg-red-700 hover:bg-red-800 text-white text-xs font-semibold transition">
                    {{ __('app.sub_expired_cta') }}
                </a>
            @endif
        </div>
    @endif

    <!-- Subscription Dashboard Summary -->
    <div class="p-6 rounded-xl bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-neutral-200 dark:border-neutral-800 pb-4">
            <div class="flex flex-wrap items-center gap-3">
                <span class="text-xs font-semibold uppercase tracking-wider text-neutral-500 dark:text-neutral-400">{{ __('app.sub_current_status') }}:</span>
                @if($business->isTrialActive())
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded text-xs font-bold bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300 border border-amber-300 dark:border-amber-800/80">
                        {{ __('app.sub_status_trial_active') }}
                    </span>
                @elseif($business->hasActiveSubscription())
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded text-xs font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300 border border-emerald-300 dark:border-emerald-800/80">
                        {{ $currentPlan?->name ?? 'Paid Subscription' }} ({{ __('app.sub_status_paid_active') }})
                    </span>
                @else
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded text-xs font-bold bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300 border border-red-300 dark:border-red-800/80">
                        {{ __('app.sub_status_expired') }}
                    </span>
                @endif
            </div>
            <div class="text-xs text-neutral-500 dark:text-neutral-400 font-mono">
                {{ __('app.sub_unlimited_users_branches') }}
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="p-3.5 rounded-lg bg-neutral-50 dark:bg-neutral-950 border border-neutral-200 dark:border-neutral-800">
                <div class="text-[11px] uppercase tracking-wider text-neutral-500 dark:text-neutral-400">{{ __('app.sub_current_plan') }}</div>
                <div class="mt-1 text-sm font-bold text-neutral-900 dark:text-white">{{ $currentPlan?->name ?? __('app.free_trial') }}</div>
            </div>
            <div class="p-3.5 rounded-lg bg-neutral-50 dark:bg-neutral-950 border border-neutral-200 dark:border-neutral-800">
                <div class="text-[11px] uppercase tracking-wider text-neutral-500 dark:text-neutral-400">{{ __('app.sub_start_date') }} / {{ __('app.sub_expiry_date') }}</div>
                <div class="mt-1 text-xs font-mono text-neutral-900 dark:text-white">
                    {{ $startDate?->format('Y-m-d') ?? '—' }} → {{ $expiryDate?->format('Y-m-d') ?? '—' }}
                </div>
            </div>
            <div class="p-3.5 rounded-lg bg-neutral-50 dark:bg-neutral-950 border border-neutral-200 dark:border-neutral-800">
                <div class="text-[11px] uppercase tracking-wider text-neutral-500 dark:text-neutral-400">{{ __('app.sub_remaining_days') }}</div>
                <div class="mt-1 text-sm font-bold {{ $isExpired ? 'text-red-600 dark:text-red-400' : 'text-neutral-900 dark:text-white' }}">
                    {{ __('app.sub_days_count', ['days' => $remainingDays]) }}
                    @if($business->isTrialActive())
                        <span class="text-xs font-normal text-neutral-500">({{ $remainingTrialHours }}h)</span>
                    @endif
                </div>
            </div>
            <div class="p-3.5 rounded-lg bg-neutral-50 dark:bg-neutral-950 border border-neutral-200 dark:border-neutral-800">
                <div class="text-[11px] uppercase tracking-wider text-neutral-500 dark:text-neutral-400">{{ __('app.sub_renewal_status') }}</div>
                <div class="mt-1 text-xs font-semibold {{ $renewalStatus === 'expired' ? 'text-red-600 dark:text-red-400' : ($renewalStatus === 'pending_review' || $renewalStatus === 'expiring_soon' ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400') }}">
                    {{ $renewalStatusLabel }}
                </div>
            </div>
        </div>
    </div>

    <!-- Pending Payment Notice (clearly distinct from active subscription) -->
    @if($pendingPaymentRequest)
        <div class="p-4 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-800 text-xs text-amber-900 dark:text-amber-200 space-y-1">
            <div class="font-bold">{{ __('app.sub_pending_banner_title') }}</div>
            <div>
                {{ __('app.sub_pending_banner_desc', [
                    'plan' => $pendingPaymentRequest->plan_name_snapshot,
                    'amount' => number_format((float) $pendingPaymentRequest->price_snapshot_lkr, 2),
                    'date' => $pendingPaymentRequest->submitted_at->format('M d, Y H:i'),
                ]) }}
            </div>
        </div>
    @endif

    <!-- Available Plans -->
    <div class="space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <h3 class="text-sm font-semibold uppercase tracking-wider text-neutral-900 dark:text-white">{{ __('app.sub_available_plans') }}</h3>
            <span class="text-xs text-neutral-500 dark:text-neutral-400">{{ __('app.sub_plans_note') }}</span>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            @foreach($availablePlans as $plan)
                <div class="rounded-xl bg-white dark:bg-neutral-900 border p-6 flex flex-col justify-between transition"
                     :class="selectedPlanId == '{{ $plan->id }}' ? 'border-neutral-900 dark:border-white ring-1 ring-neutral-900/20 dark:ring-white/30' : 'border-neutral-200 dark:border-neutral-800'">
                    <div>
                        <div class="flex items-center justify-between">
                            <h4 class="text-base font-bold text-neutral-900 dark:text-white">{{ $plan->name }}</h4>
                            <span class="text-[10px] uppercase font-bold px-2 py-0.5 rounded bg-neutral-100 dark:bg-neutral-800 text-neutral-700 dark:text-neutral-300">
                                {{ $plan->billing_period === 'yearly' ? '12 Calendar Months' : '1 Calendar Month' }}
                            </span>
                        </div>
                        <p class="text-xs text-neutral-500 dark:text-neutral-400 mt-1">{{ $plan->description }}</p>

                        <div class="mt-4 flex items-baseline">
                            <span class="text-2xl font-extrabold text-neutral-900 dark:text-white">LKR {{ number_format((float) $plan->effectivePrice()) }}</span>
                            <span class="ml-1.5 text-xs text-neutral-500 dark:text-neutral-400">
                                / {{ $plan->billing_period === 'yearly' ? 'year' : 'month' }}
                            </span>
                        </div>
                    </div>

                    @if($canManageSubscription && !$pendingPaymentRequest)
                        <button type="button" @click="selectedPlanId = '{{ $plan->id }}'"
                                class="mt-5 w-full py-2 rounded-lg text-xs font-semibold border transition"
                                :class="selectedPlanId == '{{ $plan->id }}' ? 'bg-neutral-900 dark:bg-white text-white dark:text-neutral-900 border-transparent' : 'border-neutral-300 dark:border-neutral-700 text-neutral-700 dark:text-neutral-300'">
                            <span x-show="selectedPlanId == '{{ $plan->id }}'">{{ __('app.sub_selected') }}</span>
                            <span x-show="selectedPlanId != '{{ $plan->id }}'">{{ __('app.sub_select_plan', ['plan' => $plan->name]) }}</span>
                        </button>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    <!-- Payment Submission Form -->
    @if($canManageSubscription && !$pendingPaymentRequest && $availablePlans->isNotEmpty() && $activeBankAccounts->isNotEmpty())
        <div id="payment-submission-section" class="rounded-xl bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 p-6 space-y-5">
            <div>
                <h3 class="text-sm font-semibold uppercase tracking-wider text-neutral-900 dark:text-white">{{ __('app.sub_submit_receipt_title') }}</h3>
                <p class="text-xs text-neutral-500 dark:text-neutral-400 mt-1">{{ __('app.sub_submit_receipt_desc') }}</p>
            </div>

            <form method="POST" action="{{ route('app.subscription.payment-requests.store') }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.sub_plan_label') }} *</label>
                        <select name="subscription_plan_id" x-model="selectedPlanId" required
                                class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                            @foreach($availablePlans as $plan)
                                <option value="{{ $plan->id }}">{{ $plan->name }} — LKR {{ number_format((float) $plan->effectivePrice(), 2) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.sub_bank_account_label') }} *</label>
                        <select name="platform_bank_account_id" x-model="selectedBankId" required
                                class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                            @foreach($activeBankAccounts as $bank)
                                <option value="{{ $bank->id }}">{{ $bank->bank_name }} — {{ $bank->account_number }} ({{ $bank->branch_name }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <!-- Selected Bank Account Details -->
                <div class="p-4 rounded-lg bg-neutral-50 dark:bg-neutral-950 border border-neutral-200 dark:border-neutral-800 text-xs space-y-1"
                     x-show="banks[selectedBankId]">
                    <div class="font-semibold text-neutral-900 dark:text-white">{{ __('app.sub_selected_bank_details') }}</div>
                    <div class="text-neutral-600 dark:text-neutral-300">
                        Bank: <strong x-text="banks[selectedBankId]?.bank_name"></strong> ·
                        Branch: <strong x-text="banks[selectedBankId]?.branch_name"></strong>
                    </div>
                    <div class="text-neutral-600 dark:text-neutral-300">
                        Account Holder: <strong x-text="banks[selectedBankId]?.account_holder_name"></strong> ·
                        Account Number: <strong class="font-mono" x-text="banks[selectedBankId]?.account_number"></strong>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.sub_receipt_file_label') }} *</label>
                    <input type="file" name="receipt" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" required
                           class="block w-full text-xs text-neutral-700 dark:text-neutral-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border file:border-neutral-300 dark:file:border-neutral-700 file:text-xs file:font-semibold file:bg-neutral-100 dark:file:bg-neutral-800 file:text-neutral-900 dark:file:text-white">
                </div>

                <div class="flex justify-end">
                    <button type="submit"
                            class="px-5 py-2 rounded-lg bg-neutral-900 dark:bg-white text-white dark:text-neutral-900 text-xs font-semibold hover:opacity-90 transition">
                        {{ __('app.sub_submit_payment_btn') }}
                    </button>
                </div>
            </form>
        </div>
    @endif

    <!-- Customer Payment Request & Receipt History -->
    <div id="payment-history-section" class="rounded-xl bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 overflow-hidden">
        <div class="px-5 py-4 border-b border-neutral-200 dark:border-neutral-800">
            <h3 class="text-sm font-semibold text-neutral-900 dark:text-white">{{ __('app.sub_payment_history_title') }}</h3>
        </div>
        @if($paymentRequests->isEmpty())
            <div class="p-6 text-xs text-neutral-500">{{ __('app.sub_no_payment_requests') }}</div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="border-b border-neutral-200 dark:border-neutral-800 bg-neutral-50 dark:bg-neutral-950 text-neutral-500 uppercase text-[10px]">
                            <th class="px-4 py-3">{{ __('app.sub_col_request_date') }}</th>
                            <th class="px-4 py-3">{{ __('app.sub_col_plan_price') }}</th>
                            <th class="px-4 py-3">{{ __('app.sub_col_bank_snapshot') }}</th>
                            <th class="px-4 py-3">{{ __('app.sub_col_status') }}</th>
                            <th class="px-4 py-3">{{ __('app.sub_col_receipts_actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-200 dark:divide-neutral-800">
                        @foreach($paymentRequests as $req)
                            <tr>
                                <td class="px-4 py-3 font-mono text-neutral-600 dark:text-neutral-300">
                                    <div>{{ $req->submitted_at->format('Y-m-d H:i') }}</div>
                                    @if($req->reviewed_at)
                                        <div class="text-[11px] text-neutral-400 mt-0.5">
                                            {{ __('app.sub_reviewed_at', ['date' => $req->reviewed_at->format('Y-m-d H:i')]) }}
                                        </div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-neutral-900 dark:text-white">{{ $req->plan_name_snapshot }}</div>
                                    <div class="font-mono text-[11px] text-neutral-500">LKR {{ number_format((float) $req->price_snapshot_lkr, 2) }}</div>
                                </td>
                                <td class="px-4 py-3 text-neutral-600 dark:text-neutral-300">
                                    <div>{{ $req->bank_account_snapshot['bank_name'] ?? '' }} ({{ $req->bank_account_snapshot['branch_name'] ?? '' }})</div>
                                    <div class="font-mono text-[11px] text-neutral-500">{{ $req->bank_account_snapshot['account_number'] ?? '' }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-semibold uppercase
                                        {{ $req->status === 'approved' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' : ($req->status === 'rejected' ? 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300') }}">
                                        {{ $req->status }}
                                    </span>
                                    @if($req->rejection_reason)
                                        <div class="mt-1 text-[11px] text-red-600 dark:text-red-400">
                                            {{ __('app.sub_rejection_reason', ['reason' => $req->rejection_reason]) }}
                                        </div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 space-y-2">
                                    <div class="flex flex-wrap gap-2">
                                        @foreach($req->receipts as $rcpt)
                                            <a href="{{ route('app.subscription.receipts.show', $rcpt) }}" target="_blank"
                                               class="inline-flex items-center px-2 py-0.5 rounded border border-neutral-300 dark:border-neutral-700 text-[11px] hover:bg-neutral-100 dark:hover:bg-neutral-800">
                                                v{{ $rcpt->version_number }} ({{ strtoupper(pathinfo($rcpt->original_filename, PATHINFO_EXTENSION) ?: 'FILE') }})
                                            </a>
                                        @endforeach
                                    </div>

                                    @if($canManageSubscription && $req->status === 'rejected' && !$pendingPaymentRequest)
                                        <form method="POST" action="{{ route('app.subscription.payment-requests.resubmit', $req) }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2 pt-1">
                                            @csrf
                                            <input type="file" name="receipt" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" required class="text-[11px] w-48">
                                            <button type="submit" class="px-2.5 py-1 rounded bg-neutral-900 dark:bg-white text-white dark:text-neutral-900 text-[11px] font-semibold">
                                                {{ __('app.sub_resubmit_btn') }}
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <!-- Subscription Ledger History -->
    <div class="rounded-xl bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 overflow-hidden">
        <div class="px-5 py-4 border-b border-neutral-200 dark:border-neutral-800">
            <h3 class="text-sm font-semibold text-neutral-900 dark:text-white">{{ __('app.sub_ledger_title') }}</h3>
        </div>
        @if($history->isEmpty())
            <div class="p-6 text-xs text-neutral-500">{{ __('app.sub_no_ledger_records') }}</div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="border-b border-neutral-200 dark:border-neutral-800 bg-neutral-50 dark:bg-neutral-950 text-neutral-500 uppercase text-[10px]">
                            <th class="px-4 py-3">Plan</th>
                            <th class="px-4 py-3">Period</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">{{ __('app.sub_start_date') }}</th>
                            <th class="px-4 py-3">{{ __('app.sub_expiry_date') }}</th>
                            <th class="px-4 py-3 text-right">Price Snapshot</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-200 dark:divide-neutral-800">
                        @foreach($history as $row)
                            <tr>
                                <td class="px-4 py-3 font-medium text-neutral-900 dark:text-white">{{ $row->plan_name }}</td>
                                <td class="px-4 py-3 text-neutral-600 dark:text-neutral-300 uppercase">{{ $row->billing_period }}</td>
                                <td class="px-4 py-3 uppercase font-semibold">{{ $row->status }}</td>
                                <td class="px-4 py-3 font-mono">{{ $row->starts_at?->format('Y-m-d') ?? '—' }}</td>
                                <td class="px-4 py-3 font-mono">{{ ($row->ends_at ?? $row->trial_ends_at)?->format('Y-m-d') ?? '—' }}</td>
                                <td class="px-4 py-3 text-right font-mono">LKR {{ number_format((float) $row->price_snapshot, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
