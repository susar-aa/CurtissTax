@extends('layouts.app')

@section('title', __('app.ci_title') . ' – ' . __('app.brand'))

@section('breadcrumbs')
    <x-app-breadcrumbs :items="[['label' => __('app.ci_title')]]" />
@endsection

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-neutral-200 dark:border-neutral-800 pb-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-neutral-900 dark:text-white">{{ __('app.ci_title') }}</h1>
            <p class="text-xs text-neutral-500 dark:text-neutral-400 mt-1">{{ __('app.ci_subtitle') }}</p>
        </div>
        @if($canManage)
            <a href="{{ route('app.commercial-invoices.create') }}"
               class="inline-flex items-center px-4 py-2 rounded-lg bg-neutral-900 dark:bg-white text-white dark:text-neutral-900 text-xs font-semibold hover:opacity-90 transition">
                {{ __('app.ci_new') }}
            </a>
        @endif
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

    <!-- Filters -->
    <form method="GET" action="{{ route('app.commercial-invoices.index') }}"
          class="p-4 rounded-xl bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
        <div class="lg:col-span-2">
            <label class="block text-[11px] font-medium text-neutral-500 mb-1">Search</label>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Invoice #, Customer name, Code..."
                   class="w-full px-3 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
        </div>
        <div>
            <label class="block text-[11px] font-medium text-neutral-500 mb-1">Status</label>
            <select name="status" class="w-full px-3 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                <option value="">All</option>
                <option value="draft" @selected(request('status') === 'draft')>{{ __('app.ci_status_draft') }}</option>
                <option value="issued" @selected(request('status') === 'issued')>{{ __('app.ci_status_issued') }}</option>
                <option value="cancelled" @selected(request('status') === 'cancelled')>{{ __('app.ci_status_cancelled') }}</option>
            </select>
        </div>
        <div>
            <label class="block text-[11px] font-medium text-neutral-500 mb-1">{{ __('app.ci_customer') }}</label>
            <select name="customer_id" class="w-full px-3 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                <option value="">All Customers</option>
                @foreach($customers as $c)
                    <option value="{{ $c->id }}" @selected((string) request('customer_id') === (string) $c->id)>{{ $c->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-[11px] font-medium text-neutral-500 mb-1">Date From</label>
            <input type="date" name="date_from" value="{{ request('date_from') }}"
                   class="w-full px-3 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
        </div>
        <div class="flex gap-2">
            <button type="submit" class="px-4 py-1.5 rounded-lg bg-neutral-900 dark:bg-white text-white dark:text-neutral-900 text-xs font-semibold">Filter</button>
            <a href="{{ route('app.commercial-invoices.index') }}" class="px-3 py-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 text-xs text-neutral-600 dark:text-neutral-300">Reset</a>
        </div>
    </form>

    <!-- Table -->
    <div class="rounded-xl bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 overflow-hidden">
        @if($invoices->isEmpty())
            <div class="p-8 text-center text-xs text-neutral-500">{{ __('app.ci_no_records') }}</div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="border-b border-neutral-200 dark:border-neutral-800 bg-neutral-50 dark:bg-neutral-950 text-neutral-500 uppercase text-[10px]">
                            <th class="px-4 py-3">{{ __('app.ci_invoice_number') }}</th>
                            <th class="px-4 py-3">{{ __('app.ci_invoice_date') }}</th>
                            <th class="px-4 py-3">{{ __('app.ci_customer') }}</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">{{ __('app.ci_grand_total') }}</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-200 dark:divide-neutral-800">
                        @foreach($invoices as $inv)
                            <tr class="hover:bg-neutral-50 dark:hover:bg-neutral-800/40">
                                <td class="px-4 py-3 font-mono font-semibold text-neutral-900 dark:text-white">
                                    {{ $inv->invoice_number ?? 'DRAFT-' . $inv->id }}
                                </td>
                                <td class="px-4 py-3 font-mono text-neutral-600 dark:text-neutral-300">
                                    {{ $inv->invoice_date?->format('Y-m-d') }}
                                </td>
                                <td class="px-4 py-3 text-neutral-900 dark:text-white">
                                    {{ $inv->customer_name }}
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-semibold uppercase
                                        {{ $inv->status === 'issued' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' : ($inv->status === 'cancelled' ? 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300') }}">
                                        {{ $inv->status }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right font-mono font-semibold text-neutral-900 dark:text-white">
                                    LKR {{ number_format((float) $inv->grand_total, 2) }}
                                </td>
                                <td class="px-4 py-3 text-right space-x-2">
                                    <a href="{{ route('app.commercial-invoices.show', $inv) }}" class="text-neutral-900 dark:text-white hover:underline font-medium">View</a>
                                    @if($canManage && $inv->status === 'draft')
                                        <a href="{{ route('app.commercial-invoices.edit', $inv) }}" class="text-neutral-600 dark:text-neutral-300 hover:underline">Edit</a>
                                    @endif
                                    <a href="{{ route('app.commercial-invoices.pdf', $inv) }}" target="_blank" class="text-neutral-600 dark:text-neutral-300 hover:underline">PDF</a>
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
