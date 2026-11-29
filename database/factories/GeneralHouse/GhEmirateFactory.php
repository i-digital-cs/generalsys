<?php

namespace Database\Factories\GeneralHouse;

use App\Models\GeneralHouse\GhEmirate;
use App\Support\GeneralHouse\GhCatalogStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<GhEmirate> */
class GhEmirateFactory extends Factory
{
    protected $model = GhEmirate::class;

    public function definition(): array
    {
        $n = fake()->unique()->numerify('###');

        return [
            'name_ar' => 'إمارة '.$n,
            'name_en' => 'Emirate '.$n,
            'status' => GhCatalogStatus::ACTIVE,
            'sort_order' => 0,
        ];
    }
}
