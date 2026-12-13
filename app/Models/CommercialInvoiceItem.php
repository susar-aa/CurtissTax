<?php

namespace App\Models;

use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class CommercialInvoiceItem extends Model
{
    use HasFactory, BelongsToBusiness;

    protected $fillable = [
        'business_id',
        'commercial_invoice_id',
        'line_number',
        'product_id',
        'item_type',
        'item_code',
        'description',
        'unit_of_measure',
        'quantity',
        'unit_price',
        'discount_amount',
        'line_total',
    ];

    protected $casts = [
        'line_number' => 'integer',
        'quantity' => 'decimal:4',
        'unit_price' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'line_total' => 'decimal:2',
    ];

    protected static function booted()
    {
        static::creating(function (self $item) {
            $invoice = CommercialInvoice::withoutGlobalScopes()->find($item->commercial_invoice_id);
            if ($invoice && !$invoice->isDraft()) {
                throw new LogicException('Cannot add items to a non-draft commercial invoice.');
            }
        });

        static::updating(function (self $item) {
            $invoice = CommercialInvoice::withoutGlobalScopes()->find($item->commercial_invoice_id);
            if ($invoice && !$invoice->isDraft()) {
                throw new LogicException('Cannot modify items of a non-draft commercial invoice.');
            }
        });

        static::deleting(function (self $item) {
            $invoice = CommercialInvoice::withoutGlobalScopes()->find($item->commercial_invoice_id);
            if ($invoice && !$invoice->isDraft()) {
                throw new LogicException('Cannot delete items of a non-draft commercial invoice.');
            }
        });
    }

    public function invoice()
    {
        return $this->belongsTo(CommercialInvoice::class, 'commercial_invoice_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
