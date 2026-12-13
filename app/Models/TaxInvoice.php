<?php

namespace App\Models;

use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LogicException;

class TaxInvoice extends Model
{
    use HasFactory, BelongsToBusiness;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_ISSUED = 'issued';

    public const PRICING_EXCLUSIVE = 'exclusive';
    public const PRICING_INCLUSIVE = 'inclusive';

    protected $fillable = [
        'uuid',
        'business_id',
        'branch_id',
        'customer_id',
        'tax_invoice_number_log_id',
        'status',
        'invoice_number',
        'branch_code',
        'invoice_locale',
        'currency',
        'invoice_date',
        'supply_date',
        'payment_terms',
        'due_date',
        'pricing_mode',
        'supplier_name',
        'supplier_legal_name',
        'supplier_registration_number',
        'supplier_tin',
        'supplier_vat_number',
        'supplier_address',
        'supplier_phone',
        'supplier_email',
        'customer_type',
        'customer_name',
        'customer_code',
        'customer_tin',
        'customer_is_vat_registered',
        'customer_vat_number',
        'customer_contact_person',
        'customer_phone',
        'customer_email',
        'customer_billing_address',
        'customer_shipping_address',
        'subtotal_before_discount',
        'discount_total',
        'net_total',
        'taxable_amount',
        'zero_rated_amount',
        'exempt_amount',
        'out_of_scope_amount',
        'vat_total',
        'grand_total',
        'notes',
        'terms',
        'payment_instructions',
        'show_bank_details',
        'bank_details_snapshot',
        'issued_at',
        'issued_by_user_id',
        'created_by_user_id',
        'updated_by_user_id',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'supply_date' => 'date',
        'due_date' => 'date',
        'issued_at' => 'datetime',
        'customer_is_vat_registered' => 'boolean',
        'show_bank_details' => 'boolean',
        'bank_details_snapshot' => 'array',
        'subtotal_before_discount' => 'decimal:2',
        'discount_total' => 'decimal:2',
        'net_total' => 'decimal:2',
        'taxable_amount' => 'decimal:2',
        'zero_rated_amount' => 'decimal:2',
        'exempt_amount' => 'decimal:2',
        'out_of_scope_amount' => 'decimal:2',
        'vat_total' => 'decimal:2',
        'grand_total' => 'decimal:2',
    ];

    protected static function booted()
    {
        static::creating(function (TaxInvoice $invoice) {
            if (empty($invoice->uuid)) {
                $invoice->uuid = (string) Str::uuid();
            }
            if (empty($invoice->currency)) {
                $invoice->currency = 'LKR';
            }
        });

        static::updating(function (TaxInvoice $invoice) {
            if ($invoice->getOriginal('status') === self::STATUS_ISSUED) {
                throw new LogicException('Issued tax invoices are immutable and cannot be modified.');
            }
        });

        static::deleting(function (TaxInvoice $invoice) {
            if ($invoice->getOriginal('status') === self::STATUS_ISSUED) {
                throw new LogicException('Issued tax invoices cannot be deleted.');
            }
        });
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isIssued(): bool
    {
        return $this->status === self::STATUS_ISSUED;
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function numberLog()
    {
        return $this->belongsTo(TaxInvoiceNumberLog::class, 'tax_invoice_number_log_id');
    }

    public function items()
    {
        return $this->hasMany(TaxInvoiceItem::class)->orderBy('line_number');
    }

    public function histories()
    {
        return $this->hasMany(TaxInvoiceHistory::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function issuer()
    {
        return $this->belongsTo(User::class, 'issued_by_user_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }
}
