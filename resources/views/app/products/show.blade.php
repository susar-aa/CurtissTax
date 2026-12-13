@extends('layouts.app')

@section('title', $product->name . ' – ' . __('app.nav_products'))

@section('breadcrumbs')
    <x-app-breadcrumbs :items="[
        ['label' => __('app.nav_products'), 'url' => route('app.products.index')],
        ['label' => $product->name]
    ]" />
@endsection

@section('content')
<div class="space-y-6 max-w-4xl">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-neutral-800 pb-4">
        <div>
            <div class="flex items-center space-x-3">
                <h1 class="text-2xl font-bold tracking-tight text-white">{{ $product->name }}</h1>
                @if($product->is_active)
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-950 text-emerald-400 border border-emerald-800/60">{{ __('app.active') }}</span>
                @else
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-neutral-800 text-neutral-400 border border-neutral-700">{{ __('app.inactive') }}</span>
                @endif
            </div>
            <p class="text-xs text-neutral-400 mt-1 font-mono">{{ $product->code }} • {{ ucfirst($product->item_type) }}</p>
        </div>

        @if($canManage)
            <div class="flex items-center space-x-2.5">
                <a href="{{ route('app.products.edit', $product) }}"
                   class="px-4 py-2 rounded-lg bg-white text-neutral-950 font-semibold text-xs hover:bg-neutral-200 transition">
                    {{ __('app.edit') }}
                </a>
                <form method="POST" action="{{ route('app.products.toggle-status', $product) }}"
                      onsubmit="return confirm('Confirm status change for this item?');">
                    @csrf
                    <button type="submit"
                            class="px-4 py-2 rounded-lg bg-neutral-900 border border-neutral-700 text-neutral-200 hover:text-white text-xs font-medium transition">
                        {{ $product->is_active ? __('app.deactivate') : __('app.activate') }}
                    </button>
                </form>
            </div>
        @endif
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 text-xs">
        <x-data-card :title="__('app.product_name')" icon="package">
            <dl class="space-y-2.5 text-neutral-300">
                <div class="flex justify-between"><dt class="text-neutral-500">{{ __('app.product_code') }}</dt><dd class="font-mono">{{ $product->code }}</dd></div>
                <div class="flex justify-between"><dt class="text-neutral-500">{{ __('app.product_category') }}</dt><dd>{{ $product->category->name ?? 'Uncategorized' }}</dd></div>
                <div class="flex justify-between"><dt class="text-neutral-500">{{ __('app.unit_of_measure') }}</dt><dd>{{ $product->unit_of_measure }}</dd></div>
                <div class="flex justify-between"><dt class="text-neutral-500">{{ __('app.selling_price') }}</dt><dd class="font-mono font-bold text-white">LKR {{ number_format((float) $product->selling_price, 2) }}</dd></div>
            </dl>
            @if($product->description)
                <p class="mt-4 pt-3 border-t border-neutral-800 text-neutral-400">{{ $product->description }}</p>
            @endif
        </x-data-card>

        <x-data-card :title="__('app.vat_classification')" icon="shield-check">
            <dl class="space-y-2.5 text-neutral-300">
                <div class="flex justify-between"><dt class="text-neutral-500">Category</dt><dd class="font-mono">{{ $product->vat_category }}</dd></div>
                <div class="flex justify-between"><dt class="text-neutral-500">Supply Type</dt><dd class="font-mono">{{ $product->vat_supply_type }}</dd></div>
                <div class="flex justify-between"><dt class="text-neutral-500">Linked Rule</dt><dd class="font-mono">{{ $product->vatRule->code ?? '—' }}</dd></div>
                @if($product->vatRule)
                    <div class="pt-2 border-t border-neutral-800 text-[11px] text-neutral-400">
                        <div><strong class="text-neutral-300">Legal Reference:</strong> {{ $product->vatRule->legal_reference }}</div>
                        @if($product->vatRule->requires_evidence)
                            <div class="mt-1 text-amber-400">Requires supporting evidence: {{ $product->vatRule->evidence_type }}</div>
                        @endif
                    </div>
                @endif
            </dl>
        </x-data-card>
    </div>
</div>
@endsection
