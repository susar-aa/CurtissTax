@extends('layouts.app')

@section('title', __('app.add_customer') . ' – ' . __('app.brand'))

@section('breadcrumbs')
    <x-app-breadcrumbs :items="[
        ['label' => __('app.nav_customers'), 'url' => route('app.customers.index')],
        ['label' => __('app.add_customer')]
    ]" />
@endsection

@section('content')
<div class="space-y-6 max-w-4xl">
    <div class="border-b border-neutral-800 pb-4">
        <h1 class="text-2xl font-bold tracking-tight text-white">{{ __('app.add_customer') }}</h1>
    </div>

    <form action="{{ route('app.customers.store') }}" method="POST">
        @csrf
        @include('app.customers._form', ['customer' => null])
    </form>
</div>
@endsection
