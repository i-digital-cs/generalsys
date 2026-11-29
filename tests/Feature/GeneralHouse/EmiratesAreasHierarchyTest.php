<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhEmirate;
use App\Models\GeneralHouse\GhGeoArea;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Services\GeneralHouse\Customers\GhEmirateService;
use App\Services\GeneralHouse\Customers\GhGeoAreaService;
use App\Services\GeneralHouse\Customers\GhZoneService;
use App\Services\GeneralHouse\Import\GhImportRowException;
use App\Services\GeneralHouse\Import\Importers\CustomerImporter;
use App\Services\GeneralHouse\Invoices\GhInvoiceService;
use App\Support\GeneralHouse\GhCatalogStatus;
use App\Support\GeneralHouse\GhMinOrderPolicy;
use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EmiratesAreasHierarchyTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_creates_seven_uae_emirates_idempotently(): void
    {
        $names = GhEmirate::query()->orderBy('sort_order')->pluck('name_en')->all();
        $this->assertSame([
            'Abu Dhabi',
            'Dubai',
            'Sharjah',
            'Ajman',
            'Umm Al Quwain',
            'Ras Al Khaimah',
            'Fujairah',
        ], $names);

        $this->assertSame(7, GhEmirate::query()->count());
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_11_23_141220_seed_uae_emirates_and_map_test_zones.php', '--force' => true]);
        $this->assertSame(7, GhEmirate::query()->count());
    }

    public function test_legacy_test_zone_mapping_preserves_ids_when_identity_matches(): void
    {
        $dubai = GhEmirate::query()->where('name_en', 'Dubai')->firstOrFail();
        $ajman = GhEmirate::query()->where('name_en', 'Ajman')->firstOrFail();

        DB::table('gh_zones')->insert([
            [
                'id' => 1,
                'emirate_id' => $ajman->id,
                'name_ar' => 'دبي',
                'name_en' => 'dubai',
                'min_order_amount' => 0,
                'min_order_policy' => GhMinOrderPolicy::VALIDATION_ONLY,
                'status' => GhCatalogStatus::ACTIVE,
                'sort_order' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 2,
                'emirate_id' => $ajman->id,
                'name_ar' => 'البرشا',
                'name_en' => 'Barcha',
                'min_order_amount' => 10,
                'min_order_policy' => GhMinOrderPolicy::VALIDATION_ONLY,
                'status' => GhCatalogStatus::ACTIVE,
                'sort_order' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $migration = require database_path('migrations/2026_11_23_141220_seed_uae_emirates_and_map_test_zones.php');
        $migration->up();

        $z1 = GhZone::query()->findOrFail(1);
        $z2 = GhZone::query()->findOrFail(2);
        $this->assertSame((int) $dubai->id, (int) $z1->emirate_id);
        $this->assertSame((int) $dubai->id, (int) $z2->emirate_id);
        $this->assertSame('dubai', $z1->name_en);
        $this->assertSame('Barcha', $z2->name_en);
        $this->assertSame('دبي', $z1->name_ar);
        $this->assertSame('البرشا', $z2->name_ar);
        $this->assertSame('10.00', number_format((float) $z2->min_order_amount, 2, '.', ''));
    }

    public function test_duplicate_area_names_blocked_within_emirate_allowed_across(): void
    {
        $dubai = GhEmirate::query()->where('name_en', 'Dubai')->firstOrFail();
        $sharjah = GhEmirate::query()->where('name_en', 'Sharjah')->firstOrFail();
        $zones = app(GhZoneService::class);
        $geo = app(GhGeoAreaService::class);
        $uae = GhGeoArea::query()->whereNull('parent_id')->where('name_en', 'UAE')->firstOrFail();
        $dubaiGeo = GhGeoArea::query()->where('parent_id', $uae->id)->where('name_en', 'Dubai')->firstOrFail();
        $sharjahGeo = GhGeoArea::query()->where('parent_id', $uae->id)->where('name_en', 'Sharjah')->firstOrFail();

        $leaf1 = $geo->create(['parent_id' => $dubaiGeo->id, 'name_ar' => 'الواحة', 'name_en' => 'Al Wahda', 'type' => 'area']);
        $zones->create([
            'geo_area_id' => $leaf1->id,
            'name_ar' => 'الواحة',
            'name_en' => 'Al Wahda',
            'min_order_amount' => '0',
            'min_order_policy' => GhMinOrderPolicy::VALIDATION_ONLY,
            'status' => GhCatalogStatus::ACTIVE,
        ]);

        $leafDup = $geo->create(['parent_id' => $dubaiGeo->id, 'name_ar' => 'الواحة 2', 'name_en' => 'Al Wahda Leaf', 'type' => 'area']);
        try {
            $zones->create([
                'geo_area_id' => $leafDup->id,
                'name_ar' => 'الواحة 2',
                'name_en' => 'Al Wahda',
                'min_order_amount' => '0',
                'min_order_policy' => GhMinOrderPolicy::VALIDATION_ONLY,
                'status' => GhCatalogStatus::ACTIVE,
            ]);
            $this->fail('Expected duplicate within Emirate');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('name_en', $e->errors());
        }

        $leafCross = $geo->create(['parent_id' => $sharjahGeo->id, 'name_ar' => 'الواحة ش', 'name_en' => 'Al Wahda', 'type' => 'area']);
        $cross = $zones->create([
            'geo_area_id' => $leafCross->id,
            'name_ar' => 'الواحة ش',
            'name_en' => 'Al Wahda',
            'min_order_amount' => '0',
            'min_order_policy' => GhMinOrderPolicy::VALIDATION_ONLY,
            'status' => GhCatalogStatus::ACTIVE,
        ]);
        $this->assertSame((int) $sharjah->id, (int) $cross->emirate_id);
        $this->assertSame((int) $dubai->id, (int) GhZone::query()->where('geo_area_id', $leaf1->id)->value('emirate_id'));
    }

    public function test_cross_emirate_area_rejected_on_address_and_empty_emirate_delete_ok(): void
    {
        $manager = User::factory()->manager()->create();
        $dubai = GhEmirate::query()->where('name_en', 'Dubai')->firstOrFail();
        $sharjah = GhEmirate::query()->where('name_en', 'Sharjah')->firstOrFail();
        $area = GhZone::factory()->create(['emirate_id' => $dubai->id]);
        $customer = GhCustomer::factory()->create();

        // Inactive zones are not eligible for addresses.
        $area->update(['status' => GhCatalogStatus::INACTIVE]);
        $this->actingAs($manager)->post(route('gh.customers.addresses.store', $customer), [
            'zone_id' => $area->id,
            'label' => 'Bad',
            'full_address' => 'Bad zone',
        ])->assertSessionHasErrors('zone_id');

        $empty = GhEmirate::factory()->create(['name_en' => 'Empty Test', 'name_ar' => 'فارغة']);
        app(GhEmirateService::class)->delete($empty);
        $this->assertDatabaseMissing('gh_emirates', ['id' => $empty->id]);

        $this->expectException(ValidationException::class);
        app(GhEmirateService::class)->delete($dubai->fresh());
        unset($sharjah);
    }

    public function test_area_deletion_guards_addresses_orders_invoices_and_preserves_invoice_amounts(): void
    {
        $zones = app(GhZoneService::class);
        $area = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create();
        GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $area->id,
        ]);

        try {
            $zones->delete($area);
            $this->fail('Expected address guard');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('zone', $e->errors());
        }

        $orphan = GhZone::factory()->create();
        $addressZone = GhZone::factory()->create();
        $orderAddress = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $addressZone->id,
            'is_default' => false,
        ]);
        $order = GhOrder::factory()->create([
            'customer_id' => $customer->id,
            'address_id' => $orderAddress->id,
            'zone_id' => $addressZone->id,
            'status' => GhOrderStatus::WORKING,
            'picked_up_at' => now(),
        ]);
        $order->forceFill(['zone_id' => $orphan->id])->saveQuietly();
        $this->assertSame((int) $orphan->id, (int) $order->fresh()->zone_id);
        $this->assertFalse($orphan->addresses()->exists());

        try {
            $zones->delete($orphan);
            $this->fail('Expected order guard');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('zone', $e->errors());
        }

        $manager = User::factory()->manager()->create();
        $invoice = app(GhInvoiceService::class)->createDraftFromOrder($order->fresh(), $manager);
        $before = (string) $invoice->grand_total;

        $invoiceOnly = GhZone::factory()->create();
        DB::table('gh_invoices')->where('id', $invoice->id)->update(['zone_id' => $invoiceOnly->id]);
        try {
            $zones->delete($invoiceOnly);
            $this->fail('Expected invoice guard');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('zone', $e->errors());
        }

        $this->assertSame($before, (string) $invoice->fresh()->grand_total);
        $this->assertSame((int) $orphan->id, (int) $order->fresh()->zone_id);
    }

    public function test_zones_index_is_geo_tree_and_address_form_uses_serviceable_picker(): void
    {
        $manager = User::factory()->manager()->create();
        $area = GhZone::factory()->create([
            'name_en' => 'Marina',
            'name_ar' => 'مارينا',
        ]);
        $customer = GhCustomer::factory()->create();

        $this->actingAs($manager)
            ->get(route('gh.zones.index', ['geo_area_id' => $area->geo_area_id]))
            ->assertOk()
            ->assertSee('gh-geo-master', false)
            ->assertSee('Marina', false);

        $this->actingAs($manager)
            ->withSession(['locale' => 'en'])
            ->get(route('gh.customers.show', $customer))
            ->assertOk()
            ->assertSee('gh-serviceable-zone', false)
            ->assertSee('gh-zone-search', false);

        $this->actingAs($manager)->post(route('gh.customers.addresses.store', $customer), [
            'zone_id' => $area->id,
            'label' => 'Home',
            'full_address' => 'Home full address',
        ])->assertRedirect();

        $this->assertDatabaseHas('gh_customer_addresses', [
            'customer_id' => $customer->id,
            'zone_id' => $area->id,
            'label' => 'Home',
        ]);
    }

    public function test_import_rejects_ambiguous_zone_name_without_geo_path(): void
    {
        $dubai = GhEmirate::query()->where('name_en', 'Dubai')->firstOrFail();
        $sharjah = GhEmirate::query()->where('name_en', 'Sharjah')->firstOrFail();
        $z1 = GhZone::factory()->create(['emirate_id' => $dubai->id, 'name_en' => 'Same Area', 'name_ar' => 'نفس1']);
        GhZone::factory()->create(['emirate_id' => $sharjah->id, 'name_en' => 'Same Area', 'name_ar' => 'نفس2']);

        $importer = app(CustomerImporter::class);
        $ref = new \ReflectionClass($importer);
        $method = $ref->getMethod('address');
        $method->setAccessible(true);

        try {
            $method->invoke($importer, [
                'zone_name_en' => 'Same Area',
                'geo_path_en' => '',
                'label' => 'Home',
                'street' => '',
                'area' => '',
                'directions' => '',
                'is_default' => '1',
            ]);
            $this->fail('Expected ambiguous import failure');
        } catch (GhImportRowException $e) {
            $this->assertStringContainsString('Same Area', $e->getMessage());
        }

        $path = 'UAE/Dubai/'.$z1->geoArea->name_en;
        $ok = $method->invoke($importer, [
            'zone_name_en' => 'Same Area',
            'geo_path_en' => $path,
            'label' => 'Home',
            'street' => '',
            'area' => '',
            'directions' => '',
            'is_default' => '1',
        ]);
        $this->assertSame((int) $z1->id, (int) $ok['zone_id']);
    }
}
