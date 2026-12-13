<div class="space-y-6" x-data="{
        isVat: {{ old('is_vat_registered', $customer->is_vat_registered ?? false) ? 'true' : 'false' }},
        hasShipping: {{ old('has_shipping_address', $customer->has_shipping_address ?? false) ? 'true' : 'false' }},
        submitting: false
     }">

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

    <!-- Basic & Tax Info -->
    <div class="bg-neutral-900/80 border border-neutral-800 rounded-xl p-6 space-y-5">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.customer_type') }} *</label>
                <select name="customer_type" required class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
                    <option value="business" {{ old('customer_type', $customer->customer_type ?? 'business') === 'business' ? 'selected' : '' }}>{{ __('app.customer_type_business') }}</option>
                    <option value="individual" {{ old('customer_type', $customer->customer_type ?? 'business') === 'individual' ? 'selected' : '' }}>{{ __('app.customer_type_individual') }}</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.customer_code') }} *</label>
                <input type="text" name="customer_code" value="{{ old('customer_code', $customer->customer_code ?? '') }}" required
                       placeholder="e.g. CUST-001"
                       class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs font-mono">
            </div>
            <div>
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.contact_person') }}</label>
                <input type="text" name="contact_person" value="{{ old('contact_person', $customer->contact_person ?? '') }}"
                       class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="sm:col-span-2">
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.business_name') }} *</label>
                <input type="text" name="name" value="{{ old('name', $customer->name ?? '') }}" required
                       class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
            </div>
            <div>
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.tin') }}</label>
                <input type="text" name="tin" value="{{ old('tin', $customer->tin ?? '') }}" placeholder="9 digits"
                       class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs font-mono">
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-center pt-1">
            <div>
                <label class="flex items-center space-x-2 text-xs text-neutral-200 font-semibold cursor-pointer">
                    <input type="checkbox" name="is_vat_registered" value="1" x-model="isVat"
                           class="rounded bg-neutral-950 border-neutral-800 text-white">
                    <span>{{ __('app.is_vat_registered') }}</span>
                </label>
            </div>
            <div x-show="isVat">
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.vat_number') }} *</label>
                <input type="text" name="vat_number" value="{{ old('vat_number', $customer->vat_number ?? '') }}"
                       class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs font-mono">
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2 border-t border-neutral-800/80">
            <div>
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.phone') }}</label>
                <input type="text" name="phone" value="{{ old('phone', $customer->phone ?? '') }}"
                       class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
            </div>
            <div>
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.email') }}</label>
                <input type="email" name="email" value="{{ old('email', $customer->email ?? '') }}"
                       class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
            </div>
        </div>
    </div>

    <!-- Billing & Shipping Address -->
    <div class="bg-neutral-900/80 border border-neutral-800 rounded-xl p-6 space-y-5">
        <h3 class="text-xs font-semibold uppercase tracking-wider text-white border-b border-neutral-800 pb-2">{{ __('app.billing_address') }}</h3>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.address') }}</label>
                <input type="text" name="billing_address_line1" value="{{ old('billing_address_line1', $customer->billing_address_line1 ?? '') }}"
                       class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
            </div>
            <div>
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.address_line2') }}</label>
                <input type="text" name="billing_address_line2" value="{{ old('billing_address_line2', $customer->billing_address_line2 ?? '') }}"
                       class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.city') }}</label>
                <input type="text" name="city" value="{{ old('city', $customer->city ?? '') }}"
                       class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
            </div>
            <div>
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.district') }}</label>
                <input type="text" name="district" value="{{ old('district', $customer->district ?? '') }}"
                       class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
            </div>
            <div>
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.country') }} *</label>
                <input type="text" name="country" value="{{ old('country', $customer->country ?? 'LK') }}" required maxlength="10"
                       class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs font-mono">
            </div>
        </div>

        <div class="pt-2 border-t border-neutral-800/80">
            <label class="flex items-center space-x-2 text-xs text-neutral-200 font-semibold cursor-pointer">
                <input type="checkbox" name="has_shipping_address" value="1" x-model="hasShipping"
                       class="rounded bg-neutral-950 border-neutral-800 text-white">
                <span>{{ __('app.has_shipping_address') }}</span>
            </label>
        </div>

        <div x-show="hasShipping" class="space-y-4 pt-2" style="display: none;">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.shipping_address') }} 1</label>
                    <input type="text" name="shipping_address_line1" value="{{ old('shipping_address_line1', $customer->shipping_address_line1 ?? '') }}"
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.shipping_address') }} 2</label>
                    <input type="text" name="shipping_address_line2" value="{{ old('shipping_address_line2', $customer->shipping_address_line2 ?? '') }}"
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.city') }}</label>
                    <input type="text" name="shipping_city" value="{{ old('shipping_city', $customer->shipping_city ?? '') }}"
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.district') }}</label>
                    <input type="text" name="shipping_district" value="{{ old('shipping_district', $customer->shipping_district ?? '') }}"
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.country') }}</label>
                    <input type="text" name="shipping_country" value="{{ old('shipping_country', $customer->shipping_country ?? 'LK') }}" maxlength="10"
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs font-mono">
                </div>
            </div>
        </div>

        <div>
            <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.notes') }}</label>
            <textarea name="notes" rows="2" class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs">{{ old('notes', $customer->notes ?? '') }}</textarea>
        </div>
    </div>

    <div class="flex items-center justify-end space-x-3">
        <a href="{{ route('app.customers.index') }}" class="px-5 py-2.5 rounded-lg bg-neutral-900 border border-neutral-800 text-neutral-300 hover:text-white text-xs font-medium">
            {{ __('app.cancel') }}
        </a>
        <button type="submit" class="px-6 py-2.5 rounded-lg bg-white text-neutral-950 font-bold text-xs hover:bg-neutral-200 transition shadow-md">
            {{ __('app.save') }}
        </button>
    </div>
</div>
