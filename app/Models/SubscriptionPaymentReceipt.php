<?php

namespace App\Models;

use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class SubscriptionPaymentReceipt extends Model
{
    use HasFactory, BelongsToBusiness;

    public const UPDATED_AT = null;

    protected $fillable = [
        'business_id',
        'payment_request_id',
        'version_number',
        'storage_disk',
        'file_path',
        'original_filename',
        'mime_type',
        'file_size_bytes',
        'file_sha256',
        'uploaded_by_user_id',
        'created_at',
    ];

    protected $casts = [
        'version_number' => 'integer',
        'file_size_bytes' => 'integer',
        'created_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::updating(function () {
            throw new LogicException('Subscription payment receipts are immutable and cannot be modified.');
        });

        static::deleting(function () {
            throw new LogicException('Subscription payment receipts cannot be deleted to preserve audit history.');
        });
    }

    public function paymentRequest()
    {
        return $this->belongsTo(SubscriptionPaymentRequest::class, 'payment_request_id');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }
}
