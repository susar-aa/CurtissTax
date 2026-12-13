<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SubscriptionNotificationEvent extends Model
{
    use HasFactory;

    public const EVENT_TRIAL_EXPIRY_REMINDER = 'trial_expiry_reminder';
    public const EVENT_TRIAL_EXPIRED = 'trial_expired';
    public const EVENT_PAID_RENEWAL_REMINDER = 'paid_renewal_reminder';
    public const EVENT_PAID_EXPIRED = 'paid_expired';

    public const MILESTONE_3_DAYS_BEFORE = '3_days_before';
    public const MILESTONE_1_DAY_BEFORE = '1_day_before';
    public const MILESTONE_ON_EXPIRY_DATE = 'on_expiry_date';

    public const STATUS_PENDING = 'pending';
    public const STATUS_DEFERRED = 'deferred';
    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';
    public const STATUS_PERMANENTLY_FAILED = 'permanently_failed';
    public const STATUS_SKIPPED = 'skipped';

    protected $fillable = [
        'business_id',
        'business_subscription_id',
        'event_type',
        'milestone',
        'channel',
        'recipient',
        'payload',
        'status',
        'attempts',
        'max_attempts',
        'last_error',
        'next_retry_at',
        'sent_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'attempts' => 'integer',
        'max_attempts' => 'integer',
        'next_retry_at' => 'datetime',
        'sent_at' => 'datetime',
    ];

    public function business()
    {
        return $this->belongsTo(Business::class);
    }

    public function subscription()
    {
        return $this->belongsTo(BusinessSubscription::class, 'business_subscription_id');
    }
}
