<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhEmirate;
use App\Models\GeneralHouse\GhGeoArea;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhZone;
use App\Services\GeneralHouse\Customers\GhGeoAreaService;
use App\Support\GeneralHouse\GhCatalogStatus;
use App\Support\GeneralHouse\GhMinOrderPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class GeoHierarchyConversionTest extends TestCase
{
    use RefreshDatabase;

    public function test_conversion_creates_uae_emirates_leaves_and_maps_zones_idempotently(): void
    {
        $this->assertSame(7, GhEmirate::query()->count());
        $uae = GhGeoArea::query()->whereNull('parent_id')->where('name_en', 'UAE')->firstOrFail();
        $this->assertSame('country', $uae->type);
        $this->assertSame(7, GhGeoArea::query()->where('parent_id', $uae->id)->where('type', 'emirate')->count());

        $dubaiEmirate = GhEmirate::query()->where('name_en', 'Dubai')->firstOrFail();
        DB::table('gh_zones')->insert([
            [
                'id' => 1,
                'emirate_id' => $dubaiEmirate->id,
                'geo_area_id' => null,
                'name_ar' => 'دبي',
                'name_en' => 'dubai',
                'min_order_amount' => 35,
                'min_order_policy' => GhMinOrderPolicy::VALIDATION_ONLY,
                'status' => GhCatalogStatus::ACTIVE,
                'sort_order' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 2,
                'emirate_id' => $dubaiEmirate->id,
                'geo_area_id' => null,
                'name_ar' => 'البرشا',
                'name_en' => 'Barcha',
                'min_order_amount' => 30,
                'min_order_policy' => GhMinOrderPolicy::VALIDATION_ONLY,
                'status' => GhCatalogStatus::ACTIVE,
                'sort_order' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $seed = require database_path('migrations/2026_11_23_150210_seed_gh_geo_areas_from_emirates_and_zones.php');
        $seed->up();
        $backfill = require database_path('migrations/2026_11_23_150220_add_geo_area_id_to_gh_zones_table.php');
        $backfill->up();

        $beforeGeo = GhGeoArea::query()->count();
        $seed->up();
        $backfill->up();
        $this->assertSame($beforeGeo, GhGeoArea::query()->count());

        $z1 = GhZone::query()->findOrFail(1);
        $z2 = GhZone::query()->findOrFail(2);
        $this->assertNotNull($z1->geo_area_id);
        $this->assertNotNull($z2->geo_area_id);
        $this->assertSame('dubai', $z1->name_en);
        $this->assertSame('Barcha', $z2->name_en);
        $this->assertSame('35.00', number_format((float) $z1->min_order_amount, 2, '.', ''));
        $this->assertSame('30.00', number_format((float) $z2->min_order_amount, 2, '.', ''));
        $this->assertSame((int) $dubaiEmirate->id, (int) $z1->emirate_id);

        $dubaiGeo = GhGeoArea::query()->where('parent_id', $uae->id)->where('name_en', 'Dubai')->firstOrFail();
        $this->assertSame((int) $dubaiGeo->id, (int) $z1->geoArea->parent_id);
        $this->assertSame((int) $dubaiGeo->id, (int) $z2->geoArea->parent_id);
        $this->assertSame('area', $z1->geoArea->type);
        $this->assertSame('dubai', $z1->geoArea->name_en);
        $this->assertSame('Barcha', $z2->geoArea->name_en);
    }

    public function test_addresses_and_orders_preserve_zone_ids_after_mapping(): void
    {
        $zone = GhZone::factory()->create([
            'name_en' => 'Preserve Zone',
            'name_ar' => 'حفظ',
            'min_order_amount' => '12.50',
        ]);
        $customer = GhCustomer::factory()->create();
        $address = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
            'label' => 'Home',
        ]);
        $order = GhOrder::factory()->create([
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'zone_id' => $zone->id,
        ]);
        $order->forceFill(['zone_id' => $zone->id])->saveQuietly();

        $seed = require database_path('migrations/2026_11_23_150210_seed_gh_geo_areas_from_emirates_and_zones.php');
        $seed->up();
        $backfill = require database_path('migrations/2026_11_23_150220_add_geo_area_id_to_gh_zones_table.php');
        $backfill->up();

        $this->assertSame((int) $zone->id, (int) $address->fresh()->zone_id);
        $this->assertSame((int) $zone->id, (int) $order->fresh()->zone_id);
        $this->assertSame('12.50', number_format((float) $zone->fresh()->min_order_amount, 2, '.', ''));
        $this->assertNotNull($zone->fresh()->geo_area_id);
    }

    public function test_sibling_and_root_uniqueness_and_cycle_prevention(): void
    {
        $geo = app(GhGeoAreaService::class);
        $root = $geo->create([
            'parent_id' => null,
            'name_ar' => 'جذر',
            'name_en' => 'RootLand',
            'type' => 'country',
        ]);
        $child = $geo->create([
            'parent_id' => $root->id,
            'name_ar' => 'فرع',
            'name_en' => 'ChildLand',
            'type' => 'region',
        ]);
        $grand = $geo->create([
            'parent_id' => $child->id,
            'name_ar' => 'حفيد',
            'name_en' => 'GrandLand',
            'type' => 'city',
        ]);

        try {
            $geo->create([
                'parent_id' => null,
                'name_ar' => 'جذر2',
                'name_en' => 'RootLand',
                'type' => 'country',
            ]);
            $this->fail('Expected root duplicate rejection');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('name_en', $e->errors());
        }

        try {
            $geo->create([
                'parent_id' => $root->id,
                'name_ar' => 'فرع2',
                'name_en' => 'ChildLand',
                'type' => 'region',
            ]);
            $this->fail('Expected sibling duplicate rejection');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('name_en', $e->errors());
        }

        // Same name under different parents is allowed.
        $otherRoot = $geo->create([
            'parent_id' => null,
            'name_ar' => 'أخرى',
            'name_en' => 'OtherLand',
            'type' => 'country',
        ]);
        $ok = $geo->create([
            'parent_id' => $otherRoot->id,
            'name_ar' => 'فرع-أ',
            'name_en' => 'ChildLand',
            'type' => 'region',
        ]);
        $this->assertSame((int) $otherRoot->id, (int) $ok->parent_id);

        try {
            $geo->update($root, [
                'parent_id' => $grand->id,
                'name_ar' => $root->name_ar,
                'name_en' => $root->name_en,
                'type' => $root->type,
            ]);
            $this->fail('Expected cycle rejection');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('parent_id', $e->errors());
        }

        try {
            $geo->delete($root);
            $this->fail('Expected children delete guard');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('geo_area', $e->errors());
        }

        $leaf = $geo->create([
            'parent_id' => $grand->id,
            'name_ar' => 'ورقة',
            'name_en' => 'LeafLand',
            'type' => 'area',
        ]);
        GhZone::factory()->create(['geo_area_id' => $leaf->id, 'emirate_id' => GhEmirate::query()->firstOrFail()->id]);
        try {
            $geo->delete($leaf);
            $this->fail('Expected zone delete guard');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('geo_area', $e->errors());
        }
    }

    public function test_arbitrary_nesting_depth_supported(): void
    {
        $geo = app(GhGeoAreaService::class);
        $parentId = null;
        $last = null;
        foreach (['country', 'region', 'city', 'district', 'neighborhood'] as $i => $type) {
            $last = $geo->create([
                'parent_id' => $parentId,
                'name_ar' => 'مستوى-'.$i,
                'name_en' => 'Level-'.$i,
                'type' => $type,
                'sort_order' => $i,
            ]);
            $parentId = $last->id;
        }
        $this->assertCount(4, $geo->ancestors($last));
        $this->assertSame('Level-0', $geo->ancestors($last)[0]->name_en);
    }
}
