@extends('layouts.app')

@section('title', $moduleTitle . ' – ' . __('app.brand'))

@section('breadcrumbs')
    @php
        $crumbs = [];
        if (!empty($parentTitle)) {
            $crumbs[] = ['label' => $parentTitle];
        }
        $crumbs[] = ['label' => $moduleTitle];
    @endphp
    <x-app-breadcrumbs :items="$crumbs" />
@endsection

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-white">{{ $moduleTitle }}</h1>
            <p class="text-xs text-neutral-400 mt-1">{{ $business->name }}</p>
        </div>
        <a href="{{ route('app.dashboard') }}"
           class="inline-flex items-center space-x-2 px-3.5 py-2 rounded-lg bg-neutral-900 border border-neutral-800 text-xs font-medium text-neutral-300 hover:text-white hover:border-neutral-700 transition self-start">
            <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i>
            <span>{{ __('app.return_to_dashboard') }}</span>
        </a>
    </div>

    <div class="rounded-2xl bg-neutral-900/60 border border-neutral-800 p-6 sm:p-10">
        <x-empty-state
            :icon="$moduleIcon"
            :badge="__('app.module_not_implemented_badge')"
            :title="__('app.module_not_implemented_title', ['module' => $moduleTitle])"
            :description="__('app.module_not_implemented_desc')"
            :actionUrl="route('app.dashboard')"
            :actionLabel="__('app.return_to_dashboard')" />
    </div>
</div>
@endsection
