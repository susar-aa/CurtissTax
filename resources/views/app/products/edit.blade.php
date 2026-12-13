@extends('layouts.app')

@section('title', __('app.edit_product') . ' – ' . __('app.brand'))

@section('breadcrumbs')
    <x-app-breadcrumbs :items="[
        ['label' => __('app.nav_products'), 'url' => route('app.products.index')],
        ['label' => $product->name, 'url' => route('app.products.show', $product)],
        ['label' => __('app.edit')]
    ]" />
@endsection

@section('content')
<div class="space-y-6 max-w-4xl">
    <div class="border-b border-neutral-800 pb-4">
        <h1 class="text-2xl font-bold tracking-tight text-white">{{ __('app.edit_product') }}</h1>
    </div>

    <form action="{{ route('app.products.update', $product) }}" method="POST">
        @csrf
        @method('PUT')
        @include('app.products._form', ['product' => $product])
    </form>
</div>
@endsection
