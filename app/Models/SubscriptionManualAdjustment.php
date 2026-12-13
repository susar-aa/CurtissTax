<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class SubscriptionManualAdjustment extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'business_id',
        'admin_user_id',
        'admin_name_snapshot',
        'admin_email_snapshot',
        'subscription_plan_id',
        'business_subscription_id',
        'action_type',
        'reason',
        'previous_state',
        'new_state',
        'performed_at',
        'created_at',
    ];

    protected $casts = [
        'previous_state' => 'array',
        'new_state' => 'array',
        'performed_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::updating(function () {
            throw new LogicException('Manual subscription adjustment records are immutable.');
        });

        static::deleting(function () {
            throw new LogicException('Manual subscription adjustment records cannot be deleted.');
        });
    }

    public function business()
    {
        return $this->belongsTo(Business::class);
    }

    public function admin()
    {
        return $this->belongsTo(User::class, 'admin_user_id');
    }

    public function plan()
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function subscription()
    {
        return $this->belongsTo(BusinessSubscription::class, 'business_subscription_id');
    }
}
