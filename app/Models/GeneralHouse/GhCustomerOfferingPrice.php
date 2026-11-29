<?php

namespace App\Models\GeneralHouse;

use Database\Factories\GeneralHouse\GhCustomerOfferingPriceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GhCustomerOfferingPrice extends Model
{
    /** @use HasFactory<GhCustomerOfferingPriceFactory> */
    use HasFactory;

    protected $table = 'gh_customer_offering_prices';

    protected $fillable = [
        'customer_id',
        'offering_id',
        'unit_price',
        'currency',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
        ];
    }

    protected static function newFactory(): GhCustomerOfferingPriceFactory
    {
        return GhCustomerOfferingPriceFactory::new();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(GhCustomer::class, 'customer_id');
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(GhProductOffering::class, 'offering_id');
    }
}
