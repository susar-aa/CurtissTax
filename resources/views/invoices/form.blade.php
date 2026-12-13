@extends('layouts.app')

@section('title', $invoice ? __('app.tax_invoice_edit') : __('app.tax_invoice_create'))

@section('breadcrumbs')
    <a href="{{ route('app.tax-invoices.index') }}" class="hover:text-neutral-900 dark:hover:text-white">{{ __('app.nav_tax_invoices') }}</a>
    <span class="mx-2">/</span>
    <span class="text-neutral-900 dark:text-white font-medium">{{ $invoice ? __('app.tax_invoice_edit') : __('app.tax_invoice_create') }}</span>
@endsection

@section('content')
@php
    $initialItems = old('items');
    if ($initialItems === null) {
        if ($invoice && $invoice->items->isNotEmpty()) {
            $initialItems = $invoice->items->map(fn ($item) => [
                'product_id' => $item->product_id,
                'item_type' => $item->item_type,
                'item_code' => $item->item_code,
                'description' => $item->description,
                'unit_of_measure' => $item->unit_of_measure,
                'quantity' => (string) $item->quantity,
                'unit_price' => (string) $item->unit_price,
                'discount_amount' => (string) $item->discount_amount,
                'vat_category' => $item->vat_category,
                'vat_supply_type' => $item->vat_supply_type,
                'eligibility_confirmed' => (bool) $item->eligibility_confirmed,
                'is_integral_to_taxable_supply' => (bool) $item->is_integral_to_taxable_supply,
                'integral_disclosure_reason' => $item->integral_disclosure_reason ?? '',
            ])->values()->all();
        } else {
            $initialItems = [[
                'product_id' => '',
                'item_type' => 'product',
                'item_code' => '',
                'description' => '',
                'unit_of_measure' => '',
                'quantity' => '1',
                'unit_price' => '0.00',
                'discount_amount' => '0.00',
                'vat_category' => 'standard',
                'vat_supply_type' => 'goods_and_services',
                'eligibility_confirmed' => false,
                'is_integral_to_taxable_supply' => false,
                'integral_disclosure_reason' => '',
            ]];
        }
    }

    $customerMap = $customers->mapWithKeys(function ($c) {
        $billing = implode(', ', array_filter([$c->billing_address_line1, $c->billing_address_line2, $c->city, $c->district, $c->country]));
        $shipping = $c->has_shipping_address
            ? implode(', ', array_filter([$c->shipping_address_line1, $c->shipping_address_line2, $c->shipping_city, $c->shipping_district, $c->shipping_country]))
            : '';

        return [$c->id => [
            'customer_type' => $c->customer_type,
            'customer_name' => $c->name,
            'customer_code' => $c->customer_code,
            'customer_tin' => $c->tin,
            'customer_is_vat_registered' => (bool) $c->is_vat_registered,
            'customer_vat_number' => $c->vat_number,
            'customer_contact_person' => $c->contact_person,
            'customer_phone' => $c->phone,
            'customer_email' => $c->email,
            'customer_billing_address' => $billing,
            'customer_shipping_address' => $shipping,
        ]];
    });

    $productMap = $products->mapWithKeys(fn ($p) => [$p->id => [
        'item_type' => $p->item_type,
        'item_code' => $p->code,
        'description' => $p->description ?: $p->name,
        'unit_of_measure' => $p->unit_of_measure,
        'unit_price' => (string) $p->selling_price,
        'vat_category' => $p->vat_category ?: 'standard',
        'vat_supply_type' => $p->vat_supply_type ?: '',
    ]]);
@endphp

