@extends('layouts.base')

@section('body')
<div class="flex flex-col min-h-screen" x-data="{ mobileMenuOpen: false }">
    <!-- Public Navigation Bar -->
    <header class="border-b border-neutral-800/80 bg-neutral-950/90 backdrop-blur sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
            <div class="flex items-center space-x-8">
                <a href="{{ route('home') }}" class="flex items-center space-x-2.5 group">
                    <div class="w-8 h-8 rounded-lg bg-white flex items-center justify-center text-neutral-950 font-extrabold text-base shadow-sm group-hover:scale-105 transition-transform">
                        C
                    </div>
                    <span class="font-bold text-lg tracking-tight text-white">Curtiss<span class="text-neutral-400">Tax</span></span>
                </a>
                <nav class="hidden md:flex items-center space-x-7 text-sm font-medium text-neutral-400">
                    <a href="{{ route('home') }}" class="hover:text-white transition-colors {{ request()->routeIs('home') ? 'text-white font-semibold' : '' }}">{{ __('app.nav_home') }}</a>
                    <a href="{{ route('features') }}" class="hover:text-white transition-colors {{ request()->routeIs('features') ? 'text-white font-semibold' : '' }}">{{ __('app.nav_features') }}</a>
                    <a href="{{ route('pricing') }}" class="hover:text-white transition-colors {{ request()->routeIs('pricing') ? 'text-white font-semibold' : '' }}">{{ __('app.nav_pricing') }}</a>
                    <a href="{{ route('about') }}" class="hover:text-white transition-colors {{ request()->routeIs('about') ? 'text-white font-semibold' : '' }}">{{ __('app.nav_about') }}</a>
                    <a href="{{ route('contact') }}" class="hover:text-white transition-colors {{ request()->routeIs('contact') ? 'text-white font-semibold' : '' }}">{{ __('app.nav_contact') }}</a>
                </nav>
            </div>

            <div class="flex items-center space-x-3 sm:space-x-4">
                <!-- Theme Switcher -->
                @include('components.theme-toggle')

                <!-- Language Selector -->
                @include('components.language-selector')

                @auth
                    <a href="{{ route('app.dashboard') }}" class="text-xs sm:text-sm font-medium bg-neutral-900 hover:bg-neutral-800 text-white px-3.5 py-1.5 rounded-lg border border-neutral-700 transition flex items-center space-x-1.5">
                        <i data-lucide="layout-dashboard" class="w-3.5 h-3.5"></i>
                        <span>{{ __('app.nav_dashboard') }}</span>
                    </a>
                @else
                    <a href="{{ route('login') }}" class="hidden sm:inline-block text-xs sm:text-sm font-medium text-neutral-300 hover:text-white transition">
                        {{ __('app.nav_login') }}
                    </a>
                    <a href="{{ route('register') }}" class="text-xs sm:text-sm font-semibold bg-white text-neutral-950 hover:bg-neutral-200 px-3.5 sm:px-4 py-1.5 rounded-lg transition shadow-sm">
                        {{ __('app.nav_register') }}
                    </a>
                @endauth

                <!-- Mobile menu button -->
                <button @click="mobileMenuOpen = !mobileMenuOpen"
                        type="button"
                        class="md:hidden text-neutral-400 hover:text-white p-1 rounded-md focus:outline-none"
                        aria-label="Toggle Navigation">
                    <i :data-lucide="mobileMenuOpen ? 'x' : 'menu'" class="w-5 h-5"></i>
                </button>
            </div>
        </div>

        <!-- Mobile Navigation Menu -->
        <div x-show="mobileMenuOpen"
             x-transition:enter="transition ease-out duration-150"
             x-transition:enter-start="opacity-0 -translate-y-2"
             x-transition:enter-end="opacity-100 translate-y-0"
             x-transition:leave="transition ease-in duration-100"
             x-transition:leave-start="opacity-100 translate-y-0"
             x-transition:leave-end="opacity-0 -translate-y-2"
             class="md:hidden border-b border-neutral-800 bg-neutral-950 px-4 pt-2 pb-4 space-y-2 text-sm"
             style="display: none;">
            <a href="{{ route('home') }}" class="block px-3 py-2 rounded-lg text-neutral-300 hover:text-white hover:bg-neutral-900 {{ request()->routeIs('home') ? 'bg-neutral-900 text-white font-semibold' : '' }}">{{ __('app.nav_home') }}</a>
            <a href="{{ route('features') }}" class="block px-3 py-2 rounded-lg text-neutral-300 hover:text-white hover:bg-neutral-900 {{ request()->routeIs('features') ? 'bg-neutral-900 text-white font-semibold' : '' }}">{{ __('app.nav_features') }}</a>
            <a href="{{ route('pricing') }}" class="block px-3 py-2 rounded-lg text-neutral-300 hover:text-white hover:bg-neutral-900 {{ request()->routeIs('pricing') ? 'bg-neutral-900 text-white font-semibold' : '' }}">{{ __('app.nav_pricing') }}</a>
            <a href="{{ route('about') }}" class="block px-3 py-2 rounded-lg text-neutral-300 hover:text-white hover:bg-neutral-900 {{ request()->routeIs('about') ? 'bg-neutral-900 text-white font-semibold' : '' }}">{{ __('app.nav_about') }}</a>
            <a href="{{ route('contact') }}" class="block px-3 py-2 rounded-lg text-neutral-300 hover:text-white hover:bg-neutral-900 {{ request()->routeIs('contact') ? 'bg-neutral-900 text-white font-semibold' : '' }}">{{ __('app.nav_contact') }}</a>
            @guest
                <div class="pt-2 border-t border-neutral-800 flex items-center justify-between px-3">
                    <a href="{{ route('login') }}" class="text-neutral-300 hover:text-white">{{ __('app.nav_login') }}</a>
                    <a href="{{ route('register') }}" class="text-xs font-semibold bg-white text-neutral-950 px-3 py-1.5 rounded-lg">{{ __('app.nav_register') }}</a>
                </div>
            @endguest
        </div>
    </header>

    <!-- Main Public Content -->
    <main class="flex-1">
        @yield('content')
    </main>

    <!-- Footer -->
    <footer class="border-t border-neutral-800 bg-neutral-950 text-neutral-400 text-xs">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-14 space-y-10">
            <!-- Brand & Contact Summary -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-6 pb-8 border-b border-neutral-900">
                <div class="space-y-2 max-w-md">
                    <div class="flex items-center space-x-2.5">
                        <div class="w-7 h-7 rounded-lg bg-white flex items-center justify-center text-neutral-950 font-bold text-sm">
                            C
                        </div>
                        <span class="font-bold text-base text-white tracking-tight">Curtiss<span class="text-neutral-400">Tax</span></span>
                    </div>
                    <p class="text-neutral-400 text-xs leading-relaxed">
                        {{ __('app.tagline') }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-x-6 gap-y-2 text-xs text-neutral-400">
                    <span class="inline-flex items-center gap-1.5">
                        <i data-lucide="map-pin" class="w-3.5 h-3.5 text-neutral-500"></i>
                        <span>Colombo, Sri Lanka</span>
                    </span>
                    @if(config('mail.from.address') && !str_contains(config('mail.from.address'), 'example.com'))
                        <a href="mailto:{{ config('mail.from.address') }}" class="inline-flex items-center gap-1.5 hover:text-white transition font-mono">
                            <i data-lucide="mail" class="w-3.5 h-3.5 text-neutral-500"></i>
                            <span>{{ config('mail.from.address') }}</span>
                        </a>
                    @endif
                    <span class="inline-flex items-center gap-1.5 font-mono">
                        <i data-lucide="globe" class="w-3.5 h-3.5 text-neutral-500"></i>
                        <span>{{ parse_url(config('app.url'), PHP_URL_HOST) ?: 'taxinvoice.trycurtiss.com' }}</span>
                    </span>
                    <div>
                        @include('components.language-selector')
                    </div>
                </div>
            </div>

            <!-- 4-Column Footer Links -->
            <div class="grid grid-cols-2 md:grid-cols-4 gap-8">
                <!-- Col 1: Product -->
                <div class="space-y-3">
                    <h3 class="text-xs font-semibold text-white uppercase tracking-wider">{{ __('app.lp_footer_col_product') }}</h3>
                    <ul class="space-y-2">
                        <li><a href="{{ route('features') }}" class="hover:text-white transition">{{ __('app.nav_features') }}</a></li>
                        <li><a href="{{ route('pricing') }}" class="hover:text-white transition">{{ __('app.nav_pricing') }}</a></li>
                        <li><a href="{{ route('home') }}#sample-invoice" class="hover:text-white transition">{{ __('app.lp_footer_tax_invoices') }}</a></li>
                        <li><a href="{{ route('home') }}#business-types" class="hover:text-white transition">{{ __('app.lp_footer_comm_invoices') }}</a></li>
                    </ul>
                </div>

                <!-- Col 2: Resources -->
                <div class="space-y-3">
                    <h3 class="text-xs font-semibold text-white uppercase tracking-wider">{{ __('app.lp_footer_col_resources') }}</h3>
                    <ul class="space-y-2">
                        <li><a href="{{ route('home') }}#faq" class="hover:text-white transition">{{ __('app.lp_footer_faqs') }}</a></li>
                        <li><a href="{{ route('home') }}#how-it-works" class="hover:text-white transition">{{ __('app.lp_footer_help_centre') }}</a></li>
                        <li><a href="{{ route('features') }}" class="hover:text-white transition">{{ __('app.lp_footer_user_guide') }}</a></li>
                        <li><a href="{{ route('contact') }}" class="hover:text-white transition">{{ __('app.lp_footer_contact_support') }}</a></li>
                    </ul>
                </div>

                <!-- Col 3: Company -->
                <div class="space-y-3">
                    <h3 class="text-xs font-semibold text-white uppercase tracking-wider">{{ __('app.lp_footer_col_company') }}</h3>
                    <ul class="space-y-2">
                        <li><a href="{{ route('about') }}" class="hover:text-white transition">{{ __('app.lp_footer_about_us') }}</a></li>
                        <li><a href="{{ route('contact') }}" class="hover:text-white transition">{{ __('app.nav_contact') }}</a></li>
                        <li><a href="{{ route('home') }}" class="hover:text-white transition">{{ __('app.lp_footer_curtiss') }}</a></li>
                    </ul>
                </div>

                <!-- Col 4: Legal -->
                <div class="space-y-3">
                    <h3 class="text-xs font-semibold text-white uppercase tracking-wider">{{ __('app.lp_footer_col_legal') }}</h3>
                    <ul class="space-y-2">
                        <li><a href="{{ route('terms') }}" class="hover:text-white transition">{{ __('app.lp_footer_terms') }}</a></li>
                        <li><a href="{{ route('privacy') }}" class="hover:text-white transition">{{ __('app.lp_footer_privacy') }}</a></li>
                        <li><a href="{{ route('home') }}#payment-process" class="hover:text-white transition">{{ __('app.lp_footer_sub_policy') }}</a></li>
                    </ul>
                </div>
            </div>

            <!-- Bottom Bar -->
            <div class="pt-8 border-t border-neutral-900 flex flex-col lg:flex-row items-start lg:items-center justify-between text-neutral-500 gap-4">
                <div class="space-y-1">
                    <div>&copy; {{ date('Y') }} CurtissTax. {{ __('app.all_rights_reserved') }}</div>
                    <p class="text-[11px] text-neutral-500">{{ __('app.lp_footer_disclaimer') }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-4 text-[11px] shrink-0">
                    <a href="https://www.trycurtiss.com"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-neutral-900 border border-neutral-800 hover:border-neutral-700 text-neutral-300 hover:text-white transition">
                        <i data-lucide="layers" class="w-3.5 h-3.5 text-neutral-400"></i>
                        <span>Designed &amp; Developed with <strong class="font-bold tracking-wide text-white">CURTISS</strong></span>
                        <span class="text-neutral-600">·</span>
                        <span class="font-medium text-neutral-200">www.trycurtiss.com</span>
                        <i data-lucide="arrow-up-right" class="w-3 h-3 text-neutral-400"></i>
                    </a>
                    <span class="flex items-center space-x-1.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                        <span class="text-neutral-400">English • සිංහල • தமிழ்</span>
                    </span>
                    <span class="font-mono">LKR</span>
                </div>
            </div>
        </div>
    </footer>
</div>
@endsection
