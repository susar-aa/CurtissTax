@extends('layouts.app')

@section('title', ($invoice ? __('app.ci_edit_title') : __('app.ci_create_title')) . ' – ' . __('app.brand'))

@section('breadcrumbs')
    <x-app-breadcrumbs :items="[
        ['label' => __('app.ci_title'), 'url' => route('app.commercial-invoices.index')],
        ['label' => $invoice ? __('app.ci_edit_title') : __('app.ci_create_title')],
    ]" />
@endsection

@section('content')
@php
    $settings = $business->settings;
    $customerMap = $customers->mapWithKeys(fn ($c) => [$c->id => [
        'customer_type' => $c->customer_type,
        'name' => $c->name,
        'customer_code' => $c->customer_code,
        'contact_person' => $c->contact_person,
        'phone' => $c->phone,
        'email' => $c->email,
        'billing_address' => implode(', ', array_filter([$c->billing_address_line1, $c->billing_address_line2, $c->city, $c->district, $c->country])),
        'shipping_address' => implode(', ', array_filter([$c->shipping_address_line1, $c->shipping_address_line2, $c->shipping_city, $c->shipping_district, $c->shipping_country])),
    ]]);
    $productMap = $products->mapWithKeys(fn ($p) => [$p->id => [
        'type' => $p->type,
        'code' => $p->code,
        'name' => $p->name,
        'unit_of_measure' => $p->unit_of_measure,
        'selling_price' => (string) $p->selling_price,
    ]]);

    $initialItems = old('items', $invoice ? $invoice->items->map(fn ($i) => [
        'product_id' => $i->product_id,
        'item_type' => $i->item_type,
        'item_code' => $i->item_code,
        'description' => $i->description,
        'unit_of_measure' => $i->unit_of_measure,
        'quantity' => (string) $i->quantity,
        'unit_price' => (string) $i->unit_price,
        'discount_amount' => (string) $i->discount_amount,
    ])->toArray() : [[
        'product_id' => '',
        'item_type' => 'product',
        'item_code' => '',
        'description' => '',
        'unit_of_measure' => '',
        'quantity' => '1',
        'unit_price' => '0.00',
        'discount_amount' => '0.00',
    ]]);
@endphp

