<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0f172a">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CurtissTax">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/icons/icon-192.png">
    <script>
        (function () {
            try {
                var theme = localStorage.getItem('ct_theme') || 'light';
                if (theme === 'dark') {
                    document.documentElement.classList.add('dark');
                } else {
                    document.documentElement.classList.remove('dark');
                }
            } catch (e) {}
        })();
    </script>

    <!-- Primary Meta Tags -->
    @php
        $canonicalUrl = url()->current();
        $appUrl = config('app.url');
        if ($appUrl && !str_contains($appUrl, 'localhost') && !str_contains($appUrl, '127.0.0.1')) {
            $canonicalUrl = rtrim($appUrl, '/') . request()->getPathInfo();
        }
    @endphp
    <title>@yield('title', __('app.lp_seo_title'))</title>
    <meta name="title" content="@yield('title', __('app.lp_seo_title'))">
    <meta name="description" content="@yield('meta_description', __('app.lp_seo_desc'))">
    <meta name="keywords" content="Sri Lanka tax invoice, VAT invoice Sri Lanka, commercial invoice Sri Lanka, CurtissTax, LKR invoicing">
    <meta name="author" content="CurtissTax">
    <link rel="canonical" href="{{ $canonicalUrl }}">

    <!-- Open Graph / Facebook -->
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ $canonicalUrl }}">
    <meta property="og:title" content="@yield('title', __('app.lp_seo_title'))">
    <meta property="og:description" content="@yield('meta_description', __('app.lp_seo_desc'))">
    <meta property="og:site_name" content="CurtissTax">
    <meta property="og:locale" content="{{ app()->getLocale() === 'si' ? 'si_LK' : (app()->getLocale() === 'ta' ? 'ta_LK' : 'en_LK') }}">

    <!-- Twitter -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="@yield('title', __('app.lp_seo_title'))">
    <meta name="twitter:description" content="@yield('meta_description', __('app.lp_seo_desc'))">

    <!-- Google Fonts: Inter & Sinhala/Tamil Unicode support -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Noto+Sans+Sinhala:wght@400;500;600;700&family=Noto+Sans+Tamil:wght@400;500;600;700&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
    @stack('head')
</head>
<body class="bg-neutral-50 text-neutral-900 dark:bg-neutral-950 dark:text-neutral-100 min-h-screen font-sans selection:bg-neutral-800 selection:text-white antialiased flex flex-col">
    @yield('body')

    @stack('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            if (window.renderLucide) {
                window.renderLucide();
            }
            if ('serviceWorker' in navigator) {
                navigator.serviceWorker.register('/sw.js').catch(function () {});
            }
        });
    </script>
</body>
</html>
