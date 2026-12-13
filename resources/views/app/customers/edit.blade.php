@extends('layouts.app')

@section('title', __('app.edit_customer') . ' – ' . __('app.brand'))

@section('breadcrumbs')
    <x-app-breadcrumbs :items="[
        ['label' => __('app.nav_customers'), 'url' => route('app.customers.index')],
        ['label' => $customer->name, 'url' => route('app.customers.show', $customer)],
        ['label' => __('app.edit')]
    ]" />
@endsection

@section('content')
<div class="space-y-6 max-w-4xl">
    <div class="border-b border-neutral-800 pb-4">
        <h1 class="text-2xl font-bold tracking-tight text-white">{{ __('app.edit_customer') }}</h1>
    </div>

    <form action="{{ route('app.customers.update', $customer) }}" method="POST">
        @csrf
        @method('PUT')
        @include('app.customers._form', ['customer' => $customer])
    </form>
</div>
@endsection
