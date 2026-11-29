<?php

namespace Tests\Unit\GeneralHouse;

use App\Models\GeneralHouse\GhB2bContract;
use App\Models\GeneralHouse\GhB2bContractOffering;
use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerOfferingPrice;
use App\Models\GeneralHouse\GhPriceList;
use App\Models\GeneralHouse\GhPriceListOffering;
use App\Models\GeneralHouse\GhProductOffering;
use App\Services\GeneralHouse\Catalog\GhPricingResolver;
use App\Support\GeneralHouse\GhCatalogStatus;
use App\Support\GeneralHouse\GhContractStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** GH-14 Option C: CUSTOMER_OVERRIDE → PRICE_LIST → STANDARD; B2B CONTRACT unchanged. */
class Gh14B2cPricingPrecedenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_b2c_falls_back_to_standard_catalog(): void
    {
        $customer = GhCustomer::factory()->create();
        $offering = GhProductOffering::factory()->create(['standard_price' => '12.00']);

        $resolved = app(GhPricingResolver::class)->resolvePrice(
            $customer,
            $offering->fresh(['product.category', 'treatment']),
        );

        $this->assertSame('12.00', $resolved['unit_price']);
        $this->assertSame(GhPricingResolver::SOURCE_STANDARD, $resolved['source']);
    }

    public function test_b2c_price_list_beats_standard(): void
    {
        $list = GhPriceList::factory()->create();
        $customer = GhCustomer::factory()->create(['price_list_id' => $list->id]);
        $offering = GhProductOffering::factory()->create(['standard_price' => '12.00']);
        GhPriceListOffering::factory()->create([
            'price_list_id' => $list->id,
            'offering_id' => $offering->id,
            'unit_price' => '8.50',
            'status' => GhCatalogStatus::ACTIVE,
        ]);

        $resolved = app(GhPricingResolver::class)->resolvePrice(
            $customer->fresh(['priceList', 'offeringPrices']),
            $offering->fresh(['product.category', 'treatment']),
        );

        $this->assertSame('8.50', $resolved['unit_price']);
        $this->assertSame(GhPricingResolver::SOURCE_PRICE_LIST, $resolved['source']);
    }

    public function test_b2c_customer_override_beats_price_list_and_standard(): void
    {
        $list = GhPriceList::factory()->create();
        $customer = GhCustomer::factory()->create(['price_list_id' => $list->id]);
        $offering = GhProductOffering::factory()->create(['standard_price' => '12.00']);
        GhPriceListOffering::factory()->create([
            'price_list_id' => $list->id,
            'offering_id' => $offering->id,
            'unit_price' => '8.50',
        ]);
        GhCustomerOfferingPrice::factory()->create([
            'customer_id' => $customer->id,
            'offering_id' => $offering->id,
            'unit_price' => '5.25',
            'status' => GhCatalogStatus::ACTIVE,
        ]);

        $resolved = app(GhPricingResolver::class)->resolvePrice(
            $customer->fresh(['priceList', 'offeringPrices']),
            $offering->fresh(['product.category', 'treatment']),
        );

        $this->assertSame('5.25', $resolved['unit_price']);
        $this->assertSame(GhPricingResolver::SOURCE_CUSTOMER_OVERRIDE, $resolved['source']);
    }

    public function test_inactive_override_and_list_row_fall_through_to_standard(): void
    {
        $list = GhPriceList::factory()->create();
        $customer = GhCustomer::factory()->create(['price_list_id' => $list->id]);
        $offering = GhProductOffering::factory()->create(['standard_price' => '12.00']);
        GhPriceListOffering::factory()->create([
            'price_list_id' => $list->id,
            'offering_id' => $offering->id,
            'unit_price' => '8.50',
            'status' => GhCatalogStatus::INACTIVE,
        ]);
        GhCustomerOfferingPrice::factory()->create([
            'customer_id' => $customer->id,
            'offering_id' => $offering->id,
            'unit_price' => '5.25',
            'status' => GhCatalogStatus::INACTIVE,
        ]);

        $resolved = app(GhPricingResolver::class)->resolvePrice(
            $customer->fresh(['priceList', 'offeringPrices']),
            $offering->fresh(['product.category', 'treatment']),
        );

        $this->assertSame('12.00', $resolved['unit_price']);
        $this->assertSame(GhPricingResolver::SOURCE_STANDARD, $resolved['source']);
    }

    public function test_b2b_contract_path_unchanged_by_price_list(): void
    {
        $list = GhPriceList::factory()->create();
        $customer = GhCustomer::factory()->b2b()->create(['price_list_id' => $list->id]);
        $offering = GhProductOffering::factory()->create(['standard_price' => '12.00']);
        GhPriceListOffering::factory()->create([
            'price_list_id' => $list->id,
            'offering_id' => $offering->id,
            'unit_price' => '1.00',
        ]);
        $contract = GhB2bContract::factory()->create([
            'customer_id' => $customer->id,
            'status' => GhContractStatus::ACTIVE,
            'effective_from' => '2020-01-01',
            'effective_to' => null,
        ]);
        GhB2bContractOffering::factory()->create([
            'contract_id' => $contract->id,
            'offering_id' => $offering->id,
            'contract_price' => '4.00',
            'status' => GhCatalogStatus::ACTIVE,
        ]);

        $resolved = app(GhPricingResolver::class)->resolvePrice(
            $customer->fresh(),
            $offering->fresh(['product.category', 'treatment']),
            '2026-06-01',
        );

        $this->assertSame('4.00', $resolved['unit_price']);
        $this->assertSame(GhPricingResolver::SOURCE_CONTRACT, $resolved['source']);
    }
}
