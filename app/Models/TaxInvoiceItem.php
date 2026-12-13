<?php

namespace App\Models;

use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class TaxInvoiceItem extends Model
{
    use HasFactory, BelongsToBusiness;

    protected $fillable = [
        'business_id',
        'tax_invoice_id',
        'line_number',
        'product_id',
        'item_type',
        'item_code',
        'description',
        'unit_of_measure',
        'quantity',
        'unit_price',
        'discount_amount',
        'is_vat_inclusive',
        'vat_rule_id',
        'vat_rule_code',
        'vat_category',
        'vat_supply_type',
        'vat_rate',
        'vat_legal_reference',
        'eligibility_confirmed',
        'is_integral_to_taxable_supply',
        'integral_disclosure_reason',
        'net_amount',
        'vat_amount',
        'gross_amount',
    ];

    protected $casts = [
        'line_number' => 'integer',
        'quantity' => 'decimal:4',
        'unit_price' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'is_vat_inclusive' => 'boolean',
        'vat_rate' => 'decimal:2',
        'eligibility_confirmed' => 'boolean',
        'is_integral_to_taxable_supply' => 'boolean',
        'net_amount' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'gross_amount' => 'decimal:2',
    ];

    protected static function booted()
    {
        static::saving(function (TaxInvoiceItem $item) {
            $invoice = TaxInvoice::withoutGlobalScopes()->find($item->tax_invoice_id);
            if ($invoice && $invoice->status === TaxInvoice::STATUS_ISSUED) {
                throw new LogicException('Line items of an issued tax invoice are immutable.');
            }

            if ($item->product_id !== null) {
                $ownsProduct = Product::withoutGlobalScopes()
                    ->where('id', $item->product_id)
                    ->where('business_id', $item->business_id)
                    ->exists();

                if (!$ownsProduct) {
                    throw new LogicException('An invoice line cannot reference a product belonging to another business.');
                }
            }
        });

        static::deleting(function (TaxInvoiceItem $item) {
            $invoice = TaxInvoice::withoutGlobalScopes()->find($item->tax_invoice_id);
            if ($invoice && $invoice->status === TaxInvoice::STATUS_ISSUED) {
                throw new LogicException('Line items of an issued tax invoice cannot be deleted.');
            }
        });
    }

    public function invoice()
    {
        return $this->belongsTo(TaxInvoice::class, 'tax_invoice_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function vatRule()
    {
        return $this->belongsTo(VatRule::class);
    }
}
