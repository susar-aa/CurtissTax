<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BusinessSubscription extends Model
{
    use HasFactory;

    public const STATUS_TRIAL = 'trial';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_CANCELED = 'canceled';

    protected $fillable = [
        'business_id',
        'plan_id',
        'billing_cycle',
        'billing_period',
        'duration_months',
        'status',
        'starts_at',
        'ends_at',
        'trial_ends_at',
        'canceled_at',
        'approved_at',
        'approved_by_user_id',
        'previous_subscription_id',
        'renewal_type',
        'amount_paid',
        'price_snapshot',
        'payment_method',
        'reference_note',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'trial_ends_at' => 'datetime',
        'canceled_at' => 'datetime',
        'approved_at' => 'datetime',
        'duration_months' => 'integer',
        'amount_paid' => 'decimal:2',
        'price_snapshot' => 'decimal:2',
    ];

    public function business()
    {
        return $this->belongsTo(Business::class);
    }

    public function plan()
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    public function previousSubscription()
    {
        return $this->belongsTo(self::class, 'previous_subscription_id');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }
}
