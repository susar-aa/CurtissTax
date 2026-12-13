@extends('layouts.app')

@section('title', __('app.add_product') . ' – ' . __('app.brand'))

@section('breadcrumbs')
    <x-app-breadcrumbs :items="[
        ['label' => __('app.nav_products'), 'url' => route('app.products.index')],
        ['label' => __('app.add_product')]
    ]" />
@endsection

@section('content')
<div class="space-y-6 max-w-4xl">
    <div class="border-b border-neutral-800 pb-4">
        <h1 class="text-2xl font-bold tracking-tight text-white">{{ __('app.add_product') }}</h1>
    </div>

    <form action="{{ route('app.products.store') }}" method="POST">
        @csrf
        @include('app.products._form', ['product' => null])
    </form>
</div>
@endsection
