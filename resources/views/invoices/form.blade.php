@extends('layouts.app')

@section('title', $invoice ? __('app.tax_invoice_edit') : __('app.tax_invoice_create'))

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
                'quantity' => str_contains((string) $item->quantity, '.') ? rtrim(rtrim((string) $item->quantity, '0'), '.') : (string) $item->quantity,
                'unit_price' => (string) $item->unit_price,
                'discount_amount' => (string) $item->discount_amount,
                'discount_input' => ((float) $item->discount_amount == 0) ? '' : (string) $item->discount_amount,
                'vat_category' => $item->vat_category,
                'vat_supply_type' => $item->vat_supply_type,
                'eligibility_confirmed' => (bool) $item->eligibility_confirmed,
                'is_integral_to_taxable_supply' => (bool) $item->is_integral_to_taxable_supply,
                'integral_disclosure_reason' => $item->integral_disclosure_reason ?? '',
                'showVatDetails' => false,
            ])->values()->all();
        } else {
            $initialItems = [];
        }
    } else {
        $initialItems = collect($initialItems)->map(function ($it) {
            $d = (string) ($it['discount_input'] ?? $it['discount_amount'] ?? '');
            return array_merge($it, [
                'discount_input' => ($d === '' || (is_numeric($d) && (float) $d == 0)) ? '' : $d,
                'showVatDetails' => false,
            ]);
        })->values()->all();
    }

        $customerList = $customers->map(function ($c) {
            $billing = implode(', ', array_filter([$c->billing_address_line1, $c->billing_address_line2, $c->city, $c->district, $c->country]));
            $shipping = $c->has_shipping_address
                ? implode(', ', array_filter([$c->shipping_address_line1, $c->shipping_address_line2, $c->shipping_city, $c->shipping_district, $c->shipping_country]))
                : '';

            return [
                'id' => $c->id,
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
            ];
        })->values();

        $customerMap = $customerList->keyBy('id');

    $productList = $products->map(fn ($p) => [
        'id' => $p->id,
        'item_type' => $p->item_type,
        'item_code' => $p->code,
        'name' => $p->name,
        'description' => $p->description ?: $p->name,
        'unit_of_measure' => $p->unit_of_measure,
        'unit_price' => (string) $p->selling_price,
        'vat_category' => $p->vat_category ?: 'standard',
        'vat_supply_type' => $p->vat_supply_type ?: '',
    ])->values();

    $productMap = $productList->keyBy('id');

    $stdRule = $vatRules->firstWhere('category', 'standard');
    $stdRateVal = $stdRule?->rate;
    $stdRateNum = $stdRateVal !== null ? (float) $stdRateVal : 0.0;
    $stdRatePct = $stdRateVal !== null ? number_format((float) $stdRateVal, 2) . '%' : 'Standard';

    $vatTreatments = [
        ['value' => 'standard', 'label' => $stdRatePct . ' — ' . __('app.vat_cat_standard'), 'badge' => $stdRatePct, 'desc' => 'General taxable goods & services in Sri Lanka.'],
        ['value' => 'zero_rated', 'label' => '0.00% — ' . __('app.vat_cat_zero_rated'), 'badge' => '0.00%', 'desc' => 'Direct exports & qualifying international services.'],
        ['value' => 'exempt', 'label' => 'No VAT — ' . __('app.vat_cat_exempt'), 'badge' => 'Exempt', 'desc' => 'First Schedule VAT-exempt supplies (cannot be issued standalone on a Tax Invoice).'],
        ['value' => 'out_of_scope', 'label' => 'No VAT — ' . __('app.vat_cat_out_of_scope'), 'badge' => 'N/A', 'desc' => 'Outside the Sri Lankan VAT Act (cannot be issued standalone on a Tax Invoice).'],
    ];

    $sortedVatRules = $vatRules->sortBy(fn ($r) => match ($r->category) {
        'standard' => 1,
        'zero_rated' => 2,
        'exempt' => 3,
        'out_of_scope' => 4,
        default => 5,
    })->values();

    $supplyRuleOptions = $sortedVatRules->map(function ($r) {
        $b = $r->category === 'standard'
            ? number_format((float) $r->rate, 2) . '%'
            : ($r->category === 'zero_rated' ? '0.00%' : ucfirst(str_replace('_', ' ', $r->category)));
        $d = $r->description ?: ($r->qualifying_conditions ?: match ($r->category) {
            'standard' => 'Ordinary taxable goods or services supplied in Sri Lanka.',
            'zero_rated' => 'Direct exports or qualifying zero-rated services under Sec. 7.',
            'exempt' => 'Exempt under First Schedule of the VAT Act.',
            'out_of_scope' => 'Outside the scope of the Sri Lankan VAT Act.',
            default => '',
        });
        return ['value' => $r->supply_type, 'category' => $r->category, 'label' => $b . ' — ' . $r->name, 'badge' => $b, 'desc' => $d];
    })->values()->all();

    $defaultInvoiceDate = old('invoice_date', $invoice?->invoice_date?->toDateString() ?? now()->toDateString());
    $defaultSupplyDate = old('supply_date', $invoice?->supply_date?->toDateString() ?? now()->toDateString());
    $defaultDueDate = old('due_date', $invoice?->due_date?->toDateString() ?? '');
    $defaultPricingMode = old('pricing_mode', $invoice->pricing_mode ?? 'exclusive');
    $defaultLocale = old('invoice_locale', $invoice->invoice_locale ?? ($business->settings?->invoice_locale ?? 'en'));
    $defaultBranch = old('branch_code', $invoice->branch_code ?? 'MAIN');
    $openModalInitially = (!$invoice && !$errors->any()) ? 'true' : 'false';
@endphp

