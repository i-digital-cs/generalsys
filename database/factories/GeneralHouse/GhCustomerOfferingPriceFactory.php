<?php

namespace Database\Factories\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerOfferingPrice;
use App\Models\GeneralHouse\GhProductOffering;
use App\Support\GeneralHouse\GhCatalogStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<GhCustomerOfferingPrice> */
class GhCustomerOfferingPriceFactory extends Factory
{
    protected $model = GhCustomerOfferingPrice::class;

    public function definition(): array
    {
        return [
            'customer_id' => GhCustomer::factory(),
            'offering_id' => GhProductOffering::factory(),
            'unit_price' => '7.25',
            'currency' => 'AED',
            'status' => GhCatalogStatus::ACTIVE,
        ];
    }
}
