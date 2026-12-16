@extends('layouts.app')

@section('title', $invoice->invoice_number ?: __('app.tax_invoice_draft_ref', ['id' => $invoice->id]))

@section('breadcrumbs')
    <a href="{{ route('app.tax-invoices.index') }}" class="hover:text-neutral-900 dark:hover:text-white">{{ __('app.nav_tax_invoices') }}</a>
    <span class="mx-2">/</span>
    <span class="text-neutral-900 dark:text-white font-medium">{{ $invoice->invoice_number ?: __('app.tax_invoice_draft_ref', ['id' => $invoice->id]) }}</span>
@endsection

@section('content')
<div class="space-y-5" x-data="{ confirmIssueOpen: false }">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div class="flex items-center gap-3">
            <h1 class="text-xl font-bold tracking-tight text-neutral-900 dark:text-white font-mono">
                {{ $invoice->invoice_number ?: __('app.tax_invoice_draft_ref', ['id' => $invoice->id]) }}
            </h1>
            @if($invoice->isIssued())
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300">
                    {{ __('app.tax_invoice_status_issued') }}
                </span>
            @else
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300">
                    {{ __('app.tax_invoice_status_draft') }}
                </span>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('app.tax-invoices.pdf', $invoice) }}" target="_blank"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 text-xs font-medium text-neutral-800 dark:text-neutral-200 hover:bg-neutral-100 dark:hover:bg-neutral-800">
                <i data-lucide="eye" class="w-3.5 h-3.5"></i>
                <span>{{ __('app.tax_invoice_preview_pdf') }}</span>
            </a>
            <a href="{{ route('app.tax-invoices.pdf', ['taxInvoice' => $invoice, 'download' => 1]) }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 text-xs font-medium text-neutral-800 dark:text-neutral-200 hover:bg-neutral-100 dark:hover:bg-neutral-800">
                <i data-lucide="download" class="w-3.5 h-3.5"></i>
                <span>{{ __('app.tax_invoice_download_pdf') }}</span>
            </a>

            @if($canManage && $invoice->isDraft())
                <a href="{{ route('app.tax-invoices.edit', $invoice) }}"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 text-xs font-medium text-neutral-800 dark:text-neutral-200 hover:bg-neutral-100 dark:hover:bg-neutral-800">
                    <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                    <span>{{ __('app.edit') }}</span>
                </a>
                <button type="button" @click="confirmIssueOpen = true"
                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-neutral-900 dark:bg-white text-white dark:text-neutral-900 text-xs font-semibold hover:opacity-90">
                    <i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i>
                    <span>{{ __('app.tax_invoice_issue') }}</span>
                </button>
            @endif
        </div>
    </div>

    @if(session('status'))
        <div class="p-3.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-900 text-xs text-emerald-700 dark:text-emerald-300">
            {{ session('status') }}
        </div>
    @endif

    @if($errors->any())
        @php
            $needsBusinessSettings = collect($errors->all())->contains(fn ($e) =>
                str_contains($e, 'Business') || str_contains($e, 'VAT registration') || str_contains($e, 'TIN')
            );
            $canOpenBusinessSettings = auth()->user()->hasPermission('business.view', $business->id);
        @endphp
        <div class="p-3.5 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-900 text-xs text-red-700 dark:text-red-300 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="space-y-1">
                @foreach($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
            @if($needsBusinessSettings && $canOpenBusinessSettings)
                <a href="{{ route('app.settings.index') }}"
                   class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-red-700 hover:bg-red-800 text-white text-xs font-semibold transition">
                    <i data-lucide="settings" class="w-3.5 h-3.5"></i>
                    <span>Go to Business Settings →</span>
                </a>
            @endif
        </div>
    @endif

    @if($invoice->isDraft() && $vatStatusOnSupply !== 'registered')
        <div class="p-3.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-900 text-xs text-amber-800 dark:text-amber-300 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <span>{{ __('app.tax_invoice_vat_status_warning', ['date' => $invoice->supply_date->format('m/d/Y'), 'status' => $vatStatusOnSupply]) }}</span>
            @if(auth()->user()->hasPermission('business.view', $business->id))
                <a href="{{ route('app.settings.index') }}"
                   class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-700 hover:bg-amber-800 text-white text-xs font-semibold transition">
                    <i data-lucide="settings" class="w-3.5 h-3.5"></i>
                    <span>Go to Business Settings →</span>
                </a>
            @endif
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <div class="bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-xl p-5 text-xs space-y-1.5">
            <div class="text-[11px] uppercase tracking-wider text-neutral-500 font-semibold">{{ __('app.tax_invoice_supplier_snapshot') }}</div>
            <div class="text-sm font-bold text-neutral-900 dark:text-white">{{ $invoice->supplier_legal_name ?: $invoice->supplier_name }}</div>
            @if($invoice->supplier_address)
                <div class="text-neutral-600 dark:text-neutral-300">{{ $invoice->supplier_address }}</div>
            @endif
            <div class="text-neutral-600 dark:text-neutral-300">
                {{ __('app.tin') }}: <span class="font-mono">{{ $invoice->supplier_tin ?: '-' }}</span> |
                {{ __('app.vat_number') }}: <span class="font-mono">{{ $invoice->supplier_vat_number ?: '-' }}</span>
            </div>
        </div>

        <div class="bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-xl p-5 text-xs space-y-1.5">
            <div class="text-[11px] uppercase tracking-wider text-neutral-500 font-semibold">{{ __('app.tax_invoice_bill_to') }}</div>
            <div class="text-sm font-bold text-neutral-900 dark:text-white">{{ $invoice->customer_name }}</div>
            @if($invoice->customer_billing_address)
                <div class="text-neutral-600 dark:text-neutral-300">{{ $invoice->customer_billing_address }}</div>
            @endif
            <div class="text-neutral-600 dark:text-neutral-300">
                {{ __('app.tin') }}: <span class="font-mono">{{ $invoice->customer_tin ?: '-' }}</span> |
                {{ __('app.vat_number') }}: <span class="font-mono">{{ $invoice->customer_vat_number ?: '-' }}</span>
            </div>
        </div>
    </div>

    <div class="bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-xl overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-neutral-200 dark:border-neutral-800 bg-neutral-50 dark:bg-neutral-950/60 text-neutral-500 uppercase text-[10px]">
                        <th class="px-4 py-3">#</th>
                        <th class="px-4 py-3">{{ __('app.description') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('app.quantity') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('app.unit_price') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('app.discount') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('app.tax_invoice_excl_vat') }}</th>
                        <th class="px-4 py-3">{{ __('app.vat_treatment') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('app.vat_amount') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('app.line_total') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200 dark:divide-neutral-800">
                    @foreach($invoice->items as $item)
                        <tr>
                            <td class="px-4 py-3">{{ $item->line_number }}</td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-neutral-900 dark:text-white">{{ $item->description }}</div>
                                <div class="text-[11px] text-neutral-500">{{ $item->vat_legal_reference }}</div>
                                @if($item->is_integral_to_taxable_supply)
                                    <div class="text-[10px] text-amber-700 dark:text-amber-300 font-medium">{{ __('app.tax_invoice_integral_disclosure_badge') }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right font-mono">{{ number_format((float) $item->quantity, 2) }}</td>
                            <td class="px-4 py-3 text-right font-mono">{{ number_format((float) $item->unit_price, 2) }}</td>
                            <td class="px-4 py-3 text-right font-mono">{{ number_format((float) $item->discount_amount, 2) }}</td>
                            <td class="px-4 py-3 text-right font-mono">{{ number_format((float) $item->net_amount, 2) }}</td>
                            <td class="px-4 py-3">{{ __('app.vat_cat_' . $item->vat_category) }} ({{ number_format((float) $item->vat_rate, 2) }}%)</td>
                            <td class="px-4 py-3 text-right font-mono">{{ number_format((float) $item->vat_amount, 2) }}</td>
                            <td class="px-4 py-3 text-right font-mono font-semibold text-neutral-900 dark:text-white">{{ number_format((float) $item->gross_amount, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <div class="bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-xl p-5 text-xs space-y-2">
            <div class="text-[11px] uppercase tracking-wider text-neutral-500 font-semibold">{{ __('app.tax_invoice_history') }}</div>
            @foreach($invoice->histories as $hist)
                <div class="flex items-center justify-between py-1.5 border-b border-neutral-100 dark:border-neutral-800 last:border-0">
                    <div>
                        <span class="font-semibold text-neutral-900 dark:text-white">{{ $hist->event }}</span>
                        @if($hist->performer)
                            <span class="text-neutral-500">· {{ $hist->performer->name }}</span>
                        @endif
                    </div>
                    <div class="text-neutral-500 font-mono">{{ $hist->created_at?->format('d/m/Y H:i') }}</div>
                </div>
            @endforeach
        </div>

        <div class="bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-xl p-5 text-xs space-y-2">
            <div class="flex justify-between"><span>{{ __('app.tax_invoice_subtotal') }}</span><span class="font-mono">LKR {{ number_format((float) $invoice->subtotal_before_discount, 2) }}</span></div>
            <div class="flex justify-between"><span>{{ __('app.discount') }}</span><span class="font-mono">LKR {{ number_format((float) $invoice->discount_total, 2) }}</span></div>
            <div class="flex justify-between"><span>{{ __('app.tax_invoice_net_total') }}</span><span class="font-mono">LKR {{ number_format((float) $invoice->net_total, 2) }}</span></div>
            <div class="flex justify-between"><span>{{ __('app.vat_amount') }}</span><span class="font-mono">LKR {{ number_format((float) $invoice->vat_total, 2) }}</span></div>
            <div class="flex justify-between pt-2 border-t border-neutral-200 dark:border-neutral-800 text-sm font-bold text-neutral-900 dark:text-white">
                <span>{{ __('app.tax_invoice_grand_total') }}</span>
                <span class="font-mono">LKR {{ number_format((float) $invoice->grand_total, 2) }}</span>
            </div>
        </div>
    </div>

    <!-- Issue Confirmation Modal -->
    @if($canManage && $invoice->isDraft())
        <div x-show="confirmIssueOpen" style="display: none;"
             class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
            <div class="bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-xl max-w-md w-full p-5 space-y-4">
                <h3 class="text-sm font-bold text-neutral-900 dark:text-white">{{ __('app.tax_invoice_issue_confirm_title') }}</h3>
                <p class="text-xs text-neutral-600 dark:text-neutral-300">{{ __('app.tax_invoice_issue_confirm_body') }}</p>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="confirmIssueOpen = false"
                            class="px-3.5 py-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 text-xs">
                        {{ __('app.cancel') }}
                    </button>
                    <form method="POST" action="{{ route('app.tax-invoices.issue', $invoice) }}">
                        @csrf
                        <button type="submit"
                                class="px-4 py-1.5 rounded-lg bg-neutral-900 dark:bg-white text-white dark:text-neutral-900 text-xs font-semibold">
                            {{ __('app.tax_invoice_issue') }}
                        </button>
                    </form>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection
