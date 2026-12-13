@extends('layouts.app')

@section('title', $customer->name . ' – ' . __('app.nav_customers'))

@section('breadcrumbs')
    <x-app-breadcrumbs :items="[
        ['label' => __('app.nav_customers'), 'url' => route('app.customers.index')],
        ['label' => $customer->name]
    ]" />
@endsection

@section('content')
<div class="space-y-6 max-w-4xl">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-neutral-800 pb-4">
        <div>
            <div class="flex items-center space-x-3">
                <h1 class="text-2xl font-bold tracking-tight text-white">{{ $customer->name }}</h1>
                @if($customer->is_active)
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-950 text-emerald-400 border border-emerald-800/60">{{ __('app.active') }}</span>
                @else
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-neutral-800 text-neutral-400 border border-neutral-700">{{ __('app.inactive') }}</span>
                @endif
            </div>
            <p class="text-xs text-neutral-400 mt-1 font-mono">{{ $customer->customer_code }} • {{ ucfirst($customer->customer_type) }}</p>
        </div>

        @if($canManage)
            <div class="flex items-center space-x-2.5">
                <a href="{{ route('app.customers.edit', $customer) }}"
                   class="px-4 py-2 rounded-lg bg-white text-neutral-950 font-semibold text-xs hover:bg-neutral-200 transition">
                    {{ __('app.edit') }}
                </a>
                <form method="POST" action="{{ route('app.customers.toggle-status', $customer) }}"
                      onsubmit="return confirm('Confirm status change for this customer?');">
                    @csrf
                    <button type="submit"
                            class="px-4 py-2 rounded-lg bg-neutral-900 border border-neutral-700 text-neutral-200 hover:text-white text-xs font-medium transition">
                        {{ $customer->is_active ? __('app.deactivate') : __('app.activate') }}
                    </button>
                </form>
            </div>
        @endif
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 text-xs">
        <x-data-card :title="__('app.business_profile')" icon="building">
            <dl class="space-y-2.5 text-neutral-300">
                <div class="flex justify-between"><dt class="text-neutral-500">{{ __('app.contact_person') }}</dt><dd>{{ $customer->contact_person ?: '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-neutral-500">{{ __('app.tin') }}</dt><dd class="font-mono">{{ $customer->tin ?: '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-neutral-500">{{ __('app.is_vat_registered') }}</dt><dd>{{ $customer->is_vat_registered ? __('app.yes') : __('app.no') }}</dd></div>
                <div class="flex justify-between"><dt class="text-neutral-500">{{ __('app.vat_number') }}</dt><dd class="font-mono">{{ $customer->vat_number ?: '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-neutral-500">{{ __('app.phone') }}</dt><dd>{{ $customer->phone ?: '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-neutral-500">{{ __('app.email') }}</dt><dd>{{ $customer->email ?: '—' }}</dd></div>
            </dl>
        </x-data-card>

        <x-data-card :title="__('app.billing_address')" icon="map-pin">
            <div class="space-y-4 text-neutral-300">
                <div>
                    <div class="text-neutral-500 mb-1">{{ __('app.billing_address') }}</div>
                    <div>{{ $customer->billing_address_line1 ?: '—' }}</div>
                    @if($customer->billing_address_line2)<div>{{ $customer->billing_address_line2 }}</div>@endif
                    <div>{{ collect([$customer->city, $customer->district, $customer->country])->filter()->implode(', ') }}</div>
                </div>
                @if($customer->has_shipping_address)
                    <div class="pt-3 border-t border-neutral-800">
                        <div class="text-neutral-500 mb-1">{{ __('app.shipping_address') }}</div>
                        <div>{{ $customer->shipping_address_line1 ?: '—' }}</div>
                        @if($customer->shipping_address_line2)<div>{{ $customer->shipping_address_line2 }}</div>@endif
                        <div>{{ collect([$customer->shipping_city, $customer->shipping_district, $customer->shipping_country])->filter()->implode(', ') }}</div>
                    </div>
                @endif
            </div>
        </x-data-card>
    </div>
</div>
@endsection
