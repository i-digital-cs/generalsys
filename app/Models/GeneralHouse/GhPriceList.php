<?php

namespace App\Models\GeneralHouse;

use App\Support\GeneralHouse\GhCatalogStatus;
use Database\Factories\GeneralHouse\GhPriceListFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GhPriceList extends Model
{
    /** @use HasFactory<GhPriceListFactory> */
    use HasFactory;

    protected $table = 'gh_price_lists';

    protected $fillable = [
        'name_ar',
        'name_en',
        'status',
        'notes',
    ];

    protected static function newFactory(): GhPriceListFactory
    {
        return GhPriceListFactory::new();
    }

    public function offerings(): HasMany
    {
        return $this->hasMany(GhPriceListOffering::class, 'price_list_id');
    }

    public function customers(): HasMany
    {
        return $this->hasMany(GhCustomer::class, 'price_list_id');
    }

    public function isActive(): bool
    {
        return $this->status === GhCatalogStatus::ACTIVE;
    }

    public function localizedName(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        if ($locale === 'ar') {
            return $this->name_ar;
        }

        return $this->name_en ?: $this->name_ar;
    }
}
