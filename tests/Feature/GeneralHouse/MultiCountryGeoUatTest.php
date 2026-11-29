<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhGeoArea;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Services\GeneralHouse\Customers\GhGeoAreaService;
use App\Services\GeneralHouse\Customers\GhZoneService;
use App\Services\GeneralHouse\Import\Importers\ZoneImporter;
use App\Support\GeneralHouse\GhCatalogStatus;
use App\Support\GeneralHouse\GhMinOrderPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Disposable multi-country UAT fixtures (RefreshDatabase — no permanent TEST pollution).
 */
class MultiCountryGeoUatTest extends TestCase
{
    use RefreshDatabase;

    public function test_uae_egypt_saudi_hierarchies_serviceability_and_imports(): void
    {
        $geo = app(GhGeoAreaService::class);
        $zones = app(GhZoneService::class);
        $manager = User::factory()->manager()->create();

        // UAE → Dubai → Al Barsha → Al Barsha 1
        $uae = GhGeoArea::query()->whereNull('parent_id')->where('name_en', 'UAE')->firstOrFail();
        $dubai = GhGeoArea::query()->where('parent_id', $uae->id)->where('name_en', 'Dubai')->firstOrFail();
        $barsha = $geo->create([
            'parent_id' => $dubai->id,
            'name_ar' => 'البرشاء',
            'name_en' => 'Al Barsha',
            'type' => 'area',
        ]);
        $barsha1 = $geo->create([
            'parent_id' => $barsha->id,
            'name_ar' => 'البرشاء 1',
            'name_en' => 'Al Barsha 1',
            'type' => 'neighborhood',
        ]);
        $uaeZone = $zones->create([
            'geo_area_id' => $barsha1->id,
            'min_order_amount' => '25.00',
            'min_order_policy' => GhMinOrderPolicy::VALIDATION_ONLY,
            'status' => GhCatalogStatus::ACTIVE,
        ]);
        $this->assertNotNull($uaeZone->emirate_id); // Dubai legacy match
        $this->assertFalse(GhZone::query()->where('geo_area_id', $barsha->id)->exists()); // parent not auto-serviceable

        // Egypt → Sharqia → Zagazig → District
        $egypt = $geo->create(['parent_id' => null, 'name_ar' => 'مصر', 'name_en' => 'Egypt', 'type' => 'country']);
        $sharqia = $geo->create(['parent_id' => $egypt->id, 'name_ar' => 'الشرقية', 'name_en' => 'Sharqia', 'type' => 'governorate']);
        $zagazig = $geo->create(['parent_id' => $sharqia->id, 'name_ar' => 'الزقازيق', 'name_en' => 'Zagazig', 'type' => 'city']);
        $district = $geo->create(['parent_id' => $zagazig->id, 'name_ar' => 'حي', 'name_en' => 'District', 'type' => 'district']);
        $egyptZone = $zones->create([
            'geo_area_id' => $district->id,
            'min_order_amount' => '15.00',
            'min_order_policy' => GhMinOrderPolicy::VALIDATION_ONLY,
            'status' => GhCatalogStatus::ACTIVE,
        ]);
        $this->assertNull($egyptZone->emirate_id);

        // Saudi Arabia → Riyadh Region → Riyadh → Neighborhood
        $saudi = $geo->create(['parent_id' => null, 'name_ar' => 'السعودية', 'name_en' => 'Saudi Arabia', 'type' => 'country']);
        $riyadhRegion = $geo->create(['parent_id' => $saudi->id, 'name_ar' => 'منطقة الرياض', 'name_en' => 'Riyadh Region', 'type' => 'region']);
        $riyadh = $geo->create(['parent_id' => $riyadhRegion->id, 'name_ar' => 'الرياض', 'name_en' => 'Riyadh', 'type' => 'city']);
        $neighborhood = $geo->create(['parent_id' => $riyadh->id, 'name_ar' => 'حي النخيل', 'name_en' => 'Neighborhood', 'type' => 'neighborhood']);
        $saudiZone = $zones->create([
            'geo_area_id' => $neighborhood->id,
            'min_order_amount' => '20.00',
            'min_order_policy' => GhMinOrderPolicy::VALIDATION_ONLY,
            'status' => GhCatalogStatus::ACTIVE,
        ]);
        $this->assertNull($saudiZone->emirate_id);

        // Breadcrumbs AR/EN
        $this->assertSame('UAE › Dubai › Al Barsha › Al Barsha 1', $geo->breadcrumb($barsha1, 'en'));
        $this->assertStringContainsString('البرشاء 1', $geo->breadcrumb($barsha1, 'ar'));
        $this->assertSame('Egypt › Sharqia › Zagazig › District', $geo->breadcrumb($district, 'en'));
        $this->assertSame('Saudi Arabia › Riyadh Region › Riyadh › Neighborhood', $geo->breadcrumb($neighborhood, 'en'));

        // Address picker only eligible service zones
        $options = $zones->serviceableOptions();
        $ids = collect($options)->pluck('zone_id')->all();
        $this->assertContains($uaeZone->id, $ids);
        $this->assertContains($egyptZone->id, $ids);
        $this->assertContains($saudiZone->id, $ids);

        $customer = GhCustomer::factory()->create();
        $this->actingAs($manager)->post(route('gh.customers.addresses.store', $customer), [
            'zone_id' => $egyptZone->id,
            'label' => 'EG Home',
            'full_address' => 'Egypt home address',
        ])->assertRedirect();

        // Invalid / non-serviceable zone_id rejected server-side
        try {
            $zones->assertEligibleZoneId(0);
            $this->fail('Expected missing zone rejection');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('zone_id', $e->errors());
        }

        // Parent geo without attached zone is not in picker and cannot be selected by id inventing
        $this->assertFalse(collect($options)->contains(fn ($o) => (int) $o['geo_area_id'] === (int) $barsha->id));
        $this->actingAs($manager)->post(route('gh.customers.addresses.store', $customer), [
            'zone_id' => 999999,
            'label' => 'Bad',
            'full_address' => 'Bad zone address',
        ])->assertSessionHasErrors('zone_id');

        // Inactive geo cannot receive service zone
        $inactive = $geo->create([
            'parent_id' => $riyadh->id,
            'name_ar' => 'معطل',
            'name_en' => 'Inactive Leaf',
            'type' => 'neighborhood',
            'status' => GhCatalogStatus::INACTIVE,
        ]);
        try {
            $zones->create([
                'geo_area_id' => $inactive->id,
                'min_order_amount' => '1',
                'min_order_policy' => GhMinOrderPolicy::VALIDATION_ONLY,
                'status' => GhCatalogStatus::ACTIVE,
            ]);
            $this->fail('Expected inactive geo rejection');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('geo_area_id', $e->errors());
        }

        // Path resolve + ambiguous/duplicate rejection
        $resolved = $geo->resolveByPathEn('Egypt/Sharqia/Zagazig/District');
        $this->assertSame((int) $district->id, (int) $resolved->id);

        try {
            $geo->resolveByPathEn('Egypt/Missing/City');
            $this->fail('Expected ambiguous/missing path');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('geo_path_en', $e->errors());
        }

        try {
            $geo->create([
                'parent_id' => $dubai->id,
                'name_ar' => 'البرشاء مكرر',
                'name_en' => 'Al Barsha',
                'type' => 'area',
            ]);
            $this->fail('Expected sibling duplicate');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('name_en', $e->errors());
        }

        // Geo-path import creates zone on a disposable leaf under Sharjah (no prior zone)
        $sharjah = GhGeoArea::query()->where('parent_id', $uae->id)->where('name_en', 'Sharjah')->firstOrFail();
        $majaz = $geo->create([
            'parent_id' => $sharjah->id,
            'name_ar' => 'المجاز عات',
            'name_en' => 'Al Majaz UAT',
            'type' => 'area',
        ]);
        $importer = app(ZoneImporter::class);
        $ref = new \ReflectionClass($importer);
        $parse = $ref->getMethod('parseRow');
        $parse->setAccessible(true);
        $payload = $parse->invoke($importer, [
            'geo_path_en' => 'UAE/Sharjah/Al Majaz UAT',
            'name_ar' => '',
            'name_en' => '',
            'min_order_amount' => '12',
            'min_order_policy' => 'VALIDATION_ONLY',
            'status' => 'ACTIVE',
            'sort_order' => '1',
        ], []);
        $this->assertSame((int) $majaz->id, (int) $payload['geo_area_id']);
        $persist = $ref->getMethod('persist');
        $persist->setAccessible(true);
        $imageErrors = [];
        $persist->invokeArgs($importer, [$payload, [], 2, &$imageErrors]);
        $imported = GhZone::query()->where('geo_area_id', $majaz->id)->firstOrFail();
        $this->assertNotNull($imported->emirate_id);
        $this->assertNotNull($imported->geo_area_id);
    }

    public function test_existing_inventory_zone_ids_one_and_two_when_present(): void
    {
        $z1 = GhZone::query()->find(1);
        $z2 = GhZone::query()->find(2);
        if ($z1 === null || $z2 === null) {
            $this->markTestSkipped(
                'Scratch/PHPUnit DB has no TEST inventory zones id=1/2 (factory-created IDs differ). '.
                'On the shared TEST MySQL DB those rows exist and are verified outside this suite.'
            );
        }

        $this->assertSame('dubai', $z1->name_en);
        $this->assertSame('Barcha', $z2->name_en);
        $this->assertNotNull($z1->geo_area_id);
        $this->assertNotNull($z2->geo_area_id);
    }
}
