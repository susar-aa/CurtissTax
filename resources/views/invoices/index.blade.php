@extends('layouts.app')

@section('title', __('app.nav_tax_invoices'))

@section('breadcrumbs')
    <span class="text-neutral-900 dark:text-white font-medium">{{ __('app.nav_tax_invoices') }}</span>
@endsection

@section('content')
<div class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold tracking-tight text-neutral-900 dark:text-white">{{ __('app.nav_tax_invoices') }}</h1>
            <p class="text-xs text-neutral-500 dark:text-neutral-400 mt-0.5">{{ __('app.tax_invoice_list_subtitle') }}</p>
        </div>

        @if($canManage)
            <a href="{{ route('app.tax-invoices.create') }}"
               class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-neutral-900 dark:bg-white text-white dark:text-neutral-900 text-xs font-semibold hover:opacity-90 transition">
                <i data-lucide="plus" class="w-4 h-4"></i>
                <span>{{ __('app.tax_invoice_create') }}</span>
            </a>
        @endif
    </div>

    <form method="GET" action="{{ route('app.tax-invoices.index') }}"
          class="bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-xl p-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
            <div class="lg:col-span-2">
                <label class="block text-[11px] font-medium text-neutral-500 dark:text-neutral-400 mb-1">{{ __('app.search') }}</label>
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="{{ __('app.tax_invoice_search_placeholder') }}"
                       class="w-full px-3 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
            </div>

            <div>
                <label class="block text-[11px] font-medium text-neutral-500 dark:text-neutral-400 mb-1">{{ __('app.status') }}</label>
                <select name="status" class="w-full px-3 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                    <option value="">{{ __('app.all_statuses') }}</option>
                    <option value="draft" {{ request('status') === 'draft' ? 'selected' : '' }}>{{ __('app.tax_invoice_status_draft') }}</option>
                    <option value="issued" {{ request('status') === 'issued' ? 'selected' : '' }}>{{ __('app.tax_invoice_status_issued') }}</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-medium text-neutral-500 dark:text-neutral-400 mb-1">{{ __('app.customer') }}</label>
                <select name="customer_id" class="w-full px-3 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                    <option value="">{{ __('app.all_customers') }}</option>
                    @foreach($customers as $cust)
                        <option value="{{ $cust->id }}" {{ (string) request('customer_id') === (string) $cust->id ? 'selected' : '' }}>
                            {{ $cust->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-medium text-neutral-500 dark:text-neutral-400 mb-1">{{ __('app.date_from') }}</label>
                <input type="date" name="date_from" value="{{ request('date_from') }}"
                       class="w-full px-3 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
            </div>

            <div>
                <label class="block text-[11px] font-medium text-neutral-500 dark:text-neutral-400 mb-1">{{ __('app.date_to') }}</label>
                <input type="date" name="date_to" value="{{ request('date_to') }}"
                       class="w-full px-3 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
            </div>

            <div>
                <label class="block text-[11px] font-medium text-neutral-500 dark:text-neutral-400 mb-1">{{ __('app.min_amount') }}</label>
                <input type="number" step="0.01" name="min_amount" value="{{ request('min_amount') }}"
                       class="w-full px-3 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
            </div>

            <div>
                <label class="block text-[11px] font-medium text-neutral-500 dark:text-neutral-400 mb-1">{{ __('app.max_amount') }}</label>
                <input type="number" step="0.01" name="max_amount" value="{{ request('max_amount') }}"
                       class="w-full px-3 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
            </div>

            <div class="flex items-end gap-2 lg:col-span-4">
                <button type="submit"
                        class="px-3.5 py-1.5 rounded-lg bg-neutral-900 dark:bg-white text-white dark:text-neutral-900 text-xs font-semibold hover:opacity-90 transition">
                    {{ __('app.filter') }}
                </button>
                <a href="{{ route('app.tax-invoices.index') }}"
                   class="px-3 py-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 text-xs text-neutral-700 dark:text-neutral-300 hover:bg-neutral-100 dark:hover:bg-neutral-800 transition">
                    {{ __('app.reset') }}
                </a>
            </div>
        </div>
    </form>

    <div class="bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-xl overflow-hidden">
        @if($invoices->isEmpty())
            <div class="p-10 text-center">
                <p class="text-sm font-medium text-neutral-700 dark:text-neutral-300">{{ __('app.tax_invoice_empty') }}</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-neutral-200 dark:border-neutral-800 bg-neutral-50 dark:bg-neutral-950/60 text-neutral-500 dark:text-neutral-400 uppercase text-[10px] tracking-wider">
                            <th class="px-4 py-3">{{ __('app.tax_invoice_number') }}</th>
                            <th class="px-4 py-3">{{ __('app.customer') }}</th>
                            <th class="px-4 py-3">{{ __('app.tax_invoice_date') }}</th>
                            <th class="px-4 py-3">{{ __('app.tax_invoice_supply_date') }}</th>
                            <th class="px-4 py-3">{{ __('app.status') }}</th>
                            <th class="px-4 py-3 text-right">{{ __('app.vat_amount') }}</th>
                            <th class="px-4 py-3 text-right">{{ __('app.tax_invoice_grand_total') }}</th>
                            <th class="px-4 py-3 text-right">{{ __('app.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-200 dark:divide-neutral-800">
                        @foreach($invoices as $inv)
                            <tr class="hover:bg-neutral-50 dark:hover:bg-neutral-800/40">
                                <td class="px-4 py-3 font-mono font-semibold text-neutral-900 dark:text-white">
                                    {{ $inv->invoice_number ?: __('app.tax_invoice_draft_ref', ['id' => $inv->id]) }}
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-neutral-900 dark:text-white">{{ $inv->customer_name }}</div>
                                    @if($inv->customer_tin)
                                        <div class="text-[11px] text-neutral-500">TIN: {{ $inv->customer_tin }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-neutral-600 dark:text-neutral-300">{{ $inv->invoice_date->format('d/m/Y') }}</td>
                                <td class="px-4 py-3 text-neutral-600 dark:text-neutral-300">{{ $inv->supply_date->format('d/m/Y') }}</td>
                                <td class="px-4 py-3">
                                    @if($inv->isIssued())
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300">
                                            {{ __('app.tax_invoice_status_issued') }}
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300">
                                            {{ __('app.tax_invoice_status_draft') }}
                                        </span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right font-mono text-neutral-700 dark:text-neutral-300">LKR {{ number_format((float) $inv->vat_total, 2) }}</td>
                                <td class="px-4 py-3 text-right font-mono font-semibold text-neutral-900 dark:text-white">LKR {{ number_format((float) $inv->grand_total, 2) }}</td>
                                <td class="px-4 py-3 text-right space-x-2 whitespace-nowrap">
                                    <a href="{{ route('app.tax-invoices.show', $inv) }}" class="text-neutral-700 dark:text-neutral-300 hover:underline">{{ __('app.view') }}</a>
                                    @if($canManage && $inv->isDraft())
                                        <a href="{{ route('app.tax-invoices.edit', $inv) }}" class="text-neutral-700 dark:text-neutral-300 hover:underline">{{ __('app.edit') }}</a>
                                    @endif
                                    <a href="{{ route('app.tax-invoices.pdf', $inv) }}" target="_blank" class="text-neutral-700 dark:text-neutral-300 hover:underline">PDF</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-4 py-3 border-t border-neutral-200 dark:border-neutral-800">
                {{ $invoices->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
