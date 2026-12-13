@extends('layouts.app')

@section('title', ($invoice->invoice_number ?? 'DRAFT-' . $invoice->id) . ' – ' . __('app.ci_title'))

@section('breadcrumbs')
    <x-app-breadcrumbs :items="[
        ['label' => __('app.ci_title'), 'url' => route('app.commercial-invoices.index')],
        ['label' => $invoice->invoice_number ?? 'DRAFT-' . $invoice->id],
    ]" />
@endsection

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-neutral-200 dark:border-neutral-800 pb-4">
        <div class="flex items-center gap-3">
            <h1 class="text-2xl font-bold tracking-tight font-mono text-neutral-900 dark:text-white">
                {{ $invoice->invoice_number ?? 'DRAFT-' . $invoice->id }}
            </h1>
            <span class="px-2.5 py-0.5 rounded text-xs font-bold uppercase
                {{ $invoice->isIssued() ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' : ($invoice->isCancelled() ? 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300') }}">
                {{ $invoice->status }}
            </span>
        </div>

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('app.commercial-invoices.pdf', $invoice) }}" target="_blank"
               class="px-3 py-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 text-xs font-semibold">{{ __('app.ci_view_pdf') }}</a>
            <a href="{{ route('app.commercial-invoices.pdf', ['commercialInvoice' => $invoice, 'download' => 1]) }}"
               class="px-3 py-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 text-xs font-semibold">{{ __('app.ci_download_pdf') }}</a>

            @if($canManage && $invoice->isDraft())
                <a href="{{ route('app.commercial-invoices.edit', $invoice) }}"
                   class="px-3 py-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 text-xs font-semibold">Edit Draft</a>
                <form method="POST" action="{{ route('app.commercial-invoices.issue', $invoice) }}" class="inline">
                    @csrf
                    <button type="submit" class="px-4 py-1.5 rounded-lg bg-neutral-900 dark:bg-white text-white dark:text-neutral-900 text-xs font-semibold">
                        {{ __('app.ci_issue_btn') }}
                    </button>
                </form>
                <form method="POST" action="{{ route('app.commercial-invoices.destroy', $invoice) }}" class="inline" onsubmit="return confirm('Delete this draft commercial invoice?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="px-3 py-1.5 rounded-lg bg-red-600 text-white text-xs font-semibold">{{ __('app.ci_delete_draft_btn') }}</button>
                </form>
            @endif
        </div>
    </div>

    @if(session('status'))
        <div class="p-3.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-900 text-xs text-emerald-700 dark:text-emerald-300">
            {{ session('status') }}
        </div>
    @endif

    @if($errors->any())
        <div class="p-3.5 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-900 text-xs text-red-700 dark:text-red-300 space-y-1">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    @if($invoice->isCancelled())
        <div class="p-4 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-300 dark:border-red-800 text-xs text-red-900 dark:text-red-200">
            <strong>Cancelled:</strong> {{ $invoice->cancellation_reason }}
            <span class="text-neutral-500 ml-2">({{ $invoice->cancelled_at?->format('Y-m-d H:i') }})</span>
        </div>
    @endif

    <!-- Snapshots -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <div class="p-5 rounded-xl bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 text-xs space-y-1">
            <div class="text-[11px] uppercase tracking-wider text-neutral-500 font-semibold">Seller Snapshot</div>
            <div class="text-sm font-bold text-neutral-900 dark:text-white">{{ $invoice->seller_name }}</div>
            @if($invoice->seller_address)<div>{{ $invoice->seller_address }}</div>@endif
            @if($invoice->seller_phone || $invoice->seller_email)
                <div class="text-neutral-500">{{ $invoice->seller_phone }} · {{ $invoice->seller_email }}</div>
            @endif
        </div>
        <div class="p-5 rounded-xl bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 text-xs space-y-1">
            <div class="text-[11px] uppercase tracking-wider text-neutral-500 font-semibold">Customer Snapshot</div>
            <div class="text-sm font-bold text-neutral-900 dark:text-white">{{ $invoice->customer_name }}</div>
            @if($invoice->customer_billing_address)<div>{{ $invoice->customer_billing_address }}</div>@endif
            @if($invoice->customer_phone || $invoice->customer_email)
                <div class="text-neutral-500">{{ $invoice->customer_phone }} · {{ $invoice->customer_email }}</div>
            @endif
            <div class="pt-1 font-mono text-neutral-500">
                Date: {{ $invoice->invoice_date?->format('Y-m-d') }}
                @if($invoice->due_date) · Due: {{ $invoice->due_date?->format('Y-m-d') }} @endif
            </div>
        </div>
    </div>

    <!-- Line Items -->
    <div class="rounded-xl bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs border-collapse">
                <thead>
                    <tr class="border-b border-neutral-200 dark:border-neutral-800 bg-neutral-50 dark:bg-neutral-950 text-neutral-500 uppercase text-[10px]">
                        <th class="px-4 py-3">#</th>
                        <th class="px-4 py-3">Description</th>
                        <th class="px-4 py-3 text-right">Qty</th>
                        <th class="px-4 py-3 text-right">Unit Price</th>
                        <th class="px-4 py-3 text-right">Discount</th>
                        <th class="px-4 py-3 text-right">Line Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200 dark:divide-neutral-800">
                    @foreach($invoice->items as $item)
                        <tr>
                            <td class="px-4 py-3 font-mono text-neutral-500">{{ $item->line_number }}</td>
                            <td class="px-4 py-3 font-medium text-neutral-900 dark:text-white">
                                {{ $item->description }}
                                @if($item->item_code)<span class="text-[11px] text-neutral-500 ml-1">({{ $item->item_code }})</span>@endif
                            </td>
                            <td class="px-4 py-3 text-right font-mono">{{ number_format((float) $item->quantity, 2) }}</td>
                            <td class="px-4 py-3 text-right font-mono">LKR {{ number_format((float) $item->unit_price, 2) }}</td>
                            <td class="px-4 py-3 text-right font-mono">LKR {{ number_format((float) $item->discount_amount, 2) }}</td>
                            <td class="px-4 py-3 text-right font-mono font-semibold">LKR {{ number_format((float) $item->line_total, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-neutral-200 dark:border-neutral-800 flex justify-end">
            <div class="w-full max-w-xs space-y-1.5 text-xs">
                <div class="flex justify-between"><span class="text-neutral-500">{{ __('app.ci_subtotal') }}</span><span class="font-mono">LKR {{ number_format((float) $invoice->subtotal_before_discount, 2) }}</span></div>
                <div class="flex justify-between"><span class="text-neutral-500">{{ __('app.ci_total_discount') }}</span><span class="font-mono">- LKR {{ number_format((float) $invoice->discount_total, 2) }}</span></div>
                <div class="flex justify-between pt-1.5 border-t border-neutral-200 dark:border-neutral-800 text-sm font-bold">
                    <span>{{ __('app.ci_grand_total') }}</span>
                    <span class="font-mono">LKR {{ number_format((float) $invoice->grand_total, 2) }}</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Cancel Issued Invoice -->
    @if($canManage && $invoice->isIssued())
        <div class="p-5 rounded-xl bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 space-y-3">
            <h3 class="text-xs font-semibold uppercase tracking-wider text-red-600 dark:text-red-400">{{ __('app.ci_cancel_btn') }}</h3>
            <form method="POST" action="{{ route('app.commercial-invoices.cancel', $invoice) }}" class="flex flex-col sm:flex-row gap-3">
                @csrf
                <input type="text" name="cancellation_reason" required minlength="3" placeholder="{{ __('app.ci_cancel_reason') }}"
                       class="flex-1 px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950">
                <button type="submit" class="px-4 py-2 rounded-lg bg-red-600 hover:bg-red-700 text-white text-xs font-semibold">
                    {{ __('app.ci_cancel_btn') }}
                </button>
            </form>
        </div>
    @endif

    <!-- Audit History -->
    <div class="rounded-xl bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 overflow-hidden">
        <div class="px-5 py-3.5 border-b border-neutral-200 dark:border-neutral-800">
            <h3 class="text-xs font-semibold uppercase tracking-wider text-neutral-500">{{ __('app.ci_history_title') }}</h3>
        </div>
        <div class="divide-y divide-neutral-200 dark:divide-neutral-800 text-xs">
            @foreach($invoice->histories as $hist)
                <div class="px-5 py-3 flex items-center justify-between gap-4">
                    <div>
                        <span class="font-semibold uppercase">{{ $hist->event }}</span>
                        <span class="text-neutral-500 ml-2">{{ $hist->notes }}</span>
                    </div>
                    <div class="font-mono text-[11px] text-neutral-500">
                        {{ $hist->created_at?->format('Y-m-d H:i') }}
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
