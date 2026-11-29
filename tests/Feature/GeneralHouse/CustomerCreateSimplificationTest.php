<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Support\GeneralHouse\GhCatalogStatus;
use App\Support\GeneralHouse\GhCustomerType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerCreateSimplificationTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{manager: User, zone: GhZone} */
    private function seedContext(): array
    {
        $manager = User::factory()->manager()->create();
        $zone = GhZone::factory()->create(['status' => GhCatalogStatus::ACTIVE]);

        return compact('manager', 'zone');
    }

    /** @return array<string, mixed> */
    private function validPayload(GhZone $zone, array $overrides = []): array
    {
        return array_merge([
            'type' => GhCustomerType::B2C,
            'name_ar' => 'عميل سريع',
            'name_en' => 'Fast Guest',
            'phone' => '0501234567',
            'status' => GhCatalogStatus::ACTIVE,
            'zone_id' => $zone->id,
            'full_address' => 'Near metro exit 3, villa gate blue, street 14',
        ], $overrides);
    }

    public function test_create_form_shows_compact_required_address_fields_in_en_and_ar(): void
    {
        ['manager' => $manager] = $this->seedContext();

        $en = $this->actingAs($manager)->withSession(['locale' => 'en'])
            ->get(route('gh.customers.create'))
            ->assertOk();
        $en->assertSee('full_address', false);
        $en->assertSee('zone_id', false);
        $en->assertSee(__('gh.fields.full_address'), false);
        $en->assertDontSee('name="building"', false);
        $en->assertDontSee('name="street"', false);
        $en->assertDontSee('name="area"', false);
        $en->assertDontSee('name="directions"', false);

        $ar = $this->actingAs($manager)->withSession(['locale' => 'ar'])
            ->get(route('gh.customers.create'))
            ->assertOk();
        $ar->assertSee('العنوان الكامل', false);
        $ar->assertDontSee('المبنى / الفيلا', false);
        $ar->assertSee('dir="rtl"', false);
    }

    public function test_successful_create_persists_full_address_without_building(): void
    {
        ['manager' => $manager, 'zone' => $zone] = $this->seedContext();

        $this->actingAs($manager)
            ->post(route('gh.customers.store'), $this->validPayload($zone))
            ->assertRedirect(route('gh.customers.index'));

        $customer = GhCustomer::query()->where('phone', '0501234567')->firstOrFail();
        $address = GhCustomerAddress::query()->where('customer_id', $customer->id)->firstOrFail();

        $this->assertNull($address->building);
        $this->assertSame($zone->id, $address->zone_id);
        $this->assertTrue($address->is_default);
        $this->assertSame('Near metro exit 3, villa gate blue, street 14', $address->directions);
        $this->assertSame('Near metro exit 3, villa gate blue, street 14', $address->street);
        $this->assertNull($address->area);
        $this->assertSame($address->directions, $address->fullAddressText());
    }

    public function test_missing_name_phone_and_full_address_are_rejected(): void
    {
        ['manager' => $manager, 'zone' => $zone] = $this->seedContext();
        $base = $this->validPayload($zone);

        $this->actingAs($manager)->post(route('gh.customers.store'), array_merge($base, ['name_ar' => '']))
            ->assertSessionHasErrors('name_ar');

        $this->actingAs($manager)->post(route('gh.customers.store'), array_merge($base, ['phone' => '']))
            ->assertSessionHasErrors('phone');

        $this->actingAs($manager)->post(route('gh.customers.store'), array_merge($base, ['full_address' => '']))
            ->assertSessionHasErrors('full_address');

        $this->actingAs($manager)->post(route('gh.customers.store'), array_merge($base, ['zone_id' => '']))
            ->assertSessionHasErrors('zone_id');

        $this->assertSame(0, GhCustomer::query()->count());
    }

    public function test_b2b_create_still_works_with_address_fields(): void
    {
        ['manager' => $manager, 'zone' => $zone] = $this->seedContext();

        $this->actingAs($manager)->post(route('gh.customers.store'), $this->validPayload($zone, [
            'type' => GhCustomerType::B2B,
            'name_ar' => 'شركة',
            'name_en' => 'Corp GH01',
            'phone' => '0507654321',
            'tax_registration_number' => 'TRN-GH01',
        ]))->assertRedirect(route('gh.customers.index'));

        $this->assertDatabaseHas('gh_customers', [
            'type' => GhCustomerType::B2B,
            'name_en' => 'Corp GH01',
            'tax_registration_number' => 'TRN-GH01',
        ]);
        $this->assertSame(1, GhCustomerAddress::query()->count());
        $this->assertNull(GhCustomerAddress::query()->first()->building);
    }

    public function test_edit_form_does_not_require_address_fields(): void
    {
        ['manager' => $manager] = $this->seedContext();
        $customer = GhCustomer::factory()->create([
            'type' => GhCustomerType::B2C,
            'phone' => '0501110000',
        ]);

        $html = $this->actingAs($manager)->get(route('gh.customers.edit', $customer))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('name="full_address"', $html);
        $this->assertStringNotContainsString('name="building"', $html);

        $this->actingAs($manager)->put(route('gh.customers.update', $customer), [
            'type' => GhCustomerType::B2C,
            'name_ar' => 'محدّث',
            'name_en' => 'Updated',
            'phone' => '0501110000',
            'status' => GhCatalogStatus::ACTIVE,
        ])->assertRedirect(route('gh.customers.index'));
    }
}
