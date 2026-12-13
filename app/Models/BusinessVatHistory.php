<?php

namespace App\Models;

use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class BusinessVatHistory extends Model
{
    use HasFactory, BelongsToBusiness;

    public $timestamps = false;

    protected $fillable = [
        'business_id',
        'is_vat_registered',
        'tin',
        'vat_number',
        'vat_registered_at',
        'effective_from',
        'effective_to',
        'changed_by_user_id',
        'reason',
        'created_at',
    ];

    protected $casts = [
        'is_vat_registered' => 'boolean',
        'vat_registered_at' => 'date',
        'effective_from' => 'date',
        'effective_to' => 'date',
        'created_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::deleting(function () {
            throw new LogicException('Business VAT registration history records cannot be deleted.');
        });

        static::updating(function (BusinessVatHistory $history) {
            $dirty = array_keys($history->getDirty());
            // Only allow closing an open-ended history record by setting effective_to once
            if ($dirty !== ['effective_to'] || $history->getOriginal('effective_to') !== null) {
                throw new LogicException('Historical VAT registration records cannot be overwritten.');
            }
        });
    }

    public function changedBy()
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }
}
