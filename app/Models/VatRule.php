<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class VatRule extends Model
{
    use HasFactory;

    public const CATEGORY_STANDARD = 'standard';
    public const CATEGORY_FINANCIAL_SERVICES = 'financial_services';
    public const CATEGORY_ZERO_RATED = 'zero_rated';
    public const CATEGORY_EXEMPT = 'exempt';
    public const CATEGORY_OUT_OF_SCOPE = 'out_of_scope';

    protected $fillable = [
        'code',
        'name',
        'category',
        'supply_type',
        'rate',
        'effective_from',
        'effective_to',
        'legal_reference',
        'description',
        'qualifying_conditions',
        'requires_evidence',
        'evidence_type',
        'is_active',
        'created_by_user_id',
        'updated_by_user_id',
    ];

    protected $casts = [
        'rate' => 'decimal:2',
        'effective_from' => 'date',
        'effective_to' => 'date',
        'requires_evidence' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected static function booted()
    {
        static::deleting(function () {
            throw new LogicException('Historical VAT rules cannot be deleted. Disable the rule instead.');
        });

        static::updating(function (VatRule $rule) {
            $dirty = array_keys($rule->getDirty());
            $allowed = ['is_active', 'updated_by_user_id', 'updated_at'];
            $disallowed = array_diff($dirty, $allowed);

            if (!empty($disallowed)) {
                throw new LogicException(
                    'Historical VAT rules are immutable and cannot be modified (' . implode(', ', $disallowed) . '). Create a new effective-dated rule instead.'
                );
            }
        });
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public function scopeEffectiveOn($query, string $date)
    {
        return $query->where('is_active', true)
            ->where('effective_from', '<=', $date)
            ->where(function ($q) use ($date) {
                $q->whereNull('effective_to')
                    ->orWhere('effective_to', '>=', $date);
            });
    }
}
