<?php

namespace Database\Factories\GeneralHouse;

use App\Models\GeneralHouse\GhPriceList;
use App\Support\GeneralHouse\GhCatalogStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<GhPriceList> */
class GhPriceListFactory extends Factory
{
    protected $model = GhPriceList::class;

    public function definition(): array
    {
        return [
            'name_ar' => 'قائمة '.$this->faker->unique()->numerify('###'),
            'name_en' => 'List '.$this->faker->unique()->numerify('###'),
            'status' => GhCatalogStatus::ACTIVE,
            'notes' => null,
        ];
    }
}
