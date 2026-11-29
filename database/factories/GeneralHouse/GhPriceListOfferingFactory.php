<?php

namespace Database\Factories\GeneralHouse;

use App\Models\GeneralHouse\GhPriceList;
use App\Models\GeneralHouse\GhPriceListOffering;
use App\Models\GeneralHouse\GhProductOffering;
use App\Support\GeneralHouse\GhCatalogStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<GhPriceListOffering> */
class GhPriceListOfferingFactory extends Factory
{
    protected $model = GhPriceListOffering::class;

    public function definition(): array
    {
        return [
            'price_list_id' => GhPriceList::factory(),
            'offering_id' => GhProductOffering::factory(),
            'unit_price' => '9.50',
            'currency' => 'AED',
            'status' => GhCatalogStatus::ACTIVE,
        ];
    }
}
