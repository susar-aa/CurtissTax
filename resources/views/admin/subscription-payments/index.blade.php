@extends('layouts.admin')

@section('title', 'Subscription Payments – ' . __('app.brand'))

@section('content')
<div class="space-y-6">
    <div class="border-b border-neutral-800 pb-4">
        <h1 class="text-2xl font-bold tracking-tight text-white">Subscription Payments</h1>
        <p class="text-xs text-neutral-400 mt-1">Review customer bank transfer receipts, verify historical price snapshots, and approve or reject requests.</p>
    </div>

    <!-- Summary Counts -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <a href="{{ route('admin.subscription-payments.index', ['status' => 'pending']) }}"
           class="rounded-xl bg-neutral-900 border border-neutral-800 p-4 hover:border-amber-700 transition">
            <div class="text-[11px] uppercase tracking-wider text-neutral-400">Pending Review</div>
            <div class="text-2xl font-bold text-amber-400 mt-1">{{ $counts['pending'] }}</div>
        </a>
        <a href="{{ route('admin.subscription-payments.index', ['status' => 'approved']) }}"
           class="rounded-xl bg-neutral-900 border border-neutral-800 p-4 hover:border-emerald-700 transition">
            <div class="text-[11px] uppercase tracking-wider text-neutral-400">Approved</div>
            <div class="text-2xl font-bold text-emerald-400 mt-1">{{ $counts['approved'] }}</div>
        </a>
        <a href="{{ route('admin.subscription-payments.index', ['status' => 'rejected']) }}"
           class="rounded-xl bg-neutral-900 border border-neutral-800 p-4 hover:border-red-700 transition">
            <div class="text-[11px] uppercase tracking-wider text-neutral-400">Rejected</div>
            <div class="text-2xl font-bold text-red-400 mt-1">{{ $counts['rejected'] }}</div>
        </a>
        <a href="{{ route('admin.subscription-payments.index') }}"
           class="rounded-xl bg-neutral-900 border border-neutral-800 p-4 hover:border-neutral-600 transition">
            <div class="text-[11px] uppercase tracking-wider text-neutral-400">Total Requests</div>
            <div class="text-2xl font-bold text-white mt-1">{{ $counts['total'] }}</div>
        </a>
    </div>

    <!-- Filters & Search -->
    <form method="GET" action="{{ route('admin.subscription-payments.index') }}"
          class="rounded-xl bg-neutral-900 border border-neutral-800 p-4 flex flex-col sm:flex-row gap-3 items-end">
        <div class="flex-1 w-full">
            <label class="block text-[11px] text-neutral-400 mb-1">Search Business / Email / TIN / Plan</label>
            <input type="text" name="search" value="{{ request('search') }}"
                   placeholder="Search by business name, email, TIN..."
                   class="w-full px-3 py-1.5 rounded-lg bg-neutral-950 border border-neutral-800 text-xs text-white">
        </div>
        <div class="w-full sm:w-44">
            <label class="block text-[11px] text-neutral-400 mb-1">Status</label>
            <select name="status" class="w-full px-3 py-1.5 rounded-lg bg-neutral-950 border border-neutral-800 text-xs text-white">
                <option value="">All (Pending First)</option>
                <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Pending</option>
                <option value="approved" {{ request('status') === 'approved' ? 'selected' : '' }}>Approved</option>
                <option value="rejected" {{ request('status') === 'rejected' ? 'selected' : '' }}>Rejected</option>
            </select>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="px-4 py-1.5 rounded-lg bg-white text-neutral-950 text-xs font-semibold hover:bg-neutral-200 transition">
                Filter
            </button>
            <a href="{{ route('admin.subscription-payments.index') }}"
               class="px-3 py-1.5 rounded-lg border border-neutral-700 text-xs text-neutral-300 hover:bg-neutral-800 transition">
                Reset
            </a>
        </div>
    </form>

    <!-- Requests Table -->
    <div class="rounded-xl bg-neutral-900 border border-neutral-800 overflow-hidden">
        @if($paymentRequests->isEmpty())
            <div class="p-8 text-center text-xs text-neutral-400">No subscription payment requests found.</div>
        @else
            <!-- Mobile Card View -->
            <div class="md:hidden divide-y divide-neutral-800">
                @foreach($paymentRequests as $req)
                    <div class="p-4 space-y-2.5 text-xs">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="font-semibold text-white truncate">{{ $req->business_name }}</div>
                                <div class="text-[11px] text-neutral-400 truncate">{{ $req->business_email }}</div>
                            </div>
                            <span class="shrink-0 px-2 py-0.5 rounded text-[10px] font-semibold uppercase
                                {{ $req->status === 'approved' ? 'bg-emerald-950 text-emerald-300 border border-emerald-800' : ($req->status === 'rejected' ? 'bg-red-950 text-red-300 border border-red-800' : 'bg-amber-950 text-amber-300 border border-amber-800') }}">
                                {{ $req->status }}
                            </span>
                        </div>
                        <div class="flex items-center justify-between text-[11px]">
                            <span class="text-neutral-300">{{ $req->plan_name_snapshot }} ({{ $req->billing_period_snapshot }})</span>
                            <span class="font-mono font-semibold text-white">LKR {{ number_format((float) $req->price_snapshot_lkr, 2) }}</span>
                        </div>
                        <div class="flex items-center justify-between pt-1">
                            <span class="font-mono text-[11px] text-neutral-400">{{ \Carbon\Carbon::parse($req->submitted_at)->format('Y-m-d H:i') }}</span>
                            <a href="{{ route('admin.subscription-payments.show', $req->id) }}"
                               class="px-3 py-1.5 rounded-lg bg-neutral-800 text-white hover:bg-neutral-700 text-[11px] font-medium">
                                Review
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="border-b border-neutral-800 bg-neutral-950 text-neutral-400 uppercase text-[10px]">
                            <th class="px-4 py-3">Business / Customer</th>
                            <th class="px-4 py-3">Plan</th>
                            <th class="px-4 py-3 text-right">Price Snapshot</th>
                            <th class="px-4 py-3">Submitted</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-800">
                        @foreach($paymentRequests as $req)
                            <tr class="hover:bg-neutral-800/40">
                                <td class="px-4 py-3">
                                    <div class="font-medium text-white">{{ $req->business_name }}</div>
                                    <div class="text-[11px] text-neutral-400">
                                        {{ $req->business_email }}
                                        @if($req->business_tin)
                                            · TIN: <span class="font-mono">{{ $req->business_tin }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-neutral-200">
                                    {{ $req->plan_name_snapshot }}
                                    <span class="text-[11px] text-neutral-400 uppercase">({{ $req->billing_period_snapshot }})</span>
                                </td>
                                <td class="px-4 py-3 text-right font-mono text-white font-semibold">
                                    LKR {{ number_format((float) $req->price_snapshot_lkr, 2) }}
                                </td>
                                <td class="px-4 py-3 font-mono text-neutral-300">
                                    {{ \Carbon\Carbon::parse($req->submitted_at)->format('Y-m-d H:i') }}
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-semibold uppercase
                                        {{ $req->status === 'approved' ? 'bg-emerald-950 text-emerald-300 border border-emerald-800' : ($req->status === 'rejected' ? 'bg-red-950 text-red-300 border border-red-800' : 'bg-amber-950 text-amber-300 border border-amber-800') }}">
                                        {{ $req->status }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('admin.subscription-payments.show', $req->id) }}"
                                       class="px-3 py-1 rounded-lg bg-neutral-800 text-white hover:bg-neutral-700 transition">
                                        Review
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-4 py-3 border-t border-neutral-800">
                {{ $paymentRequests->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
