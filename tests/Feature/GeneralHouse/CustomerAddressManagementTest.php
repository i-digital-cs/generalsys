<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Services\GeneralHouse\Customers\GhCustomerAddressService;
use App\Support\GeneralHouse\GhCatalogStatus;
use App\Support\GeneralHouse\GhCustomerType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CustomerAddressManagementTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{manager: User, customer: GhCustomer, zone: GhZone} */
    private function seedFixtures(): array
    {
        $manager = User::factory()->manager()->create();
        $zone = GhZone::factory()->create(['status' => GhCatalogStatus::ACTIVE]);
        $customer = GhCustomer::factory()->create([
            'type' => GhCustomerType::B2C,
            'status' => GhCatalogStatus::ACTIVE,
        ]);

        return compact('manager', 'customer', 'zone');
    }

    public function test_profile_shows_cards_and_modals_in_en_and_ar(): void
    {
        ['manager' => $manager, 'customer' => $customer, 'zone' => $zone] = $this->seedFixtures();
        GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
            'label' => 'Home',
            'directions' => str_repeat('A', 500),
            'street' => str_repeat('A', 190),
            'is_default' => true,
            'default_for_customer_id' => $customer->id,
        ]);

        $en = $this->actingAs($manager)->withSession(['locale' => 'en'])
            ->get(route('gh.customers.show', $customer))
            ->assertOk();
        $en->assertSee('gh-address-card', false);
        $en->assertSee('gh-address-create-modal', false);
        $en->assertSee('full_address', false);
        $en->assertSee(str_repeat('A', 500), false);
        $en->assertDontSee('name="building"', false);
        $en->assertDontSee('name="street"', false);

        $ar = $this->actingAs($manager)->withSession(['locale' => 'ar'])
            ->get(route('gh.customers.show', $customer))
            ->assertOk();
        $ar->assertSee('dir="rtl"', false);
        $ar->assertSee('إضافة عنوان', false);
    }

    public function test_add_edit_delete_and_default_switching(): void
    {
        ['manager' => $manager, 'customer' => $customer, 'zone' => $zone] = $this->seedFixtures();

        $this->actingAs($manager)->post(route('gh.customers.addresses.store', $customer), [
            'zone_id' => $zone->id,
            'label' => 'Home',
            'full_address' => 'Home full',
        ])->assertRedirect(route('gh.customers.show', $customer));

        $home = GhCustomerAddress::query()->where('label', 'Home')->firstOrFail();
        $this->assertTrue($home->is_default);
        $this->assertSame('Home full', $home->directions);
        $this->assertNull($home->building);

        $this->actingAs($manager)->post(route('gh.customers.addresses.store', $customer), [
            'zone_id' => $zone->id,
            'label' => 'Work',
            'full_address' => 'Work full',
        ])->assertRedirect();

        $work = GhCustomerAddress::query()->where('label', 'Work')->firstOrFail();
        $this->assertFalse($work->is_default);

        $this->actingAs($manager)->post(route('gh.customers.addresses.default', [$customer, $work]))
            ->assertRedirect();
        $this->assertTrue($work->fresh()->is_default);
        $this->assertFalse($home->fresh()->is_default);
        $this->assertSame(1, GhCustomerAddress::query()->where('customer_id', $customer->id)->where('is_default', true)->count());

        $this->actingAs($manager)->put(route('gh.customers.addresses.update', [$customer, $home]), [
            'zone_id' => $zone->id,
            'label' => 'Home 2',
            'full_address' => 'Updated home full address text',
        ])->assertRedirect();
        $this->assertSame('Updated home full address text', $home->fresh()->directions);
        $this->assertSame('Updated home full address text', $home->fresh()->fullAddressText());

        $this->actingAs($manager)->delete(route('gh.customers.addresses.destroy', [$customer, $home]))
            ->assertRedirect();
        $this->assertDatabaseMissing('gh_customer_addresses', ['id' => $home->id]);
        $this->assertTrue($work->fresh()->is_default);
    }

    public function test_cannot_delete_last_address_or_referenced_address(): void
    {
        ['manager' => $manager, 'customer' => $customer, 'zone' => $zone] = $this->seedFixtures();
        $only = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
            'is_default' => true,
            'default_for_customer_id' => $customer->id,
            'directions' => 'Only address',
        ]);

        $this->actingAs($manager)->delete(route('gh.customers.addresses.destroy', [$customer, $only]))
            ->assertSessionHasErrors('address');

        $second = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
            'directions' => 'Second',
        ]);

        GhOrder::factory()->create([
            'customer_id' => $customer->id,
            'address_id' => $only->id,
            'zone_id' => $zone->id,
        ]);

        $this->actingAs($manager)->delete(route('gh.customers.addresses.destroy', [$customer, $only]))
            ->assertSessionHasErrors('address');
        $this->assertDatabaseHas('gh_customer_addresses', ['id' => $only->id]);

        $this->actingAs($manager)->put(route('gh.customers.addresses.update', [$customer, $only]), [
            'zone_id' => $zone->id,
            'label' => 'Changed',
            'full_address' => 'Should not overwrite history',
        ])->assertSessionHasErrors('full_address');
        $this->assertSame('Only address', $only->fresh()->directions);

        // Label-only correction is allowed on referenced addresses.
        $this->actingAs($manager)->put(route('gh.customers.addresses.update', [$customer, $only]), [
            'zone_id' => $zone->id,
            'label' => 'Only renamed',
            'full_address' => 'Only address',
        ])->assertRedirect(route('gh.customers.show', $customer));
        $this->assertSame('Only renamed', $only->fresh()->label);
        $this->assertSame('Only address', $only->fresh()->directions);

        $this->actingAs($manager)->delete(route('gh.customers.addresses.destroy', [$customer, $second]))
            ->assertRedirect();
    }

    public function test_cross_customer_address_is_forbidden(): void
    {
        ['manager' => $manager, 'customer' => $customer, 'zone' => $zone] = $this->seedFixtures();
        $other = GhCustomer::factory()->create();
        $address = GhCustomerAddress::factory()->create([
            'customer_id' => $other->id,
            'zone_id' => $zone->id,
        ]);

        $this->actingAs($manager)->put(route('gh.customers.addresses.update', [$customer, $address]), [
            'zone_id' => $zone->id,
            'label' => 'Hack',
            'full_address' => 'Nope',
        ])->assertNotFound();

        $this->actingAs($manager)->delete(route('gh.customers.addresses.destroy', [$customer, $address]))
            ->assertNotFound();
    }

    public function test_concurrent_default_switching_keeps_single_default(): void
    {
        ['customer' => $customer, 'zone' => $zone] = $this->seedFixtures();
        $a = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
            'is_default' => true,
            'default_for_customer_id' => $customer->id,
        ]);
        $b = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
            'is_default' => false,
        ]);
        $c = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
            'is_default' => false,
        ]);

        $svc = app(GhCustomerAddressService::class);
        $svc->makeDefault($b);
        $svc->makeDefault($c);

        $this->assertSame(1, GhCustomerAddress::query()->where('customer_id', $customer->id)->where('is_default', true)->count());
        $this->assertTrue($c->fresh()->is_default);
        $this->assertFalse($a->fresh()->is_default);
        $this->assertFalse($b->fresh()->is_default);
    }

    public function test_b2b_customer_address_management(): void
    {
        $manager = User::factory()->manager()->create();
        $zone = GhZone::factory()->create(['status' => GhCatalogStatus::ACTIVE]);
        $customer = GhCustomer::factory()->b2b()->create();

        $this->actingAs($manager)->post(route('gh.customers.addresses.store', $customer), [
            'zone_id' => $zone->id,
            'label' => 'HQ',
            'full_address' => 'B2B headquarters full address',
            'is_default' => true,
        ])->assertRedirect(route('gh.customers.show', $customer));

        $this->assertDatabaseHas('gh_customer_addresses', [
            'customer_id' => $customer->id,
            'label' => 'HQ',
        ]);
    }

    public function test_service_rejects_edit_when_soft_deleted_order_still_references_address(): void
    {
        ['customer' => $customer, 'zone' => $zone] = $this->seedFixtures();
        $address = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
            'directions' => 'Locked',
            'is_default' => true,
            'default_for_customer_id' => $customer->id,
        ]);
        GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
            'directions' => 'Other',
        ]);

        $order = GhOrder::factory()->create([
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'zone_id' => $zone->id,
        ]);
        // Soft-delete preserves address_id FK; edits must stay locked.
        $order->forceFill(['deleted_at' => now(), 'deleted_by' => User::factory()->manager()->create()->id])->save();

        $svc = app(GhCustomerAddressService::class);
        try {
            $svc->update($address, [
                'zone_id' => $zone->id,
                'label' => 'X',
                'full_address' => 'Changed',
            ]);
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('full_address', $e->errors());
        }
        $this->assertSame('Locked', $address->fresh()->directions);
        $this->assertNotSame('X', $address->fresh()->label);
    }

    public function test_compact_card_summarizes_maps_url_without_rewriting_storage(): void
    {
        ['manager' => $manager, 'customer' => $customer, 'zone' => $zone] = $this->seedFixtures();
        $mapsUrl = 'https://www.google.com/maps/search/?api=1&query=25.2048,55.2708';
        GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
            'label' => 'Maps text',
            'directions' => $mapsUrl,
            'street' => $mapsUrl,
            'is_default' => true,
            'default_for_customer_id' => $customer->id,
        ]);

        $this->actingAs($manager)->withSession(['locale' => 'en'])
            ->get(route('gh.customers.show', $customer))
            ->assertOk()
            ->assertSee(__('gh.location.maps_link_stored'), false)
            ->assertSee(__('gh.customers.address_full_details'), false)
            ->assertSee(e($mapsUrl), false);

        $this->assertDatabaseHas('gh_customer_addresses', [
            'customer_id' => $customer->id,
            'directions' => $mapsUrl,
        ]);
    }
}
