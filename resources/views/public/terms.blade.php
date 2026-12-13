@extends('layouts.public')

@section('title', __('app.terms_title') . ' – ' . __('app.brand'))

@section('content')
<div class="relative overflow-hidden pt-12 pb-24 lg:pt-20">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-12">

        <div class="text-center space-y-3">
            <h1 class="text-3xl sm:text-4xl font-bold tracking-tight text-white">{{ __('app.terms_title') }}</h1>
            <p class="text-xs text-neutral-400">{{ __('app.terms_last_updated') }}</p>
        </div>

        <div class="prose prose-invert max-w-none text-xs sm:text-sm text-neutral-300 space-y-8 rounded-3xl bg-neutral-900/60 border border-neutral-800 p-8 sm:p-12 leading-relaxed">
            <div class="px-4 py-3 rounded-lg bg-amber-500/10 border border-amber-500/30 text-amber-300 text-xs">
                Notice: These terms are provided as a general service overview and are subject to formal legal review before commercial launch.
            </div>

            <section class="space-y-3">
                <h2 class="text-lg font-bold text-white">1. Scope of Service</h2>
                <p class="text-neutral-400">
                    These Terms govern your access to and use of the CurtissTax software platform at <span class="font-mono text-neutral-300">taxinvoice.trycurtiss.com</span>. By registering an account, you agree to use the service in accordance with applicable laws.
                </p>
            </section>

            <section class="space-y-3">
                <h2 class="text-lg font-bold text-white">2. Independent Software & Tax Responsibility</h2>
                <p class="text-neutral-400">
                    CurtissTax is an independent business invoicing and record-management software tool. It is not affiliated with, endorsed by, or integrated with the Inland Revenue Department (IRD) or any government authority, and does not provide tax, accounting, or legal advice. You are solely responsible for verifying your tax registration status, Taxpayer Identification Numbers (TIN), VAT registration details, tax rates, and statutory compliance under applicable Sri Lankan law.
                </p>
            </section>

            <section class="space-y-3">
                <h2 class="text-lg font-bold text-white">3. Account & Organization Structure</h2>
                <p class="text-neutral-400">
                    One registered owner account corresponds to one business entity. You may invite authorized team members to your business workspace subject to the user limits of your active plan. You are responsible for safeguarding your login credentials and all activity performed under your account.
                </p>
            </section>

            <section class="space-y-3">
                <h2 class="text-lg font-bold text-white">4. 7-Day Free Trial & Subscriptions</h2>
                <p class="text-neutral-400">
                    New business accounts receive one 7-day free trial. Upon trial or subscription expiration, access to business modules is suspended until an active subscription is renewed, while historical records remain preserved in accordance with our data retention policies.
                </p>
            </section>

            <section class="space-y-3">
                <h2 class="text-lg font-bold text-white">5. Limitation of Liability</h2>
                <p class="text-neutral-400">
                    The platform is provided on an "as is" and "as available" basis without warranties of uninterrupted availability or statutory compliance. To the extent permitted by applicable law, CurtissTax is not liable for indirect, incidental, or consequential damages arising from use of the service.
                </p>
            </section>
        </div>

    </div>
</div>
@endsection
