@extends('layouts.admin')

@section('title', 'Review Payment #' . $paymentRequest->id . ' – ' . __('app.brand'))

@section('content')
<div class="space-y-6" x-data="{ confirmApproveOpen: false }">
    <div class="border-b border-neutral-800 pb-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <div class="flex items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-white">Payment Request #{{ $paymentRequest->id }}</h1>
                <span class="px-2.5 py-0.5 rounded text-xs font-semibold uppercase
                    {{ $paymentRequest->status === 'approved' ? 'bg-emerald-950 text-emerald-300 border border-emerald-800' : ($paymentRequest->status === 'rejected' ? 'bg-red-950 text-red-300 border border-red-800' : 'bg-amber-950 text-amber-300 border border-amber-800') }}">
                    {{ $paymentRequest->status }}
                </span>
            </div>
            <p class="text-xs text-neutral-400 mt-1 font-mono">UUID: {{ $paymentRequest->uuid }}</p>
        </div>

        <a href="{{ route('admin.subscription-payments.index') }}"
           class="px-3 py-1.5 rounded-lg border border-neutral-700 text-xs text-neutral-300 hover:bg-neutral-800">
            Back to Payments
        </a>
    </div>

    @if($errors->any())
        <div class="p-3 rounded-lg bg-red-950/60 border border-red-800 text-xs text-red-300 space-y-1">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <!-- Snapshots & Business Info -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="rounded-xl bg-neutral-900 border border-neutral-800 p-5 text-xs space-y-2">
            <div class="text-[11px] uppercase tracking-wider text-neutral-400 font-semibold">Business Details</div>
            <div class="text-sm font-bold text-white">{{ $paymentRequest->business?->name }}</div>
            <div class="text-neutral-300">{{ $paymentRequest->business?->email }}</div>
            @if($paymentRequest->business?->tin)
                <div class="text-neutral-400">TIN: <span class="font-mono text-neutral-200">{{ $paymentRequest->business->tin }}</span></div>
            @endif
            <div class="pt-2 border-t border-neutral-800 text-neutral-400">
                Current Subscription Status:
                <strong class="text-white uppercase">{{ $paymentRequest->business?->subscription_status }}</strong>
            </div>
        </div>

        <div class="rounded-xl bg-neutral-900 border border-neutral-800 p-5 text-xs space-y-2">
            <div class="text-[11px] uppercase tracking-wider text-neutral-400 font-semibold">Plan &amp; Price Snapshot</div>
            <div class="text-sm font-bold text-white">{{ $paymentRequest->plan_name_snapshot }}</div>
            <div class="text-neutral-300 uppercase">
                Period: {{ $paymentRequest->billing_period_snapshot }} ({{ $paymentRequest->duration_months_snapshot }} mo)
            </div>
            <div class="text-lg font-bold font-mono text-emerald-400">
                LKR {{ number_format((float) $paymentRequest->price_snapshot_lkr, 2) }}
            </div>
            <div class="text-[11px] text-neutral-400">
                Submitted by {{ $paymentRequest->submitter?->name ?? 'User' }} on {{ $paymentRequest->submitted_at->format('Y-m-d H:i') }}
            </div>
        </div>

        <div class="rounded-xl bg-neutral-900 border border-neutral-800 p-5 text-xs space-y-2">
            <div class="text-[11px] uppercase tracking-wider text-neutral-400 font-semibold">Bank Account Snapshot</div>
            <div class="text-sm font-bold text-white">{{ $paymentRequest->bank_account_snapshot['bank_name'] ?? '—' }}</div>
            <div class="text-neutral-300">Holder: {{ $paymentRequest->bank_account_snapshot['account_holder_name'] ?? '—' }}</div>
            <div class="text-neutral-300">Account No: <span class="font-mono text-white">{{ $paymentRequest->bank_account_snapshot['account_number'] ?? '—' }}</span></div>
            <div class="text-neutral-400">Branch: {{ $paymentRequest->bank_account_snapshot['branch_name'] ?? '—' }}</div>
        </div>
    </div>

    <!-- All Receipt Versions -->
    <div class="rounded-xl bg-neutral-900 border border-neutral-800 overflow-hidden">
        <div class="px-5 py-4 border-b border-neutral-800">
            <h2 class="text-sm font-semibold text-white">Submitted Receipts (Newest First)</h2>
        </div>
        <div class="divide-y divide-neutral-800">
            @foreach($paymentRequest->receipts as $receipt)
                <div class="px-5 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs">
                    <div class="space-y-0.5">
                        <div class="font-semibold text-white">
                            Version {{ $receipt->version_number }} — {{ $receipt->original_filename }}
                            @if($loop->first)
                                <span class="ml-2 px-2 py-0.5 rounded text-[10px] bg-neutral-800 text-neutral-200">Latest</span>
                            @endif
                        </div>
                        <div class="text-[11px] text-neutral-400 font-mono">
                            {{ $receipt->mime_type }} · {{ number_format($receipt->file_size_bytes / 1024, 1) }} KB ·
                            Uploaded {{ $receipt->created_at?->format('Y-m-d H:i') }}
                            @if($receipt->uploader)
                                by {{ $receipt->uploader->name }}
                            @endif
                        </div>
                    </div>
                    <a href="{{ route('admin.subscription-payments.receipts.show', $receipt->id) }}" target="_blank"
                       class="px-3 py-1.5 rounded-lg bg-neutral-800 text-white hover:bg-neutral-700 transition text-center">
                        View / Download Receipt
                    </a>
                </div>
            @endforeach
        </div>
    </div>

    <!-- Review Actions (Pending Only) -->
    @if($paymentRequest->status === 'pending')
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="rounded-xl bg-neutral-900 border border-emerald-900/60 p-5 space-y-3">
                <h3 class="text-sm font-semibold text-emerald-300">Approve Payment &amp; Activate Subscription</h3>
                <p class="text-xs text-neutral-400">
                    Approving will atomically activate or renew the customer's subscription using the historical price snapshot
                    (<strong class="text-white">LKR {{ number_format((float) $paymentRequest->price_snapshot_lkr, 2) }}</strong>).
                </p>
                <button type="button" @click="confirmApproveOpen = true"
                        class="px-4 py-2 rounded-lg bg-emerald-500 text-neutral-950 text-xs font-bold hover:bg-emerald-400 transition">
                    Approve Payment Request
                </button>
            </div>

            <div class="rounded-xl bg-neutral-900 border border-red-900/60 p-5 space-y-3">
                <h3 class="text-sm font-semibold text-red-300">Reject Payment Request</h3>
                <form method="POST" action="{{ route('admin.subscription-payments.reject', $paymentRequest->id) }}" class="space-y-3">
                    @csrf
                    <div>
                        <label class="block text-[11px] text-neutral-400 mb-1">Rejection Reason (Required) *</label>
                        <textarea name="rejection_reason" rows="2" required minlength="3"
                                  placeholder="e.g. Receipt image is unreadable or transfer amount does not match."
                                  class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-xs text-white">{{ old('rejection_reason') }}</textarea>
                    </div>
                    <button type="submit"
                            class="px-4 py-2 rounded-lg bg-red-600 text-white text-xs font-bold hover:bg-red-500 transition">
                        Reject Payment Request
                    </button>
                </form>
            </div>
        </div>
    @else
        <div class="rounded-xl bg-neutral-900 border border-neutral-800 p-5 text-xs space-y-1">
            <div class="font-semibold text-white">Review Outcome</div>
            <div class="text-neutral-300">
                Reviewed by <strong>{{ $paymentRequest->reviewer?->name ?? 'Admin' }}</strong>
                on {{ $paymentRequest->reviewed_at?->format('Y-m-d H:i') ?? '—' }}.
            </div>
            @if($paymentRequest->rejection_reason)
                <div class="text-red-400">Rejection Reason: {{ $paymentRequest->rejection_reason }}</div>
            @endif
        </div>
    @endif

    <!-- Audit History -->
    <div class="rounded-xl bg-neutral-900 border border-neutral-800 overflow-hidden">
        <div class="px-5 py-4 border-b border-neutral-800">
            <h2 class="text-sm font-semibold text-white">Submission &amp; Review Audit History</h2>
        </div>
        <div class="divide-y divide-neutral-800 text-xs">
            @foreach($auditLogs as $log)
                <div class="px-5 py-3 flex items-center justify-between">
                    <div>
                        <span class="font-semibold text-white">{{ $log->event }}</span>
                        @if($log->user)
                            <span class="text-neutral-400">· {{ $log->user->name }}</span>
                        @endif
                    </div>
                    <div class="font-mono text-neutral-400">{{ $log->created_at?->format('Y-m-d H:i:s') }}</div>
                </div>
            @endforeach
        </div>
    </div>

    <!-- Approval Confirmation Modal -->
    @if($paymentRequest->status === 'pending')
        <div x-show="confirmApproveOpen" style="display: none;"
             class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4">
            <div class="rounded-xl bg-neutral-900 border border-neutral-700 max-w-md w-full p-5 space-y-4">
                <h3 class="text-sm font-bold text-white">Confirm Payment Approval?</h3>
                <p class="text-xs text-neutral-300">
                    Confirm approving payment request #{{ $paymentRequest->id }} for
                    <strong>{{ $paymentRequest->business?->name }}</strong>
                    (LKR {{ number_format((float) $paymentRequest->price_snapshot_lkr, 2) }})?
                    This action activates the subscription and cannot be undone.
                </p>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="confirmApproveOpen = false"
                            class="px-3.5 py-1.5 rounded-lg border border-neutral-700 text-xs text-neutral-300">
                        Cancel
                    </button>
                    <form method="POST" action="{{ route('admin.subscription-payments.approve', $paymentRequest->id) }}">
                        @csrf
                        <button type="submit"
                                class="px-4 py-1.5 rounded-lg bg-emerald-500 text-neutral-950 text-xs font-bold">
                            Confirm &amp; Approve
                        </button>
                    </form>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection
