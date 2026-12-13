<?php

namespace App\Models;

use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TaxInvoiceSequence extends Model
{
    use HasFactory, BelongsToBusiness;

    protected $fillable = [
        'business_id',
        'branch_code',
        'delimiter',
        'reset_policy',
        'last_period_key',
        'next_serial',
        'padding_length',
        'last_issued_number',
    ];

    protected $casts = [
        'next_serial' => 'integer',
        'padding_length' => 'integer',
    ];

    public function logs()
    {
        return $this->hasMany(TaxInvoiceNumberLog::class, 'sequence_id');
    }
}
