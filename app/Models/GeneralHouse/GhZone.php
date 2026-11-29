<?php

namespace App\Models\GeneralHouse;

use App\Support\GeneralHouse\GhCatalogStatus;
use Database\Factories\GeneralHouse\GhZoneFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GhZone extends Model
{
    /** @use HasFactory<GhZoneFactory> */
    use HasFactory;

    protected $table = 'gh_zones';

    protected $fillable = [
        'emirate_id',
        'geo_area_id',
        'name_ar',
        'name_en',
        'min_order_amount',
        'min_order_policy',
        'status',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'emirate_id' => 'integer',
            'geo_area_id' => 'integer',
            'min_order_amount' => 'decimal:2',
            'sort_order' => 'integer',
        ];
    }

    protected static function newFactory(): GhZoneFactory
    {
        return GhZoneFactory::new();
    }

    public function emirate(): BelongsTo
    {
        return $this->belongsTo(GhEmirate::class, 'emirate_id');
    }

    public function geoArea(): BelongsTo
    {
        return $this->belongsTo(GhGeoArea::class, 'geo_area_id');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(GhCustomerAddress::class, 'zone_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(GhOrder::class, 'zone_id');
    }

    public function isActive(): bool
    {
        return $this->status === GhCatalogStatus::ACTIVE;
    }

    public function localizedName(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return $locale === 'ar' ? $this->name_ar : $this->name_en;
    }
}
