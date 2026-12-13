<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

class SubscriptionPlanSeeder extends Seeder
{
    public function run()
    {
        // Deactivate legacy multi-tier plans without deleting historical FK references
        SubscriptionPlan::whereIn('slug', ['starter', 'professional', 'enterprise'])
            ->update(['is_active' => false]);

        $plans = [
            [
                'name' => '7-Day Free Trial',
                'slug' => 'free-trial',
                'billing_period' => 'trial',
                'duration_months' => null,
                'duration_days' => 7,
                'description' => '7-day full access trial for new businesses (one trial per account/business).',
                'price_lkr_monthly' => 0.00,
                'price_lkr_annually' => 0.00,
                'price_lkr' => 0.00,
                'max_users' => null,
                'max_invoices_per_month' => null,
                'max_branches' => null,
                'features' => [
                    'unlimited_users' => true,
                    'unlimited_branches' => true,
                    'vat_invoicing' => true,
                    'trilingual_pdf' => true,
                    'audit_log' => true,
                ],
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'name' => 'Monthly Plan',
                'slug' => 'monthly',
                'billing_period' => 'monthly',
                'duration_months' => 1,
                'duration_days' => null,
                'description' => 'Full CurtissTax access billed monthly (1 calendar month). Unlimited users and branches.',
                'price_lkr_monthly' => 2499.00,
                'price_lkr_annually' => 0.00,
                'price_lkr' => 2499.00,
                'max_users' => null,
                'max_invoices_per_month' => null,
                'max_branches' => null,
                'features' => [
                    'unlimited_users' => true,
                    'unlimited_branches' => true,
                    'vat_invoicing' => true,
                    'trilingual_pdf' => true,
                    'audit_log' => true,
                ],
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'name' => 'Yearly Plan',
                'slug' => 'yearly',
                'billing_period' => 'yearly',
                'duration_months' => 12,
                'duration_days' => null,
                'description' => 'Full CurtissTax access billed annually (12 calendar months). Unlimited users and branches.',
                'price_lkr_monthly' => 0.00,
                'price_lkr_annually' => 25000.00,
                'price_lkr' => 25000.00,
                'max_users' => null,
                'max_invoices_per_month' => null,
                'max_branches' => null,
                'features' => [
                    'unlimited_users' => true,
                    'unlimited_branches' => true,
                    'vat_invoicing' => true,
                    'trilingual_pdf' => true,
                    'audit_log' => true,
                ],
                'is_active' => true,
                'sort_order' => 3,
            ],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::updateOrCreate(['slug' => $plan['slug']], $plan);
        }
    }
}
