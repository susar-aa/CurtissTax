<?php

namespace App\Models;

use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class CommercialInvoiceHistory extends Model
{
    use HasFactory, BelongsToBusiness;

    public const UPDATED_AT = null;

    protected $fillable = [
        'business_id',
        'commercial_invoice_id',
        'user_id',
        'event',
        'from_status',
        'to_status',
        'notes',
        'metadata',
        'created_at',
    ];

    protected $casts = [
        'metadata' => 'array',
        'created_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::updating(function () {
            throw new LogicException('Commercial invoice history records are immutable.');
        });

        static::deleting(function () {
            throw new LogicException('Commercial invoice history records cannot be deleted.');
        });
    }

    public function invoice()
    {
        return $this->belongsTo(CommercialInvoice::class, 'commercial_invoice_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