<div class="space-y-4"
     x-data="{
        infoModalOpen: {{ $openModalInitially }},
        modalError: '',
        customers: @js($customerMap),
        customerList: @js($customerList),
        customerSearch: '',
        customerDropdownOpen: false,
        showManualCustomerFields: {{ ($invoice && !$invoice->customer_id) || old('customer_name') && !old('customer_id') ? 'true' : 'false' }},
        products: @js($productMap),
        productList: @js($productList),
        standardRules: @js($standardVatRules ?? []),
        defaultStandardRate: {{ $stdRateNum }},
        supplyRuleOptions: @js($supplyRuleOptions),
        defaultStdRuleId: @js((string) ($stdRule?->id ?? ($sortedVatRules->first()?->id ?? ''))),
        nextSuggestedCode: @js($suggestedProductCode ?? 'PRD-0001'),
        submitting: false,
        catalogSearch: '',
        catalogOpen: false,
        catalogHighlight: 0,

        // Quick Add New Product + Cart Modal
        newProductModalOpen: false,
        newProdSaving: false,
        newProdError: '',
        categoryList: @js($categories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values()),
        catSearch: '',
        catDropdownOpen: false,
        catHighlight: 0,
        catCreating: false,
        newProd: {
            item_type: 'product',
            code: @js($suggestedProductCode ?? 'PRD-0001'),
            category_id: '',
            name: '',
            unit_of_measure: 'pcs',
            selling_price: '',
            vat_rule_id: @js((string) ($stdRule?->id ?? ($sortedVatRules->first()?->id ?? ''))),
            cart_qty: '1',
            cart_discount: ''
        },

        filteredCategories() {
            const q = (this.catSearch || '').trim().toLowerCase();
            if (!q) return this.categoryList;
            return this.categoryList.filter(c => c.name.toLowerCase().includes(q));
        },

        hasExactCategoryMatch() {
            const q = (this.catSearch || '').trim().toLowerCase();
            if (!q) return true;
            return this.categoryList.some(c => c.name.toLowerCase() === q);
        },

        moveCategoryHighlight(delta) {
            this.catDropdownOpen = true;
            const list = this.filteredCategories();
            const showCreate = !this.hasExactCategoryMatch() && (this.catSearch || '').trim() !== '';
            const total = list.length + (showCreate ? 1 : 0);
            if (total === 0) return;
            this.catHighlight = (this.catHighlight + delta + total) % total;
        },

        pickCategory(cat) {
            this.newProd.category_id = String(cat.id);
            this.catSearch = cat.name;
            this.catDropdownOpen = false;
            this.catHighlight = 0;
            this.$nextTick(() => this.$refs.newProdNameInput?.focus());
        },

        async createAndPickCategory() {
            const name = (this.catSearch || '').trim();
            if (!name || this.catCreating) return;
            this.catCreating = true;
            this.newProdError = '';
            try {
                const resp = await fetch(@js(route('app.tax-invoices.quick-category')), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || ''
                    },
                    body: JSON.stringify({ name })
                });
                const data = await resp.json();
                if (!resp.ok) {
                    this.newProdError = data?.message || 'Could not create category.';
                    return;
                }
                if (!this.categoryList.some(c => String(c.id) === String(data.id))) {
                    this.categoryList.push(data);
                    this.categoryList.sort((a, b) => a.name.localeCompare(b.name));
                }
                this.pickCategory(data);
            } catch (e) {
                this.newProdError = 'Network error while creating category.';
            } finally {
                this.catCreating = false;
            }
        },

        async confirmHighlightedCategory() {
            const list = this.filteredCategories();
            const showCreate = !this.hasExactCategoryMatch() && (this.catSearch || '').trim() !== '';
            if (this.catHighlight < list.length) {
                this.pickCategory(list[this.catHighlight]);
            } else if (showCreate) {
                await this.createAndPickCategory();
            } else {
                this.catDropdownOpen = false;
                this.$nextTick(() => this.$refs.newProdNameInput?.focus());
            }
        },

        openNewProductModal() {
            this.newProdError = '';
            this.newProd.item_type = 'product';
            this.newProd.code = this.nextSuggestedCode || '';
            this.newProd.category_id = '';
            this.catSearch = '';
            this.newProd.name = this.catalogSearch.trim();
            this.newProd.unit_of_measure = 'pcs';
            this.newProd.selling_price = '';
            this.newProd.vat_rule_id = this.defaultStdRuleId;
            this.newProd.cart_qty = '1';
            this.newProd.cart_discount = '';
            this.catDropdownOpen = false;
            this.catHighlight = 0;
            this.catalogOpen = false;
            this.newProductModalOpen = true;
            this.$nextTick(() => this.$refs.newProdNameInput?.focus());
        },

        async saveNewProductAndAddToCart() {
            if (!this.newProd.name.trim()) {
                this.newProdError = 'Product name is required.';
                return;
            }
            this.newProdSaving = true;
            this.newProdError = '';
            try {
                const resp = await fetch(@js(route('app.tax-invoices.quick-product')), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || ''
                    },
                    body: JSON.stringify({
                        item_type: this.newProd.item_type,
                        code: this.newProd.code,
                        category_id: this.newProd.category_id || null,
                        name: this.newProd.name,
                        unit_of_measure: this.newProd.unit_of_measure || 'pcs',
                        selling_price: this.newProd.selling_price || 0,
                        vat_rule_id: this.newProd.vat_rule_id
                    })
                });
                const data = await resp.json();
                if (!resp.ok) {
                    const firstErr = data?.errors ? Object.values(data.errors).flat()[0] : null;
                    this.newProdError = firstErr || data?.message || 'Could not save product.';
                    return;
                }
                this.productList.unshift(data);
                this.products[data.id] = data;
                this.items.unshift({
                    product_id: String(data.id),
                    item_type: data.item_type || 'product',
                    item_code: data.item_code || '',
                    description: data.description || data.name || '',
                    unit_of_measure: data.unit_of_measure || '',
                    quantity: String(this.newProd.cart_qty || '1'),
                    unit_price: String(data.unit_price || '0.00'),
                    discount_amount: '0.00',
                    discount_input: (() => {
                        const d = String(this.newProd.cart_discount || '').trim();
                        return (!d || (d !== '' && !d.endsWith('%') && parseFloat(d) === 0)) ? '' : d;
                    })(),
                    vat_category: data.vat_category || 'standard',
                    vat_supply_type: data.vat_supply_type || '',
                    eligibility_confirmed: false,
                    is_integral_to_taxable_supply: false,
                    integral_disclosure_reason: '',
                    showVatDetails: false
                });
                if (data.next_suggested_code) {
                    this.nextSuggestedCode = data.next_suggested_code;
                }
                this.catalogSearch = '';
                this.newProductModalOpen = false;
                this.newProd.code = this.nextSuggestedCode || '';
            } catch (e) {
                this.newProdError = 'Network error while saving product.';
            } finally {
                this.newProdSaving = false;
            }
        },

        // Invoice Header Info
        invoiceDate: @js($defaultInvoiceDate),
        supplyDate: @js($defaultSupplyDate),
        dueDate: @js($defaultDueDate),
        paymentTerms: @js(old('payment_terms', $invoice->payment_terms ?? '')),
        pricingMode: @js($defaultPricingMode),
        invoiceLocale: @js($defaultLocale),
        branchCode: @js($defaultBranch),

        // Customer Info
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

        confirmInfoModal() {
            if (!this.invoiceDate || !this.supplyDate) {
                this.modalError = 'Invoice Date and Supply Date are required.';
                return;
            }
            if (this.dueDate && this.dueDate < this.invoiceDate) {
                this.modalError = 'Due Date cannot be earlier than Invoice Date.';
                return;
            }
            if (!this.customerName.trim()) {
                this.modalError = 'Please select a customer or enter the customer name.';
                return;
            }
            const tin = (this.customerTin || '').trim();
            if (tin !== '' && !/^\d{9}$/.test(tin)) {
                this.modalError = 'Customer TIN must be a valid 9-digit number.';
                return;
            }
            const vatNo = (this.customerVatNumber || '').trim();
            if (this.customerIsVat && vatNo !== '' && !/^[A-Za-z0-9\-]{6,30}$/.test(vatNo)) {
                this.modalError = 'Customer VAT registration number format is invalid (6-30 characters, letters/numbers/hyphens).';
                return;
            }
            const email = (this.customerEmail || '').trim();
            if (email !== '' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                this.modalError = 'Please enter a valid customer email address.';
                return;
            }
            this.customerTin = tin;
            this.customerVatNumber = vatNo;
            this.customerEmail = email;
            this.modalError = '';
            this.infoModalOpen = false;
        },

        filteredCustomers() {
            const q = this.customerSearch.trim().toLowerCase();
            if (!q) return this.customerList.slice(0, 10);
            return this.customerList.filter(c =>
                (c.customer_name && c.customer_name.toLowerCase().includes(q)) ||
                (c.customer_code && c.customer_code.toLowerCase().includes(q)) ||
                (c.customer_tin && c.customer_tin.toLowerCase().includes(q)) ||
                (c.customer_phone && c.customer_phone.toLowerCase().includes(q))
            ).slice(0, 10);
        },

        pickCustomer(c) {
            this.customerId = String(c.id);
            this.selectCustomer();
            this.customerSearch = '';
            this.customerDropdownOpen = false;
            this.showManualCustomerFields = false;
        },

        startNewManualCustomer() {
            this.customerId = '';
            this.customerType = 'business';
            this.customerName = '';
            this.customerCode = '';
            this.customerTin = '';
            this.customerIsVat = false;
            this.customerVatNumber = '';
            this.customerContactPerson = '';
            this.customerPhone = '';
            this.customerEmail = '';
            this.customerBillingAddress = '';
            this.customerShippingAddress = '';
            this.customerSearch = '';
            this.customerDropdownOpen = false;
            this.showManualCustomerFields = true;
        },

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

        filteredProducts() {
            const q = this.catalogSearch.trim().toLowerCase();
            if (!q) return this.productList.slice(0, 12);
            return this.productList.filter(p =>
                (p.name && p.name.toLowerCase().includes(q)) ||
                (p.item_code && p.item_code.toLowerCase().includes(q))
            ).slice(0, 12);
        },

        moveCatalogHighlight(delta) {
            const total = this.filteredProducts().length + (this.catalogSearch.trim() !== '' ? 1 : 0);
            if (total === 0) return;
            this.catalogOpen = true;
            this.catalogHighlight = (this.catalogHighlight + delta + total) % total;
        },

        confirmHighlightedProduct() {
            const list = this.filteredProducts();
            if (list.length > 0 && this.catalogHighlight < list.length) {
                this.addProductToCart(list[this.catalogHighlight]);
                this.catalogHighlight = 0;
                return;
            }
            if (this.catalogSearch.trim() !== '') {
                this.openNewProductModal();
            }
        },

        addProductToCart(p) {
            this.items.unshift({
                product_id: String(p.id),
                item_type: p.item_type || 'product',
                item_code: p.item_code || '',
                description: p.description || p.name || '',
                unit_of_measure: p.unit_of_measure || '',
                quantity: '1',
                unit_price: p.unit_price || '0.00',
                discount_amount: '0.00',
                discount_input: '',
                vat_category: p.vat_category || 'standard',
                vat_supply_type: p.vat_supply_type || '',
                eligibility_confirmed: false,
                is_integral_to_taxable_supply: false,
                integral_disclosure_reason: '',
                showVatDetails: false
            });
            this.catalogSearch = '';
            this.catalogOpen = false;
        },

        removeLine(index) {
            this.items.splice(index, 1);
        },

        standardRate() {
            const d = this.supplyDate || '';
            if (d && Array.isArray(this.standardRules)) {
                const match = this.standardRules.find(r =>
                    (!r.effective_from || d >= r.effective_from) &&
                    (!r.effective_to || d <= r.effective_to)
                );
                if (match) return parseFloat(match.rate) || 0;
            }
            return this.defaultStandardRate || 0;
        },

        supplyRulesForCategory(cat) {
            return (this.supplyRuleOptions || []).filter(r => r.category === cat);
        },

        onItemVatCategoryChange(item) {
            const matches = this.supplyRulesForCategory(item.vat_category);
            item.vat_supply_type = matches.length > 0 ? matches[0].value : '';
            if (item.vat_category === 'standard') {
                item.eligibility_confirmed = false;
                item.is_integral_to_taxable_supply = false;
                item.integral_disclosure_reason = '';
            }
        },

        rawLineDiscount(item) {
            const raw = String(item.discount_input ?? item.discount_amount ?? '0').trim();
            if (raw.endsWith('%')) {
                const pct = parseFloat(raw.slice(0, -1).trim());
                if (!isFinite(pct) || pct <= 0) return 0;
                const clampedPct = Math.min(100, pct);
                const q = parseFloat(item.quantity) || 0;
                const p = parseFloat(item.unit_price) || 0;
                return Math.round((q * p * (clampedPct / 100)) * 100) / 100;
            }
            const amt = parseFloat(raw);
            return isFinite(amt) && amt > 0 ? amt : 0;
        },

        lineDiscountAmount(item) {
            const q = parseFloat(item.quantity) || 0;
            const p = parseFloat(item.unit_price) || 0;
            const maxLine = Math.max(0, Math.round((q * p) * 100) / 100);
            return Math.min(maxLine, this.rawLineDiscount(item));
        },

        isDiscountCapped(item) {
            const raw = String(item.discount_input ?? '').trim();
            if (raw.endsWith('%')) {
                const pct = parseFloat(raw.slice(0, -1).trim());
                return isFinite(pct) && pct > 100;
            }
            const q = parseFloat(item.quantity) || 0;
            const p = parseFloat(item.unit_price) || 0;
            const maxLine = Math.max(0, Math.round((q * p) * 100) / 100);
            return this.rawLineDiscount(item) > maxLine;
        },

        isPercentDiscount(item) {
            return String(item.discount_input ?? '').trim().endsWith('%');
        },

        lineBase(item) {
            const q = parseFloat(item.quantity) || 0;
            const p = parseFloat(item.unit_price) || 0;
            const d = this.lineDiscountAmount(item);
            return Math.max(0, (q * p) - d);
        },

        lineVat(item) {
            if (item.vat_category !== 'standard') return 0;
            const base = this.lineBase(item);
            const rate = this.standardRate();
            if (this.pricingMode === 'inclusive') {
                return base - (base / (1 + (rate / 100)));
            }
            return base * (rate / 100);
        },

        handleFormSubmit(e) {
            if (!this.customerName.trim() || !this.invoiceDate || !this.supplyDate) {
                e.preventDefault();
                this.modalError = !this.customerName.trim()
                    ? 'Please select a customer or enter the customer name.'
                    : 'Invoice Date and Supply Date are required.';
                this.infoModalOpen = true;
                return;
            }
            this.submitting = true;
        },

        lineNet(item) {
            const base = this.lineBase(item);
            if (item.vat_category === 'standard' && this.pricingMode === 'inclusive') {
                return base - this.lineVat(item);
            }
            return base;
        },

        lineTotal(item) {
            return this.lineNet(item) + this.lineVat(item);
        },

        subtotalBeforeDiscount() {
            return this.items.reduce((s, it) => s + ((parseFloat(it.quantity) || 0) * (parseFloat(it.unit_price) || 0)), 0);
        },

        totalDiscount() {
            return this.items.reduce((s, it) => s + this.lineDiscountAmount(it), 0);
        },

        totalNet() {
            return this.items.reduce((s, it) => s + this.lineNet(it), 0);
        },

        totalVat() {
            return this.items.reduce((s, it) => s + this.lineVat(it), 0);
        },

        grandTotal() {
            return this.totalNet() + this.totalVat();
        }
     }"
     @keydown.escape.window="catalogOpen = false">

    @if ($errors->any())
        @php
            $needsSettingsFromForm = collect($errors->all())->contains(fn ($e) =>
                str_contains($e, 'VAT registration') || str_contains($e, 'Business') || str_contains($e, 'TIN')
            );
        @endphp
        <div class="p-3.5 rounded-xl bg-red-50 dark:bg-red-950/60 border border-red-200 dark:border-red-900 text-xs text-red-700 dark:text-red-300 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="space-y-1">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
            @if($needsSettingsFromForm && auth()->user()->hasPermission('business.view', $business->id))
                <a href="{{ route('app.settings.index') }}"
                   class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-red-700 hover:bg-red-800 text-white text-xs font-semibold transition">
                    <i data-lucide="settings" class="w-3.5 h-3.5"></i>
                    <span>Go to Business Settings →</span>
                </a>
            @endif
        </div>
    @endif

    @if (($businessVatStatusToday ?? 'registered') !== 'registered')
        <div class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/50 border border-amber-200 dark:border-amber-800 text-xs text-amber-800 dark:text-amber-300 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <span>
                @if(($businessVatStatusToday ?? '') === 'unknown')
                    Your business VAT registration status for today is <strong>unknown</strong>. You can save a draft, but issuing a statutory Tax Invoice requires a verified VAT registration record.
                @else
                    Your business is currently <strong>not VAT-registered</strong>. You can save a draft, but statutory Tax Invoices can only be issued by VAT-registered businesses.
                @endif
            </span>
            @if(auth()->user()->hasPermission('business.view', $business->id))
                <a href="{{ route('app.settings.index') }}"
                   class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-700 hover:bg-amber-800 text-white text-xs font-semibold transition">
                    <i data-lucide="settings" class="w-3.5 h-3.5"></i>
                    <span>Go to Business Settings →</span>
                </a>
            @endif
        </div>
    @endif

    <form method="POST"
          action="{{ $invoice ? route('app.tax-invoices.update', $invoice) : route('app.tax-invoices.store') }}"
          @submit="handleFormSubmit($event)"
          @keydown.enter="if ($event.target.tagName === 'INPUT') $event.preventDefault()"
          @keydown.ctrl.enter.window.prevent="if (!infoModalOpen && !newProductModalOpen && !submitting) $refs.saveDraftBtn?.click()"
          @keydown.meta.enter.window.prevent="if (!infoModalOpen && !newProductModalOpen && !submitting) $refs.saveDraftBtn?.click()"
          class="flex flex-col gap-2.5 lg:pb-40">
        @csrf
        @if($invoice)
            @method('PUT')
        @endif

        <!-- Top Billing Panel Bar -->
        <div class="shrink-0 bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-xl px-4 py-2.5 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <a href="{{ route('app.tax-invoices.index') }}"
                   class="px-3 py-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 text-xs font-medium text-neutral-700 dark:text-neutral-300 hover:bg-neutral-100 dark:hover:bg-neutral-800">
                    ← Back
                </a>
                <h1 class="text-base sm:text-lg font-bold tracking-tight text-neutral-900 dark:text-white">
                    {{ $invoice ? __('app.tax_invoice_edit') : __('app.tax_invoice_create') }}
                </h1>
                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-neutral-100 dark:bg-neutral-800 text-neutral-700 dark:text-neutral-300 border border-neutral-200 dark:border-neutral-700">
                    TAX INVOICE · {{ $invoice ? strtoupper($invoice->status) : 'DRAFT' }}
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('app.tax-invoices.index') }}"
                   class="px-3 py-1.5 rounded-lg border border-red-200 dark:border-red-900/60 text-xs font-semibold text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/30">
                    {{ __('app.cancel') }}
                </a>
                <button type="submit"
                        name="submit_action"
                        value="draft"
                        x-ref="saveDraftBtn"
                        :disabled="submitting"
                        title="Ctrl + Enter"
                        class="px-4 py-1.5 rounded-lg border border-slate-300 dark:border-neutral-700 bg-white dark:bg-neutral-800 hover:bg-neutral-50 dark:hover:bg-neutral-700 text-slate-900 dark:text-white text-xs font-semibold transition disabled:opacity-60">
                    {{ $invoice ? __('app.tax_invoice_save_draft') : __('app.tax_invoice_create_draft') }}
                </button>
                <button type="submit"
                        name="submit_action"
                        value="issue"
                        :disabled="submitting"
                        class="px-4 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 dark:bg-white text-white dark:text-neutral-900 text-xs font-semibold transition disabled:opacity-60">
                    Save &amp; Issue
                </button>
            </div>
        </div>

        <!-- Compact 1-Line Customer & Invoice Summary Bar -->
        <div class="shrink-0 bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-xl px-4 py-2 flex items-center justify-between gap-3 text-xs">
            <div class="flex items-center gap-3 min-w-0 overflow-hidden whitespace-nowrap">
                <div class="flex items-center gap-1.5 min-w-0">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-neutral-400">Customer:</span>
                    <span class="font-bold text-neutral-900 dark:text-white truncate" x-text="customerName || 'Not selected'"></span>
                    <span x-show="customerTin" class="text-[11px] font-mono text-neutral-500 hidden sm:inline" x-text="'(TIN: ' + customerTin + ')'"></span>
                </div>
                <div class="flex items-center gap-3 shrink-0">
                    <span class="text-neutral-300 dark:text-neutral-700">|</span>
                    <div class="flex items-center gap-1.5">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-neutral-400">Inv #:</span>
                        <span class="font-mono font-semibold text-neutral-700 dark:text-neutral-300">{{ $previewInvoiceNumber }}</span>
                    </div>
                </div>
                <div class="hidden sm:flex items-center gap-3 shrink-0">
                    <span class="text-neutral-300 dark:text-neutral-700">|</span>
                    <div class="flex items-center gap-1.5">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-neutral-400">Date:</span>
                        <span class="font-mono text-neutral-700 dark:text-neutral-300" x-text="invoiceDate"></span>
                    </div>
                </div>
                <div class="hidden md:flex items-center gap-3 shrink-0">
                    <span class="text-neutral-300 dark:text-neutral-700">|</span>
                    <div class="flex items-center gap-1.5">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-neutral-400">Supply:</span>
                        <span class="font-mono text-neutral-700 dark:text-neutral-300" x-text="supplyDate"></span>
                    </div>
                </div>
                <div class="hidden lg:flex items-center gap-3 shrink-0">
                    <span class="text-neutral-300 dark:text-neutral-700">|</span>
                    <div class="flex items-center gap-1.5">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-neutral-400">Mode:</span>
                        <span class="text-neutral-700 dark:text-neutral-300" x-text="pricingMode === 'inclusive' ? 'VAT Incl.' : 'VAT Excl.'"></span>
                    </div>
                </div>
                <template x-if="paymentTerms">
                    <div class="hidden lg:flex items-center gap-3 shrink-0">
                        <span class="text-neutral-300 dark:text-neutral-700">|</span>
                        <div class="flex items-center gap-1.5">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-neutral-400">Terms:</span>
                            <span class="text-neutral-700 dark:text-neutral-300 truncate max-w-[140px]" x-text="paymentTerms"></span>
                        </div>
                    </div>
                </template>
            </div>
            <button type="button" @click="infoModalOpen = true"
                    class="shrink-0 px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-[11px] font-semibold transition">
                Edit Customer / Info
            </button>
        </div>

        <!-- Catalog Search Bar -->
        <div class="shrink-0 relative bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-xl p-1.5 flex items-center gap-2"
             @click.away="catalogOpen = false">
            <i data-lucide="search" class="w-4 h-4 text-neutral-400 ml-2 shrink-0"></i>
            <input type="text"
                   x-model="catalogSearch"
                   @focus="if (productList.length > 0 || catalogSearch.trim().length > 0) { catalogOpen = true; catalogHighlight = 0; }"
                   @input="catalogOpen = (productList.length > 0 || catalogSearch.trim().length > 0); catalogHighlight = 0;"
                   @keydown.arrow-down.prevent="moveCatalogHighlight(1)"
                   @keydown.arrow-up.prevent="moveCatalogHighlight(-1)"
                   @keydown.enter.prevent="confirmHighlightedProduct()"
                   placeholder="Search catalog by item code or product name to add to cart..."
                   class="flex-1 px-2 py-1.5 text-xs bg-transparent border-0 text-neutral-900 dark:text-white focus:outline-none focus:ring-0">
            <button type="button" @click="openNewProductModal()"
                    class="shrink-0 px-3.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold transition">
                + Add New
            </button>

            <!-- Search Results Dropdown -->
            <div x-show="catalogOpen && (filteredProducts().length > 0 || catalogSearch.trim().length > 0)"
                 style="display: none;"
                 class="absolute left-0 right-0 top-full mt-1.5 z-40 max-h-72 overflow-y-auto rounded-xl bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-700 shadow-2xl divide-y divide-neutral-100 dark:divide-neutral-800">
                <template x-for="(prod, pIdx) in filteredProducts()" :key="prod.id">
                    <button type="button"
                            @click="addProductToCart(prod)"
                            :class="catalogHighlight === pIdx ? 'bg-slate-100 dark:bg-neutral-800' : 'hover:bg-neutral-50 dark:hover:bg-neutral-800/80'"
                            class="w-full text-left px-4 py-2.5 transition flex items-center justify-between gap-4">
                        <div class="min-w-0">
                            <div class="text-xs font-semibold text-neutral-900 dark:text-white truncate">
                                <span class="font-mono text-neutral-500 mr-2" x-text="prod.item_code"></span>
                                <span x-text="prod.name"></span>
                            </div>
                            <div class="text-[11px] text-neutral-500 mt-0.5 truncate" x-text="prod.description"></div>
                        </div>
                        <div class="shrink-0 text-right">
                            <div class="text-xs font-mono font-bold text-neutral-900 dark:text-white" x-text="'LKR ' + parseFloat(prod.unit_price).toFixed(2)"></div>
                            <div class="text-[10px] uppercase text-neutral-400" x-text="prod.vat_category.replace('_', ' ')"></div>
                        </div>
                    </button>
                </template>
                <div x-show="filteredProducts().length === 0" class="px-4 py-3 text-xs text-neutral-500 flex items-center justify-between">
                    <span>No matching catalog products found.</span>
                    <button type="button" @click="openNewProductModal()" class="text-xs font-semibold text-emerald-600 dark:text-emerald-400 underline">+ Add New Product</button>
                </div>
            </div>
        </div>

        <!-- Cart Table (Expanded Viewport-Fit Workspace) -->
        <div class="flex-1 min-h-[200px] bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-xl overflow-hidden flex flex-col">
            <div class="flex-1 overflow-x-auto overflow-y-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="sticky top-0 z-10">
                        <tr class="bg-slate-900 text-white text-[10px] uppercase tracking-wider">
                            <th class="px-3 py-2.5 w-8">#</th>
                            <th class="px-3 py-2.5 w-24">Code</th>
                            <th class="px-3 py-2.5 min-w-[200px]">{{ __('app.description') }} *</th>
                            <th class="px-3 py-2.5 w-24">{{ __('app.quantity') }} *</th>
                            <th class="px-3 py-2.5 w-32">Rate (LKR) *</th>
                            <th class="px-3 py-2.5 w-28">{{ __('app.discount') }}</th>
                            <th class="px-3 py-2.5 w-52">
                                {{ __('app.vat_treatment') }}
                                <x-info-tip title="{{ __('app.vat_treatment') }}" text="Configured VAT rate applied to this line. Click 'VAT Rule / Supply Type' under Description for extra rule details." />
                            </th>
                            <th class="px-3 py-2.5 w-28 text-right">Amount (LKR)</th>
                            <th class="px-3 py-2.5 w-12 text-right"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-200 dark:divide-neutral-800">
                        <tr x-show="items.length === 0">
                            <td colspan="9" class="px-4 py-12 text-center text-xs text-neutral-400">
                                Cart is empty. Search catalog above or click <strong>+ Add New</strong> to add a product.
                            </td>
                        </tr>
                        <template x-for="(item, index) in items" :key="index">
                            <tr class="align-top transition"
                                :class="index % 2 === 1 ? 'bg-neutral-50 dark:bg-neutral-800/40' : 'bg-white dark:bg-neutral-900'">
                                <td class="px-3 py-3 font-mono text-neutral-500" x-text="index + 1"></td>
                                <td class="px-3 py-2.5 font-mono text-[11px] text-neutral-500">
                                    <span x-text="item.item_code || 'NEW'"></span>
                                    <input type="hidden" :name="`items[${index}][product_id]`" x-model="item.product_id">
                                    <input type="hidden" :name="`items[${index}][item_type]`" x-model="item.item_type">
                                    <input type="hidden" :name="`items[${index}][item_code]`" x-model="item.item_code">
                                    <input type="hidden" :name="`items[${index}][unit_of_measure]`" x-model="item.unit_of_measure">
                                    <template x-if="item.vat_category === 'standard'">
                                        <input type="hidden" :name="`items[${index}][vat_supply_type]`" x-model="item.vat_supply_type">
                                    </template>
                                </td>
                                <td class="px-3 py-2">
                                    <input type="text" :name="`items[${index}][description]`" x-model="item.description" required
                                           class="w-full px-2.5 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                                    <!-- Special compliance fields only when Zero-Rated / Exempt / Out of Scope -->
                                    <div x-show="item.vat_category === 'zero_rated' || item.vat_category === 'exempt' || item.vat_category === 'out_of_scope'"
                                         style="display: none;"
                                         class="mt-1.5 flex flex-wrap items-center gap-2.5 text-[11px]">
                                        <select :name="item.vat_category !== 'standard' ? `items[${index}][vat_supply_type]` : ''"
                                                x-model="item.vat_supply_type"
                                                class="px-2 py-1 text-[11px] rounded border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white max-w-xs">
                                            <template x-for="opt in supplyRulesForCategory(item.vat_category)" :key="opt.value">
                                                <option :value="opt.value" x-text="opt.label"></option>
                                            </template>
                                        </select>
                                        <label class="inline-flex items-center gap-1.5 text-neutral-700 dark:text-neutral-300">
                                            <input type="hidden" :name="`items[${index}][eligibility_confirmed]`" value="0">
                                            <input type="checkbox" :name="`items[${index}][eligibility_confirmed]`" value="1" x-model="item.eligibility_confirmed" class="rounded border-neutral-300 dark:border-neutral-700">
                                            <span>{{ __('app.tax_invoice_eligibility_confirmed') }}</span>
                                        </label>
                                        <label x-show="item.vat_category === 'exempt' || item.vat_category === 'out_of_scope'"
                                               class="inline-flex items-center gap-1.5 text-amber-700 dark:text-amber-300">
                                            <input type="hidden" :name="`items[${index}][is_integral_to_taxable_supply]`" value="0">
                                            <input type="checkbox" :name="`items[${index}][is_integral_to_taxable_supply]`" value="1" x-model="item.is_integral_to_taxable_supply" class="rounded border-neutral-300 dark:border-neutral-700">
                                            <span>{{ __('app.tax_invoice_integral_supply') }}</span>
                                        </label>
                                        <input x-show="(item.vat_category === 'exempt' || item.vat_category === 'out_of_scope') && item.is_integral_to_taxable_supply"
                                               type="text"
                                               :name="`items[${index}][integral_disclosure_reason]`"
                                               x-model="item.integral_disclosure_reason"
                                               placeholder="{{ __('app.tax_invoice_integral_reason') }}"
                                               class="w-full px-2 py-1 text-[11px] rounded border border-amber-300 dark:border-amber-800 bg-white dark:bg-neutral-950">
                                    </div>
                                </td>
                                <td class="px-3 py-2">
                                    <input type="number" step="0.0001" min="0.0001" :name="`items[${index}][quantity]`" x-model="item.quantity" required
                                           class="w-full px-2 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 font-mono">
                                    <div x-show="item.unit_of_measure" class="text-[10px] text-neutral-400 mt-0.5 font-mono" x-text="item.unit_of_measure"></div>
                                </td>
                                <td class="px-3 py-2">
                                    <input type="number" step="0.01" min="0" :name="`items[${index}][unit_price]`" x-model="item.unit_price" required
                                           class="w-full px-2 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 font-mono">
                                </td>
                                <td class="px-3 py-2">
                                    <input type="text" inputmode="decimal" placeholder="10 or 10%"
                                           :name="`items[${index}][discount_input]`" x-model="item.discount_input"
                                           class="w-full px-2 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 font-mono">
                                    <input type="hidden" :name="`items[${index}][discount_amount]`" :value="lineDiscountAmount(item).toFixed(2)">
                                    <div class="text-[10px] text-neutral-400 font-mono mt-0.5"
                                         x-show="isPercentDiscount(item) && lineDiscountAmount(item) > 0"
                                         x-text="'- LKR ' + lineDiscountAmount(item).toFixed(2)"></div>
                                    <div class="text-[10px] text-amber-600 dark:text-amber-400 mt-0.5"
                                         x-show="isDiscountCapped(item)">Capped at line max</div>
                                </td>
                                <td class="px-3 py-2">
                                    <select :name="`items[${index}][vat_category]`" x-model="item.vat_category"
                                            @change="onItemVatCategoryChange(item)"
                                            class="w-full px-2 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                                        @foreach($vatTreatments as $vt)
                                            <option value="{{ $vt['value'] }}">{{ $vt['label'] }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="px-3 py-3 text-right font-mono font-semibold text-neutral-900 dark:text-white">
                                    <div x-text="lineTotal(item).toFixed(2)"></div>
                                    <div class="text-[10px] text-neutral-400 font-normal" x-show="item.vat_category === 'standard'" x-text="'VAT ' + lineVat(item).toFixed(2)"></div>
                                </td>
                                <td class="px-3 py-2.5 text-right">
                                    <button type="button" @click="removeLine(index)"
                                            class="px-2 py-1 rounded text-xs text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/40">
                                        ×
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Bottom Notes & Totals Panel (Fixed to bottom of viewport on desktop) -->
        <div class="lg:fixed lg:bottom-0 lg:right-0 lg:left-0 lg:z-20 transition-all duration-200 bg-slate-50/95 dark:bg-neutral-950/95 backdrop-blur-sm border-t border-neutral-200 dark:border-neutral-800 shadow-[0_-4px_20px_rgba(0,0,0,0.06)]"
             :class="sidebarCollapsed ? 'lg:left-20' : 'lg:left-64'">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-2.5 grid grid-cols-1 lg:grid-cols-12 gap-3">
            <div class="lg:col-span-7 bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-xl p-3 space-y-2">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                    <div>
                        <label class="block text-[10px] font-semibold uppercase tracking-wider text-neutral-500 mb-1">{{ __('app.notes') }}</label>
                        <textarea name="notes" rows="2" class="w-full px-2.5 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">{{ old('notes', $invoice->notes ?? '') }}</textarea>
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold uppercase tracking-wider text-neutral-500 mb-1">{{ __('app.payment_instructions') }}</label>
                        <textarea name="payment_instructions" rows="2" class="w-full px-2.5 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">{{ old('payment_instructions', $invoice->payment_instructions ?? ($business->settings?->invoice_payment_instructions ?? '')) }}</textarea>
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold uppercase tracking-wider text-neutral-500 mb-1">{{ __('app.terms_and_conditions') }}</label>
                        <textarea name="terms" rows="2" class="w-full px-2.5 py-1.5 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">{{ old('terms', $invoice->terms ?? ($business->settings?->invoice_terms ?? '')) }}</textarea>
                    </div>
                </div>
                <div>
                    <label class="inline-flex items-center gap-2 text-xs text-neutral-700 dark:text-neutral-300 cursor-pointer">
                        <input type="hidden" name="show_bank_details" value="0">
                        <input type="checkbox" name="show_bank_details" value="1"
                               {{ old('show_bank_details', $invoice->show_bank_details ?? ($business->settings?->show_bank_details ?? false)) ? 'checked' : '' }}
                               class="rounded border-neutral-300 dark:border-neutral-700">
                        <span>{{ __('app.tax_invoice_include_bank_details') }}</span>
                    </label>
                </div>
            </div>

            <div class="lg:col-span-5 bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-xl p-3 flex flex-col justify-between space-y-1.5 text-xs">
                <div class="space-y-1.5">
                    <div class="flex justify-between">
                        <span class="text-neutral-500">{{ __('app.tax_invoice_subtotal') }}</span>
                        <span class="font-mono font-medium" x-text="'LKR ' + subtotalBeforeDiscount().toFixed(2)"></span>
                    </div>
                    <div class="flex justify-between" x-show="totalDiscount() > 0">
                        <span class="text-neutral-500">{{ __('app.discount') }}</span>
                        <span class="font-mono text-red-600 dark:text-red-400" x-text="'- LKR ' + totalDiscount().toFixed(2)"></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-neutral-500">{{ __('app.tax_invoice_net_total') }}</span>
                        <span class="font-mono font-medium" x-text="'LKR ' + totalNet().toFixed(2)"></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-neutral-500">{{ __('app.vat_amount') }}</span>
                        <span class="font-mono font-medium" x-text="'LKR ' + totalVat().toFixed(2)"></span>
                    </div>
                </div>
                <div class="pt-2">
                    <div class="px-4 py-2.5 rounded-lg bg-slate-900 text-white flex items-center justify-between text-sm font-bold">
                        <span>Total Payable (LKR)</span>
                        <span class="font-mono" x-text="'LKR ' + grandTotal().toFixed(2)"></span>
                    </div>
                    <div class="text-[10px] text-neutral-400 mt-1 text-right">{{ __('app.tax_invoice_server_recalc_note') }}</div>
                </div>
            </div>
            </div>
        </div>

        <!-- Popup Modal: Customer, Dates & Invoice Info -->
        <div x-show="infoModalOpen"
             x-transition.opacity
             style="display: none;"
             class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 backdrop-blur-sm p-4 overflow-y-auto">
            <div class="w-full max-w-3xl bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-2xl shadow-2xl overflow-hidden my-auto"
                 @click.stop>
                <div class="bg-slate-900 text-white px-6 py-4 flex items-center justify-between">
                    <div>
                        <h2 class="text-sm font-bold uppercase tracking-wider">Invoice &amp; Customer Information</h2>
                        <p class="text-[11px] text-neutral-400 mt-0.5">Confirm buyer details, dates, and VAT pricing mode before adding products to the cart.</p>
                    </div>
                    <button type="button" @click="infoModalOpen = false" class="text-neutral-400 hover:text-white text-lg leading-none">×</button>
                </div>

                <div class="p-6 space-y-5 max-h-[75vh] overflow-y-auto">
                    <div x-show="modalError" class="p-3 rounded-lg bg-red-50 dark:bg-red-950/50 border border-red-200 dark:border-red-900 text-xs text-red-700 dark:text-red-300" x-text="modalError"></div>

                    <!-- Invoice Metadata -->
                    <div class="space-y-3">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-neutral-500 border-b border-neutral-200 dark:border-neutral-800 pb-1.5">Invoice Dates &amp; Settings</h3>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.tax_invoice_date') }} *</label>
                                <input type="date" name="invoice_date" x-model="invoiceDate" required
                                       class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">
                                    {{ __('app.tax_invoice_supply_date') }} *
                                    <x-info-tip title="{{ __('app.tax_invoice_supply_date') }}" text="The actual date goods were delivered or services were performed. Determines which Sri Lankan VAT rate/rule applies." />
                                </label>
                                <input type="date" name="supply_date" x-model="supplyDate" required
                                       class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.tax_invoice_due_date') }}</label>
                                <input type="date" name="due_date" x-model="dueDate"
                                       class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">
                                    {{ __('app.tax_invoice_pricing_mode') }} *
                                    <x-info-tip title="{{ __('app.tax_invoice_pricing_mode') }}" text="VAT Exclusive adds VAT on top of your unit price. VAT Inclusive extracts VAT from the unit price you enter." />
                                </label>
                                <select name="pricing_mode" x-model="pricingMode"
                                        class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                                    <option value="exclusive">{{ __('app.tax_invoice_vat_exclusive') }}</option>
                                    <option value="inclusive">{{ __('app.tax_invoice_vat_inclusive') }}</option>
                                </select>
                            </div>
                            <div x-data="{
                                     ptOpen: false,
                                     stdTerms: [
                                         'Due on Receipt',
                                         'Cash on Delivery',
                                         'Net 7 Days',
                                         'Net 14 Days',
                                         'Net 15 Days',
                                         'Net 30 Days',
                                         'Net 45 Days',
                                         'Net 60 Days',
                                         '50% Advance, 50% on Delivery'
                                     ],
                                     filteredTerms() {
                                         const q = (paymentTerms || '').trim().toLowerCase();
                                         if (!q) return this.stdTerms;
                                         return this.stdTerms.filter(t => t.toLowerCase().includes(q));
                                     },
                                     pickTerm(term) {
                                         paymentTerms = term;
                                         this.ptOpen = false;
                                     }
                                 }"
                                 @click.away="ptOpen = false"
                                 class="space-y-1.5">
                                <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.tax_invoice_payment_terms') }}</label>
                                <input type="text"
                                       name="payment_terms"
                                       x-model="paymentTerms"
                                       @focus="ptOpen = true"
                                       @input="ptOpen = true"
                                       placeholder="Select or type custom term..."
                                       autocomplete="off"
                                       class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                                <div x-show="ptOpen && filteredTerms().length > 0"
                                     style="display: none;"
                                     class="max-h-32 overflow-y-auto rounded-lg bg-white dark:bg-neutral-950 border border-neutral-200 dark:border-neutral-700 shadow-sm divide-y divide-neutral-100 dark:divide-neutral-800">
                                    <template x-for="term in filteredTerms()" :key="term">
                                        <button type="button"
                                                @click="pickTerm(term)"
                                                class="w-full text-left px-2.5 py-1.5 text-xs text-neutral-800 dark:text-neutral-200 hover:bg-neutral-100 dark:hover:bg-neutral-800 transition"
                                                x-text="term"></button>
                                    </template>
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.invoice_language') }} *</label>
                                <select name="invoice_locale" x-model="invoiceLocale"
                                        class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                                    <option value="en">English</option>
                                    <option value="si">සිංහල (Sinhala)</option>
                                    <option value="ta">தமிழ் (Tamil)</option>
                                </select>
                            </div>
                        </div>
                        <input type="hidden" name="branch_code" x-model="branchCode">
                    </div>

                    <!-- Customer Details (Search Bar + Add New Button -> Expand Fields) -->
                    <div class="space-y-3">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-neutral-500 border-b border-neutral-200 dark:border-neutral-800 pb-1.5">{{ __('app.customer') }}</h3>

                        <input type="hidden" name="customer_id" x-model="customerId">

                        <div @click.away="customerDropdownOpen = false" class="space-y-2">
                            <div class="flex items-center gap-2">
                                <input type="text"
                                       x-model="customerSearch"
                                       @focus="customerDropdownOpen = true"
                                       @input="customerDropdownOpen = true"
                                       placeholder="Search customer by name, code, TIN, or phone..."
                                       class="flex-1 px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">

                                <button type="button" @click="startNewManualCustomer()"
                                        class="shrink-0 px-3.5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold transition">
                                    + Add New
                                </button>
                            </div>

                            <!-- Dedicated Scrollable Search Results Box (in-flow so never clipped) -->
                            <div x-show="customerDropdownOpen"
                                 style="display: none;"
                                 class="max-h-48 overflow-y-auto rounded-xl bg-white dark:bg-neutral-950 border border-neutral-200 dark:border-neutral-700 shadow-lg divide-y divide-neutral-100 dark:divide-neutral-800">
                                <template x-for="cust in filteredCustomers()" :key="cust.id">
                                    <button type="button"
                                            @click="pickCustomer(cust)"
                                            class="w-full text-left px-3 py-2.5 hover:bg-neutral-50 dark:hover:bg-neutral-800 transition flex items-center justify-between gap-2">
                                        <div class="min-w-0">
                                            <div class="text-xs font-semibold text-neutral-900 dark:text-white truncate" x-text="cust.customer_name"></div>
                                            <div class="text-[11px] text-neutral-500 truncate">
                                                <span x-show="cust.customer_code" x-text="cust.customer_code"></span>
                                                <span x-show="cust.customer_tin" x-text="' · TIN: ' + cust.customer_tin"></span>
                                                <span x-show="cust.customer_phone" x-text="' · ' + cust.customer_phone"></span>
                                            </div>
                                        </div>
                                        <span x-show="cust.customer_is_vat_registered" class="shrink-0 px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-100 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-300">VAT</span>
                                    </button>
                                </template>
                                <div x-show="filteredCustomers().length === 0" class="px-3 py-3 text-xs text-neutral-500 flex items-center justify-between">
                                    <span>No matching customers found.</span>
                                    <button type="button" @click="startNewManualCustomer()" class="text-xs font-semibold text-neutral-900 dark:text-white underline">+ Add New</button>
                                </div>
                            </div>
                        </div>

                        <!-- Selected Existing Customer Summary -->
                        <div x-show="customerId && !showManualCustomerFields"
                             style="display: none;"
                             class="p-3 rounded-xl bg-neutral-50 dark:bg-neutral-950 border border-neutral-200 dark:border-neutral-800 flex items-center justify-between gap-3 text-xs">
                            <div class="space-y-0.5">
                                <div class="font-bold text-neutral-900 dark:text-white" x-text="customerName"></div>
                                <div class="text-[11px] text-neutral-500">
                                    <span x-show="customerTin" x-text="'TIN: ' + customerTin"></span>
                                    <span x-show="customerIsVat && customerVatNumber" x-text="' · VAT: ' + customerVatNumber"></span>
                                    <span x-show="customerBillingAddress" x-text="' · ' + customerBillingAddress"></span>
                                </div>
                            </div>
                            <button type="button" @click="showManualCustomerFields = true" class="text-[11px] font-semibold text-neutral-700 dark:text-neutral-300 underline shrink-0">
                                Edit
                            </button>
                        </div>

                        <!-- Manual / Add New Customer Fields -->
                        <div x-show="showManualCustomerFields"
                             x-transition
                             style="display: none;"
                             class="p-4 rounded-xl bg-neutral-50 dark:bg-neutral-950/60 border border-neutral-200 dark:border-neutral-800 space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="text-[11px] text-emerald-700 dark:text-emerald-400 font-medium" x-show="!customerId">
                                    New customer details will be automatically saved to your Customers directory.
                                </span>
                                <span class="text-[11px] text-neutral-500" x-show="customerId">Editing customer snapshot for this invoice</span>
                                <button type="button" @click="showManualCustomerFields = false" x-show="customerId" class="text-[11px] text-neutral-500 underline">Hide</button>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div>
                                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.customer_type') }}</label>
                                    <select name="customer_type" x-model="customerType"
                                            class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                                        <option value="business">{{ __('app.customer_type_business') }}</option>
                                        <option value="individual">{{ __('app.customer_type_individual') }}</option>
                                    </select>
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.name') }} *</label>
                                    <input type="text" name="customer_name" x-model="customerName"
                                           class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">
                                        {{ __('app.tin') }}
                                        <x-info-tip title="Taxpayer Identification Number (TIN)" text="Buyer's 9-digit IRD TIN. Separate from VAT Registration Number." />
                                    </label>
                                    <input type="text" name="customer_tin" x-model="customerTin"
                                           class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white font-mono">
                                </div>
                                <div class="flex items-center pt-5">
                                    <label class="inline-flex items-center gap-2 text-xs text-neutral-700 dark:text-neutral-300 cursor-pointer">
                                        <input type="hidden" name="customer_is_vat_registered" value="0">
                                        <input type="checkbox" name="customer_is_vat_registered" value="1" x-model="customerIsVat"
                                               @change="if (!customerIsVat) customerVatNumber = ''"
                                               class="rounded border-neutral-300 dark:border-neutral-700">
                                        <span>{{ __('app.vat_registered') }}</span>
                                    </label>
                                    <x-info-tip title="{{ __('app.vat_registered') }}" text="Tick if the buyer is VAT-registered with the IRD. Untick for non-VAT or individual buyers." />
                                </div>
                                <div x-show="customerIsVat" x-transition>
                                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">
                                        {{ __('app.vat_number') }}
                                        <x-info-tip title="{{ __('app.vat_number') }}" text="Buyer's IRD VAT Registration Number (optional unless applicable)." />
                                    </label>
                                    <input type="text" name="customer_vat_number" x-model="customerVatNumber"
                                           class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white font-mono">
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
                                <div>
                                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.contact_person') }}</label>
                                    <input type="text" name="customer_contact_person" x-model="customerContactPerson"
                                           class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="block text-xs font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.shipping_address') }}</label>
                                    <input type="text" name="customer_shipping_address" x-model="customerShippingAddress"
                                           class="w-full px-3 py-2 text-xs rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                                </div>
                            </div>
                        </div>
                        <input type="hidden" name="customer_code" x-model="customerCode">
                    </div>
                </div>

                <div class="px-6 py-4 bg-neutral-50 dark:bg-neutral-950 border-t border-neutral-200 dark:border-neutral-800 flex items-center justify-end gap-3">
                    <button type="button" @click="infoModalOpen = false"
                            class="px-4 py-2 rounded-lg border border-neutral-300 dark:border-neutral-700 text-xs font-medium text-neutral-700 dark:text-neutral-300">
                        Close
                    </button>
                    <button type="button" @click="confirmInfoModal()"
                            class="px-5 py-2 rounded-lg bg-slate-900 hover:bg-slate-800 text-white dark:bg-white dark:text-neutral-900 text-xs font-bold transition">
                        Confirm &amp; Continue to Cart →
                    </button>
                </div>
            </div>
        </div>

        <!-- Popup Modal: Add New Product to Inventory & Cart -->
        <div x-show="newProductModalOpen"
             x-transition.opacity
             style="display: none;"
             class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 backdrop-blur-sm p-4 overflow-y-auto">
            <div class="w-full max-w-2xl bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-2xl shadow-2xl overflow-hidden my-auto"
                 @click.stop>
                <div class="bg-slate-900 text-white px-6 py-4 flex items-center justify-between">
                    <div>
                        <h2 class="text-sm font-bold uppercase tracking-wider">Add New Product / Service</h2>
                        <p class="text-[11px] text-neutral-300 mt-0.5">Saves to your company inventory for future invoices and adds it to this cart.</p>
                    </div>
                    <button type="button" @click="newProductModalOpen = false" class="text-neutral-300 hover:text-white text-lg leading-none">×</button>
                </div>

                <div class="p-6 space-y-4 max-h-[75vh] overflow-y-auto text-xs">
                    <div x-show="newProdError" class="p-3 rounded-lg bg-red-50 dark:bg-red-950/50 border border-red-200 dark:border-red-900 text-xs text-red-700 dark:text-red-300" x-text="newProdError"></div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.item_type') }} *</label>
                            <select x-model="newProd.item_type" class="w-full px-3 py-2 rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                                <option value="product">{{ __('app.item_type_product') }}</option>
                                <option value="service">{{ __('app.item_type_service') }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.product_code') }}</label>
                            <input type="text" x-model="newProd.code" placeholder="Auto (PRD-0001)"
                                   class="w-full px-3 py-2 rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white font-mono">
                        </div>
                        <div @click.away="catDropdownOpen = false">
                            <label class="block font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.product_category') }}</label>
                            <input type="text"
                                   x-model="catSearch"
                                   @focus="catDropdownOpen = true; catHighlight = 0"
                                   @input="catDropdownOpen = true; catHighlight = 0; newProd.category_id = ''"
                                   @keydown.arrow-down.prevent="moveCategoryHighlight(1)"
                                   @keydown.arrow-up.prevent="moveCategoryHighlight(-1)"
                                   @keydown.enter.prevent="confirmHighlightedCategory()"
                                   placeholder="Search or type new category..."
                                   autocomplete="off"
                                   class="w-full px-3 py-2 rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                            <div x-show="catDropdownOpen && (filteredCategories().length > 0 || (!hasExactCategoryMatch() && catSearch.trim() !== ''))"
                                 style="display: none;"
                                 class="mt-1 max-h-36 overflow-y-auto rounded-lg bg-white dark:bg-neutral-950 border border-neutral-200 dark:border-neutral-700 shadow-lg divide-y divide-neutral-100 dark:divide-neutral-800">
                                <template x-for="(cat, idx) in filteredCategories()" :key="cat.id">
                                    <button type="button"
                                            @click="pickCategory(cat)"
                                            :class="catHighlight === idx ? 'bg-slate-900 text-white' : 'text-neutral-800 dark:text-neutral-200 hover:bg-neutral-100 dark:hover:bg-neutral-800'"
                                            class="w-full text-left px-3 py-1.5 text-xs transition"
                                            x-text="cat.name"></button>
                                </template>
                                <button type="button"
                                        x-show="!hasExactCategoryMatch() && catSearch.trim() !== ''"
                                        @click="createAndPickCategory()"
                                        :class="catHighlight === filteredCategories().length ? 'bg-emerald-600 text-white' : 'text-emerald-700 dark:text-emerald-400 hover:bg-emerald-50 dark:hover:bg-emerald-950/40'"
                                        class="w-full text-left px-3 py-1.5 text-xs font-semibold transition">
                                    <span x-show="!catCreating" x-text="'+ Create &quot;' + catSearch.trim() + '&quot;'"></span>
                                    <span x-show="catCreating">Creating...</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="sm:col-span-2">
                            <label class="block font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.product_name') }} *</label>
                            <input type="text" x-ref="newProdNameInput" x-model="newProd.name" placeholder="e.g. POS Software License"
                                   class="w-full px-3 py-2 rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                        </div>
                        <div>
                            <label class="block font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.unit_of_measure') }} *</label>
                            <input type="text" x-model="newProd.unit_of_measure" placeholder="pcs, kg, hrs"
                                   class="w-full px-3 py-2 rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.selling_price') }} (LKR) *</label>
                            <input type="number" step="0.01" min="0" placeholder="0.00" x-model="newProd.selling_price"
                                   class="w-full px-3 py-2 rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white font-mono">
                        </div>
                        <div>
                            <label class="block font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.vat_classification') }} *</label>
                            <select x-model="newProd.vat_rule_id" class="w-full px-3 py-2 rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white">
                                @foreach($sortedVatRules as $rule)
                                    @php
                                        $valPrefix = $rule->category === 'standard'
                                            ? number_format((float) $rule->rate, 2) . '%'
                                            : ($rule->category === 'zero_rated' ? '0.00%' : ucfirst(str_replace('_', ' ', $rule->category)));
                                    @endphp
                                    <option value="{{ $rule->id }}">
                                        {{ $valPrefix }} — {{ $rule->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <!-- Cart-only fields (not saved to inventory) -->
                    <div class="pt-3 border-t border-neutral-200 dark:border-neutral-800">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-neutral-500 mb-2">Invoice Cart Quantities (For This Invoice Only)</div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.quantity') }} *</label>
                                <input type="number" step="0.0001" min="0.0001" x-model="newProd.cart_qty"
                                       class="w-full px-3 py-2 rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white font-mono">
                            </div>
                            <div>
                                <label class="block font-medium text-neutral-700 dark:text-neutral-300 mb-1">{{ __('app.discount') }} (LKR or %)</label>
                                <input type="text" inputmode="decimal" placeholder="10 or 10%" x-model="newProd.cart_discount"
                                       class="w-full px-3 py-2 rounded-lg border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-950 text-neutral-900 dark:text-white font-mono">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="px-6 py-4 bg-neutral-50 dark:bg-neutral-950 border-t border-neutral-200 dark:border-neutral-800 flex items-center justify-end gap-3">
                    <button type="button" @click="newProductModalOpen = false"
                            class="px-4 py-2 rounded-lg border border-neutral-300 dark:border-neutral-700 text-xs font-medium text-neutral-700 dark:text-neutral-300">
                        Cancel
                    </button>
                    <button type="button" @click="saveNewProductAndAddToCart()" :disabled="newProdSaving"
                            class="px-5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold transition disabled:opacity-60">
                        <span x-show="!newProdSaving">Save to Inventory &amp; Add to Cart</span>
                        <span x-show="newProdSaving">Saving...</span>
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection
