<?php

namespace App\Models;

use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LogicException;

class SubscriptionPaymentRequest extends Model
{
    use HasFactory, BelongsToBusiness;

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'uuid',
        'business_id',
        'subscription_plan_id',
        'platform_bank_account_id',
        'plan_name_snapshot',
        'billing_period_snapshot',
        'duration_months_snapshot',
        'price_snapshot_lkr',
        'bank_account_snapshot',
        'status',
        'rejection_reason',
        'submitted_by_user_id',
        'reviewed_by_user_id',
        'submitted_at',
        'reviewed_at',
    ];

    protected $casts = [
        'duration_months_snapshot' => 'integer',
        'price_snapshot_lkr' => 'decimal:2',
        'bank_account_snapshot' => 'array',
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function (self $request) {
            if (empty($request->uuid)) {
                $request->uuid = (string) Str::uuid();
            }
        });

        static::updating(function (self $request) {
            if ($request->getOriginal('status') === self::STATUS_APPROVED) {
                throw new LogicException('Approved payment requests are immutable and cannot be modified or re-reviewed.');
            }

            $immutableSnapshots = [
                'business_id',
                'subscription_plan_id',
                'platform_bank_account_id',
                'plan_name_snapshot',
                'billing_period_snapshot',
                'duration_months_snapshot',
                'price_snapshot_lkr',
                'bank_account_snapshot',
            ];
            foreach ($immutableSnapshots as $col) {
                if ($request->isDirty($col)) {
                    throw new LogicException("Payment request snapshot field [{$col}] is immutable.");
                }
            }
        });

        static::deleting(function () {
            throw new LogicException('Subscription payment requests cannot be deleted to preserve payment history.');
        });
    }

    public function plan()
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function bankAccount()
    {
        return $this->belongsTo(PlatformBankAccount::class, 'platform_bank_account_id');
    }

    public function receipts()
    {
        return $this->hasMany(SubscriptionPaymentReceipt::class, 'payment_request_id')->orderByDesc('version_number');
    }

    public function submitter()
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }
}
