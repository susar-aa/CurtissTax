<?php

namespace App\Models;

use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductCategory extends Model
{
    use HasFactory, BelongsToBusiness;

    protected $fillable = [
        'business_id',
        'name',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected static function booted()
    {
        static::deleting(function () {
            throw new \LogicException('Product categories cannot be deleted to preserve product references. Deactivate the category instead.');
        });
    }

    public function products()
    {
        return $this->hasMany(Product::class, 'category_id');
    }
}
