<?php

namespace App\Models;

use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class TaxInvoiceHistory extends Model
{
    use HasFactory, BelongsToBusiness;

    public const UPDATED_AT = null;

    public const ALLOWED_EVENTS = [
        'draft_created',
        'draft_updated',
        'issued',
    ];

    protected $fillable = [
        'business_id',
        'tax_invoice_id',
        'event',
        'from_status',
        'to_status',
        'performed_by_user_id',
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
        static::creating(function (TaxInvoiceHistory $history) {
            if (!in_array($history->event, self::ALLOWED_EVENTS, true)) {
                throw new LogicException("Invalid tax invoice history event [{$history->event}].");
            }

            $invoice = TaxInvoice::withoutGlobalScopes()
                ->where('id', $history->tax_invoice_id)
                ->where('business_id', $history->business_id)
                ->first();

            if (!$invoice) {
                throw new LogicException('Tax invoice history must reference an invoice belonging to the same business.');
            }

            if ($invoice->status === TaxInvoice::STATUS_ISSUED && $history->event !== 'issued') {
                throw new LogicException('Unauthorized history event cannot be inserted for an already-issued tax invoice.');
            }
        });

        static::updating(function () {
            throw new LogicException('Tax invoice history records are immutable.');
        });

        static::deleting(function (TaxInvoiceHistory $history) {
            $invoice = TaxInvoice::withoutGlobalScopes()->find($history->tax_invoice_id);
            if ($invoice && $invoice->status === TaxInvoice::STATUS_ISSUED) {
                throw new LogicException('Cannot delete history of an issued tax invoice.');
            }
        });
    }

    public function invoice()
    {
        return $this->belongsTo(TaxInvoice::class, 'tax_invoice_id');
    }

    public function performer()
    {
        return $this->belongsTo(User::class, 'performed_by_user_id');
    }
}
