<?php

namespace App\Models\GeneralHouse;

use App\Support\GeneralHouse\GhCatalogStatus;
use Database\Factories\GeneralHouse\GhGeoAreaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GhGeoArea extends Model
{
    /** @use HasFactory<GhGeoAreaFactory> */
    use HasFactory;

    protected $table = 'gh_geo_areas';

    protected $fillable = [
        'parent_id',
        'parent_scope',
        'name_ar',
        'name_en',
        'type',
        'status',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
            'parent_scope' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    protected static function newFactory(): GhGeoAreaFactory
    {
        return GhGeoAreaFactory::new();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name_en');
    }

    public function zones(): HasMany
    {
        return $this->hasMany(GhZone::class, 'geo_area_id');
    }

    public function isActive(): bool
    {
        return $this->status === GhCatalogStatus::ACTIVE;
    }

    public function isRoot(): bool
    {
        return $this->parent_id === null;
    }

    public function localizedName(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return $locale === 'ar' ? $this->name_ar : $this->name_en;
    }
}
