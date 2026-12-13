<?php

namespace App\Models;

use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class TaxInvoiceNumberLog extends Model
{
    use HasFactory, BelongsToBusiness;

    public $timestamps = false;

    protected $fillable = [
        'business_id',
        'sequence_id',
        'serial_number',
        'period_key',
        'branch_code',
        'numeric_serial',
        'invoice_date',
        'allocated_by_user_id',
        'created_at',
    ];

    protected $casts = [
        'numeric_serial' => 'integer',
        'invoice_date' => 'date',
        'created_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::deleting(function () {
            throw new LogicException('Allocated tax invoice number logs cannot be deleted.');
        });
    }

    public function sequence()
    {
        return $this->belongsTo(TaxInvoiceSequence::class, 'sequence_id');
    }
}
