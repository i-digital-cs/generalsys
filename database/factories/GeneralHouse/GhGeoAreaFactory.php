<?php

namespace Database\Factories\GeneralHouse;

use App\Models\GeneralHouse\GhGeoArea;
use App\Support\GeneralHouse\GhCatalogStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<GhGeoArea> */
class GhGeoAreaFactory extends Factory
{
    protected $model = GhGeoArea::class;

    public function definition(): array
    {
        $n = fake()->unique()->numerify('###');

        return [
            'parent_id' => null,
            'parent_scope' => 0,
            'name_ar' => 'منطقة '.$n,
            'name_en' => 'Geo '.$n,
            'type' => 'area',
            'status' => GhCatalogStatus::ACTIVE,
            'sort_order' => 0,
        ];
    }

    public function childOf(GhGeoArea $parent): static
    {
        return $this->state(fn () => [
            'parent_id' => $parent->id,
            'parent_scope' => $parent->id,
        ]);
    }
}
