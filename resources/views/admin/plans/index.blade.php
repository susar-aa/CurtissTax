@extends('layouts.admin')

@section('title', __('app.admin_plans') . ' – ' . __('app.brand'))

@section('content')
<div class="space-y-6">
    <div class="border-b border-neutral-800 pb-4">
        <h1 class="text-2xl font-bold tracking-tight text-white">{{ __('app.admin_plans') }}</h1>
        <p class="text-xs text-neutral-400 mt-1">Manage subscription plans, LKR pricing, billing periods, and view customer subscription statuses.</p>
    </div>

    @if(session('status'))
        <div class="p-3 rounded-lg bg-emerald-950/60 border border-emerald-800 text-xs text-emerald-300">
            {{ session('status') }}
        </div>
    @endif

    @if($errors->any())
        <div class="p-3 rounded-lg bg-red-950/60 border border-red-800 text-xs text-red-300 space-y-1">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <!-- Subscription Statistics -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="rounded-xl bg-neutral-900 border border-neutral-800 p-4">
            <div class="text-[11px] uppercase tracking-wider text-neutral-400">Total Businesses</div>
            <div class="text-2xl font-bold text-white mt-1">{{ $stats['total_businesses'] }}</div>
        </div>
        <div class="rounded-xl bg-neutral-900 border border-neutral-800 p-4">
            <div class="text-[11px] uppercase tracking-wider text-neutral-400">Active 7-Day Trials</div>
            <div class="text-2xl font-bold text-amber-400 mt-1">{{ $stats['active_trials'] }}</div>
        </div>
        <div class="rounded-xl bg-neutral-900 border border-neutral-800 p-4">
            <div class="text-[11px] uppercase tracking-wider text-neutral-400">Active Paid Subscriptions</div>
            <div class="text-2xl font-bold text-emerald-400 mt-1">{{ $stats['active_paid'] }}</div>
        </div>
        <div class="rounded-xl bg-neutral-900 border border-neutral-800 p-4">
            <div class="text-[11px] uppercase tracking-wider text-neutral-400">Expired Accounts</div>
            <div class="text-2xl font-bold text-red-400 mt-1">{{ $stats['expired_accounts'] }}</div>
        </div>
    </div>

    <!-- Plan Management -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        @foreach($plans as $plan)
            <div class="rounded-xl bg-neutral-900 border border-neutral-800 p-5 space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-base font-bold text-white">{{ $plan->name }}</h3>
                        <span class="text-[11px] font-mono text-neutral-400">{{ $plan->slug }} ({{ $plan->billing_period }})</span>
                    </div>
                    <form method="POST" action="{{ route('admin.plans.toggle-status', $plan) }}">
                        @csrf
                        <button type="submit"
                                class="text-[10px] font-mono px-2.5 py-1 rounded uppercase transition {{ $plan->is_active ? 'bg-emerald-950 text-emerald-300 border border-emerald-800' : 'bg-neutral-800 text-neutral-400 border border-neutral-700' }}">
                            {{ $plan->is_active ? 'Active' : 'Inactive' }}
                        </button>
                    </form>
                </div>

                <form method="POST" action="{{ route('admin.plans.update', $plan) }}" class="space-y-3 pt-2 border-t border-neutral-800">
                    @csrf
                    @method('PUT')
                    <div>
                        <label class="block text-[11px] text-neutral-400 mb-1">Plan Name</label>
                        <input type="text" name="name" value="{{ $plan->name }}" required
                               class="w-full px-3 py-1.5 rounded-lg bg-neutral-950 border border-neutral-800 text-xs text-white">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] text-neutral-400 mb-1">Price (LKR)</label>
                            <input type="number" step="0.01" min="0" name="price_lkr" value="{{ $plan->effectivePrice() }}" required
                                   class="w-full px-3 py-1.5 rounded-lg bg-neutral-950 border border-neutral-800 text-xs text-white font-mono">
                        </div>
                        <div>
                            <label class="block text-[11px] text-neutral-400 mb-1">Billing Period</label>
                            <select name="billing_period" class="w-full px-3 py-1.5 rounded-lg bg-neutral-950 border border-neutral-800 text-xs text-white">
                                <option value="trial" {{ $plan->billing_period === 'trial' ? 'selected' : '' }}>Trial (7 days)</option>
                                <option value="monthly" {{ $plan->billing_period === 'monthly' ? 'selected' : '' }}>Monthly (1 mo)</option>
                                <option value="yearly" {{ $plan->billing_period === 'yearly' ? 'selected' : '' }}>Yearly (12 mos)</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-[11px] text-neutral-400 mb-1">Description</label>
                        <textarea name="description" rows="2" class="w-full px-3 py-1.5 rounded-lg bg-neutral-950 border border-neutral-800 text-xs text-white">{{ $plan->description }}</textarea>
                    </div>
                    <div class="text-[11px] text-neutral-400">
                        Limits: <strong class="text-neutral-200">Unlimited users, branches &amp; invoices</strong>
                    </div>
                    <input type="hidden" name="is_active" value="{{ $plan->is_active ? '1' : '0' }}">
                    <button type="submit" class="w-full py-1.5 rounded-lg bg-white text-neutral-950 text-xs font-semibold hover:bg-neutral-200 transition">
                        Save Plan Changes
                    </button>
                </form>
            </div>
        @endforeach
    </div>

    <!-- Customer Subscriptions Table -->
    <div class="rounded-xl bg-neutral-900 border border-neutral-800 overflow-hidden">
        <div class="px-5 py-4 border-b border-neutral-800">
            <h2 class="text-sm font-semibold text-white">Customer Subscription Status</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs border-collapse">
                <thead>
                    <tr class="border-b border-neutral-800 bg-neutral-950 text-neutral-400 uppercase text-[10px]">
                        <th class="px-4 py-3">Business</th>
                        <th class="px-4 py-3">Plan</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Start Date</th>
                        <th class="px-4 py-3">Expiry Date</th>
                        <th class="px-4 py-3 text-right">Price Snapshot</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-800">
                    @foreach($customerSubscriptions as $cust)
                        <tr class="hover:bg-neutral-800/40">
                            <td class="px-4 py-3">
                                <div class="font-medium text-white">{{ $cust->name }}</div>
                                <div class="text-[11px] text-neutral-400">{{ $cust->email }}</div>
                            </td>
                            <td class="px-4 py-3 text-neutral-300">{{ $cust->plan_name ?? '—' }}</td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded text-[10px] font-semibold uppercase
                                    {{ $cust->subscription_status === 'active' ? 'bg-emerald-950 text-emerald-300' : ($cust->subscription_status === 'trial' ? 'bg-amber-950 text-amber-300' : 'bg-red-950 text-red-300') }}">
                                    {{ $cust->subscription_status }}
                                </span>
                            </td>
                            <td class="px-4 py-3 font-mono text-neutral-300">
                                {{ $cust->sub_starts_at ? \Carbon\Carbon::parse($cust->sub_starts_at)->format('Y-m-d') : ($cust->trial_starts_at ? $cust->trial_starts_at->format('Y-m-d') : '—') }}
                            </td>
                            <td class="px-4 py-3 font-mono text-neutral-300">
                                {{ $cust->sub_ends_at ? \Carbon\Carbon::parse($cust->sub_ends_at)->format('Y-m-d') : ($cust->trial_ends_at ? $cust->trial_ends_at->format('Y-m-d') : '—') }}
                            </td>
                            <td class="px-4 py-3 text-right font-mono text-neutral-200">
                                LKR {{ number_format((float) ($cust->price_snapshot ?? 0), 2) }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3 border-t border-neutral-800">
            {{ $customerSubscriptions->links() }}
        </div>
    </div>
</div>
@endsection
