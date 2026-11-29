<?php

namespace App\Models\GeneralHouse;

use Database\Factories\GeneralHouse\GhPriceListOfferingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GhPriceListOffering extends Model
{
    /** @use HasFactory<GhPriceListOfferingFactory> */
    use HasFactory;

    protected $table = 'gh_price_list_offerings';

    protected $fillable = [
        'price_list_id',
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

    protected static function newFactory(): GhPriceListOfferingFactory
    {
        return GhPriceListOfferingFactory::new();
    }

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(GhPriceList::class, 'price_list_id');
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(GhProductOffering::class, 'offering_id');
    }
}
