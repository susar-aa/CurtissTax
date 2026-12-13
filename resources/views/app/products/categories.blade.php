@extends('layouts.app')

@section('title', __('app.manage_categories') . ' – ' . __('app.brand'))

@section('breadcrumbs')
    <x-app-breadcrumbs :items="[
        ['label' => __('app.nav_products'), 'url' => route('app.products.index')],
        ['label' => __('app.manage_categories')]
    ]" />
@endsection

@section('content')
<div class="space-y-6 max-w-4xl">
    <div class="flex items-center justify-between border-b border-neutral-800 pb-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-white">{{ __('app.manage_categories') }}</h1>
            <p class="text-xs text-neutral-400 mt-1">{{ $business->name }}</p>
        </div>
        <a href="{{ route('app.products.index') }}" class="px-4 py-2 rounded-lg bg-neutral-900 border border-neutral-800 text-xs text-neutral-300 hover:text-white">
            &larr; {{ __('app.nav_products') }}
        </a>
    </div>

    @if ($errors->any())
        <div class="p-4 rounded-xl bg-red-950/70 border border-red-800 text-red-300 text-xs space-y-1">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    @if($canManage)
        <form method="POST" action="{{ route('app.product-categories.store') }}" class="bg-neutral-900/80 border border-neutral-800 rounded-xl p-5 grid grid-cols-1 sm:grid-cols-3 gap-3">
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

    <div class="rounded-xl bg-neutral-900/80 border border-neutral-800 divide-y divide-neutral-800/70">
        @forelse($categories as $cat)
            <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                @if($canManage)
                    <form method="POST" action="{{ route('app.product-categories.update', $cat) }}" class="flex-1 grid grid-cols-1 sm:grid-cols-3 gap-2">
                        @csrf
                        @method('PUT')
                        <input type="text" name="name" value="{{ $cat->name }}" required
                               class="px-2.5 py-1.5 rounded bg-neutral-950 border border-neutral-800 text-white text-xs">
                        <input type="text" name="description" value="{{ $cat->description }}" placeholder="Description"
                               class="px-2.5 py-1.5 rounded bg-neutral-950 border border-neutral-800 text-white text-xs">
                        <button type="submit" class="px-3 py-1.5 rounded bg-neutral-800 hover:bg-neutral-700 text-white font-medium text-xs self-start">
                            {{ __('app.save') }}
                        </button>
                    </form>
                    <form method="POST" action="{{ route('app.product-categories.toggle-status', $cat) }}">
                        @csrf
                        <button type="submit" class="px-3 py-1.5 rounded border border-neutral-700 text-neutral-300 hover:text-white text-xs">
                            {{ $cat->is_active ? __('app.deactivate') : __('app.activate') }}
                        </button>
                    </form>
                @else
                    <div>
                        <div class="font-semibold text-white">{{ $cat->name }}</div>
                        <div class="text-neutral-400">{{ $cat->description ?: '—' }}</div>
                    </div>
                    <span class="px-2 py-0.5 rounded text-[10px] {{ $cat->is_active ? 'bg-emerald-950 text-emerald-400' : 'bg-neutral-800 text-neutral-400' }}">
                        {{ $cat->is_active ? __('app.active') : __('app.inactive') }}
                    </span>
                @endif
            </div>
        @empty
            <div class="p-8 text-center text-xs text-neutral-500">No categories configured yet.</div>
        @endforelse
    </div>

    {{ $categories->links() }}
</div>
@endsection
