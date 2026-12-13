@extends('layouts.app')

@section('title', __('app.nav_customers') . ' – ' . __('app.brand'))

@section('breadcrumbs')
    <x-app-breadcrumbs :items="[['label' => __('app.nav_customers')]]" />
@endsection

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-neutral-800 pb-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-white">{{ __('app.nav_customers') }}</h1>
            <p class="text-xs text-neutral-400 mt-1">{{ __('app.customers_subtitle') }}</p>
        </div>
        @if($canManage)
            <a href="{{ route('app.customers.create') }}"
               class="inline-flex items-center space-x-2 px-4 py-2 rounded-lg bg-white text-neutral-950 font-semibold text-xs hover:bg-neutral-200 transition shadow-sm self-start">
                <i data-lucide="plus" class="w-4 h-4"></i>
                <span>{{ __('app.add_customer') }}</span>
            </a>
        @endif
    </div>

    <!-- Search & Filter Bar -->
    <form method="GET" action="{{ route('app.customers.index') }}" class="bg-neutral-900/80 border border-neutral-800 rounded-xl p-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <div class="lg:col-span-2">
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="{{ __('app.search') }} (Name, Code, TIN, Phone, Email)"
                       class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs focus:outline-none focus:border-neutral-600">
            </div>
            <div>
                <select name="customer_type" class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
                    <option value="">All Types</option>
                    <option value="business" {{ request('customer_type') === 'business' ? 'selected' : '' }}>{{ __('app.customer_type_business') }}</option>
                    <option value="individual" {{ request('customer_type') === 'individual' ? 'selected' : '' }}>{{ __('app.customer_type_individual') }}</option>
                </select>
            </div>
            <div>
                <select name="status" class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
                    <option value="">All Statuses</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>{{ __('app.active') }}</option>
                    <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>{{ __('app.inactive') }}</option>
                </select>
            </div>
            <div class="flex items-center space-x-2">
                <button type="submit" class="flex-1 px-4 py-2 rounded-lg bg-white text-neutral-950 font-semibold text-xs hover:bg-neutral-200 transition">
                    Filter
                </button>
                <a href="{{ route('app.customers.index') }}" class="px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-neutral-400 hover:text-white text-xs">
                    Reset
                </a>
            </div>
        </div>
    </form>

    <!-- Customers Table / Empty State -->
    @if($customers->isEmpty())
        <div class="bg-neutral-900/60 border border-neutral-800 rounded-xl p-6">
            <x-empty-state
                icon="users"
                :title="__('app.no_customers_title')"
                :description="__('app.no_customers_desc')"
                :actionUrl="$canManage ? route('app.customers.create') : null"
                :actionLabel="$canManage ? __('app.add_customer') : null" />
        </div>
    @else
        <div class="rounded-xl bg-neutral-900/80 border border-neutral-800 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-neutral-950/70 text-neutral-400 uppercase tracking-wider border-b border-neutral-800">
                        <tr>
                            <th class="px-4 py-3">
                                <a href="{{ route('app.customers.index', array_merge(request()->query(), ['sort' => 'customer_code', 'dir' => ($sort === 'customer_code' && $dir === 'asc') ? 'desc' : 'asc'])) }}" class="hover:text-white">
                                    {{ __('app.customer_code') }}
                                </a>
                            </th>
                            <th class="px-4 py-3">
                                <a href="{{ route('app.customers.index', array_merge(request()->query(), ['sort' => 'name', 'dir' => ($sort === 'name' && $dir === 'asc') ? 'desc' : 'asc'])) }}" class="hover:text-white">
                                    {{ __('app.business_name') }}
                                </a>
                            </th>
                            <th class="px-4 py-3">{{ __('app.customer_type') }}</th>
                            <th class="px-4 py-3">TIN / VAT</th>
                            <th class="px-4 py-3">{{ __('app.phone') }} / {{ __('app.email') }}</th>
                            <th class="px-4 py-3">{{ __('app.status') }}</th>
                            <th class="px-4 py-3 text-right">{{ __('app.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-800/70 text-neutral-300">
                        @foreach($customers as $customer)
                            <tr class="hover:bg-neutral-800/30 transition">
                                <td class="px-4 py-3 font-mono font-semibold text-white">
                                    <a href="{{ route('app.customers.show', $customer) }}" class="hover:underline">
                                        {{ $customer->customer_code }}
                                    </a>
                                </td>
                                <td class="px-4 py-3">
                                    <a href="{{ route('app.customers.show', $customer) }}" class="font-semibold text-white hover:underline">
                                        {{ $customer->name }}
                                    </a>
                                    @if($customer->city)
                                        <div class="text-[11px] text-neutral-500">{{ $customer->city }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 capitalize">
                                    {{ $customer->customer_type === 'business' ? __('app.customer_type_business') : __('app.customer_type_individual') }}
                                </td>
                                <td class="px-4 py-3 font-mono text-[11px]">
                                    <div>TIN: {{ $customer->tin ?: '—' }}</div>
                                    @if($customer->is_vat_registered)
                                        <span class="text-emerald-400">VAT: {{ $customer->vat_number }}</span>
                                    @else
                                        <span class="text-neutral-500">Non-VAT</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-[11px]">
                                    <div>{{ $customer->phone ?: '—' }}</div>
                                    <div class="text-neutral-400">{{ $customer->email ?: '—' }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    @if($customer->is_active)
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-950 text-emerald-400 border border-emerald-800/60">{{ __('app.active') }}</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-neutral-800 text-neutral-400 border border-neutral-700">{{ __('app.inactive') }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right space-x-2 whitespace-nowrap">
                                    <a href="{{ route('app.customers.show', $customer) }}" class="text-neutral-300 hover:text-white underline">{{ __('app.view') }}</a>
                                    @if($canManage)
                                        <a href="{{ route('app.customers.edit', $customer) }}" class="text-neutral-300 hover:text-white underline">{{ __('app.edit') }}</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="px-4 py-3 border-t border-neutral-800">
                {{ $customers->links() }}
            </div>
        </div>
    @endif
</div>
@endsection
