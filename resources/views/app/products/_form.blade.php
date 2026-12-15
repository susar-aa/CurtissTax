<div class="space-y-6">
    @if ($errors->any())
        <div class="p-4 rounded-xl bg-red-950/70 border border-red-800 text-red-300 text-xs space-y-1">
            @foreach ($errors->all() as $error)
                <div class="flex items-center space-x-2">
                    <i data-lucide="alert-circle" class="w-4 h-4 flex-shrink-0"></i>
                    <span>{{ $error }}</span>
                </div>
            @endforeach
        </div>
    @endif

    <div class="bg-neutral-900/80 border border-neutral-800 rounded-xl p-6 space-y-5">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.item_type') }} *</label>
                <select name="item_type" required class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
                    <option value="product" {{ old('item_type', $product->item_type ?? 'product') === 'product' ? 'selected' : '' }}>{{ __('app.item_type_product') }}</option>
                    <option value="service" {{ old('item_type', $product->item_type ?? 'product') === 'service' ? 'selected' : '' }}>{{ __('app.item_type_service') }}</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">
                    {{ __('app.product_code') }} *
                    <x-info-tip title="{{ __('app.product_code') }}" text="Unique SKU or service code within your business (e.g. PRD-001, SRV-10)." />
                </label>
                <input type="text" name="code" value="{{ old('code', $product->code ?? '') }}" required placeholder="e.g. PRD-001"
                       class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs font-mono">
            </div>
            <div>
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.product_category') }}</label>
                <select name="category_id" class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
                    <option value="">Uncategorized</option>
                    @foreach($categories as $cat)
                        <option value="{{ $cat->id }}" {{ (int) old('category_id', $product->category_id ?? 0) === $cat->id ? 'selected' : '' }}>
                            {{ $cat->name }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="sm:col-span-2">
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.product_name') }} *</label>
                <input type="text" name="name" value="{{ old('name', $product->name ?? '') }}" required
                       class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
            </div>
            <div>
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.unit_of_measure') }} *</label>
                <input type="text" name="unit_of_measure" value="{{ old('unit_of_measure', $product->unit_of_measure ?? 'pcs') }}" required
                       placeholder="pcs, kg, hrs"
                       class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.selling_price') }} *</label>
                <input type="number" step="0.01" min="0" name="selling_price" value="{{ old('selling_price', $product->selling_price ?? '0.00') }}" required
                       class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs font-mono">
            </div>
            <div>
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">
                    {{ __('app.vat_classification') }} *
                    <x-info-tip title="{{ __('app.vat_classification') }}" text="Default Sri Lankan VAT treatment for this product or service. Standard Rated applies ordinary VAT; Zero-Rated is 0% (exports); Exempt & Out of Scope carry no VAT." />
                </label>
                @php
                    $sortedVatRules = $vatRules->sortBy(fn ($r) => match ($r->category) {
                        'standard' => 1,
                        'zero_rated' => 2,
                        'exempt' => 3,
                        'out_of_scope' => 4,
                        default => 5,
                    })->values();
                    $defaultVatRuleId = $sortedVatRules->firstWhere('category', 'standard')?->id ?? ($sortedVatRules->first()?->id ?? '');

                    $vatRuleOptions = $sortedVatRules->map(function ($rule) {
                        $badge = match ($rule->category) {
                            'standard' => number_format((float) $rule->rate, 2) . '%',
                            'zero_rated' => '0.00%',
                            'exempt' => 'Exempt',
                            'out_of_scope' => 'Out of Scope',
                            default => $rule->category,
                        };
                        $desc = $rule->description ?: ($rule->qualifying_conditions ?: match ($rule->category) {
                            'standard' => 'General taxable goods and services supplied in Sri Lanka.',
                            'zero_rated' => 'Direct exports and qualifying international services taxed at 0%.',
                            'exempt' => 'Goods and services exempt under the First Schedule of the VAT Act.',
                            'out_of_scope' => 'Transactions outside the scope of the Sri Lankan VAT Act.',
                            default => '',
                        });
                        return [
                            'value' => (string) $rule->id,
                            'label' => $badge . ' — ' . $rule->name,
                            'description' => $desc,
                            'badge' => $badge,
                        ];
                    })->values()->all();
                @endphp
                <x-ui-select
                    name="vat_rule_id"
                    :options="$vatRuleOptions"
                    :selected="old('vat_rule_id', $product->vat_rule_id ?? $defaultVatRuleId)"
                    placeholder="Select VAT classification"
                    :required="true" />
            </div>
        </div>
    </div>

    <div class="flex items-center justify-end space-x-3">
        <a href="{{ route('app.products.index') }}" class="px-5 py-2.5 rounded-lg bg-neutral-900 border border-neutral-800 text-neutral-300 hover:text-white text-xs font-medium">
            {{ __('app.cancel') }}
        </a>
        <button type="submit" class="px-6 py-2.5 rounded-lg bg-white text-neutral-950 font-bold text-xs hover:bg-neutral-200 transition shadow-md">
            {{ __('app.save') }}
        </button>
    </div>
</div>
