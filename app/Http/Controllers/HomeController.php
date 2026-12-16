<?php

namespace App\Http\Controllers;

use App\Models\SubscriptionPlan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class HomeController extends Controller
{
    public function index()
    {
        $plans = SubscriptionPlan::where('is_active', true)
            ->where('slug', '!=', 'free-trial')
            ->orderBy('sort_order', 'asc')
            ->get(['id', 'name', 'slug', 'billing_period', 'duration_months', 'description', 'price_lkr', 'price_lkr_monthly', 'price_lkr_annually', 'max_users', 'max_invoices_per_month', 'max_branches', 'features']);

        return view('public.home', compact('plans'));
    }

    public function pricing()
    {
        $plans = SubscriptionPlan::where('is_active', true)
            ->where('slug', '!=', 'free-trial')
            ->orderBy('sort_order', 'asc')
            ->get(['id', 'name', 'slug', 'billing_period', 'duration_months', 'description', 'price_lkr', 'price_lkr_monthly', 'price_lkr_annually', 'max_users', 'max_invoices_per_month', 'max_branches', 'features']);

        return view('public.pricing', compact('plans'));
    }

    public function features()
    {
        return view('public.features');
    }

    public function about()
    {
        return view('public.about');
    }

    public function contact()
    {
        return view('public.contact');
    }

    public function submitContact(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'business_name' => ['nullable', 'string', 'max:150'],
            'message' => ['required', 'string', 'min:10', 'max:3000'],
        ]);

        Log::info('Public contact inquiry received', [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'business_name' => $validated['business_name'] ?? null,
            'ip' => $request->ip(),
        ]);

        $supportEmail = config('mail.from.address');
        if ($supportEmail && !str_contains($supportEmail, 'example.com')) {
            try {
                Mail::raw(
                    "Name: {$validated['name']}\nEmail: {$validated['email']}\nPhone: " . ($validated['phone'] ?? '-') . "\nBusiness: " . ($validated['business_name'] ?? '-') . "\n\nMessage:\n{$validated['message']}",
                    function ($mail) use ($supportEmail, $validated) {
                        $mail->to($supportEmail)
                            ->replyTo($validated['email'], $validated['name'])
                            ->subject('CurtissTax Contact Inquiry from ' . $validated['name']);
                    }
                );
            } catch (\Throwable $e) {
                Log::warning('Could not dispatch contact email notification', ['error' => $e->getMessage()]);
            }
        }

        return redirect()->route('contact')->with('status', __('app.contact_msg_sent'));
    }

    public function sitemap()
    {
        $base = rtrim(config('app.url') ?: 'https://taxinvoice.trycurtiss.com', '/');
        if (str_contains($base, 'localhost') || str_contains($base, '127.0.0.1')) {
            $base = 'https://taxinvoice.trycurtiss.com';
        }

        $urls = [
            ['loc' => $base . '/', 'priority' => '1.0', 'changefreq' => 'weekly'],
            ['loc' => $base . '/features', 'priority' => '0.8', 'changefreq' => 'monthly'],
            ['loc' => $base . '/pricing', 'priority' => '0.9', 'changefreq' => 'weekly'],
            ['loc' => $base . '/about', 'priority' => '0.6', 'changefreq' => 'monthly'],
            ['loc' => $base . '/contact', 'priority' => '0.6', 'changefreq' => 'monthly'],
            ['loc' => $base . '/terms', 'priority' => '0.4', 'changefreq' => 'yearly'],
            ['loc' => $base . '/privacy', 'priority' => '0.4', 'changefreq' => 'yearly'],
        ];

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $u) {
            $xml .= "  <url>\n";
            $xml .= '    <loc>' . e($u['loc']) . "</loc>\n";
            $xml .= '    <changefreq>' . $u['changefreq'] . "</changefreq>\n";
            $xml .= '    <priority>' . $u['priority'] . "</priority>\n";
            $xml .= "  </url>\n";
        }
        $xml .= '</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function terms()
    {
        return view('public.terms');
    }

    public function privacy()
    {
        return view('public.privacy');
    }

    public function setLocale(string $locale)
    {
        if (in_array($locale, ['en', 'si', 'ta'])) {
            session(['locale' => $locale]);
            if (auth()->check()) {
                auth()->user()->update(['locale' => $locale]);
            }
        }

        return redirect()->back();
    }
}