<div class="space-y-6"
     x-data="{
         customers: @js($customerMap),
         products: @js($productMap),
         selectedCustomerId: '{{ old('customer_id', $invoice?->customer_id ?? '') }}',
         customerName: @js(old('customer_name', $invoice?->customer_name ?? '')),
         customerType: @js(old('customer_type', $invoice?->customer_type ?? 'business')),
         customerCode: @js(old('customer_code', $invoice?->customer_code ?? '')),
         customerContact: @js(old('customer_contact_person', $invoice?->customer_contact_person ?? '')),
         customerPhone: @js(old('customer_phone', $invoice?->customer_phone ?? '')),
         customerEmail: @js(old('customer_email', $invoice?->customer_email ?? '')),
         customerBilling: @js(old('customer_billing_address', $invoice?->customer_billing_address ?? '')),
         customerShipping: @js(old('customer_shipping_address', $invoice?->customer_shipping_address ?? '')),
         invoiceDiscount: '{{ old('invoice_discount_amount', $invoice?->invoice_discount_amount ?? '0.00') }}',
         items: @js($initialItems),
         selectCustomer() {
             const c = this.customers[this.selectedCustomerId];
             if (!c) return;
             this.customerName = c.name || '';
             this.customerType = c.customer_type || 'business';
             this.customerCode = c.customer_code || '';
             this.customerContact = c.contact_person || '';
             this.customerPhone = c.phone || '';
             this.customerEmail = c.email || '';
             this.customerBilling = c.billing_address || '';
             this.customerShipping = c.shipping_address || '';
         },
         selectProduct(index) {
             const row = this.items[index];
             const p = this.products[row.product_id];
             if (!p) return;
             row.item_type = p.type || 'product';
             row.item_code = p.code || '';
             row.description = p.name || '';
             row.unit_of_measure = p.unit_of_measure || '';
             row.unit_price = p.selling_price || '0.00';
         },
         addRow() {
             this.items.push({ product_id: '', item_type: 'product', item_code: '', description: '', unit_of_measure: '', quantity: '1', unit_price: '0.00', discount_amount: '0.00' });
         },
         removeRow(index) {
             if (this.items.length > 1) this.items.splice(index, 1);
         },
         lineTotal(row) {
             const q = parseFloat(row.quantity) || 0;
             const p = parseFloat(row.unit_price) || 0;
             const d = parseFloat(row.discount_amount) || 0;
             return Math.max(0, (q * p) - d);
         },
         subtotal() {
             return this.items.reduce((sum, r) => sum + ((parseFloat(r.quantity) || 0) * (parseFloat(r.unit_price) || 0)), 0);
         },
         lineDiscounts() {
             return this.items.reduce((sum, r) => sum + (parseFloat(r.discount_amount) || 0), 0);
         },
         grandTotal() {
             const invD = parseFloat(this.invoiceDiscount) || 0;
             return Math.max(0, this.subtotal() - this.lineDiscounts() - invD);
         }
     }">
    <div class="flex items-center justify-between border-b border-neutral-200 dark:border-neutral-800 pb-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-neutral-900 dark:text-white">
                {{ $invoice ? __('app.ci_edit_title') : __('app.ci_create_title') }}
            </h1>
            <p class="text-xs text-neutral-500 mt-1">{{ __('app.ci_subtitle') }}</p>
        </div>
        <a href="{{ route('app.commercial-invoices.index') }}" class="text-xs text-neutral-500 hover:text-neutral-900 dark:hover:text-white">← Back</a>
    </div>

    @if($errors->any())
        <div class="p-3.5 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-900 text-xs text-red-700 dark:text-red-300 space-y-1">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ $invoice ? route('app.commercial-invoices.update', $invoice) : route('app.commercial-invoices.store') }}" class="space-y-6">
        @csrf
        @if($invoice)
            @method('PUT')
        @endif

        <!-- Invoice Header & Customer -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="p-5 rounded-xl bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 space-y-4">
                <div class="flex items-center justify-between">
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-neutral-500">{{ __('app.ci_customer') }}</h3>
                    <a href="{{ route('app.customers.create') }}" target="_blank" class="text-[11px] font-medium text-neutral-700 dark:text-neutral-300 hover:underline">{{ __('app.ci_new_customer_link') }}</a>
                </div>
                <div>
                    <label class="block text-xs font-medium mb-1">{{ __('app.ci_select_customer') }}</label>
                    <select name="customer_id" x-model="selectedCustomerId" @change="selectCustomer()"
                            class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950">
                        <option value="">-- Custom / One-time Customer --</option>
                        @foreach($customers as $c)
                            <option value="{{ $c->id }}">{{ $c->name }} {{ $c->customer_code ? "({$c->customer_code})" : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium mb-1">Customer Name *</label>
                        <input type="text" name="customer_name" x-model="customerName" required
                               class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950">
                    </div>
                    <div>
                        <label class="block text-xs font-medium mb-1">Customer Type</label>
                        <select name="customer_type" x-model="customerType"
                                class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950">
                            <option value="business">Business</option>
                            <option value="individual">Individual</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium mb-1">Phone</label>
                        <input type="text" name="customer_phone" x-model="customerPhone"
                               class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950">
                    </div>
                    <div>
                        <label class="block text-xs font-medium mb-1">Email</label>
                        <input type="email" name="customer_email" x-model="customerEmail"
                               class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium mb-1">Billing Address</label>
                    <textarea name="customer_billing_address" x-model="customerBilling" rows="2"
                              class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950"></textarea>
                </div>
                <input type="hidden" name="customer_code" x-model="customerCode">
                <input type="hidden" name="customer_contact_person" x-model="customerContact">
                <input type="hidden" name="customer_shipping_address" x-model="customerShipping">
            </div>

            <div class="p-5 rounded-xl bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 space-y-4">
                <h3 class="text-xs font-semibold uppercase tracking-wider text-neutral-500">Invoice Details</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium mb-1">{{ __('app.ci_invoice_date') }} *</label>
                        <input type="date" name="invoice_date" value="{{ old('invoice_date', $invoice?->invoice_date?->format('Y-m-d') ?? date('Y-m-d')) }}" required
                               class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950">
                    </div>
                    <div>
                        <label class="block text-xs font-medium mb-1">{{ __('app.ci_due_date') }}</label>
                        <input type="date" name="due_date" value="{{ old('due_date', $invoice?->due_date?->format('Y-m-d')) }}"
                               class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950">
                    </div>
                    <div>
                        <label class="block text-xs font-medium mb-1">{{ __('app.ci_payment_terms') }}</label>
                        <input type="text" name="payment_terms" value="{{ old('payment_terms', $invoice?->payment_terms) }}" placeholder="e.g. Net 14 Days"
                               class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950">
                    </div>
                    <div>
                        <label class="block text-xs font-medium mb-1">Document Language</label>
                        <select name="invoice_locale" class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950">
                            <option value="en" @selected(old('invoice_locale', $invoice?->invoice_locale ?? $settings?->invoice_locale ?? 'en') === 'en')>English</option>
                            <option value="si" @selected(old('invoice_locale', $invoice?->invoice_locale ?? $settings?->invoice_locale ?? 'en') === 'si')>සිංහල</option>
                            <option value="ta" @selected(old('invoice_locale', $invoice?->invoice_locale ?? $settings?->invoice_locale ?? 'en') === 'ta')>தமிழ்</option>
                        </select>
                    </div>
                </div>
                <div class="flex items-center space-x-2 pt-2">
                    <input type="checkbox" name="show_bank_details" value="1" id="show_bank_details"
                           @checked(old('show_bank_details', $invoice?->show_bank_details ?? $settings?->show_bank_details ?? false))>
                    <label for="show_bank_details" class="text-xs">Include configured business bank details on invoice</label>
                </div>
                <div class="text-[11px] text-neutral-500">
                    Next number preview: <span class="font-mono font-semibold">{{ $settings?->formattedNextInvoiceNumber() ?? 'INV-1001' }}</span> (allocated on issue)
                </div>
            </div>
        </div>

        <!-- Line Items (NO VAT) -->
        <div class="p-5 rounded-xl bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-xs font-semibold uppercase tracking-wider text-neutral-500">Line Items (LKR · No VAT)</h3>
                <div class="flex items-center gap-4">
                    <a href="{{ route('app.products.create') }}" target="_blank" class="text-[11px] font-medium text-neutral-700 dark:text-neutral-300 hover:underline">{{ __('app.ci_new_product_link') }}</a>
                    <button type="button" @click="addRow()" class="px-3 py-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 text-xs font-semibold">+ Add Line</button>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="border-b border-neutral-200 dark:border-neutral-800 text-[10px] uppercase text-neutral-500">
                            <th class="py-2 pr-2">Product / Service</th>
                            <th class="py-2 pr-2">Description *</th>
                            <th class="py-2 pr-2 w-24">Qty *</th>
                            <th class="py-2 pr-2 w-32">Unit Price *</th>
                            <th class="py-2 pr-2 w-28">Discount</th>
                            <th class="py-2 pr-2 w-32 text-right">Line Total</th>
                            <th class="py-2 w-12"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-200 dark:divide-neutral-800">
                        <template x-for="(row, index) in items" :key="index">
                            <tr>
                                <td class="py-2 pr-2">
                                    <select :name="`items[${index}][product_id]`" x-model="row.product_id" @change="selectProduct(index)"
                                            class="w-full px-2 py-1.5 text-xs rounded border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950">
                                        <option value="">-- Custom --</option>
                                        @foreach($products as $p)
                                            <option value="{{ $p->id }}">{{ $p->name }} (LKR {{ number_format((float) $p->selling_price, 2) }})</option>
                                        @endforeach
                                    </select>
                                    <input type="hidden" :name="`items[${index}][item_type]`" x-model="row.item_type">
                                    <input type="hidden" :name="`items[${index}][item_code]`" x-model="row.item_code">
                                    <input type="hidden" :name="`items[${index}][unit_of_measure]`" x-model="row.unit_of_measure">
                                </td>
                                <td class="py-2 pr-2">
                                    <input type="text" :name="`items[${index}][description]`" x-model="row.description" required
                                           class="w-full px-2 py-1.5 text-xs rounded border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950">
                                </td>
                                <td class="py-2 pr-2">
                                    <input type="number" step="0.0001" min="0.0001" :name="`items[${index}][quantity]`" x-model="row.quantity" required
                                           class="w-full px-2 py-1.5 text-xs rounded border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 font-mono">
                                </td>
                                <td class="py-2 pr-2">
                                    <input type="number" step="0.01" min="0" :name="`items[${index}][unit_price]`" x-model="row.unit_price" required
                                           class="w-full px-2 py-1.5 text-xs rounded border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 font-mono">
                                </td>
                                <td class="py-2 pr-2">
                                    <input type="number" step="0.01" min="0" :name="`items[${index}][discount_amount]`" x-model="row.discount_amount"
                                           class="w-full px-2 py-1.5 text-xs rounded border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 font-mono">
                                </td>
                                <td class="py-2 pr-2 text-right font-mono font-semibold" x-text="'LKR ' + lineTotal(row).toFixed(2)"></td>
                                <td class="py-2 text-right">
                                    <button type="button" @click="removeRow(index)" x-show="items.length > 1" class="text-red-500 text-xs">×</button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <!-- Totals Summary -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 pt-4 border-t border-neutral-200 dark:border-neutral-800">
                <div class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium mb-1">Notes</label>
                        <textarea name="notes" rows="2" class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950">{{ old('notes', $invoice?->notes) }}</textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-medium mb-1">Payment Instructions</label>
                        <textarea name="payment_instructions" rows="2" class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950">{{ old('payment_instructions', $invoice?->payment_instructions ?? $settings?->invoice_payment_instructions) }}</textarea>
                    </div>
                </div>
                <div class="space-y-2 text-xs bg-neutral-50 dark:bg-neutral-950 p-4 rounded-xl border border-neutral-200 dark:border-neutral-800">
                    <div class="flex justify-between">
                        <span class="text-neutral-500">{{ __('app.ci_subtotal') }}</span>
                        <span class="font-mono" x-text="'LKR ' + subtotal().toFixed(2)"></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-neutral-500">{{ __('app.ci_line_discounts') }}</span>
                        <span class="font-mono" x-text="'- LKR ' + lineDiscounts().toFixed(2)"></span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <label class="text-neutral-500">{{ __('app.ci_invoice_discount') }}</label>
                        <input type="number" step="0.01" min="0" name="invoice_discount_amount" x-model="invoiceDiscount"
                               class="w-32 px-2 py-1 text-xs text-right rounded border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-900 font-mono">
                    </div>
                    <div class="flex justify-between pt-2 border-t border-neutral-200 dark:border-neutral-800 text-sm font-bold">
                        <span>{{ __('app.ci_grand_total') }}</span>
                        <span class="font-mono" x-text="'LKR ' + grandTotal().toFixed(2)"></span>
                    </div>
                </div>
            </div>
        </div>

        <div class="flex flex-wrap justify-end gap-3">
            <a href="{{ route('app.commercial-invoices.index') }}" class="px-4 py-2 rounded-lg border border-neutral-300 dark:border-neutral-700 text-xs font-semibold">Cancel</a>
            <button type="submit" name="action" value="draft" class="px-4 py-2 rounded-lg border border-neutral-900 dark:border-white text-xs font-semibold">Save Draft</button>
            <button type="submit" name="action" value="issue" class="px-5 py-2 rounded-lg bg-neutral-900 dark:bg-white text-white dark:text-neutral-900 text-xs font-semibold">Save &amp; Issue</button>
        </div>
    </form>
</div>
@endsection
