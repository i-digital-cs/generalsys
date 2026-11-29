<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhGeoArea;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Services\GeneralHouse\Customers\GhGeoAreaService;
use App\Services\GeneralHouse\Customers\GhZoneService;
use App\Support\GeneralHouse\GhCatalogStatus;
use App\Support\GeneralHouse\GhMinOrderPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GeoAppCutoverTest extends TestCase
{
    use RefreshDatabase;

    public function test_tree_management_and_service_attachment_dual_writes_emirate_id(): void
    {
        $manager = User::factory()->manager()->create();
        $geo = app(GhGeoAreaService::class);

        $this->actingAs($manager)->post(route('gh.geo-areas.store'), [
            'parent_id' => null,
            'name_ar' => 'مصر',
            'name_en' => 'Egypt',
            'type' => 'country',
            'status' => GhCatalogStatus::ACTIVE,
            'sort_order' => 10,
        ])->assertRedirect();

        $egypt = GhGeoArea::query()->where('name_en', 'Egypt')->firstOrFail();
        $this->actingAs($manager)->post(route('gh.geo-areas.store'), [
            'parent_id' => $egypt->id,
            'name_ar' => 'الشرقية',
            'name_en' => 'Sharqia',
            'type' => 'governorate',
            'status' => GhCatalogStatus::ACTIVE,
        ])->assertRedirect();

        $sharqia = GhGeoArea::query()->where('name_en', 'Sharqia')->firstOrFail();
        $leaf = $geo->create([
            'parent_id' => $sharqia->id,
            'name_ar' => 'الزقازيق',
            'name_en' => 'Zagazig',
            'type' => 'city',
        ]);

        $egyptZone = app(GhZoneService::class)->create([
            'geo_area_id' => $leaf->id,
            'min_order_amount' => '10',
            'min_order_policy' => GhMinOrderPolicy::VALIDATION_ONLY,
            'status' => GhCatalogStatus::ACTIVE,
        ]);
        $this->assertNull($egyptZone->emirate_id);
        $this->assertSame((int) $leaf->id, (int) $egyptZone->geo_area_id);

        $uae = GhGeoArea::query()->whereNull('parent_id')->where('name_en', 'UAE')->firstOrFail();
        $dubaiGeo = GhGeoArea::query()->where('parent_id', $uae->id)->where('name_en', 'Dubai')->firstOrFail();
        $marina = $geo->create([
            'parent_id' => $dubaiGeo->id,
            'name_ar' => 'مارينا',
            'name_en' => 'Marina Cutover',
            'type' => 'area',
        ]);

        $this->actingAs($manager)->post(route('gh.zones.store'), [
            'geo_area_id' => $marina->id,
            'min_order_amount' => '40.00',
            'min_order_policy' => GhMinOrderPolicy::VALIDATION_ONLY,
            'status' => GhCatalogStatus::ACTIVE,
        ])->assertRedirect();

        $zone = GhZone::query()->where('geo_area_id', $marina->id)->firstOrFail();
        $this->assertNotNull($zone->emirate_id);
        $this->assertSame((int) $marina->id, (int) $zone->geo_area_id);
        $this->assertSame('40.00', number_format((float) $zone->min_order_amount, 2, '.', ''));
    }

    public function test_address_picker_and_existing_refs_and_ar_en_index(): void
    {
        $manager = User::factory()->manager()->create();
        $zone = GhZone::factory()->create(['name_en' => 'Picker Zone', 'name_ar' => 'منطقة اختيار']);
        $customer = GhCustomer::factory()->create();
        $addr = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
            'label' => 'Existing',
        ]);
        $order = GhOrder::factory()->create([
            'customer_id' => $customer->id,
            'address_id' => $addr->id,
            'zone_id' => $zone->id,
        ]);
        $order->forceFill(['zone_id' => $zone->id])->saveQuietly();

        $en = $this->actingAs($manager)->withSession(['locale' => 'en'])
            ->get(route('gh.zones.index', ['geo_area_id' => $zone->geo_area_id]))
            ->assertOk();
        $en->assertSee('Picker Zone', false);
        $this->assertStringContainsString('Geography', $en->getContent());

        $ar = $this->actingAs($manager)->withSession(['locale' => 'ar'])
            ->get(route('gh.zones.index', ['geo_area_id' => $zone->geo_area_id]))
            ->assertOk();
        $ar->assertSee('منطقة اختيار', false);
        $this->assertStringContainsString('الجغرافيا', $ar->getContent());

        $this->actingAs($manager)->post(route('gh.customers.addresses.store', $customer), [
            'zone_id' => $zone->id,
            'label' => 'Second',
            'full_address' => 'Second address line',
        ])->assertRedirect();

        $this->assertSame((int) $zone->id, (int) $addr->fresh()->zone_id);
        $this->assertSame((int) $zone->id, (int) $order->fresh()->zone_id);
        $this->assertSame(0, GhZone::query()->whereNull('geo_area_id')->where('id', $zone->id)->count());
    }

    public function test_existing_test_zones_remain_mapped(): void
    {
        $z1 = GhZone::query()->find(1);
        $z2 = GhZone::query()->find(2);
        if ($z1 === null || $z2 === null) {
            $this->markTestSkipped('TEST inventory zones 1/2 are not present in scratch DB.');
        }
        $this->assertNotNull($z1->geo_area_id);
        $this->assertNotNull($z2->geo_area_id);
        $this->assertSame('dubai', $z1->name_en);
        $this->assertSame('Barcha', $z2->name_en);
    }
}
