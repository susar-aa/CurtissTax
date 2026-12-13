<?php

namespace App\Models;

use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use HasFactory, BelongsToBusiness;

    public const TYPE_INDIVIDUAL = 'individual';
    public const TYPE_BUSINESS = 'business';

    protected $fillable = [
        'business_id',
        'customer_type',
        'customer_code',
        'name',
        'contact_person',
        'tin',
        'is_vat_registered',
        'vat_number',
        'phone',
        'email',
        'billing_address_line1',
        'billing_address_line2',
        'city',
        'district',
        'country',
        'has_shipping_address',
        'shipping_address_line1',
        'shipping_address_line2',
        'shipping_city',
        'shipping_district',
        'shipping_country',
        'notes',
        'is_active',
        'created_by_user_id',
        'updated_by_user_id',
    ];

    protected $casts = [
        'is_vat_registered' => 'boolean',
        'has_shipping_address' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected static function booted()
    {
        static::deleting(function () {
            throw new \LogicException('Customers cannot be deleted to preserve transaction history. Deactivate the customer instead.');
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
}
