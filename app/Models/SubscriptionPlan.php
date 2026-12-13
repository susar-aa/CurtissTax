<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SubscriptionPlan extends Model
{
    use HasFactory;

    public const PERIOD_TRIAL = 'trial';
    public const PERIOD_MONTHLY = 'monthly';
    public const PERIOD_YEARLY = 'yearly';

    protected $fillable = [
        'name',
        'slug',
        'billing_period',
        'duration_months',
        'duration_days',
        'description',
        'price_lkr_monthly',
        'price_lkr_annually',
        'price_lkr',
        'max_users',
        'max_invoices_per_month',
        'max_branches',
        'features',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'price_lkr_monthly' => 'decimal:2',
        'price_lkr_annually' => 'decimal:2',
        'price_lkr' => 'decimal:2',
        'duration_months' => 'integer',
        'duration_days' => 'integer',
        'features' => 'array',
        'is_active' => 'boolean',
        'max_users' => 'integer',
        'max_invoices_per_month' => 'integer',
        'max_branches' => 'integer',
        'sort_order' => 'integer',
    ];

    public function subscriptions()
    {
        return $this->hasMany(BusinessSubscription::class, 'plan_id');
    }

    public function effectivePrice(): string
    {
        if ((float) $this->price_lkr > 0) {
            return number_format((float) $this->price_lkr, 2, '.', '');
        }

        if ($this->billing_period === self::PERIOD_YEARLY) {
            return number_format((float) $this->price_lkr_annually, 2, '.', '');
        }

        return number_format((float) $this->price_lkr_monthly, 2, '.', '');
    }
}
