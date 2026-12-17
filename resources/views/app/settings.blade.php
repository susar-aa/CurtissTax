@extends('layouts.app')

@section('title', __('app.nav_business_settings') . ' – ' . __('app.brand'))

@section('breadcrumbs')
    <x-app-breadcrumbs :items="[['label' => __('app.nav_business_settings')]]" />
@endsection

@section('content')
<div class="space-y-6 max-w-5xl"
     x-data="{
         tab: 'profile',
         prefix: @js(old('invoice_prefix', $settings->invoice_prefix ?? 'INV-')),
         nextNum: {{ (int) old('invoice_next_number', $settings->invoice_next_number ?? 1001) }},
         padding: {{ (int) old('invoice_number_padding', $settings->invoice_number_padding ?? 4) }},
         isVat: {{ old('is_vat_registered', $business->is_vat_registered) ? 'true' : 'false' }},
         formattedPreview() {
             const n = Math.max(1, parseInt(this.nextNum || 1, 10));
             const p = Math.max(1, Math.min(8, parseInt(this.padding || 4, 10)));
             return (this.prefix || 'INV-') + String(n).padStart(p, '0');
         }
     }">

    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-neutral-800 pb-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-white">{{ __('app.nav_business_settings') }}</h1>
            <p class="text-xs text-neutral-400 mt-1">{{ __('app.settings_subtitle') }}</p>
        </div>
    </div>

    @if(!$canManage)
        <div class="p-4 rounded-xl bg-neutral-900 border border-neutral-700 text-neutral-300 text-xs flex items-center space-x-2.5">
            <i data-lucide="lock" class="w-4 h-4 text-neutral-400 flex-shrink-0"></i>
            <span>{{ __('app.settings_read_only_notice') }}</span>
        </div>
    @endif

    @if ($errors->any())
        <div class="p-4 rounded-xl bg-red-950/70 border border-red-800 text-red-300 text-xs space-y-1.5">
            @foreach ($errors->all() as $error)
                <div class="flex items-center space-x-2">
                    <i data-lucide="alert-circle" class="w-4 h-4 flex-shrink-0"></i>
                    <span>{{ $error }}</span>
                </div>
            @endforeach
        </div>
    @endif

    <!-- Settings Navigation Tabs -->
    <div class="flex flex-wrap gap-2 border-b border-neutral-800 pb-3">
        <button type="button"
                @click="tab = 'profile'"
                :class="tab === 'profile' ? 'bg-white text-neutral-950 font-semibold' : 'bg-neutral-900 text-neutral-400 hover:text-white border border-neutral-800'"
                class="px-4 py-2 rounded-lg text-xs transition inline-flex items-center space-x-2">
            <i data-lucide="building" class="w-3.5 h-3.5"></i>
            <span>{{ __('app.settings_tab_profile') }}</span>
        </button>

        <button type="button"
                @click="tab = 'config'"
                :class="tab === 'config' ? 'bg-white text-neutral-950 font-semibold' : 'bg-neutral-900 text-neutral-400 hover:text-white border border-neutral-800'"
                class="px-4 py-2 rounded-lg text-xs transition inline-flex items-center space-x-2">
            <i data-lucide="settings" class="w-3.5 h-3.5"></i>
            <span>{{ __('app.settings_tab_config') }}</span>
        </button>

        <button type="button"
                @click="tab = 'invoicing'"
                :class="tab === 'invoicing' ? 'bg-white text-neutral-950 font-semibold' : 'bg-neutral-900 text-neutral-400 hover:text-white border border-neutral-800'"
                class="px-4 py-2 rounded-lg text-xs transition inline-flex items-center space-x-2">
            <i data-lucide="hash" class="w-3.5 h-3.5"></i>
            <span>{{ __('app.settings_tab_invoicing') }}</span>
        </button>

        <button type="button"
                @click="tab = 'banking'"
                :class="tab === 'banking' ? 'bg-white text-neutral-950 font-semibold' : 'bg-neutral-900 text-neutral-400 hover:text-white border border-neutral-800'"
                class="px-4 py-2 rounded-lg text-xs transition inline-flex items-center space-x-2">
            <i data-lucide="landmark" class="w-3.5 h-3.5"></i>
            <span>{{ __('app.settings_tab_banking') }}</span>
        </button>
    </div>

    <form action="{{ route('app.settings.update') }}" method="POST" enctype="multipart/form-data" class="space-y-6">
        @csrf

        <!-- Tab 1: Business Profile -->
        <div x-show="tab === 'profile'" class="bg-neutral-900/80 border border-neutral-800 rounded-xl p-6 space-y-6">
            <h2 class="text-sm font-semibold uppercase tracking-wider text-white border-b border-neutral-800 pb-3 flex items-center space-x-2">
                <i data-lucide="building" class="w-4 h-4 text-neutral-400"></i>
                <span>{{ __('app.settings_tab_profile') }}</span>
            </h2>

            <!-- Business Logo Upload -->
            <div class="p-4 rounded-xl bg-neutral-950/70 border border-neutral-800 flex flex-col sm:flex-row sm:items-center gap-4 justify-between">
                <div class="flex items-center space-x-4">
                    @if(!empty($business->logo_path))
                        <img src="{{ route('app.settings.logo') }}"
                             alt="{{ $business->name }}"
                             class="w-14 h-14 rounded-xl object-cover border border-neutral-700 bg-neutral-900 flex-shrink-0">
                    @else
                        <div class="w-14 h-14 rounded-xl bg-neutral-900 border border-neutral-800 flex items-center justify-center text-neutral-400 font-bold text-lg flex-shrink-0">
                            {{ strtoupper(substr($business->name, 0, 1)) }}
                        </div>
                    @endif
                    <div class="space-y-1">
                        <label class="block text-xs font-semibold text-white">{{ __('app.business_logo') }}</label>
                        <p class="text-[11px] text-neutral-400">{{ __('app.business_logo_help') }}</p>
                        @if(!empty($business->logo_path) && $canManage)
                            <label class="inline-flex items-center space-x-1.5 text-[11px] text-red-400 cursor-pointer pt-1">
                                <input type="checkbox" name="remove_logo" value="1" class="rounded bg-neutral-900 border-neutral-700">
                                <span>{{ __('app.remove_logo') }}</span>
                            </label>
                        @endif
                    </div>
                </div>
                @if($canManage)
                    <input type="file"
                           name="logo"
                           accept=".png,.jpg,.jpeg,.webp"
                           class="text-xs text-neutral-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border file:border-neutral-700 file:text-xs file:font-medium file:bg-neutral-900 file:text-neutral-200 hover:file:bg-neutral-800">
                @endif
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.business_name') }} *</label>
                    <input type="text" name="name" value="{{ old('name', $business->name) }}" required @disabled(!$canManage)
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.legal_name') }}</label>
                    <input type="text" name="legal_name" value="{{ old('legal_name', $business->legal_name) }}" @disabled(!$canManage)
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.registration_number') }}</label>
                    <input type="text" name="registration_number" value="{{ old('registration_number', $business->registration_number) }}" @disabled(!$canManage)
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs font-mono focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60"
                           placeholder="PV 00123456">
                    <p class="text-[11px] text-neutral-500 mt-1">Letters, numbers, spaces, <code class="text-neutral-400">-</code>, <code class="text-neutral-400">/</code> (e.g. <span class="font-mono text-neutral-400">PV 00123456</span> or <span class="font-mono text-neutral-400">W/C 1234</span>)</p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.tin') }}</label>
                    <input type="text" name="tin" value="{{ old('tin', $business->tin) }}" @disabled(!$canManage)
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs font-mono focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60"
                           placeholder="100000000">
                    <p class="text-[11px] text-neutral-500 mt-1">9 digits (e.g. <span class="font-mono text-neutral-400">100000000</span>)</p>
                </div>
                <div x-show="isVat" x-transition>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">
                        {{ __('app.vat_number') }} <span x-show="isVat" class="text-emerald-400">*</span>
                        <x-info-tip title="{{ __('app.vat_number') }}" text="Your IRD VAT Registration Number (usually your 9-digit TIN + -7000). Required to issue statutory Tax Invoices." />
                    </label>
                    <input type="text" name="vat_number" value="{{ old('vat_number', $business->vat_number) }}" @disabled(!$canManage)
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs font-mono focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60"
                           placeholder="100000000-7000">
                    <p class="text-[11px] text-neutral-500 mt-1">6–30 chars, letters/numbers/<code class="text-neutral-400">-</code> (e.g. <span class="font-mono text-neutral-400">100000000-7000</span>)</p>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-1">
                <div>
                    <div class="flex items-center space-x-2">
                        <input type="checkbox" id="is_vat_registered" name="is_vat_registered" value="1"
                               x-model="isVat"
                               @disabled(!$canManage)
                               class="rounded bg-neutral-950 border-neutral-800 text-white focus:ring-neutral-700">
                        <label for="is_vat_registered" class="text-xs text-neutral-200 font-semibold cursor-pointer">
                            {{ __('app.is_vat_registered') }}
                        </label>
                        <x-info-tip title="{{ __('app.is_vat_registered') }}" text="Enable this only if your business is actively registered for VAT with the Sri Lanka Inland Revenue Department (IRD)." />
                    </div>
                    <p class="text-[11px] text-neutral-400 mt-1 pl-6">{{ __('app.vat_registered_help') }}</p>
                </div>
                <div x-show="isVat">
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">VAT Registration Effective Date</label>
                    <input type="date" name="vat_registered_at"
                           value="{{ old('vat_registered_at', $business->vat_registered_at?->format('Y-m-d')) }}"
                           @disabled(!$canManage)
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs font-mono focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60">
                    <p class="text-[11px] text-neutral-500 mt-1">Set your actual IRD VAT registration date (required if you issue tax invoices dated before today).</p>
                </div>
            </div>

            @if(isset($vatHistories) && $vatHistories->isNotEmpty())
                <div class="p-4 rounded-xl bg-neutral-950/70 border border-neutral-800 space-y-2">
                    <div class="text-xs font-semibold text-neutral-300">VAT Registration History</div>
                    <div class="divide-y divide-neutral-800/60 text-[11px]">
                        @foreach($vatHistories as $vh)
                            <div class="py-1.5 flex items-center justify-between text-neutral-400">
                                <span>
                                    <strong class="text-neutral-200">{{ $vh->is_vat_registered ? 'VAT Registered' : 'Non-VAT' }}</strong>
                                    @if($vh->effective_from) • Effective from <span class="font-mono text-neutral-200">{{ $vh->effective_from->format('Y-m-d') }}</span> @endif
                                    @if($vh->tin) • TIN: <span class="font-mono">{{ $vh->tin }}</span> @endif
                                    @if($vh->vat_number) • VAT: <span class="font-mono">{{ $vh->vat_number }}</span> @endif
                                    @if($vh->changed_by_name) • by {{ $vh->changed_by_name }} @endif
                                </span>
                                <span class="font-mono text-neutral-500">{{ $vh->created_at?->format('Y-m-d H:i') }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-2 border-t border-neutral-800/80">
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.phone') }}</label>
                    <input type="text" name="phone" value="{{ old('phone', $business->phone) }}" @disabled(!$canManage)
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.email') }}</label>
                    <input type="email" name="email" value="{{ old('email', $business->email) }}" @disabled(!$canManage)
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.website') }}</label>
                    <input type="url" name="website" value="{{ old('website', $business->website) }}" @disabled(!$canManage)
                           placeholder="https://"
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.address') }}</label>
                    <input type="text" name="address_line1" value="{{ old('address_line1', $business->address_line1) }}" @disabled(!$canManage)
                           placeholder="No. 100, Main Street"
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60">
                    <p class="text-[11px] text-neutral-500 mt-1">Required for issuing statutory Tax Invoices (e.g. <span class="text-neutral-400">No. 100, Main Street</span>)</p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.address_line2') }}</label>
                    <input type="text" name="address_line2" value="{{ old('address_line2', $business->address_line2) }}" @disabled(!$canManage)
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.city') }}</label>
                    <input type="text" name="city" value="{{ old('city', $business->city) }}" @disabled(!$canManage)
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.district') }}</label>
                    <input type="text" name="district" value="{{ old('district', $business->district) }}" @disabled(!$canManage)
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.postal_code') }}</label>
                    <input type="text" name="postal_code" value="{{ old('postal_code', $business->postal_code) }}" @disabled(!$canManage)
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60">
                </div>
            </div>
        </div>

        <!-- Tab 2: Business Configuration -->
        <div x-show="tab === 'config'" class="bg-neutral-900/80 border border-neutral-800 rounded-xl p-6 space-y-6" style="display: none;">
            <h2 class="text-sm font-semibold uppercase tracking-wider text-white border-b border-neutral-800 pb-3 flex items-center space-x-2">
                <i data-lucide="settings" class="w-4 h-4 text-neutral-400"></i>
                <span>{{ __('app.settings_tab_config') }}</span>
            </h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.default_app_language') }} *</label>
                    <select name="default_app_locale" @disabled(!$canManage)
                            class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs focus:ring-2 focus:ring-neutral-700 focus:outline-none">
                        <option value="en" {{ old('default_app_locale', $settings->default_app_locale ?? 'en') === 'en' ? 'selected' : '' }}>English</option>
                        <option value="si" {{ old('default_app_locale', $settings->default_app_locale ?? 'en') === 'si' ? 'selected' : '' }}>සිංහල (Sinhala)</option>
                        <option value="ta" {{ old('default_app_locale', $settings->default_app_locale ?? 'en') === 'ta' ? 'selected' : '' }}>தமிழ் (Tamil)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.invoice_language') }} *</label>
                    <select name="invoice_locale" @disabled(!$canManage)
                            class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs focus:ring-2 focus:ring-neutral-700 focus:outline-none">
                        <option value="en" {{ old('invoice_locale', $settings->invoice_locale) === 'en' ? 'selected' : '' }}>English</option>
                        <option value="si" {{ old('invoice_locale', $settings->invoice_locale) === 'si' ? 'selected' : '' }}>සිංහල (Sinhala)</option>
                        <option value="ta" {{ old('invoice_locale', $settings->invoice_locale) === 'ta' ? 'selected' : '' }}>தமிழ் (Tamil)</option>
                    </select>
                    <p class="text-[11px] text-neutral-500 mt-1">{{ __('app.invoice_language_help') }}</p>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.currency_lkr_locked') }}</label>
                    <input type="text" value="LKR" disabled
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950/50 border border-neutral-800 text-neutral-400 text-xs font-mono cursor-not-allowed">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.financial_year_start_month') }} *</label>
                    <select name="financial_year_start_month" @disabled(!$canManage)
                            class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs focus:ring-2 focus:ring-neutral-700 focus:outline-none">
                        @foreach(range(1, 12) as $m)
                            <option value="{{ $m }}" {{ (int) old('financial_year_start_month', $settings->financial_year_start_month ?? 4) === $m ? 'selected' : '' }}>
                                {{ \Carbon\Carbon::create()->month($m)->format('F') }} ({{ $m }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.financial_year_start_day') }} *</label>
                    <select name="financial_year_start_day" @disabled(!$canManage)
                            class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs focus:ring-2 focus:ring-neutral-700 focus:outline-none">
                        @foreach(range(1, 31) as $d)
                            <option value="{{ $d }}" {{ (int) old('financial_year_start_day', $settings->financial_year_start_day ?? 1) === $d ? 'selected' : '' }}>
                                {{ $d }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.date_format') }} *</label>
                    <select name="date_format" @disabled(!$canManage)
                            class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs focus:ring-2 focus:ring-neutral-700 focus:outline-none">
                        @foreach($dateFormats as $fmt => $label)
                            <option value="{{ $fmt }}" {{ old('date_format', $settings->date_format ?? 'Y-m-d') === $fmt ? 'selected' : '' }}>
                                {{ $label }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.timezone') }} *</label>
                    <select name="timezone" @disabled(!$canManage)
                            class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs focus:ring-2 focus:ring-neutral-700 focus:outline-none">
                        @foreach($timezones as $tz => $label)
                            <option value="{{ $tz }}" {{ old('timezone', $settings->timezone ?? 'Asia/Colombo') === $tz ? 'selected' : '' }}>
                                {{ $label }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <!-- Tab 3: Invoice Preferences -->
        <div x-show="tab === 'invoicing'" class="bg-neutral-900/80 border border-neutral-800 rounded-xl p-6 space-y-6" style="display: none;">
            <h2 class="text-sm font-semibold uppercase tracking-wider text-white border-b border-neutral-800 pb-3 flex items-center space-x-2">
                <i data-lucide="hash" class="w-4 h-4 text-neutral-400"></i>
                <span>{{ __('app.settings_tab_invoicing') }}</span>
            </h2>

            <div class="p-3.5 rounded-lg bg-neutral-950 border border-neutral-800 text-xs text-neutral-400 flex items-center space-x-2.5">
                <i data-lucide="shield-check" class="w-4 h-4 text-neutral-300 flex-shrink-0"></i>
                <span>{{ __('app.vat_rates_stage5_note') }}</span>
            </div>

            <!-- Statutory Tax Invoice Numbering (Gazette 2481/22: YYMMM_QQQQ_XXXXX) -->
            <div class="p-4 rounded-xl bg-neutral-950/70 border border-neutral-800 space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-xs font-semibold text-white">Statutory Tax Invoice Serial Format (YYMMM_QQQQ_XXXXX)</div>
                        <div class="text-[11px] text-neutral-400">Separate from commercial invoice numbering. Applies to VAT-registered entities.</div>
                    </div>
                    <span class="text-[11px] font-mono text-neutral-400">
                        Last Issued: <strong class="text-white">{{ $taxSequence->last_issued_number ?? 'None' }}</strong>
                    </span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-neutral-300 mb-1.5">Entity / Branch Code (QQQQ)</label>
                        <input type="text" name="tax_branch_code"
                               value="{{ old('tax_branch_code', $taxSequence->branch_code ?? 'MAIN') }}"
                               maxlength="15" @disabled(!$canManage)
                               class="w-full px-3 py-2 rounded-lg bg-neutral-900 border border-neutral-800 text-white text-xs font-mono uppercase">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-neutral-300 mb-1.5">Serial Reset Policy</label>
                        <select name="tax_reset_policy" @disabled(!$canManage)
                                class="w-full px-3 py-2 rounded-lg bg-neutral-900 border border-neutral-800 text-white text-xs">
                            <option value="continuous" {{ old('tax_reset_policy', $taxSequence->reset_policy ?? 'continuous') === 'continuous' ? 'selected' : '' }}>Continuous (Default)</option>
                            <option value="monthly" {{ old('tax_reset_policy', $taxSequence->reset_policy ?? 'continuous') === 'monthly' ? 'selected' : '' }}>Restart Monthly</option>
                            <option value="yearly" {{ old('tax_reset_policy', $taxSequence->reset_policy ?? 'continuous') === 'yearly' ? 'selected' : '' }}>Restart Yearly</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-neutral-300 mb-1.5">Serial Padding Digits</label>
                        <select name="tax_padding_length" @disabled(!$canManage)
                                class="w-full px-3 py-2 rounded-lg bg-neutral-900 border border-neutral-800 text-white text-xs font-mono">
                            @foreach(range(1, 6) as $tpad)
                                <option value="{{ $tpad }}" {{ (int) old('tax_padding_length', $taxSequence->padding_length ?? 1) === $tpad ? 'selected' : '' }}>
                                    {{ $tpad }} {{ $tpad === 1 ? '(Unpadded, e.g. 1)' : '(e.g. ' . str_pad('1', $tpad, '0', STR_PAD_LEFT) . ')' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.invoice_prefix') }} *</label>
                    <input type="text" name="invoice_prefix" x-model="prefix" required @disabled(!$canManage)
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs font-mono focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.invoice_next_number') }} *</label>
                    <input type="number" name="invoice_next_number" x-model.number="nextNum" min="{{ (int) ($settings->invoice_next_number ?? 1) }}" max="99999999" required @disabled(!$canManage)
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs font-mono focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.invoice_number_padding') }} *</label>
                    <select name="invoice_number_padding" x-model.number="padding" @disabled(!$canManage)
                            class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs font-mono focus:ring-2 focus:ring-neutral-700 focus:outline-none">
                        @foreach(range(1, 8) as $pad)
                            <option value="{{ $pad }}" {{ (int) old('invoice_number_padding', $settings->invoice_number_padding ?? 4) === $pad ? 'selected' : '' }}>
                                {{ $pad }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="p-4 rounded-xl bg-neutral-950 border border-neutral-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <span class="text-xs font-medium text-neutral-400">{{ __('app.invoice_number_preview') }}:</span>
                    <span class="ml-2 text-sm font-bold font-mono text-white" x-text="formattedPreview()"></span>
                </div>
                <span class="text-[11px] text-neutral-500">{{ __('app.invoice_sequence_protect_help') }}</span>
            </div>

            <div>
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.invoice_footer_notes') }}</label>
                <textarea name="invoice_footer_notes" rows="2" @disabled(!$canManage)
                          class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60">{{ old('invoice_footer_notes', $settings->invoice_footer_notes) }}</textarea>
            </div>

            <div>
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.invoice_payment_instructions') }}</label>
                <textarea name="invoice_payment_instructions" rows="2" @disabled(!$canManage)
                          class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60">{{ old('invoice_payment_instructions', $settings->invoice_payment_instructions) }}</textarea>
            </div>

            <div>
                <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.invoice_terms') }}</label>
                <textarea name="invoice_terms" rows="2" @disabled(!$canManage)
                          class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60">{{ old('invoice_terms', $settings->invoice_terms) }}</textarea>
            </div>
        </div>

        <!-- Tab 4: Bank Details -->
        <div x-show="tab === 'banking'" class="bg-neutral-900/80 border border-neutral-800 rounded-xl p-6 space-y-6" style="display: none;">
            <div class="flex items-center justify-between border-b border-neutral-800 pb-3">
                <h2 class="text-sm font-semibold uppercase tracking-wider text-white flex items-center space-x-2">
                    <i data-lucide="landmark" class="w-4 h-4 text-neutral-400"></i>
                    <span>{{ __('app.bank_details') }}</span>
                </h2>
                <div class="flex items-center space-x-2">
                    <input type="checkbox" id="show_bank_details" name="show_bank_details" value="1"
                           {{ old('show_bank_details', $settings->show_bank_details) ? 'checked' : '' }}
                           @disabled(!$canManage)
                           class="rounded bg-neutral-950 border-neutral-800 text-white focus:ring-neutral-700">
                    <label for="show_bank_details" class="text-xs text-neutral-300 cursor-pointer">{{ __('app.yes') }}</label>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.bank_name') }}</label>
                    <input type="text" name="bank_name" value="{{ old('bank_name', $settings->bank_name) }}" @disabled(!$canManage)
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.bank_branch') }}</label>
                    <input type="text" name="bank_branch" value="{{ old('bank_branch', $settings->bank_branch) }}" @disabled(!$canManage)
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.bank_account_name') }}</label>
                    <input type="text" name="bank_account_name" value="{{ old('bank_account_name', $settings->bank_account_name) }}" @disabled(!$canManage)
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.bank_account_number') }}</label>
                    <input type="text" name="bank_account_number" value="{{ old('bank_account_number', $settings->bank_account_number) }}" @disabled(!$canManage)
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs font-mono focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60">
                </div>
                <div>
                    <label class="block text-xs font-medium text-neutral-300 mb-1.5">{{ __('app.bank_swift_code') }}</label>
                    <input type="text" name="bank_swift_code" value="{{ old('bank_swift_code', $settings->bank_swift_code) }}" @disabled(!$canManage)
                           class="w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-white text-xs font-mono focus:ring-2 focus:ring-neutral-700 focus:outline-none disabled:opacity-60">
                </div>
            </div>
        </div>

        <!-- Consistent Save / Cancel Actions -->
        <div class="flex items-center justify-end space-x-3 pt-2">
            <a href="{{ route('app.dashboard') }}"
               class="px-5 py-2.5 rounded-lg bg-neutral-900 border border-neutral-800 text-neutral-300 hover:text-white text-xs font-medium transition">
                {{ __('app.cancel') }}
            </a>
            @if($canManage)
                <button type="submit"
                        class="px-6 py-2.5 rounded-lg bg-white text-neutral-950 font-bold text-xs hover:bg-neutral-200 transition shadow-md">
                    {{ __('app.save') }}
                </button>
            @endif
        </div>
    </form>
</div>
@endsection
