<?php

namespace App\Models;

use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LogicException;

class CommercialInvoice extends Model
{
    use HasFactory, BelongsToBusiness;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_ISSUED = 'issued';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'uuid',
        'business_id',
        'branch_id',
        'customer_id',
        'status',
        'invoice_number',
        'invoice_locale',
        'currency',
        'invoice_date',
        'payment_terms',
        'due_date',
        'seller_name',
        'seller_legal_name',
        'seller_registration_number',
        'seller_address',
        'seller_phone',
        'seller_email',
        'seller_website',
        'customer_type',
        'customer_name',
        'customer_code',
        'customer_contact_person',
        'customer_phone',
        'customer_email',
        'customer_billing_address',
        'customer_shipping_address',
        'subtotal_before_discount',
        'line_discount_total',
        'invoice_discount_amount',
        'discount_total',
        'grand_total',
        'notes',
        'terms',
        'footer_notes',
        'payment_instructions',
        'show_bank_details',
        'bank_details_snapshot',
        'issued_at',
        'issued_by_user_id',
        'cancelled_at',
        'cancelled_by_user_id',
        'cancellation_reason',
        'created_by_user_id',
        'updated_by_user_id',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'due_date' => 'date',
        'show_bank_details' => 'boolean',
        'bank_details_snapshot' => 'array',
        'issued_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'subtotal_before_discount' => 'decimal:2',
        'line_discount_total' => 'decimal:2',
        'invoice_discount_amount' => 'decimal:2',
        'discount_total' => 'decimal:2',
        'grand_total' => 'decimal:2',
    ];

    protected static function booted()
    {
        static::creating(function (self $invoice) {
            if (empty($invoice->uuid)) {
                $invoice->uuid = (string) Str::uuid();
            }
        });

        static::updating(function (self $invoice) {
            $originalStatus = $invoice->getOriginal('status');
            if ($originalStatus === self::STATUS_CANCELLED) {
                throw new LogicException('Cancelled commercial invoices are immutable.');
            }
            if ($originalStatus === self::STATUS_ISSUED) {
                $isValidCancel = $invoice->status === self::STATUS_CANCELLED
                    && empty(array_diff(
                        array_keys($invoice->getDirty()),
                        ['status', 'cancelled_at', 'cancelled_by_user_id', 'cancellation_reason', 'updated_by_user_id', 'updated_at']
                    ));

                if (!$isValidCancel) {
                    throw new LogicException('Issued commercial invoices are immutable and cannot be modified.');
                }
            }
        });

        static::deleting(function (self $invoice) {
            if ($invoice->status !== self::STATUS_DRAFT) {
                throw new LogicException('Issued or cancelled commercial invoices cannot be deleted.');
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

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function business()
    {
        return $this->belongsTo(Business::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function items()
    {
        return $this->hasMany(CommercialInvoiceItem::class)->orderBy('line_number');
    }

    public function histories()
    {
        return $this->hasMany(CommercialInvoiceHistory::class)->orderByDesc('id');
    }

    public function issuedBy()
    {
        return $this->belongsTo(User::class, 'issued_by_user_id');
    }

    public function cancelledBy()
    {
        return $this->belongsTo(User::class, 'cancelled_by_user_id');
    }
}
