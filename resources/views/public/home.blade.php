@extends('layouts.public')

@section('title', __('app.lp_seo_title'))
@section('meta_description', __('app.lp_seo_desc'))

@push('head')
@php
    $schemaData = [
        '@context' => 'https://schema.org',
        '@type' => 'SoftwareApplication',
        'name' => 'CurtissTax',
        'applicationCategory' => 'BusinessApplication',
        'operatingSystem' => 'Web',
        'inLanguage' => ['en', 'si', 'ta'],
        'description' => __('app.lp_seo_desc'),
        'url' => 'https://taxinvoice.trycurtiss.com',
        'offers' => $plans->map(fn ($p) => [
            '@type' => 'Offer',
            'name' => $p->name,
            'price' => (string) number_format((float) $p->effectivePrice(), 2, '.', ''),
            'priceCurrency' => 'LKR',
        ])->values()->all(),
    ];
@endphp
<script type="application/ld+json">{!! json_encode($schemaData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush

@section('content')
<div class="relative overflow-hidden bg-white dark:bg-neutral-950 text-slate-900 dark:text-neutral-100">
    {{-- 1. Hero Section (Navy & White SaaS Header) --}}
    <section class="bg-slate-900 text-white border-b border-slate-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-14 lg:py-20">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 items-center">
                <div class="lg:col-span-7 space-y-6">
                    <div class="inline-flex items-center space-x-2 px-3 py-1 rounded-full text-xs font-medium bg-slate-800 border border-slate-700 text-slate-200">
                        <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                        <span>{{ __('app.hero_badge') }}</span>
                    </div>

                    <h1 class="text-3xl sm:text-4xl lg:text-5xl font-bold tracking-tight text-white leading-tight">
                        {{ __('app.lp_hero_headline') }}
                    </h1>

                    <p class="text-sm sm:text-base text-slate-300 leading-relaxed max-w-2xl">
                        {{ __('app.lp_hero_sub') }}
                    </p>

                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 pt-1">
                        <a href="{{ route('register') }}"
                           class="inline-flex items-center justify-center gap-2 px-6 py-3 rounded-lg bg-white text-slate-950 font-semibold hover:bg-slate-100 transition shadow-sm text-sm">
                            <span>{{ __('app.hero_cta_primary') }}</span>
                            <i data-lucide="arrow-right" class="w-4 h-4"></i>
                        </a>
                        <a href="#features"
                           class="inline-flex items-center justify-center gap-2 px-6 py-3 rounded-lg bg-slate-800 border border-slate-700 text-slate-100 hover:bg-slate-700 transition text-sm font-medium">
                            <span>{{ __('app.lp_hero_cta_features') }}</span>
                            <i data-lucide="layers" class="w-4 h-4"></i>
                        </a>
                    </div>

                    <p class="text-xs text-slate-400">
                        {{ __('app.lp_hero_reassurance') }}
                    </p>
                </div>

                {{-- Concise Verified Capability Highlights --}}
                <div class="lg:col-span-5">
                    <div class="rounded-2xl bg-slate-800/70 border border-slate-700 p-6 space-y-3.5">
                        <div class="text-xs font-semibold uppercase tracking-wider text-slate-400">
                            {{ __('app.lp_features_badge') }}
                        </div>
                        <ul class="space-y-3 text-sm text-slate-100">
                            <li class="flex items-center gap-3">
                                <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-400 shrink-0"></i>
                                <span>{{ __('app.lp_benefit_vat_nonvat') }}</span>
                            </li>
                            <li class="flex items-center gap-3">
                                <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-400 shrink-0"></i>
                                <span>{{ __('app.lp_benefit_docs') }}</span>
                            </li>
                            <li class="flex items-center gap-3">
                                <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-400 shrink-0"></i>
                                <span>{{ __('app.lp_benefit_branches') }}</span>
                            </li>
                            <li class="flex items-center gap-3">
                                <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-400 shrink-0"></i>
                                <span>{{ __('app.lp_benefit_team') }}</span>
                            </li>
                            <li class="flex items-center gap-3">
                                <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-400 shrink-0"></i>
                                <span>{{ __('app.lp_benefit_langs') }}</span>
                            </li>
                        </ul>
                        <div class="pt-3 border-t border-slate-700 flex items-center justify-between text-xs text-slate-300">
                            <span>LKR Billing · PDF Output</span>
                            <a href="#sample-invoice" class="text-emerald-400 hover:text-emerald-300 font-medium inline-flex items-center gap-1">
                                <span>{{ __('app.sample_badge') }}</span>
                                <i data-lucide="arrow-down" class="w-3.5 h-3.5"></i>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16 lg:py-20 space-y-20 lg:space-y-24">

        {{-- 2. Existing Sample Invoice Preview Section --}}
        <section id="sample-invoice" class="scroll-mt-24 space-y-8" x-data="{ docType: 'vat' }">
            <div class="text-center max-w-3xl mx-auto space-y-3">
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 dark:bg-neutral-900 border border-slate-200 dark:border-neutral-800 text-slate-700 dark:text-neutral-300">
                    <i data-lucide="printer" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400"></i>
                    <span>{{ __('app.sample_badge') }}</span>
                </div>
                <h2 class="text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white tracking-tight">
                    {{ __('app.sample_title') }}
                </h2>
                <p class="text-sm text-slate-600 dark:text-neutral-400">
                    {{ __('app.sample_desc') }}
                </p>
                <div class="flex flex-wrap items-center justify-center gap-3 pt-2">
                    <button type="button"
                            @click="docType = 'vat'"
                            :class="docType === 'vat' ? 'bg-slate-900 text-white dark:bg-white dark:text-neutral-950 font-semibold' : 'bg-slate-100 dark:bg-neutral-900 text-slate-600 dark:text-neutral-400 hover:text-slate-900 dark:hover:text-white border border-slate-200 dark:border-neutral-800'"
                            class="px-4 py-2 rounded-lg text-xs transition">
                        {{ __('app.vat_title') }}
                    </button>
                    <button type="button"
                            @click="docType = 'non_vat'"
                            :class="docType === 'non_vat' ? 'bg-slate-900 text-white dark:bg-white dark:text-neutral-950 font-semibold' : 'bg-slate-100 dark:bg-neutral-900 text-slate-600 dark:text-neutral-400 hover:text-slate-900 dark:hover:text-white border border-slate-200 dark:border-neutral-800'"
                            class="px-4 py-2 rounded-lg text-xs transition">
                        {{ __('app.non_vat_title') }}
                    </button>
                </div>
            </div>

            <div class="max-w-4xl mx-auto bg-white dark:bg-neutral-900 rounded-2xl border border-slate-200 dark:border-neutral-800 p-6 sm:p-10 shadow-lg space-y-6">
                <div class="px-4 py-2.5 rounded-lg bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30 text-amber-800 dark:text-amber-300 text-xs flex items-center gap-2">
                    <i data-lucide="info" class="w-4 h-4 flex-shrink-0"></i>
                    <span>{{ __('app.sample_demo_notice') }}</span>
                </div>

                <div class="flex flex-col sm:flex-row justify-between items-start gap-6 border-b border-slate-200 dark:border-neutral-800 pb-6">
                    <div>
                        <div class="inline-block px-2.5 py-1 rounded text-xs font-mono font-semibold tracking-wider uppercase mb-3"
                             :class="docType === 'vat' ? 'bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-500/30' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700'">
                            <span x-show="docType === 'vat'">{{ __('app.sample_tax_invoice') }} (SAMPLE)</span>
                            <span x-show="docType === 'non_vat'" style="display: none;">COMMERCIAL INVOICE (SAMPLE)</span>
                        </div>
                        <h3 class="text-xl font-bold text-slate-900 dark:text-white">Example Engineering (Pvt) Ltd <span class="text-xs font-normal text-slate-500 dark:text-neutral-500">(Fictional Sample)</span></h3>
                        <p class="text-xs text-slate-600 dark:text-neutral-400 mt-1">No. 100, Sample Street, Colombo 03, Sri Lanka (Fictional Address)</p>
                        <div class="flex flex-wrap gap-x-4 gap-y-1 mt-2 text-xs font-mono text-slate-600 dark:text-neutral-400">
                            <span>Sample TIN: <strong class="text-slate-900 dark:text-neutral-200">000000000</strong></span>
                            <span>Sample BRN: <strong class="text-slate-900 dark:text-neutral-200">PV-000000</strong></span>
                            <span x-show="docType === 'vat'">Sample VAT: <strong class="text-emerald-700 dark:text-emerald-400">000000000-7000</strong></span>
                        </div>
                    </div>

                    <div class="text-left sm:text-right font-mono text-xs space-y-1 text-slate-600 dark:text-neutral-400">
                        <div>{{ __('app.sample_inv_no') }}: <span class="font-bold text-slate-900 dark:text-white text-sm">SAMPLE-2026-0001</span></div>
                        <div>{{ __('app.sample_date') }}: <span class="text-slate-800 dark:text-neutral-200">2026-11-24</span></div>
                        <div>Due Date: <span class="text-slate-800 dark:text-neutral-200">2026-12-08</span></div>
                        <div class="text-[11px] text-slate-500 dark:text-neutral-500">Currency: LKR (Rs.)</div>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 border-b border-slate-200 dark:border-neutral-800 pb-6 text-xs">
                    <div>
                        <span class="text-slate-500 dark:text-neutral-500 uppercase tracking-wider font-semibold block mb-1">{{ __('app.sample_customer') }}</span>
                        <div class="font-bold text-slate-900 dark:text-white text-sm">Sample Customer PLC <span class="text-xs font-normal text-slate-500 dark:text-neutral-500">(Fictional)</span></div>
                        <div class="text-slate-600 dark:text-neutral-400 mt-0.5">No. 50, Demo Road, Maharagama (Fictional)</div>
                        <div class="text-slate-600 dark:text-neutral-400 mt-1 font-mono">Sample TIN: 000000001 | Sample VAT: 000000001-7000</div>
                    </div>
                    <div class="sm:text-right">
                        <span class="text-slate-500 dark:text-neutral-500 uppercase tracking-wider font-semibold block mb-1">{{ __('app.sample_original_buyer') }}</span>
                        <div class="text-slate-600 dark:text-neutral-400">Demonstration Layout Preview</div>
                        <div class="text-amber-700 dark:text-amber-400 font-mono text-[11px] mt-0.5">Fictional Data — Not a Real Tax Document</div>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="text-slate-500 dark:text-neutral-500 uppercase tracking-wider border-b border-slate-200 dark:border-neutral-800">
                            <tr>
                                <th class="pb-3 font-semibold">#</th>
                                <th class="pb-3 font-semibold">{{ __('app.sample_item') }}</th>
                                <th class="pb-3 font-semibold text-right">{{ __('app.sample_qty') }}</th>
                                <th class="pb-3 font-semibold text-right">{{ __('app.sample_rate') }}</th>
                                <th x-show="docType === 'vat'" class="pb-3 font-semibold text-right">{{ __('app.sample_vat_rate') }}</th>
                                <th class="pb-3 font-semibold text-right">{{ __('app.sample_total') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-neutral-800/60 font-mono text-slate-700 dark:text-neutral-300">
                            <tr>
                                <td class="py-3 text-slate-500">1</td>
                                <td class="py-3 font-sans">
                                    <div class="font-medium text-slate-900 dark:text-white">Precision CNC Machining Service</div>
                                    <div class="text-[11px] text-slate-500">Custom flange manufacturing for turbine unit #3</div>
                                </td>
                                <td class="py-3 text-right">10</td>
                                <td class="py-3 text-right">15,000.00</td>
                                <td x-show="docType === 'vat'" class="py-3 text-right text-emerald-700 dark:text-emerald-400">18% <span class="text-[10px] text-slate-500">(Sample)</span></td>
                                <td class="py-3 text-right font-semibold text-slate-900 dark:text-white">150,000.00</td>
                            </tr>
                            <tr>
                                <td class="py-3 text-slate-500">2</td>
                                <td class="py-3 font-sans">
                                    <div class="font-medium text-slate-900 dark:text-white">Industrial Surface Finishing &amp; Coating</div>
                                    <div class="text-[11px] text-slate-500">Anti-corrosive primer and zinc thermal spray</div>
                                </td>
                                <td class="py-3 text-right">1</td>
                                <td class="py-3 text-right">45,000.00</td>
                                <td x-show="docType === 'vat'" class="py-3 text-right text-emerald-700 dark:text-emerald-400">18% <span class="text-[10px] text-slate-500">(Sample)</span></td>
                                <td class="py-3 text-right font-semibold text-slate-900 dark:text-white">45,000.00</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="flex flex-col sm:flex-row justify-between items-start pt-6 border-t border-slate-200 dark:border-neutral-800 gap-6">
                    <div class="max-w-md text-xs text-slate-600 dark:text-neutral-400 space-y-1.5">
                        <div class="text-slate-900 dark:text-neutral-300 font-semibold">Illustrative Sample Disclaimer:</div>
                        <p class="text-[11px] text-slate-500 leading-relaxed" x-show="docType === 'vat'">
                            18% is shown strictly as an illustrative sample VAT rate. Actual tax rates, exemptions, and tax treatment depend on applicable Sri Lankan tax laws and your business registration.
                        </p>
                        <p class="text-[11px] text-slate-500 leading-relaxed" x-show="docType === 'non_vat'" style="display: none;">
                            Sample commercial invoice layout for non-VAT registered businesses. Actual invoice wording depends on applicable rules.
                        </p>
                    </div>

                    <div class="w-full sm:w-72 font-mono text-xs space-y-2.5">
                        <div class="flex justify-between text-slate-600 dark:text-neutral-400">
                            <span>{{ __('app.sample_subtotal') }}:</span>
                            <span class="text-slate-900 dark:text-white">LKR 195,000.00</span>
                        </div>
                        <div class="flex justify-between text-slate-600 dark:text-neutral-400" x-show="docType === 'vat'">
                            <span>{{ __('app.sample_vat_amount') }} (18% Sample):</span>
                            <span class="text-emerald-700 dark:text-emerald-400">+ LKR 35,100.00</span>
                        </div>
                        <div class="flex justify-between text-slate-600 dark:text-neutral-400" x-show="docType === 'non_vat'" style="display: none;">
                            <span>VAT:</span>
                            <span class="text-slate-500">N/A</span>
                        </div>
                        <div class="border-t border-slate-200 dark:border-neutral-800 pt-3 flex justify-between text-sm font-bold text-slate-900 dark:text-white">
                            <span>{{ __('app.sample_total') }}:</span>
                            <span x-show="docType === 'vat'" class="text-emerald-700 dark:text-emerald-400 text-base">LKR 230,100.00</span>
                            <span x-show="docType === 'non_vat'" class="text-slate-900 dark:text-white text-base" style="display: none;">LKR 195,000.00</span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- 3. How CurtissTax Works --}}
        <section id="how-it-works" class="scroll-mt-24 space-y-10">
            <div class="text-center max-w-3xl mx-auto space-y-3">
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 dark:bg-neutral-900 border border-slate-200 dark:border-neutral-800 text-slate-700 dark:text-neutral-300">
                    <i data-lucide="zap" class="w-3.5 h-3.5 text-slate-900 dark:text-white"></i>
                    <span>3 Steps</span>
                </div>
                <h2 class="text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white tracking-tight">
                    {{ __('app.hiw_title') }}
                </h2>
                <p class="text-sm text-slate-600 dark:text-neutral-400">
                    {{ __('app.hiw_subtitle') }}
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div class="p-7 rounded-2xl bg-slate-50 dark:bg-neutral-900/70 border border-slate-200 dark:border-neutral-800 space-y-3">
                    <div class="text-3xl font-bold font-mono text-slate-300 dark:text-neutral-700">01</div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">{{ __('app.lp_step1_title') }}</h3>
                    <p class="text-sm text-slate-600 dark:text-neutral-400 leading-relaxed">{{ __('app.lp_step1_desc') }}</p>
                </div>
                <div class="p-7 rounded-2xl bg-slate-50 dark:bg-neutral-900/70 border border-slate-200 dark:border-neutral-800 space-y-3">
                    <div class="text-3xl font-bold font-mono text-slate-300 dark:text-neutral-700">02</div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">{{ __('app.lp_step2_title') }}</h3>
                    <p class="text-sm text-slate-600 dark:text-neutral-400 leading-relaxed">{{ __('app.lp_step2_desc') }}</p>
                </div>
                <div class="p-7 rounded-2xl bg-slate-50 dark:bg-neutral-900/70 border border-slate-200 dark:border-neutral-800 space-y-3">
                    <div class="text-3xl font-bold font-mono text-slate-300 dark:text-neutral-700">03</div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">{{ __('app.lp_step3_title') }}</h3>
                    <p class="text-sm text-slate-600 dark:text-neutral-400 leading-relaxed">{{ __('app.lp_step3_desc') }}</p>
                </div>
            </div>
        </section>

        {{-- 4. Complete Features Section (Only Implemented Capabilities) --}}
        <section id="features" class="scroll-mt-24 space-y-12">
            <div class="text-center max-w-3xl mx-auto space-y-3">
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 dark:bg-neutral-900 border border-slate-200 dark:border-neutral-800 text-slate-700 dark:text-neutral-300">
                    <i data-lucide="grid" class="w-3.5 h-3.5 text-slate-900 dark:text-white"></i>
                    <span>{{ __('app.lp_features_badge') }}</span>
                </div>
                <h2 class="text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white tracking-tight">
                    {{ __('app.lp_features_title') }}
                </h2>
                <p class="text-sm text-slate-600 dark:text-neutral-400">
                    {{ __('app.lp_features_subtitle') }}
                </p>
            </div>

            @php
                $featureGroups = [
                    [
                        'title' => __('app.lp_feat_group_invoicing'),
                        'items' => [
                            ['icon' => 'file-text', 'title' => __('app.lp_feat_tax_inv_title'), 'desc' => __('app.lp_feat_tax_inv_desc')],
                            ['icon' => 'file-spreadsheet', 'title' => __('app.lp_feat_comm_inv_title'), 'desc' => __('app.lp_feat_comm_inv_desc')],
                            ['icon' => 'hash', 'title' => __('app.lp_feat_num_title'), 'desc' => __('app.lp_feat_num_desc')],
                            ['icon' => 'printer', 'title' => __('app.lp_feat_pdf_title'), 'desc' => __('app.lp_feat_pdf_desc')],
                        ],
                    ],
                    [
                        'title' => __('app.lp_feat_group_catalog'),
                        'items' => [
                            ['icon' => 'users', 'title' => __('app.lp_feat_cust_title'), 'desc' => __('app.lp_feat_cust_desc')],
                            ['icon' => 'package', 'title' => __('app.lp_feat_prod_title'), 'desc' => __('app.lp_feat_prod_desc')],
                            ['icon' => 'percent', 'title' => __('app.lp_feat_vat_title'), 'desc' => __('app.lp_feat_vat_desc')],
                            ['icon' => 'search', 'title' => __('app.lp_feat_search_title'), 'desc' => __('app.lp_feat_search_desc')],
                        ],
                    ],
                    [
                        'title' => __('app.lp_feat_group_org'),
                        'items' => [
                            ['icon' => 'building-2', 'title' => __('app.lp_feat_biz_title'), 'desc' => __('app.lp_feat_biz_desc')],
                            ['icon' => 'user-check', 'title' => __('app.lp_feat_team_title'), 'desc' => __('app.lp_feat_team_desc')],
                            ['icon' => 'git-branch', 'title' => __('app.lp_feat_branch_title'), 'desc' => __('app.lp_feat_branch_desc')],
                            ['icon' => 'bar-chart-3', 'title' => __('app.lp_feat_records_title'), 'desc' => __('app.lp_feat_records_desc')],
                        ],
                    ],
                ];
            @endphp

            <div class="space-y-10">
                @foreach($featureGroups as $group)
                    <div class="space-y-4">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-neutral-400 border-b border-slate-200 dark:border-neutral-800 pb-2">
                            {{ $group['title'] }}
                        </h3>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                            @foreach($group['items'] as $feat)
                                <div class="p-5 rounded-xl bg-white dark:bg-neutral-900/70 border border-slate-200 dark:border-neutral-800 space-y-2.5">
                                    <div class="w-9 h-9 rounded-lg bg-slate-100 dark:bg-neutral-800 text-slate-900 dark:text-white flex items-center justify-center">
                                        <i data-lucide="{{ $feat['icon'] }}" class="w-4 h-4"></i>
                                    </div>
                                    <h4 class="text-sm font-bold text-slate-900 dark:text-white">{{ $feat['title'] }}</h4>
                                    <p class="text-xs text-slate-600 dark:text-neutral-400 leading-relaxed">{{ $feat['desc'] }}</p>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- 5. Business Types: VAT vs Non-VAT --}}
        <section id="business-types" class="scroll-mt-24 space-y-10">
            <div class="text-center max-w-3xl mx-auto space-y-3">
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 dark:bg-neutral-900 border border-slate-200 dark:border-neutral-800 text-slate-700 dark:text-neutral-300">
                    <i data-lucide="scale" class="w-3.5 h-3.5 text-slate-900 dark:text-white"></i>
                    <span>Business Types</span>
                </div>
                <h2 class="text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white tracking-tight">
                    {{ __('app.vat_section_title') }}
                </h2>
                <p class="text-sm text-slate-600 dark:text-neutral-400">
                    {{ __('app.vat_section_subtitle') }}
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="p-7 rounded-2xl bg-white dark:bg-neutral-900/70 border border-emerald-500/40 space-y-5">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-lg bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 flex items-center justify-center">
                            <i data-lucide="badge-check" class="w-5 h-5"></i>
                        </div>
                        <div>
                            <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">{{ __('app.vat_badge') }}</span>
                            <h3 class="text-lg font-bold text-slate-900 dark:text-white">{{ __('app.vat_title') }}</h3>
                        </div>
                    </div>
                    <p class="text-xs text-slate-600 dark:text-neutral-400">{{ __('app.vat_desc') }}</p>
                    <ul class="space-y-2.5 text-xs text-slate-700 dark:text-neutral-300">
                        <li class="flex items-start gap-2.5">
                            <i data-lucide="check" class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0 mt-0.5"></i>
                            <span>{{ __('app.vat_item1') }}</span>
                        </li>
                        <li class="flex items-start gap-2.5">
                            <i data-lucide="check" class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0 mt-0.5"></i>
                            <span>{{ __('app.vat_item2') }}</span>
                        </li>
                        <li class="flex items-start gap-2.5">
                            <i data-lucide="check" class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0 mt-0.5"></i>
                            <span>{{ __('app.vat_item3') }}</span>
                        </li>
                        <li class="flex items-start gap-2.5">
                            <i data-lucide="check" class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0 mt-0.5"></i>
                            <span>{{ __('app.vat_item4') }}</span>
                        </li>
                    </ul>
                </div>

                <div class="p-7 rounded-2xl bg-white dark:bg-neutral-900/70 border border-slate-200 dark:border-neutral-800 space-y-5">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-lg bg-slate-100 dark:bg-neutral-800 text-slate-700 dark:text-neutral-300 flex items-center justify-center">
                            <i data-lucide="file-spreadsheet" class="w-5 h-5"></i>
                        </div>
                        <div>
                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-neutral-400">{{ __('app.non_vat_badge') }}</span>
                            <h3 class="text-lg font-bold text-slate-900 dark:text-white">{{ __('app.non_vat_title') }}</h3>
                        </div>
                    </div>
                    <p class="text-xs text-slate-600 dark:text-neutral-400">{{ __('app.non_vat_desc') }}</p>
                    <ul class="space-y-2.5 text-xs text-slate-700 dark:text-neutral-300">
                        <li class="flex items-start gap-2.5">
                            <i data-lucide="check" class="w-4 h-4 text-slate-500 dark:text-neutral-400 shrink-0 mt-0.5"></i>
                            <span>{{ __('app.non_vat_item1') }}</span>
                        </li>
                        <li class="flex items-start gap-2.5">
                            <i data-lucide="check" class="w-4 h-4 text-slate-500 dark:text-neutral-400 shrink-0 mt-0.5"></i>
                            <span>{{ __('app.non_vat_item2') }}</span>
                        </li>
                        <li class="flex items-start gap-2.5">
                            <i data-lucide="check" class="w-4 h-4 text-slate-500 dark:text-neutral-400 shrink-0 mt-0.5"></i>
                            <span>{{ __('app.non_vat_item3') }}</span>
                        </li>
                        <li class="flex items-start gap-2.5">
                            <i data-lucide="check" class="w-4 h-4 text-slate-500 dark:text-neutral-400 shrink-0 mt-0.5"></i>
                            <span>{{ __('app.non_vat_item4') }}</span>
                        </li>
                    </ul>
                </div>
            </div>
        </section>

        {{-- 6. Multi-Branch & Team Management --}}
        <section class="rounded-3xl bg-slate-900 text-white border border-slate-800 p-8 sm:p-12 space-y-8">
            <div class="max-w-3xl space-y-3">
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-slate-800 border border-slate-700 text-slate-300">
                    <i data-lucide="git-branch" class="w-3.5 h-3.5 text-emerald-400"></i>
                    <span>{{ __('app.lp_branch_badge') }}</span>
                </div>
                <h2 class="text-2xl sm:text-3xl font-bold tracking-tight">
                    {{ __('app.lp_branch_title') }}
                </h2>
                <p class="text-sm text-slate-300">
                    {{ __('app.lp_branch_subtitle') }}
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div class="p-6 rounded-2xl bg-slate-800/70 border border-slate-700 space-y-2">
                    <i data-lucide="building-2" class="w-5 h-5 text-emerald-400"></i>
                    <h3 class="text-sm font-bold text-white">{{ __('app.lp_branch_p1_title') }}</h3>
                    <p class="text-xs text-slate-300 leading-relaxed">{{ __('app.lp_branch_p1_desc') }}</p>
                </div>
                <div class="p-6 rounded-2xl bg-slate-800/70 border border-slate-700 space-y-2">
                    <i data-lucide="map-pin" class="w-5 h-5 text-emerald-400"></i>
                    <h3 class="text-sm font-bold text-white">{{ __('app.lp_branch_p2_title') }}</h3>
                    <p class="text-xs text-slate-300 leading-relaxed">{{ __('app.lp_branch_p2_desc') }}</p>
                </div>
                <div class="p-6 rounded-2xl bg-slate-800/70 border border-slate-700 space-y-2">
                    <i data-lucide="users" class="w-5 h-5 text-emerald-400"></i>
                    <h3 class="text-sm font-bold text-white">{{ __('app.lp_branch_p3_title') }}</h3>
                    <p class="text-xs text-slate-300 leading-relaxed">{{ __('app.lp_branch_p3_desc') }}</p>
                </div>
            </div>
        </section>

        {{-- 7. Security & Data Protection --}}
        <section class="space-y-10">
            <div class="text-center max-w-3xl mx-auto space-y-3">
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 dark:bg-neutral-900 border border-slate-200 dark:border-neutral-800 text-slate-700 dark:text-neutral-300">
                    <i data-lucide="shield-check" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400"></i>
                    <span>{{ __('app.lp_sec_badge') }}</span>
                </div>
                <h2 class="text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white tracking-tight">
                    {{ __('app.lp_sec_title') }}
                </h2>
                <p class="text-sm text-slate-600 dark:text-neutral-400">
                    {{ __('app.lp_sec_subtitle') }}
                </p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
                @for($s = 1; $s <= 6; $s++)
                    <div class="p-6 rounded-xl bg-slate-50 dark:bg-neutral-900/70 border border-slate-200 dark:border-neutral-800 space-y-2">
                        <div class="flex items-center gap-2.5">
                            <i data-lucide="lock" class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0"></i>
                            <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ __('app.lp_sec_' . $s . '_title') }}</h3>
                        </div>
                        <p class="text-xs text-slate-600 dark:text-neutral-400 leading-relaxed">{{ __('app.lp_sec_' . $s . '_desc') }}</p>
                    </div>
                @endfor
            </div>
        </section>

        {{-- 8. Product Demonstration (Video-ready placeholder, no fake video or screenshot gallery) --}}
        <section class="rounded-3xl bg-slate-50 dark:bg-neutral-900/70 border border-slate-200 dark:border-neutral-800 p-8 sm:p-12">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">
                <div class="lg:col-span-5 space-y-4">
                    <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-white dark:bg-neutral-950 border border-slate-200 dark:border-neutral-800 text-slate-700 dark:text-neutral-300">
                        <i data-lucide="play-circle" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400"></i>
                        <span>{{ __('app.lp_demo_badge') }}</span>
                    </div>
                    <h2 class="text-2xl font-bold text-slate-900 dark:text-white tracking-tight">
                        {{ __('app.lp_demo_title') }}
                    </h2>
                    <p class="text-sm text-slate-600 dark:text-neutral-400 leading-relaxed">
                        {{ __('app.lp_demo_subtitle') }}
                    </p>
                    <a href="{{ route('register') }}" class="inline-flex items-center gap-2 text-xs font-semibold text-slate-900 dark:text-white underline">
                        <span>{{ __('app.hero_cta_primary') }}</span>
                        <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                    </a>
                </div>
                <div class="lg:col-span-7">
                    <div class="aspect-video rounded-2xl bg-slate-900 border border-slate-800 flex flex-col items-center justify-center text-center p-6 sm:p-10 space-y-3">
                        <div class="w-12 h-12 rounded-full bg-slate-800 border border-slate-700 flex items-center justify-center text-emerald-400">
                            <i data-lucide="video" class="w-5 h-5"></i>
                        </div>
                        <h3 class="text-sm sm:text-base font-bold text-white">{{ __('app.lp_demo_placeholder_title') }}</h3>
                        <p class="text-xs text-slate-400 max-w-md leading-relaxed">
                            {{ __('app.lp_demo_placeholder_desc') }}
                        </p>
                    </div>
                </div>
            </div>
        </section>

        {{-- 9. Pricing Section --}}
        @php
            $monthlyPlan = $plans->firstWhere('billing_period', 'monthly');
            $yearlyPlan = $plans->firstWhere('billing_period', 'yearly');
            $annualSavings = ($monthlyPlan && $yearlyPlan)
                ? max(0, ((float) $monthlyPlan->effectivePrice() * 12) - (float) $yearlyPlan->effectivePrice())
                : 0;
        @endphp
        <section id="pricing" class="scroll-mt-24 space-y-10">
            <div class="text-center max-w-3xl mx-auto space-y-3">
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 dark:bg-neutral-900 border border-slate-200 dark:border-neutral-800 text-slate-700 dark:text-neutral-300">
                    <i data-lucide="credit-card" class="w-3.5 h-3.5 text-slate-900 dark:text-white"></i>
                    <span>{{ __('app.nav_pricing') }}</span>
                </div>
                <h2 class="text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white tracking-tight">
                    {{ __('app.pricing_title') }}
                </h2>
                <p class="text-sm text-slate-600 dark:text-neutral-400">
                    {{ __('app.pricing_subtitle') }}
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-8 max-w-4xl mx-auto">
                @foreach($plans as $plan)
                <div class="p-8 rounded-2xl bg-white dark:bg-neutral-900 border {{ $plan->billing_period === 'yearly' ? 'border-slate-900 dark:border-neutral-400 ring-1 ring-slate-900/20 dark:ring-neutral-400/40 shadow-lg' : 'border-slate-200 dark:border-neutral-800' }} flex flex-col justify-between space-y-6">
                    <div class="space-y-4">
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-lg font-bold text-slate-900 dark:text-white">{{ $plan->name }}</h3>
                            @if($plan->billing_period === 'yearly' && $annualSavings > 0)
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30">
                                    Save LKR {{ number_format($annualSavings, 0) }} / year
                                </span>
                            @endif
                        </div>

                        <p class="text-xs text-slate-600 dark:text-neutral-400">{{ $plan->description }}</p>

                        <div class="pt-1">
                            <div class="flex items-baseline gap-1.5">
                                <span class="text-xs text-slate-500 dark:text-neutral-400 font-mono">LKR</span>
                                <span class="text-3xl font-extrabold text-slate-900 dark:text-white font-mono">
                                    {{ number_format((float) $plan->effectivePrice(), 0) }}
                                </span>
                                <span class="text-xs text-slate-500 dark:text-neutral-400">
                                    {{ $plan->billing_period === 'yearly' ? __('app.per_year') : __('app.per_month') }}
                                </span>
                            </div>
                        </div>

                        <div class="border-t border-slate-200 dark:border-neutral-800 pt-4 space-y-2.5 text-xs text-slate-700 dark:text-neutral-300">
                            <div class="flex items-center gap-2">
                                <i data-lucide="check" class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0"></i>
                                <span>One company per account</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <i data-lucide="check" class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0"></i>
                                <span>Multiple branches included (no separate branch fee)</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <i data-lucide="check" class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0"></i>
                                <span>7-day free trial for new accounts</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <i data-lucide="check" class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0"></i>
                                <span>Tax &amp; Commercial Invoices, Customers, Products &amp; PDFs</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <i data-lucide="check" class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0"></i>
                                <span>Team roles, Audit trails &amp; Trilingual support (EN / SI / TA)</span>
                            </div>
                        </div>
                    </div>

                    <a href="{{ route('register') }}"
                       class="w-full py-3 px-4 rounded-lg text-center text-xs font-semibold transition {{ $plan->billing_period === 'yearly' ? 'bg-slate-900 text-white hover:bg-slate-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200' : 'bg-slate-100 text-slate-900 hover:bg-slate-200 dark:bg-neutral-800 dark:text-white dark:hover:bg-neutral-700' }}">
                        {{ __('app.hero_cta_primary') }}
                    </a>
                </div>
                @endforeach
            </div>
        </section>

        {{-- 10. Subscription Payment Explanation --}}
        <section id="payment-process" class="scroll-mt-24 rounded-3xl bg-slate-50 dark:bg-neutral-900/70 border border-slate-200 dark:border-neutral-800 p-8 sm:p-10 space-y-8">
            <div class="text-center max-w-3xl mx-auto space-y-2">
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-white dark:bg-neutral-950 border border-slate-200 dark:border-neutral-800 text-slate-700 dark:text-neutral-300">
                    <i data-lucide="landmark" class="w-3.5 h-3.5 text-slate-900 dark:text-white"></i>
                    <span>{{ __('app.lp_pay_badge') }}</span>
                </div>
                <h2 class="text-2xl font-bold text-slate-900 dark:text-white tracking-tight">{{ __('app.lp_pay_title') }}</h2>
                <p class="text-xs sm:text-sm text-slate-600 dark:text-neutral-400">{{ __('app.lp_pay_subtitle') }}</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div class="p-5 rounded-xl bg-white dark:bg-neutral-950 border border-slate-200 dark:border-neutral-800 space-y-2">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ __('app.lp_pay_s1_title') }}</h3>
                    <p class="text-xs text-slate-600 dark:text-neutral-400 leading-relaxed">{{ __('app.lp_pay_s1_desc') }}</p>
                </div>
                <div class="p-5 rounded-xl bg-white dark:bg-neutral-950 border border-slate-200 dark:border-neutral-800 space-y-2">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ __('app.lp_pay_s2_title') }}</h3>
                    <p class="text-xs text-slate-600 dark:text-neutral-400 leading-relaxed">{{ __('app.lp_pay_s2_desc') }}</p>
                </div>
                <div class="p-5 rounded-xl bg-white dark:bg-neutral-950 border border-slate-200 dark:border-neutral-800 space-y-2">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ __('app.lp_pay_s3_title') }}</h3>
                    <p class="text-xs text-slate-600 dark:text-neutral-400 leading-relaxed">{{ __('app.lp_pay_s3_desc') }}</p>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs text-slate-600 dark:text-neutral-400 pt-2">
                <div class="flex items-start gap-2">
                    <i data-lucide="info" class="w-4 h-4 text-slate-500 shrink-0 mt-0.5"></i>
                    <span>{{ __('app.lp_pay_note_trial') }}</span>
                </div>
                <div class="flex items-start gap-2">
                    <i data-lucide="info" class="w-4 h-4 text-slate-500 shrink-0 mt-0.5"></i>
                    <span>{{ __('app.lp_pay_note_early') }}</span>
                </div>
                <div class="flex items-start gap-2">
                    <i data-lucide="info" class="w-4 h-4 text-slate-500 shrink-0 mt-0.5"></i>
                    <span>{{ __('app.lp_pay_note_expired') }}</span>
                </div>
                <div class="flex items-start gap-2">
                    <i data-lucide="info" class="w-4 h-4 text-slate-500 shrink-0 mt-0.5"></i>
                    <span>{{ __('app.lp_pay_note_reject') }}</span>
                </div>
            </div>
        </section>

        {{-- 11. Customer Trust & Commitment (No fictional testimonials or logos) --}}
        <section class="max-w-4xl mx-auto text-center space-y-4 py-4">
            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 dark:bg-neutral-900 border border-slate-200 dark:border-neutral-800 text-slate-700 dark:text-neutral-300">
                <i data-lucide="compass" class="w-3.5 h-3.5 text-slate-900 dark:text-white"></i>
                <span>{{ __('app.lp_trust_badge') }}</span>
            </div>
            <h2 class="text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white tracking-tight">
                {{ __('app.lp_trust_title') }}
            </h2>
            <p class="text-sm text-slate-600 dark:text-neutral-400 leading-relaxed">
                {{ __('app.lp_trust_p1') }}
            </p>
            <p class="text-sm text-slate-600 dark:text-neutral-400 leading-relaxed">
                {{ __('app.lp_trust_p2') }}
            </p>
        </section>

        {{-- 12. Expanded Searchable FAQ (15 Questions) --}}
        @php
            $faqs = [];
            for ($i = 1; $i <= 15; $i++) {
                $faqs[] = [
                    'q' => __('app.lp_faq_q' . $i),
                    'a' => __('app.lp_faq_a' . $i),
                ];
            }
        @endphp
        <section id="faq" class="scroll-mt-24 space-y-8 max-w-4xl mx-auto"
                 x-data="{
                     active: null,
                     query: '',
                     faqs: @js($faqs),
                     filteredFaqs() {
                         const q = this.query.trim().toLowerCase();
                         if (!q) return this.faqs;
                         return this.faqs.filter(f => f.q.toLowerCase().includes(q) || f.a.toLowerCase().includes(q));
                     }
                 }">
            <div class="text-center space-y-3">
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 dark:bg-neutral-900 border border-slate-200 dark:border-neutral-800 text-slate-700 dark:text-neutral-300">
                    <i data-lucide="help-circle" class="w-3.5 h-3.5 text-slate-900 dark:text-white"></i>
                    <span>FAQ</span>
                </div>
                <h2 class="text-2xl sm:text-3xl font-bold text-slate-900 dark:text-white tracking-tight">
                    {{ __('app.faq_title') }}
                </h2>
                <p class="text-sm text-slate-600 dark:text-neutral-400">
                    {{ __('app.faq_subtitle') }}
                </p>
            </div>

            <div class="relative">
                <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                <input type="text"
                       x-model="query"
                       @input="active = null"
                       placeholder="{{ __('app.lp_faq_search_placeholder') }}"
                       class="w-full pl-10 pr-4 py-2.5 text-xs sm:text-sm rounded-xl border border-slate-200 dark:border-neutral-800 bg-white dark:bg-neutral-900 text-slate-900 dark:text-white focus:outline-none focus:border-slate-400">
            </div>

            <div class="space-y-3">
                <template x-for="(faq, idx) in filteredFaqs()" :key="faq.q">
                    <div class="rounded-xl border border-slate-200 dark:border-neutral-800 bg-white dark:bg-neutral-900/70 overflow-hidden">
                        <button type="button"
                                @click="active = (active === idx ? null : idx)"
                                class="w-full px-5 py-4 text-left flex items-center justify-between gap-4 text-slate-900 dark:text-white font-semibold text-sm hover:bg-slate-50 dark:hover:bg-neutral-800/40 transition">
                            <span x-text="faq.q"></span>
                            <i data-lucide="chevron-down"
                               class="w-4 h-4 text-slate-400 shrink-0 transition-transform duration-200"
                               :class="{ 'rotate-180': active === idx }"></i>
                        </button>
                        <div x-show="active === idx"
                             class="px-5 pb-4 text-xs sm:text-sm text-slate-600 dark:text-neutral-400 leading-relaxed border-t border-slate-100 dark:border-neutral-800/60 pt-3"
                             style="display: none;"
                             x-text="faq.a"></div>
                    </div>
                </template>
                <div x-show="filteredFaqs().length === 0"
                     style="display: none;"
                     class="p-6 text-center text-xs text-slate-500 dark:text-neutral-400 rounded-xl border border-slate-200 dark:border-neutral-800">
                    {{ __('app.lp_faq_no_results') }}
                </div>
            </div>
        </section>

        {{-- 13. Final Call to Action --}}
        <section class="rounded-3xl bg-slate-900 text-white border border-slate-800 p-8 sm:p-12 text-center space-y-5">
            <h2 class="text-2xl sm:text-3xl font-bold tracking-tight">
                {{ __('app.lp_cta_title') }}
            </h2>
            <p class="text-sm text-slate-300 max-w-2xl mx-auto">
                {{ __('app.lp_cta_subtitle') }}
            </p>
            <div class="pt-2 flex flex-col sm:flex-row items-center justify-center gap-3">
                <a href="{{ route('register') }}"
                   class="inline-flex items-center gap-2 px-8 py-3.5 rounded-lg bg-white text-slate-950 font-semibold hover:bg-slate-100 transition shadow text-sm">
                    <span>{{ __('app.hero_cta_primary') }}</span>
                    <i data-lucide="arrow-right" class="w-4 h-4"></i>
                </a>
                <a href="{{ route('contact') }}"
                   class="inline-flex items-center gap-2 px-6 py-3.5 rounded-lg bg-slate-800 border border-slate-700 text-slate-200 hover:bg-slate-700 transition text-sm font-medium">
                    <span>{{ __('app.lp_footer_contact_support') }}</span>
                </a>
            </div>
        </section>

    </div>
</div>
@endsection
