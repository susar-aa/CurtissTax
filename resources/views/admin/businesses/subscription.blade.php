@extends('layouts.admin')

@section('title', 'Manage Subscription – ' . $business->name)

@section('content')
<div class="space-y-6">
    <div class="border-b border-neutral-800 pb-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-white">{{ $business->name }} — Subscription</h1>
            <p class="text-xs text-neutral-400 mt-1">Manually activate, renew, or extend this business's subscription with a mandatory audit reason.</p>
        </div>
        <a href="{{ route('admin.businesses.index') }}"
           class="px-3 py-1.5 rounded-lg border border-neutral-700 text-xs text-neutral-300 hover:bg-neutral-800">
            Back to Businesses
        </a>
    </div>

    @if($errors->any())
        <div class="p-3 rounded-lg bg-red-950/60 border border-red-800 text-xs text-red-300 space-y-1">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <!-- Current Subscription Summary -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <div class="rounded-xl bg-neutral-900 border border-neutral-800 p-5 text-xs space-y-1.5">
            <div class="text-[11px] uppercase tracking-wider text-neutral-400 font-semibold">Current Status</div>
            <div class="text-lg font-bold uppercase text-white">{{ $business->subscription_status }}</div>
            <div class="text-neutral-400">Plan: <strong class="text-neutral-200">{{ $business->currentPlan?->name ?? '—' }}</strong></div>
        </div>
        <div class="rounded-xl bg-neutral-900 border border-neutral-800 p-5 text-xs space-y-1.5">
            <div class="text-[11px] uppercase tracking-wider text-neutral-400 font-semibold">Active Period</div>
            <div class="text-neutral-300">Start: <span class="font-mono text-white">{{ $business->latestSubscription?->starts_at?->format('Y-m-d H:i') ?? '—' }}</span></div>
            <div class="text-neutral-300">Expiry: <span class="font-mono text-white">{{ ($business->latestSubscription?->ends_at ?? $business->trial_ends_at)?->format('Y-m-d H:i') ?? '—' }}</span></div>
        </div>
        <div class="rounded-xl bg-neutral-900 border border-neutral-800 p-5 text-xs space-y-1.5">
            <div class="text-[11px] uppercase tracking-wider text-neutral-400 font-semibold">Business Identity</div>
            <div class="text-neutral-300">Owner: <strong class="text-white">{{ $business->owner?->name ?? '—' }}</strong></div>
            <div class="text-neutral-400">TIN: <span class="font-mono text-neutral-200">{{ $business->tin ?: '—' }}</span></div>
        </div>
    </div>

    <!-- Manual Activation / Adjustment Form -->
    <div class="rounded-xl bg-neutral-900 border border-neutral-800 p-6 space-y-4">
        <h2 class="text-sm font-semibold text-white">Manual Subscription Activation / Extension</h2>
        <p class="text-xs text-neutral-400">
            Applies standard period rules (new/expired starts today; early renewal extends from current expiry date). Does not create fake payment requests or receipts.
        </p>

        <form method="POST" action="{{ route('admin.businesses.subscription.adjust', $business->id) }}" class="space-y-4">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs text-neutral-300 mb-1">Select Plan *</label>
                    <select name="subscription_plan_id" required
                            class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-xs text-white">
                        @foreach($plans as $plan)
                            <option value="{{ $plan->id }}">
                                {{ $plan->name }} ({{ $plan->billing_period === 'yearly' ? '12 Calendar Months' : '1 Calendar Month' }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs text-neutral-300 mb-1">Mandatory Reason *</label>
                    <textarea name="reason" rows="2" required minlength="3"
                              placeholder="e.g. Complimentary onboarding extension or offline enterprise settlement."
                              class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-xs text-white">{{ old('reason') }}</textarea>
                </div>
            </div>
            <div class="flex justify-end">
                <button type="submit"
                        class="px-5 py-2 rounded-lg bg-amber-400 text-neutral-950 text-xs font-bold hover:bg-amber-300 transition">
                    Apply Manual Adjustment
                </button>
            </div>
        </form>
    </div>

    <!-- Manual Adjustment Audit History -->
    <div class="rounded-xl bg-neutral-900 border border-neutral-800 overflow-hidden">
        <div class="px-5 py-4 border-b border-neutral-800">
            <h2 class="text-sm font-semibold text-white">Manual Adjustment History</h2>
        </div>
        @if($adjustments->isEmpty())
            <div class="p-6 text-xs text-neutral-500">No manual adjustments recorded for this business.</div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="border-b border-neutral-800 bg-neutral-950 text-neutral-400 uppercase text-[10px]">
                            <th class="px-4 py-3">Date</th>
                            <th class="px-4 py-3">Super Admin</th>
                            <th class="px-4 py-3">Action Type</th>
                            <th class="px-4 py-3">Plan</th>
                            <th class="px-4 py-3">Previous → New Expiry</th>
                            <th class="px-4 py-3">Reason</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-800">
                        @foreach($adjustments as $adj)
                            <tr>
                                <td class="px-4 py-3 font-mono text-neutral-300">{{ $adj->performed_at->format('Y-m-d H:i') }}</td>
                                <td class="px-4 py-3 text-white">
                                    {{ $adj->admin_name_snapshot ?? $adj->admin?->name ?? 'Admin' }}
                                    @if ($adj->admin_email_snapshot)
                                        <div class="text-[11px] text-neutral-400">{{ $adj->admin_email_snapshot }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 font-mono text-amber-300">{{ $adj->action_type }}</td>
                                <td class="px-4 py-3 text-neutral-200">{{ $adj->plan?->name }}</td>
                                <td class="px-4 py-3 font-mono text-[11px] text-neutral-300">
                                    {{ !empty($adj->previous_state['ends_at']) ? \Carbon\Carbon::parse($adj->previous_state['ends_at'])->format('Y-m-d') : '—' }}
                                    →
                                    {{ !empty($adj->new_state['ends_at']) ? \Carbon\Carbon::parse($adj->new_state['ends_at'])->format('Y-m-d') : '—' }}
                                </td>
                                <td class="px-4 py-3 text-neutral-300">{{ $adj->reason }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <!-- Authoritative Subscription Ledger -->
    <div class="rounded-xl bg-neutral-900 border border-neutral-800 overflow-hidden">
        <div class="px-5 py-4 border-b border-neutral-800">
            <h2 class="text-sm font-semibold text-white">Authoritative Subscription Ledger</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs border-collapse">
                <thead>
                    <tr class="border-b border-neutral-800 bg-neutral-950 text-neutral-400 uppercase text-[10px]">
                        <th class="px-4 py-3">Plan</th>
                        <th class="px-4 py-3">Period</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Start</th>
                        <th class="px-4 py-3">Expiry</th>
                        <th class="px-4 py-3">Method / Reference</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-800">
                    @foreach($ledger as $row)
                        <tr>
                            <td class="px-4 py-3 text-white font-medium">{{ $row->plan_name }}</td>
                            <td class="px-4 py-3 uppercase text-neutral-300">{{ $row->billing_period }}</td>
                            <td class="px-4 py-3 uppercase font-semibold">{{ $row->status }}</td>
                            <td class="px-4 py-3 font-mono text-neutral-300">{{ $row->starts_at?->format('Y-m-d') ?? '—' }}</td>
                            <td class="px-4 py-3 font-mono text-neutral-300">{{ ($row->ends_at ?? $row->trial_ends_at)?->format('Y-m-d') ?? '—' }}</td>
                            <td class="px-4 py-3 text-neutral-400">{{ $row->payment_method ?: '—' }} {{ $row->reference_note ? '· ' . $row->reference_note : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
