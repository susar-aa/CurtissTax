@extends('layouts.app')

@section('title', __('app.nav_products') . ' – ' . __('app.brand'))

@section('breadcrumbs')
    <x-app-breadcrumbs :items="[['label' => __('app.nav_products')]]" />
@endsection

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-neutral-800 pb-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-white">{{ __('app.nav_products') }}</h1>
            <p class="text-xs text-neutral-400 mt-1">{{ __('app.products_subtitle') }}</p>
        </div>
        @if($canManage)
            <a href="{{ route('app.products.create') }}"
               class="inline-flex items-center space-x-2 px-4 py-2 rounded-lg bg-white text-neutral-950 font-semibold text-xs hover:bg-neutral-200 transition shadow-sm self-start">
                <i data-lucide="plus" class="w-4 h-4"></i>
                <span>{{ __('app.add_product') }}</span>
            </a>
        @endif
    </div>

    <!-- Search & Filter Bar -->
    <form method="GET" action="{{ route('app.products.index') }}" class="bg-neutral-900/80 border border-neutral-800 rounded-xl p-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
            <div class="lg:col-span-2">
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="{{ __('app.search') }} (Name or Code)"
                       class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
            </div>
            <div>
                <select name="item_type" class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
                    <option value="">All Types</option>
                    <option value="product" {{ request('item_type') === 'product' ? 'selected' : '' }}>{{ __('app.item_type_product') }}</option>
                    <option value="service" {{ request('item_type') === 'service' ? 'selected' : '' }}>{{ __('app.item_type_service') }}</option>
                </select>
            </div>
            <div>
                <select name="vat_category" class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
                    <option value="">All VAT Classes</option>
                    <option value="standard" {{ request('vat_category') === 'standard' ? 'selected' : '' }}>Standard</option>
                    <option value="zero_rated" {{ request('vat_category') === 'zero_rated' ? 'selected' : '' }}>Zero-Rated</option>
                    <option value="exempt" {{ request('vat_category') === 'exempt' ? 'selected' : '' }}>Exempt</option>
                    <option value="out_of_scope" {{ request('vat_category') === 'out_of_scope' ? 'selected' : '' }}>Out of Scope</option>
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
                <a href="{{ route('app.products.index') }}" class="px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-neutral-400 hover:text-white text-xs">
                    Reset
                </a>
            </div>
        </div>
    </form>

    <!-- Products Table -->
    @if($products->isEmpty())
        <div class="bg-neutral-900/60 border border-neutral-800 rounded-xl p-6">
            <x-empty-state
                icon="package"
                :title="__('app.no_products_title')"
                :description="__('app.no_products_desc')"
                :actionUrl="$canManage ? route('app.products.create') : null"
                :actionLabel="$canManage ? __('app.add_product') : null" />
        </div>
    @else
        <div class="rounded-xl bg-neutral-900/80 border border-neutral-800 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-neutral-950/70 text-neutral-400 uppercase tracking-wider border-b border-neutral-800">
                        <tr>
                            <th class="px-4 py-3">
                                <a href="{{ route('app.products.index', array_merge(request()->query(), ['sort' => 'code', 'dir' => ($sort === 'code' && $dir === 'asc') ? 'desc' : 'asc'])) }}" class="hover:text-white">
                                    {{ __('app.product_code') }}
                                </a>
                            </th>
                            <th class="px-4 py-3">
                                <a href="{{ route('app.products.index', array_merge(request()->query(), ['sort' => 'name', 'dir' => ($sort === 'name' && $dir === 'asc') ? 'desc' : 'asc'])) }}" class="hover:text-white">
                                    {{ __('app.product_name') }}
                                </a>
                            </th>
                            <th class="px-4 py-3">{{ __('app.item_type') }}</th>
                            <th class="px-4 py-3">{{ __('app.vat_classification') }}</th>
                            <th class="px-4 py-3 text-right">
                                <a href="{{ route('app.products.index', array_merge(request()->query(), ['sort' => 'selling_price', 'dir' => ($sort === 'selling_price' && $dir === 'asc') ? 'desc' : 'asc'])) }}" class="hover:text-white">
                                    {{ __('app.selling_price') }}
                                </a>
                            </th>
                            <th class="px-4 py-3">{{ __('app.status') }}</th>
                            <th class="px-4 py-3 text-right">{{ __('app.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-800/70 text-neutral-300">
                        @foreach($products as $product)
                            <tr class="hover:bg-neutral-800/30 transition">
                                <td class="px-4 py-3 font-mono font-semibold text-white">
                                    <a href="{{ route('app.products.show', $product) }}" class="hover:underline">{{ $product->code }}</a>
                                </td>
                                <td class="px-4 py-3">
                                    <a href="{{ route('app.products.show', $product) }}" class="font-semibold text-white hover:underline">{{ $product->name }}</a>
                                    @if($product->category_name)
                                        <div class="text-[11px] text-neutral-500">{{ $product->category_name }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 capitalize">{{ $product->item_type }}</td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-mono bg-neutral-800 text-neutral-200 border border-neutral-700">
                                        {{ $product->vat_category }}
                                    </span>
                                    @if($product->vat_rule_code)
                                        <div class="text-[10px] text-neutral-500 font-mono mt-0.5">{{ $product->vat_rule_code }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right font-mono font-semibold text-white">
                                    {{ number_format((float) $product->selling_price, 2) }}
                                </td>
                                <td class="px-4 py-3">
                                    @if($product->is_active)
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-950 text-emerald-400 border border-emerald-800/60">{{ __('app.active') }}</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-neutral-800 text-neutral-400 border border-neutral-700">{{ __('app.inactive') }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right space-x-2 whitespace-nowrap">
                                    <a href="{{ route('app.products.show', $product) }}" class="text-neutral-300 hover:text-white underline">{{ __('app.view') }}</a>
                                    @if($canManage)
                                        <a href="{{ route('app.products.edit', $product) }}" class="text-neutral-300 hover:text-white underline">{{ __('app.edit') }}</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="px-4 py-3 border-t border-neutral-800">
                {{ $products->links() }}
            </div>
        </div>
    @endif

    <!-- Product Categories Section -->
    <div class="bg-neutral-900/80 border border-neutral-800 rounded-xl p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-neutral-800 pb-3">
            <h2 class="text-sm font-semibold text-white">{{ __('app.manage_categories') }}</h2>
        </div>

        @if($canManage)
            <form method="POST" action="{{ route('app.product-categories.store') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                @csrf
                <input type="text" name="name" required placeholder="Category Name"
                       class="px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
                <input type="text" name="description" placeholder="Optional description"
                       class="px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
                <button type="submit" class="px-4 py-2 rounded-lg bg-white text-neutral-950 font-semibold text-xs hover:bg-neutral-200 transition">
                    {{ __('app.add_category') }}
                </button>
            </form>
        @endif

        @if($categories->isNotEmpty())
            <div class="flex flex-wrap gap-2 pt-2">
                @foreach($categories as $cat)
                    <div class="inline-flex items-center space-x-2 px-3 py-1.5 rounded-lg bg-neutral-950 border border-neutral-800 text-xs">
                        <span class="{{ $cat->is_active ? 'text-white' : 'text-neutral-500 line-through' }}">{{ $cat->name }}</span>
                        @if($canManage)
                            <form method="POST" action="{{ route('app.product-categories.toggle-status', $cat) }}">
                                @csrf
                                <button type="submit" class="text-[10px] text-neutral-400 hover:text-white underline">
                                    {{ $cat->is_active ? __('app.deactivate') : __('app.activate') }}
                                </button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
@endsection
