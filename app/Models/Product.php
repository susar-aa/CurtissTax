<?php

namespace App\Models;

use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory, BelongsToBusiness;

    public const TYPE_PRODUCT = 'product';
    public const TYPE_SERVICE = 'service';

    protected $fillable = [
        'business_id',
        'category_id',
        'item_type',
        'code',
        'name',
        'description',
        'unit_of_measure',
        'selling_price',
        'vat_category',
        'vat_supply_type',
        'vat_rule_id',
        'is_active',
        'created_by_user_id',
        'updated_by_user_id',
    ];

    protected $casts = [
        'selling_price' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    protected static function booted()
    {
        static::saving(function (Product $product) {
            if ($product->category_id !== null) {
                $ownsCategory = ProductCategory::withoutGlobalScopes()
                    ->where('id', $product->category_id)
                    ->where('business_id', $product->business_id)
                    ->exists();

                if (!$ownsCategory) {
                    throw new \LogicException('A product cannot reference a category belonging to another business.');
                }
            }
        });

        static::deleting(function () {
            throw new \LogicException('Products and services cannot be deleted to preserve transaction history. Deactivate the item instead.');
        });
    }

    public function category()
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function vatRule()
    {
        return $this->belongsTo(VatRule::class, 'vat_rule_id');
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
