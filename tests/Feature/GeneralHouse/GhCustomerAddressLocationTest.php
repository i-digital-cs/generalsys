<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Models\ValuationAssignment;
use App\Services\GeneralHouse\Orders\GhOrderBoardService;
use App\Support\AppModule;
use App\Support\GeneralHouse\GhCatalogStatus;
use App\Support\GeneralHouse\GhCustomerType;
use App\Support\GeneralHouse\GhMapsUrl;
use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GhCustomerAddressLocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_coordinates_persist_on_address_create(): void
    {
        $manager = User::factory()->manager()->create();
        $zone = GhZone::factory()->create(['status' => GhCatalogStatus::ACTIVE]);
        $customer = GhCustomer::factory()->create(['type' => GhCustomerType::B2C]);

        $this->actingAs($manager)
            ->post(route('gh.customers.addresses.store', $customer), [
                'zone_id' => $zone->id,
                'label' => 'Home',
                'full_address' => 'Marina Walk 1',
                'latitude' => '25.2048000',
                'longitude' => '55.2708000',
            ])
            ->assertRedirect(route('gh.customers.show', $customer));

        $address = GhCustomerAddress::query()->where('customer_id', $customer->id)->latest('id')->first();
        $this->assertNotNull($address);
        $this->assertSame('25.2048000', (string) $address->latitude);
        $this->assertSame('55.2708000', (string) $address->longitude);
    }

    public function test_partial_coordinates_rejected(): void
    {
        $manager = User::factory()->manager()->create();
        $zone = GhZone::factory()->create(['status' => GhCatalogStatus::ACTIVE]);
        $customer = GhCustomer::factory()->create(['type' => GhCustomerType::B2C]);

        $this->actingAs($manager)
            ->from(route('gh.customers.show', $customer))
            ->post(route('gh.customers.addresses.store', $customer), [
                'zone_id' => $zone->id,
                'label' => 'Home',
                'full_address' => 'Marina Walk 1',
                'latitude' => '25.2048000',
            ])
            ->assertSessionHasErrors('longitude');
    }

    public function test_invalid_coordinate_range_rejected(): void
    {
        $manager = User::factory()->manager()->create();
        $zone = GhZone::factory()->create(['status' => GhCatalogStatus::ACTIVE]);
        $customer = GhCustomer::factory()->create(['type' => GhCustomerType::B2C]);

        $this->actingAs($manager)
            ->post(route('gh.customers.addresses.store', $customer), [
                'zone_id' => $zone->id,
                'label' => 'Home',
                'full_address' => 'Marina Walk 1',
                'latitude' => '91',
                'longitude' => '55.2',
            ])
            ->assertSessionHasErrors('latitude');
    }

    public function test_customer_care_can_update_location_on_referenced_address(): void
    {
        $care = User::factory()->customerCare()->create();
        ValuationAssignment::query()->create([
            'user_id' => $care->id,
            'module' => AppModule::SERVICE,
        ]);
        $zone = GhZone::factory()->create(['status' => GhCatalogStatus::ACTIVE]);
        $customer = GhCustomer::factory()->create(['type' => GhCustomerType::B2C]);
        $address = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
            'latitude' => null,
            'longitude' => null,
            'directions' => '656516',
        ]);
        GhOrder::factory()->create([
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'zone_id' => $zone->id,
            'status' => GhOrderStatus::PICKUP,
            'pickup_starts_at' => Carbon::now('UTC'),
            'pickup_ends_at' => Carbon::now('UTC')->addHour(),
        ]);

        $audit = null;
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$audit) {
            if ($event->message === 'gh.customer_address.location_updated') {
                $audit = $event->context;
            }
        });

        $this->actingAs($care->fresh())
            ->put(route('gh.customers.addresses.location', [$customer, $address]), [
                'latitude' => '25.2048000',
                'longitude' => '55.2708000',
            ])
            ->assertRedirect(route('gh.customers.show', $customer));

        $address->refresh();
        $this->assertSame('25.2048000', (string) $address->latitude);
        $this->assertSame('55.2708000', (string) $address->longitude);

        // Full text edit remains locked; label + same text is allowed.
        $this->actingAs($care->fresh())
            ->put(route('gh.customers.addresses.update', [$customer, $address]), [
                'zone_id' => $zone->id,
                'label' => 'Changed',
                'full_address' => 'Should fail',
            ])
            ->assertSessionHasErrors('full_address');

        $this->actingAs($care->fresh())
            ->put(route('gh.customers.addresses.update', [$customer, $address]), [
                'zone_id' => $zone->id,
                'label' => 'Renamed pin',
                'full_address' => '656516',
            ])
            ->assertRedirect(route('gh.customers.show', $customer));
        $this->assertSame('Renamed pin', $address->fresh()->label);
        $this->assertSame('656516', $address->fresh()->directions);

        $this->assertIsArray($audit);
        $this->assertSame((int) $address->id, (int) ($audit['address_id'] ?? 0));
        $this->assertSame((int) $care->id, (int) ($audit['actor_id'] ?? 0));
        $this->assertSame('25.2048000', $audit['after']['latitude'] ?? null);
    }

    public function test_manager_can_clear_gps_with_audit_preserving_text(): void
    {
        $manager = User::factory()->manager()->create();
        $zone = GhZone::factory()->create(['status' => GhCatalogStatus::ACTIVE]);
        $customer = GhCustomer::factory()->create(['type' => GhCustomerType::B2C]);
        $address = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
            'directions' => 'Keep this text',
            'latitude' => '25.2048000',
            'longitude' => '55.2708000',
        ]);

        $audit = null;
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$audit) {
            if ($event->message === 'gh.customer_address.location_cleared') {
                $audit = $event->context;
            }
        });

        $this->actingAs($manager)
            ->delete(route('gh.customers.addresses.location.clear', [$customer, $address]))
            ->assertRedirect(route('gh.customers.show', $customer));

        $address->refresh();
        $this->assertNull($address->latitude);
        $this->assertNull($address->longitude);
        $this->assertSame('Keep this text', $address->directions);

        $this->assertIsArray($audit);
        $this->assertSame('25.2048000', $audit['before']['latitude'] ?? null);
        $this->assertArrayHasKey('latitude', $audit['after'] ?? []);
        $this->assertNull($audit['after']['latitude']);
        $this->assertSame((int) $manager->id, (int) ($audit['actor_id'] ?? 0));

        $this->actingAs($manager)->withSession(['locale' => 'en'])
            ->get(route('gh.customers.show', $customer))
            ->assertOk()
            ->assertSee(__('gh.location.missing_badge'), false)
            ->assertSee('Keep this text', false);
    }

    public function test_driver_cannot_clear_gps_location(): void
    {
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create(['status' => GhCatalogStatus::ACTIVE]);
        $customer = GhCustomer::factory()->create(['type' => GhCustomerType::B2C]);
        $address = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
            'latitude' => '25.2048000',
            'longitude' => '55.2708000',
        ]);

        $this->actingAs($driver)
            ->delete(route('gh.customers.addresses.location.clear', [$customer, $address]))
            ->assertForbidden();

        $this->assertSame('25.2048000', (string) $address->fresh()->latitude);
    }

    public function test_driver_cannot_update_address_location_or_resolve_maps_link(): void
    {
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create(['status' => GhCatalogStatus::ACTIVE]);
        $customer = GhCustomer::factory()->create(['type' => GhCustomerType::B2C]);
        $address = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
        ]);

        $this->actingAs($driver)
            ->put(route('gh.customers.addresses.location', [$customer, $address]), [
                'latitude' => '25.2048000',
                'longitude' => '55.2708000',
            ])
            ->assertForbidden();

        $this->actingAs($driver)
            ->postJson(route('gh.maps.resolve-link'), [
                'maps_url' => 'https://www.google.com/maps/@25.2,55.2,17z',
            ])
            ->assertForbidden();
    }

    public function test_cross_customer_location_update_is_blocked(): void
    {
        $manager = User::factory()->manager()->create();
        $zone = GhZone::factory()->create(['status' => GhCatalogStatus::ACTIVE]);
        $customerA = GhCustomer::factory()->create(['type' => GhCustomerType::B2C]);
        $customerB = GhCustomer::factory()->create(['type' => GhCustomerType::B2C]);
        $addressB = GhCustomerAddress::factory()->create([
            'customer_id' => $customerB->id,
            'zone_id' => $zone->id,
        ]);

        $this->actingAs($manager)
            ->put(route('gh.customers.addresses.location', [$customerA, $addressB]), [
                'latitude' => '25.2048000',
                'longitude' => '55.2708000',
            ])
            ->assertNotFound();
    }

    public function test_maps_resolve_link_endpoint_for_manager(): void
    {
        Http::fake();
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager)
            ->postJson(route('gh.maps.resolve-link'), [
                'maps_url' => 'https://www.google.com/maps/search/?api=1&query=25.2048,55.2708',
            ])
            ->assertOk()
            ->assertJsonPath('latitude', '25.2048000')
            ->assertJsonPath('longitude', '55.2708000');
    }

    public function test_driver_board_uses_coordinate_url_and_missing_indicator(): void
    {
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create(['status' => GhCatalogStatus::ACTIVE]);
        $customer = GhCustomer::factory()->create(['type' => GhCustomerType::B2C]);
        $withCoords = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
            'latitude' => '25.2048000',
            'longitude' => '55.2708000',
            'directions' => 'Good address',
        ]);
        $withoutCoords = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
            'latitude' => null,
            'longitude' => null,
            'directions' => '656516',
        ]);

        $tz = config('general_house.timezone', 'Asia/Dubai');
        $day = Carbon::now($tz)->startOfDay();
        GhOrder::factory()->create([
            'reference' => 'GH-ORD-LOC001',
            'customer_id' => $customer->id,
            'address_id' => $withCoords->id,
            'zone_id' => $zone->id,
            'status' => GhOrderStatus::PICKUP,
            'pickup_driver_id' => $driver->id,
            'pickup_starts_at' => $day->copy()->setTime(10, 0)->utc(),
            'pickup_ends_at' => $day->copy()->setTime(12, 0)->utc(),
        ]);
        GhOrder::factory()->create([
            'reference' => 'GH-ORD-LOC002',
            'customer_id' => $customer->id,
            'address_id' => $withoutCoords->id,
            'zone_id' => $zone->id,
            'status' => GhOrderStatus::PICKUP,
            'pickup_driver_id' => $driver->id,
            'pickup_starts_at' => $day->copy()->setTime(11, 0)->utc(),
            'pickup_ends_at' => $day->copy()->setTime(13, 0)->utc(),
        ]);

        $board = app(GhOrderBoardService::class)->boardForDriver($driver, 'pickup');
        $cards = collect($board['groups'] ?? [])->flatMap(fn ($g) => $g['orders'] ?? [])->values();
        $byRef = $cards->keyBy('reference');

        $this->assertTrue($byRef->has('GH-ORD-LOC001'));
        $this->assertTrue($byRef->has('GH-ORD-LOC002'));
        $this->assertSame(
            GhMapsUrl::searchUrl('25.2048000', '55.2708000'),
            $byRef['GH-ORD-LOC001']['maps_url']
        );
        $this->assertNull($byRef['GH-ORD-LOC002']['maps_url']);
        $this->assertFalse($byRef['GH-ORD-LOC002']['has_location']);

        $html = $this->actingAs($driver)
            ->withSession(['locale' => 'en'])
            ->get(route('gh.driver.dashboard', ['tab' => 'pickup']))
            ->assertOk()
            ->assertSee('GH-ORD-LOC001', false)
            ->assertSee('GH-ORD-LOC002', false)
            ->assertSee(__('gh.location.missing_badge'), false)
            ->assertDontSee('query=656516', false)
            ->getContent();

        $this->assertStringContainsString('25.2048000', $html);
        $this->assertStringContainsString('55.2708000', $html);
    }

    public function test_maps_url_helper_requires_both_valid_coords(): void
    {
        $this->assertNull(GhMapsUrl::searchUrl(null, '55.2'));
        $this->assertNull(GhMapsUrl::searchUrl('25.2', null));
        $this->assertNull(GhMapsUrl::searchUrl('91', '55.2'));
        $url = GhMapsUrl::searchUrl('25.2048', '55.2708');
        $this->assertStringContainsString('maps/search/?api=1&query=', (string) $url);
        $this->assertStringNotContainsString('656516', (string) $url);
    }

    public function test_admin_and_customer_care_see_open_in_maps_on_board_and_order_show(): void
    {
        $manager = User::factory()->manager()->create();
        $care = User::factory()->customerCare()->create();
        ValuationAssignment::query()->create([
            'user_id' => $care->id,
            'module' => AppModule::SERVICE,
        ]);
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create(['status' => GhCatalogStatus::ACTIVE]);
        $customer = GhCustomer::factory()->create(['type' => GhCustomerType::B2C]);
        $address = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
            'latitude' => '25.2048000',
            'longitude' => '55.2708000',
            'directions' => 'Marina',
        ]);
        $missing = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
            'latitude' => null,
            'longitude' => null,
            'directions' => '656516',
        ]);

        $tz = config('general_house.timezone', 'Asia/Dubai');
        $day = Carbon::now($tz)->startOfDay();
        $order = GhOrder::factory()->create([
            'reference' => 'GH-ORD-ADM-MAP',
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'zone_id' => $zone->id,
            'status' => GhOrderStatus::PICKUP,
            'pickup_driver_id' => $driver->id,
            'pickup_starts_at' => $day->copy()->setTime(10, 0)->utc(),
            'pickup_ends_at' => $day->copy()->setTime(12, 0)->utc(),
        ]);
        GhOrder::factory()->create([
            'reference' => 'GH-ORD-ADM-MISS',
            'customer_id' => $customer->id,
            'address_id' => $missing->id,
            'zone_id' => $zone->id,
            'status' => GhOrderStatus::PICKUP,
            'pickup_driver_id' => $driver->id,
            'pickup_starts_at' => $day->copy()->setTime(11, 0)->utc(),
            'pickup_ends_at' => $day->copy()->setTime(13, 0)->utc(),
        ]);

        $expected = GhMapsUrl::searchUrl('25.2048000', '55.2708000');
        $expectedHtml = e((string) $expected);

        foreach ([$manager, $care->fresh()] as $actor) {
            $html = $this->actingAs($actor)
                ->withSession(['locale' => 'en'])
                ->get(route('gh.orders.index', ['tab' => 'pickup']))
                ->assertOk()
                ->assertSee('GH-ORD-ADM-MAP', false)
                ->assertSee(__('gh.location.open_maps'), false)
                ->assertSee(__('gh.location.missing_badge'), false)
                ->assertDontSee('query=656516', false)
                ->getContent();
            $this->assertStringContainsString($expectedHtml, $html);

            $this->actingAs($actor)
                ->withSession(['locale' => 'en'])
                ->get(route('gh.orders.show', $order))
                ->assertOk()
                ->assertSee(__('gh.location.open_maps'), false)
                ->assertSee($expectedHtml, false);

            $this->actingAs($actor)
                ->withSession(['locale' => 'en'])
                ->get(route('gh.customers.show', $customer))
                ->assertOk()
                ->assertSee(__('gh.location.open_maps'), false)
                ->assertSee(__('gh.location.set_location'), false)
                ->assertSee($expectedHtml, false);
        }
    }
}