<div class="space-y-5"
     x-data="{
        customers: @js($customerMap),
        products: @js($productMap),
        customerId: '{{ old('customer_id', $invoice->customer_id ?? '') }}',
        customerType: '{{ old('customer_type', $invoice->customer_type ?? 'business') }}',
        customerName: @js(old('customer_name', $invoice->customer_name ?? '')),
        customerCode: @js(old('customer_code', $invoice->customer_code ?? '')),
        customerTin: @js(old('customer_tin', $invoice->customer_tin ?? '')),
        customerIsVat: {{ old('customer_is_vat_registered', $invoice->customer_is_vat_registered ?? false) ? 'true' : 'false' }},
        customerVatNumber: @js(old('customer_vat_number', $invoice->customer_vat_number ?? '')),
        customerContactPerson: @js(old('customer_contact_person', $invoice->customer_contact_person ?? '')),
        customerPhone: @js(old('customer_phone', $invoice->customer_phone ?? '')),
        customerEmail: @js(old('customer_email', $invoice->customer_email ?? '')),
        customerBillingAddress: @js(old('customer_billing_address', $invoice->customer_billing_address ?? '')),
        customerShippingAddress: @js(old('customer_shipping_address', $invoice->customer_shipping_address ?? '')),
        items: @js($initialItems),
        selectCustomer() {
            const c = this.customers[this.customerId];
            if (!c) return;
            this.customerType = c.customer_type || 'business';
            this.customerName = c.customer_name || '';
            this.customerCode = c.customer_code || '';
            this.customerTin = c.customer_tin || '';
            this.customerIsVat = !!c.customer_is_vat_registered;
            this.customerVatNumber = c.customer_vat_number || '';
            this.customerContactPerson = c.customer_contact_person || '';
            this.customerPhone = c.customer_phone || '';
            this.customerEmail = c.customer_email || '';
            this.customerBillingAddress = c.customer_billing_address || '';
            this.customerShippingAddress = c.customer_shipping_address || '';
        },
        selectProduct(index) {
            const item = this.items[index];
            const p = this.products[item.product_id];
            if (!p) return;
            item.item_type = p.item_type || 'product';
            item.item_code = p.item_code || '';
            item.description = p.description || '';
            item.unit_of_measure = p.unit_of_measure || '';
            item.unit_price = p.unit_price || '0.00';
            item.vat_category = p.vat_category || 'standard';
            item.vat_supply_type = p.vat_supply_type || '';
            item.eligibility_confirmed = false;
            item.is_integral_to_taxable_supply = false;
        },
        addLine() {
            this.items.push({
                product_id: '',
                item_type: 'product',
                item_code: '',
                description: '',
                unit_of_measure: '',
                quantity: '1',
                unit_price: '0.00',
                discount_amount: '0.00',
                vat_category: 'standard',
                vat_supply_type: 'goods_and_services',
                eligibility_confirmed: false,
                is_integral_to_taxable_supply: false,
                integral_disclosure_reason: ''
            });
        },
        removeLine(index) {
            if (this.items.length > 1) {
                this.items.splice(index, 1);
            }
        }
     }">

    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-bold tracking-tight text-neutral-900 dark:text-white">
                {{ $invoice ? __('app.tax_invoice_edit') : __('app.tax_invoice_create') }}
            </h1>
            <p class="text-xs text-neutral-500 dark:text-neutral-400 mt-0.5">{{ __('app.tax_invoice_server_recalc_note') }}</p>
        </div>
        <a href="{{ route('app.tax-invoices.index') }}"
           class="px-3 py-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 text-xs text-neutral-700 dark:text-neutral-300">
            {{ __('app.back') }}
        </a>
    </div>

    @if($errors->any())
        <div class="p-3.5 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-900 text-xs text-red-700 dark:text-red-300 space-y-1">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <form method="POST"
          action="{{ $invoice ? route('app.tax-invoices.update', $invoice) : route('app.tax-invoices.store') }}"
          class="space-y-5">
        @csrf
        @if($invoice)
            @method('PUT')
        @endif

        <!-- Invoice Dates & Compliance Metadata -->
        <div class="bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-xl p-5">
            <h2 class="text-sm font-semibold text-neutral-900 dark:text-white mb-4">{{ __('app.tax_invoice_details') }}</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div>
                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.tax_invoice_date') }} *</label>
                    <input type="date" name="invoice_date" required
                           value="{{ old('invoice_date', $invoice?->invoice_date?->toDateString() ?? now()->toDateString()) }}"
                           class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.tax_invoice_supply_date') }} *</label>
                    <input type="date" name="supply_date" required
                           value="{{ old('supply_date', $invoice?->supply_date?->toDateString() ?? now()->toDateString()) }}"
                           class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.tax_invoice_due_date') }}</label>
                    <input type="date" name="due_date"
                           value="{{ old('due_date', $invoice?->due_date?->toDateString() ?? '') }}"
                           class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.tax_invoice_payment_terms') }}</label>
                    <input type="text" name="payment_terms"
                           value="{{ old('payment_terms', $invoice->payment_terms ?? '') }}"
                           placeholder="Net 30"
                           class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.tax_invoice_pricing_mode') }} *</label>
                    <select name="pricing_mode" class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                        <option value="exclusive" {{ old('pricing_mode', $invoice->pricing_mode ?? 'exclusive') === 'exclusive' ? 'selected' : '' }}>
                            {{ __('app.tax_invoice_vat_exclusive') }}
                        </option>
                        <option value="inclusive" {{ old('pricing_mode', $invoice->pricing_mode ?? 'exclusive') === 'inclusive' ? 'selected' : '' }}>
                            {{ __('app.tax_invoice_vat_inclusive') }}
                        </option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.invoice_language') }} *</label>
                    <select name="invoice_locale" class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                        @php $loc = old('invoice_locale', $invoice->invoice_locale ?? ($business->settings?->invoice_locale ?? 'en')); @endphp
                        <option value="en" {{ $loc === 'en' ? 'selected' : '' }}>English</option>
                        <option value="si" {{ $loc === 'si' ? 'selected' : '' }}>සිංහල (Sinhala)</option>
                        <option value="ta" {{ $loc === 'ta' ? 'selected' : '' }}>தமிழ் (Tamil)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.tax_invoice_branch_code') }}</label>
                    <input type="text" name="branch_code" maxlength="15"
                           value="{{ old('branch_code', $invoice->branch_code ?? 'MAIN') }}"
                           class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white uppercase">
                </div>
            </div>
        </div>

        <!-- Customer Details -->
        <div class="bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-xl p-5">
            <h2 class="text-sm font-semibold text-neutral-900 dark:text-white mb-4">{{ __('app.customer') }}</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.tax_invoice_select_customer') }}</label>
                    <select name="customer_id" x-model="customerId" @change="selectCustomer()"
                            class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                        <option value="">{{ __('app.tax_invoice_manual_customer') }}</option>
                        @foreach($customers as $cust)
                            <option value="{{ $cust->id }}">{{ $cust->name }} {{ $cust->customer_code ? '(' . $cust->customer_code . ')' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.customer_type') }}</label>
                    <select name="customer_type" x-model="customerType"
                            class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                        <option value="business">{{ __('app.customer_type_business') }}</option>
                        <option value="individual">{{ __('app.customer_type_individual') }}</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.name') }} *</label>
                    <input type="text" name="customer_name" x-model="customerName" required
                           class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.tin') }}</label>
                    <input type="text" name="customer_tin" x-model="customerTin"
                           class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.vat_number') }}</label>
                    <input type="text" name="customer_vat_number" x-model="customerVatNumber"
                           class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                </div>
                <div class="flex items-center pt-5">
                    <label class="inline-flex items-center gap-2 text-xs text-neutral-700 dark:text-neutral-300">
                        <input type="hidden" name="customer_is_vat_registered" value="0">
                        <input type="checkbox" name="customer_is_vat_registered" value="1" x-model="customerIsVat"
                               class="rounded border-neutral-300 dark:border-neutral-700">
                        <span>{{ __('app.vat_registered') }}</span>
                    </label>
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.phone') }}</label>
                    <input type="text" name="customer_phone" x-model="customerPhone"
                           class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.email') }}</label>
                    <input type="email" name="customer_email" x-model="customerEmail"
                           class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.billing_address') }}</label>
                    <input type="text" name="customer_billing_address" x-model="customerBillingAddress"
                           class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                </div>
            </div>
        </div>

        <!-- Invoice Line Items -->
        <div class="bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-xl p-5">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-sm font-semibold text-neutral-900 dark:text-white">{{ __('app.tax_invoice_line_items') }}</h2>
                <button type="button" @click="addLine()"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 text-xs font-medium text-neutral-800 dark:text-neutral-200 hover:bg-neutral-100 dark:hover:bg-neutral-800">
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                    <span>{{ __('app.tax_invoice_add_line') }}</span>
                </button>
            </div>

            <div class="space-y-4">
                <template x-for="(item, index) in items" :key="index">
                    <div class="p-4 rounded-xl border border-neutral-200 dark:border-neutral-800 bg-neutral-50/70 dark:bg-neutral-950/50 space-y-3">
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
                            <div class="lg:col-span-2">
                                <label class="block text-[11px] font-medium text-neutral-500 mb-1">{{ __('app.tax_invoice_catalogue_item') }}</label>
                                <select :name="`items[${index}][product_id]`" x-model="item.product_id" @change="selectProduct(index)"
                                        class="w-full px-2.5 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                                    <option value="">{{ __('app.tax_invoice_custom_line') }}</option>
                                    @foreach($products as $prod)
                                        <option value="{{ $prod->id }}">{{ $prod->name }} ({{ $prod->code }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="lg:col-span-2">
                                <label class="block text-[11px] font-medium text-neutral-500 mb-1">{{ __('app.description') }} *</label>
                                <input type="text" :name="`items[${index}][description]`" x-model="item.description" required
                                       class="w-full px-2.5 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                            </div>
                            <div>
                                <label class="block text-[11px] font-medium text-neutral-500 mb-1">{{ __('app.quantity') }} *</label>
                                <input type="number" step="0.0001" min="0.0001" :name="`items[${index}][quantity]`" x-model="item.quantity" required
                                       class="w-full px-2.5 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                            </div>
                            <div>
                                <label class="block text-[11px] font-medium text-neutral-500 mb-1">{{ __('app.unit_price') }} (LKR) *</label>
                                <input type="number" step="0.01" min="0" :name="`items[${index}][unit_price]`" x-model="item.unit_price" required
                                       class="w-full px-2.5 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
                            <div>
                                <label class="block text-[11px] font-medium text-neutral-500 mb-1">{{ __('app.discount') }} (LKR)</label>
                                <input type="number" step="0.01" min="0" :name="`items[${index}][discount_amount]`" x-model="item.discount_amount"
                                       class="w-full px-2.5 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                            </div>
                            <div>
                                <label class="block text-[11px] font-medium text-neutral-500 mb-1">{{ __('app.vat_treatment') }} *</label>
                                <select :name="`items[${index}][vat_category]`" x-model="item.vat_category"
                                        class="w-full px-2.5 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                                    <option value="standard">{{ __('app.vat_cat_standard') }}</option>
                                    <option value="zero_rated">{{ __('app.vat_cat_zero_rated') }}</option>
                                    <option value="exempt">{{ __('app.vat_cat_exempt') }}</option>
                                    <option value="out_of_scope">{{ __('app.vat_cat_out_of_scope') }}</option>
                                </select>
                            </div>
                            <div class="lg:col-span-2">
                                <label class="block text-[11px] font-medium text-neutral-500 mb-1">{{ __('app.vat_supply_type') }}</label>
                                <select :name="`items[${index}][vat_supply_type]`" x-model="item.vat_supply_type"
                                        class="w-full px-2.5 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                                    <option value="">{{ __('app.select_optional') }}</option>
                                    @foreach($vatRules as $rule)
                                        <option value="{{ $rule->supply_type }}">{{ $rule->name }} ({{ $rule->category }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="flex flex-col gap-1">
                                <label class="inline-flex items-center gap-1.5 text-[11px] text-neutral-700 dark:text-neutral-300">
                                    <input type="hidden" :name="`items[${index}][eligibility_confirmed]`" value="0">
                                    <input type="checkbox" :name="`items[${index}][eligibility_confirmed]`" value="1" x-model="item.eligibility_confirmed"
                                           class="rounded border-neutral-300 dark:border-neutral-700">
                                    <span>{{ __('app.tax_invoice_eligibility_confirmed') }}</span>
                                </label>
                                <label x-show="item.vat_category === 'exempt' || item.vat_category === 'out_of_scope'"
                                       class="inline-flex items-center gap-1.5 text-[11px] text-amber-700 dark:text-amber-300">
                                    <input type="hidden" :name="`items[${index}][is_integral_to_taxable_supply]`" value="0">
                                    <input type="checkbox" :name="`items[${index}][is_integral_to_taxable_supply]`" value="1" x-model="item.is_integral_to_taxable_supply"
                                           class="rounded border-neutral-300 dark:border-neutral-700">
                                    <span>{{ __('app.tax_invoice_integral_supply') }}</span>
                                </label>
                                <input x-show="item.vat_category === 'exempt' || item.vat_category === 'out_of_scope'"
                                       type="text"
                                       :name="`items[${index}][integral_disclosure_reason]`"
                                       x-model="item.integral_disclosure_reason"
                                       placeholder="{{ __('app.tax_invoice_integral_reason') }}"
                                       class="mt-1 w-full px-2 py-1 text-[11px] rounded border border-amber-300 dark:border-amber-800 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                            </div>
                            <div class="text-right">
                                <button type="button" @click="removeLine(index)" x-show="items.length > 1"
                                        class="px-2.5 py-1.5 rounded-lg text-xs text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/40">
                                    {{ __('app.remove') }}
                                </button>
                            </div>
                        </div>
                        <input type="hidden" :name="`items[${index}][item_type]`" x-model="item.item_type">
                        <input type="hidden" :name="`items[${index}][item_code]`" x-model="item.item_code">
                        <input type="hidden" :name="`items[${index}][unit_of_measure]`" x-model="item.unit_of_measure">
                    </div>
                </template>
            </div>
        </div>

        <!-- Notes, Terms, Instructions & Bank Details -->
        <div class="bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-xl p-5">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.notes') }}</label>
                    <textarea name="notes" rows="3" class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">{{ old('notes', $invoice->notes ?? '') }}</textarea>
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.payment_instructions') }}</label>
                    <textarea name="payment_instructions" rows="3" class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">{{ old('payment_instructions', $invoice->payment_instructions ?? ($business->settings?->invoice_payment_instructions ?? '')) }}</textarea>
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.terms_and_conditions') }}</label>
                    <textarea name="terms" rows="3" class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">{{ old('terms', $invoice->terms ?? ($business->settings?->invoice_terms ?? '')) }}</textarea>
                </div>
            </div>
            <div class="mt-3">
                <label class="inline-flex items-center gap-2 text-xs text-neutral-700 dark:text-neutral-300">
                    <input type="hidden" name="show_bank_details" value="0">
                    <input type="checkbox" name="show_bank_details" value="1"
                           {{ old('show_bank_details', $invoice->show_bank_details ?? ($business->settings?->show_bank_details ?? false)) ? 'checked' : '' }}
                           class="rounded border-neutral-300 dark:border-neutral-700">
                    <span>{{ __('app.tax_invoice_include_bank_details') }}</span>
                </label>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('app.tax-invoices.index') }}"
               class="px-4 py-2 rounded-lg border border-neutral-300 dark:border-neutral-700 text-xs font-medium text-neutral-700 dark:text-neutral-300">
                {{ __('app.cancel') }}
            </a>
            <button type="submit"
                    class="px-5 py-2 rounded-lg bg-neutral-900 dark:bg-white text-white dark:text-neutral-900 text-xs font-semibold hover:opacity-90 transition">
                {{ $invoice ? __('app.tax_invoice_save_draft') : __('app.tax_invoice_create_draft') }}
            </button>
        </div>
    </form>
</div>
@endsection
