<?php

namespace Database\Factories\GeneralHouse;

use App\Models\GeneralHouse\GhEmirate;
use App\Models\GeneralHouse\GhGeoArea;
use App\Models\GeneralHouse\GhZone;
use App\Support\GeneralHouse\GhCatalogStatus;
use App\Support\GeneralHouse\GhMinOrderPolicy;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<GhZone> */
class GhZoneFactory extends Factory
{
    protected $model = GhZone::class;

    public function definition(): array
    {
        return [
            'emirate_id' => null,
            'geo_area_id' => null,
            'name_ar' => 'منطقة '.fake()->unique()->numerify('###'),
            'name_en' => 'Zone '.fake()->unique()->numerify('###'),
            'min_order_amount' => '30.00',
            'min_order_policy' => GhMinOrderPolicy::VALIDATION_ONLY,
            'status' => GhCatalogStatus::ACTIVE,
            'sort_order' => 0,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (GhZone $zone): void {
            if ($zone->geo_area_id && $zone->emirate_id) {
                return;
            }

            $emirate = $zone->emirate_id
                ? GhEmirate::query()->find($zone->emirate_id)
                : null;
            $emirate ??= GhEmirate::query()->where('name_en', 'Dubai')->first()
                ?? GhEmirate::factory()->create(['name_en' => 'Dubai', 'name_ar' => 'دبي']);

            $uae = GhGeoArea::query()->whereNull('parent_id')->where('name_en', 'UAE')->first()
                ?? GhGeoArea::factory()->create([
                    'name_en' => 'UAE',
                    'name_ar' => 'الإمارات',
                    'type' => 'country',
                    'parent_id' => null,
                    'parent_scope' => 0,
                ]);

            $emirateGeo = GhGeoArea::query()
                ->where('parent_id', $uae->id)
                ->whereRaw('LOWER(name_en) = ?', [mb_strtolower((string) $emirate->name_en)])
                ->first()
                ?? GhGeoArea::factory()->childOf($uae)->create([
                    'name_en' => $emirate->name_en,
                    'name_ar' => $emirate->name_ar,
                    'type' => 'emirate',
                ]);

            if (! $zone->geo_area_id) {
                $leaf = GhGeoArea::factory()->childOf($emirateGeo)->create([
                    'name_en' => $zone->name_en,
                    'name_ar' => $zone->name_ar,
                    'type' => 'area',
                    'status' => $zone->status ?? GhCatalogStatus::ACTIVE,
                ]);
                $zone->geo_area_id = $leaf->id;
            }

            $zone->emirate_id = $zone->emirate_id ?: $emirate->id;
        });
    }
}
