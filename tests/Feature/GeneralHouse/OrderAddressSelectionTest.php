<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Models\ValuationAssignment;
use App\Support\GeneralHouse\GhCatalogStatus;
use App\Support\GeneralHouse\GhCustomerType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * GH-07: auto-load customer addresses on order create + reusable add-address.
 */
class OrderAddressSelectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-15 10:00:00', 'Asia/Dubai'));
        if (! DB::table('gh_sequences')->where('name', 'orders')->exists()) {
            DB::table('gh_sequences')->insert([
                'name' => 'orders',
                'next_value' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_create_page_autoload_addresses_and_hides_load_button(): void
    {
        $manager = User::factory()->manager()->create();
        $zone = GhZone::factory()->create(['status' => GhCatalogStatus::ACTIVE]);
        $customer = GhCustomer::factory()->create([
            'type' => GhCustomerType::B2C,
            'status' => GhCatalogStatus::ACTIVE,
        ]);
        $home = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
            'label' => 'Home',
            'directions' => 'Home complete address text',
            'is_default' => true,
            'default_for_customer_id' => $customer->id,
        ]);
        GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
            'label' => 'Work',
            'directions' => 'Work complete address text',
            'is_default' => false,
        ]);

        $html = $this->actingAs($manager)
            ->get(route('gh.orders.create', ['customer_id' => $customer->id]))
            ->assertOk()
            ->assertSee('data-gh-order-addresses', false)
            ->assertSee('data-gh-address-cards', false)
            ->assertSee('Home complete address text', false)
            ->assertSee('Work complete address text', false)
            ->assertSee(__('gh.customers.default_badge'), false)
            ->assertDontSee(__('gh.orders.load_customer'), false)
            ->assertDontSee('name="building"', false)
            ->getContent();

        $this->assertStringContainsString('value="'.$home->id.'"', $html);
        $this->assertMatchesRegularExpression('/id="gh_order_address_id"[^>]*value="'.$home->id.'"/', $html);
    }

    public function test_single_address_auto_selected_and_order_persists_address_id(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create(['status' => GhCatalogStatus::ACTIVE]);
        $customer = GhCustomer::factory()->create(['status' => GhCatalogStatus::ACTIVE]);
        $address = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
            'label' => 'Only',
            'directions' => 'Only address',
            'is_default' => true,
            'default_for_customer_id' => $customer->id,
        ]);

        $this->actingAs($manager)
            ->get(route('gh.orders.create', ['customer_id' => $customer->id]))
            ->assertOk()
            ->assertSee('value="'.$address->id.'"', false);

        $this->actingAs($manager)->post(route('gh.orders.store'), [
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'pickup_date' => '2026-11-20',
            'pickup_window_start' => '10:00',
            'pickup_window_end' => '12:00',
            'scheduled_delivery_at' => '2026-11-20 18:00',
            'pickup_driver_id' => $driver->id,
        ])->assertRedirect();

        $order = GhOrder::query()->latest('id')->firstOrFail();
        $this->assertSame((int) $address->id, (int) $order->address_id);
        $this->assertSame((int) $zone->id, (int) $order->zone_id);
    }

    public function test_ajax_add_address_persists_and_appears_on_profile(): void
    {
        $manager = User::factory()->manager()->create();
        $zone = GhZone::factory()->create(['status' => GhCatalogStatus::ACTIVE]);
        $customer = GhCustomer::factory()->create(['status' => GhCatalogStatus::ACTIVE]);

        $response = $this->actingAs($manager)
            ->postJson(route('gh.customers.addresses.store', $customer), [
                'label' => 'Office',
                'zone_id' => $zone->id,
                'full_address' => 'Brand new reusable office address for orders',
            ])
            ->assertCreated()
            ->assertJsonPath('data.label', 'Office')
            ->assertJsonPath('data.serviceable', true);

        $addressId = (int) $response->json('data.id');
        $this->assertDatabaseHas('gh_customer_addresses', [
            'id' => $addressId,
            'customer_id' => $customer->id,
            'directions' => 'Brand new reusable office address for orders',
        ]);

        $this->actingAs($manager)
            ->get(route('gh.customers.show', $customer))
            ->assertOk()
            ->assertSee('Brand new reusable office address for orders', false)
            ->assertSee('Office', false);
    }

    public function test_rejects_cross_customer_and_unserviceable_address(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $activeZone = GhZone::factory()->create(['status' => GhCatalogStatus::ACTIVE]);
        $inactiveZone = GhZone::factory()->create(['status' => GhCatalogStatus::INACTIVE]);

        $customer = GhCustomer::factory()->create(['status' => GhCatalogStatus::ACTIVE]);
        $other = GhCustomer::factory()->create(['status' => GhCatalogStatus::ACTIVE]);
        $foreign = GhCustomerAddress::factory()->create([
            'customer_id' => $other->id,
            'zone_id' => $activeZone->id,
        ]);
        $bad = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $inactiveZone->id,
            'label' => 'Dead zone',
            'directions' => 'Inactive zone address',
            'is_default' => true,
            'default_for_customer_id' => $customer->id,
        ]);

        $this->actingAs($manager)->post(route('gh.orders.store'), [
            'customer_id' => $customer->id,
            'address_id' => $foreign->id,
            'pickup_date' => '2026-11-20',
            'pickup_window_start' => '10:00',
            'pickup_window_end' => '12:00',
            'scheduled_delivery_at' => '2026-11-20 18:00',
            'pickup_driver_id' => $driver->id,
        ])->assertSessionHasErrors('address_id');

        $this->actingAs($manager)->post(route('gh.orders.store'), [
            'customer_id' => $customer->id,
            'address_id' => $bad->id,
            'pickup_date' => '2026-11-20',
            'pickup_window_start' => '10:00',
            'pickup_window_end' => '12:00',
            'scheduled_delivery_at' => '2026-11-20 18:00',
            'pickup_driver_id' => $driver->id,
        ])->assertSessionHasErrors('zone_id');

        $html = $this->actingAs($manager)
            ->get(route('gh.orders.create', ['customer_id' => $customer->id]))
            ->assertOk()
            ->assertSee(__('gh.orders.address_unserviceable'), false)
            ->getContent();
        $this->assertStringContainsString('is-disabled', $html);
    }

    public function test_customer_care_may_select_and_add_address_driver_denied(): void
    {
        $manager = User::factory()->manager()->create();
        $care = User::factory()->customerCare()->create();
        ValuationAssignment::query()->create(['user_id' => $care->id, 'module' => 'service']);
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create(['status' => GhCatalogStatus::ACTIVE]);
        $customer = GhCustomer::factory()->create(['status' => GhCatalogStatus::ACTIVE]);
        GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
            'directions' => 'Care selectable',
            'is_default' => true,
            'default_for_customer_id' => $customer->id,
        ]);

        $this->actingAs($care)
            ->get(route('gh.orders.create', ['customer_id' => $customer->id]))
            ->assertOk()
            ->assertSee('Care selectable', false);

        $this->actingAs($care)
            ->postJson(route('gh.customers.addresses.store', $customer), [
                'label' => 'Care New',
                'zone_id' => $zone->id,
                'full_address' => 'Care added from order workflow',
            ])
            ->assertCreated();

        $this->actingAs($driver)
            ->get(route('gh.orders.create', ['customer_id' => $customer->id]))
            ->assertForbidden();

        $this->assertTrue($manager->isManager());
    }

    public function test_switching_customer_query_replaces_address_context(): void
    {
        $manager = User::factory()->manager()->create();
        $zone = GhZone::factory()->create(['status' => GhCatalogStatus::ACTIVE]);
        $a = GhCustomer::factory()->create(['status' => GhCatalogStatus::ACTIVE, 'name_en' => 'Alpha Cust']);
        $b = GhCustomer::factory()->create(['status' => GhCatalogStatus::ACTIVE, 'name_en' => 'Beta Cust']);
        GhCustomerAddress::factory()->create([
            'customer_id' => $a->id,
            'zone_id' => $zone->id,
            'directions' => 'Alpha only address',
            'is_default' => true,
            'default_for_customer_id' => $a->id,
        ]);
        GhCustomerAddress::factory()->create([
            'customer_id' => $b->id,
            'zone_id' => $zone->id,
            'directions' => 'Beta only address',
            'is_default' => true,
            'default_for_customer_id' => $b->id,
        ]);

        $this->actingAs($manager)
            ->get(route('gh.orders.create', ['customer_id' => $a->id]))
            ->assertOk()
            ->assertSee('Alpha only address', false)
            ->assertDontSee('Beta only address', false);

        $this->actingAs($manager)
            ->get(route('gh.orders.create', ['customer_id' => $b->id]))
            ->assertOk()
            ->assertSee('Beta only address', false)
            ->assertDontSee('Alpha only address', false);
    }
}
