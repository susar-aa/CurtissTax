<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BusinessSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'default_app_locale',
        'financial_year_start_month',
        'financial_year_start_day',
        'date_format',
        'timezone',
        'default_tax_rate',
        'invoice_prefix',
        'invoice_next_number',
        'invoice_number_padding',
        'invoice_footer_notes',
        'invoice_payment_instructions',
        'invoice_terms',
        'invoice_locale',
        'show_bank_details',
        'bank_name',
        'bank_branch',
        'bank_account_name',
        'bank_account_number',
        'bank_swift_code',
    ];

    protected $casts = [
        'default_tax_rate' => 'decimal:2',
        'show_bank_details' => 'boolean',
        'invoice_next_number' => 'integer',
        'invoice_number_padding' => 'integer',
        'financial_year_start_month' => 'integer',
        'financial_year_start_day' => 'integer',
    ];

    public function business()
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Format the next invoice number preview using prefix and zero-padding.
     */
    public function formattedNextInvoiceNumber(): string
    {
        $prefix = $this->invoice_prefix ?: 'INV-';
        $padding = max(1, min(8, (int) ($this->invoice_number_padding ?? 4)));
        $number = max(1, (int) ($this->invoice_next_number ?? 1001));

        return $prefix . str_pad((string) $number, $padding, '0', STR_PAD_LEFT);
    }
}
