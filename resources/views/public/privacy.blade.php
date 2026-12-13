@extends('layouts.public')

@section('title', __('app.privacy_title') . ' – ' . __('app.brand'))

@section('content')
<div class="relative overflow-hidden pt-12 pb-24 lg:pt-20">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-12">

        <div class="text-center space-y-3">
            <h1 class="text-3xl sm:text-4xl font-bold tracking-tight text-white">{{ __('app.privacy_title') }}</h1>
            <p class="text-xs text-neutral-400">{{ __('app.privacy_last_updated') }}</p>
        </div>

        <div class="prose prose-invert max-w-none text-xs sm:text-sm text-neutral-300 space-y-8 rounded-3xl bg-neutral-900/60 border border-neutral-800 p-8 sm:p-12 leading-relaxed">
            <div class="px-4 py-3 rounded-lg bg-amber-500/10 border border-amber-500/30 text-amber-300 text-xs">
                Notice: This Privacy Policy is a general overview pending formal legal review and finalization of legal entity contact details.
            </div>

            <section class="space-y-3">
                <h2 class="text-lg font-bold text-white">1. Overview</h2>
                <p class="text-neutral-400">
                    This Privacy Policy describes how CurtissTax collects, uses, and handles information provided when you register for and use our invoicing platform.
                </p>
            </section>

            <section class="space-y-3">
                <h2 class="text-lg font-bold text-white">2. Data We Collect</h2>
                <ul class="list-disc list-inside text-neutral-400 space-y-1.5">
                    <li><strong class="text-white">Account Information:</strong> Name, email address, phone number, and hashed password credentials.</li>
                    <li><strong class="text-white">Business Profile Data:</strong> Business registration number (BRN), Taxpayer Identification Number (TIN), VAT registration details, business address, and bank details you choose to enter.</li>
                    <li><strong class="text-white">Operational & Audit Logs:</strong> Activity timestamps, IP addresses, and workspace configuration records.</li>
                </ul>
            </section>

            <section class="space-y-3">
                <h2 class="text-lg font-bold text-white">3. Workspace Isolation & Security Controls</h2>
                <p class="text-neutral-400">
                    CurtissTax uses tenant-scoped database queries (<span class="font-mono text-neutral-300">business_id</span> scoping) and session authentication controls designed to separate each business workspace. While we apply reasonable technical safeguards, no online service can guarantee absolute security, and users are responsible for maintaining strong passwords and securing their own devices.
                </p>
            </section>

            <section class="space-y-3">
                <h2 class="text-lg font-bold text-white">4. Data Retention & Third Parties</h2>
                <p class="text-neutral-400">
                    When a trial or subscription expires, existing records remain accessible in read-only mode subject to active retention policies. We do not sell or rent your business data to third parties.
                </p>
            </section>

            <section class="space-y-3">
                <h2 class="text-lg font-bold text-white">5. Privacy Inquiries</h2>
                <p class="text-neutral-400">
                    If you have questions regarding your data or wish to request account assistance, please reach out via our <a href="{{ route('contact') }}" class="text-white underline hover:text-neutral-300">Contact page</a>.
                </p>
            </section>
        </div>

    </div>
</div>
@endsection
