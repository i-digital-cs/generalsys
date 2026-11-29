<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerOfferingPrice;
use App\Models\GeneralHouse\GhPriceList;
use App\Models\GeneralHouse\GhPriceListOffering;
use App\Models\GeneralHouse\GhProductOffering;
use App\Models\User;
use App\Support\GeneralHouse\GhCatalogStatus;
use App\Support\GeneralHouse\GhCustomerType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Gh14PriceListsTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_crud_price_list_and_offering(): void
    {
        $manager = User::factory()->manager()->create();
        $offering = GhProductOffering::factory()->create(['standard_price' => '10.00']);

        $this->actingAs($manager)->post(route('gh.price-lists.store'), [
            'name_ar' => 'قائمة VIP',
            'name_en' => 'VIP list',
            'status' => GhCatalogStatus::ACTIVE,
        ])->assertRedirect();

        $list = GhPriceList::query()->firstOrFail();
        $this->assertSame('VIP list', $list->name_en);

        $this->actingAs($manager)->post(route('gh.price-lists.offerings.store', $list), [
            'offering_id' => $offering->id,
            'unit_price' => '7.00',
        ])->assertRedirect(route('gh.price-lists.show', $list));

        $this->assertDatabaseHas('gh_price_list_offerings', [
            'price_list_id' => $list->id,
            'offering_id' => $offering->id,
            'unit_price' => '7.00',
        ]);

        $row = GhPriceListOffering::query()->firstOrFail();
        $this->actingAs($manager)->delete(route('gh.price-lists.offerings.destroy', [$list, $row]))
            ->assertRedirect(route('gh.price-lists.show', $list));

        $this->assertDatabaseMissing('gh_price_list_offerings', ['id' => $row->id]);
    }

    public function test_care_cannot_manage_price_lists(): void
    {
        $care = User::factory()->customerCare()->create();
        $this->actingAs($care)->get(route('gh.price-lists.index'))->assertForbidden();
        $this->actingAs($care)->post(route('gh.price-lists.store'), [
            'name_ar' => 'ممنوع',
        ])->assertForbidden();
    }

    public function test_manager_assigns_list_and_override_on_b2c_customer(): void
    {
        $manager = User::factory()->manager()->create();
        $list = GhPriceList::factory()->create();
        $customer = GhCustomer::factory()->create(['type' => GhCustomerType::B2C]);
        $offering = GhProductOffering::factory()->create(['standard_price' => '15.00']);

        $this->actingAs($manager)->put(route('gh.customers.price-list', $customer), [
            'price_list_id' => $list->id,
        ])->assertRedirect(route('gh.customers.show', $customer));

        $this->assertSame($list->id, $customer->fresh()->price_list_id);

        $this->actingAs($manager)->post(route('gh.customers.offering-prices.store', $customer), [
            'offering_id' => $offering->id,
            'unit_price' => '6.50',
        ])->assertRedirect(route('gh.customers.show', $customer));

        $this->assertDatabaseHas('gh_customer_offering_prices', [
            'customer_id' => $customer->id,
            'offering_id' => $offering->id,
            'unit_price' => '6.50',
        ]);

        $override = GhCustomerOfferingPrice::query()->firstOrFail();
        $this->actingAs($manager)->delete(route('gh.customers.offering-prices.destroy', [$customer, $override]))
            ->assertRedirect(route('gh.customers.show', $customer));
    }

    public function test_cannot_delete_price_list_while_assigned(): void
    {
        $manager = User::factory()->manager()->create();
        $list = GhPriceList::factory()->create();
        GhCustomer::factory()->create(['price_list_id' => $list->id]);

        $this->actingAs($manager)->from(route('gh.price-lists.show', $list))
            ->delete(route('gh.price-lists.destroy', $list))
            ->assertRedirect();

        $this->assertDatabaseHas('gh_price_lists', ['id' => $list->id]);
    }

    public function test_b2b_customer_rejects_price_list_assignment(): void
    {
        $manager = User::factory()->manager()->create();
        $list = GhPriceList::factory()->create();
        $customer = GhCustomer::factory()->b2b()->create();

        $this->actingAs($manager)->from(route('gh.customers.show', $customer))
            ->put(route('gh.customers.price-list', $customer), [
                'price_list_id' => $list->id,
            ])
            ->assertRedirect();

        $this->assertNull($customer->fresh()->price_list_id);
    }
}
