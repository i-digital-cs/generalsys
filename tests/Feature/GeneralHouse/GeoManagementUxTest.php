<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhGeoArea;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Support\GeneralHouse\GhCatalogStatus;
use App\Support\GeneralHouse\GhMinOrderPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GeoManagementUxTest extends TestCase
{
    use RefreshDatabase;

    public function test_progressive_navigation_and_contextual_add_actions(): void
    {
        $manager = User::factory()->manager()->create();
        $uae = GhGeoArea::query()->whereNull('parent_id')->where('name_en', 'UAE')->firstOrFail();

        $root = $this->actingAs($manager)->withSession(['locale' => 'en'])
            ->get(route('gh.zones.index'))
            ->assertOk();
        $root->assertSee('gh-geo-browse', false);
        $root->assertSee('gh-geo-countries-table', false);
        $root->assertSee('Add country', false);
        $root->assertSee('Countries', false);
        $root->assertSee('UAE', false);
        $root->assertDontSee('gh-geo-master', false);
        $root->assertDontSee('>country<', false);
        // Create modal must not expose a type picker (storage type stays server-side).
        $this->assertStringNotContainsString('id="geo-c-type"', $root->getContent());
        $this->assertDoesNotMatchRegularExpression('/<select[^>]+name="type"/', $root->getContent());

        $country = $this->actingAs($manager)->withSession(['locale' => 'en'])
            ->get(route('gh.zones.index', ['geo_area_id' => $uae->id]))
            ->assertOk();
        $country->assertSee('Add emirate under UAE', false);
        $country->assertSee('Emirates', false);
        $country->assertSee('gh-geo-region-grid', false);
        $country->assertSee('Geographic location', false);
        $country->assertSee('Delivery service', false);
        $country->assertSee('Delivery not enabled', false);
        $country->assertSee('Dubai', false);
        $country->assertDontSee('col-lg-7', false);

        $dubai = GhGeoArea::query()->where('parent_id', $uae->id)->where('name_en', 'Dubai')->firstOrFail();
        $region = $this->actingAs($manager)->withSession(['locale' => 'en'])
            ->get(route('gh.zones.index', ['geo_area_id' => $dubai->id]))
            ->assertOk();
        $region->assertSee('Add city under Dubai', false);
        $region->assertSee('gh-geo-child-table', false);
        $region->assertSee('Back one level', false);
        $region->assertSee('All countries', false);
    }

    public function test_add_hierarchy_levels_without_auto_enabling_delivery(): void
    {
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager)->post(route('gh.geo-areas.store'), [
            'name_ar' => 'مصر',
            'name_en' => 'Egypt UX',
            'status' => GhCatalogStatus::ACTIVE,
        ])->assertRedirect();

        $egypt = GhGeoArea::query()->where('name_en', 'Egypt UX')->firstOrFail();
        $this->assertSame('country', $egypt->type);
        $this->assertFalse(GhZone::query()->where('geo_area_id', $egypt->id)->exists());

        $this->actingAs($manager)->post(route('gh.geo-areas.store'), [
            'parent_id' => $egypt->id,
            'name_ar' => 'الشرقية',
            'name_en' => 'Sharqia UX',
            'status' => GhCatalogStatus::ACTIVE,
        ])->assertRedirect(route('gh.zones.index', ['geo_area_id' => $egypt->id]));

        $sharqia = GhGeoArea::query()->where('name_en', 'Sharqia UX')->firstOrFail();
        $this->assertSame('region', $sharqia->type);

        $this->actingAs($manager)->post(route('gh.geo-areas.store'), [
            'parent_id' => $sharqia->id,
            'name_ar' => 'الزقازيق',
            'name_en' => 'Zagazig UX',
            'status' => GhCatalogStatus::ACTIVE,
        ])->assertRedirect();

        $city = GhGeoArea::query()->where('name_en', 'Zagazig UX')->firstOrFail();
        $this->assertSame('city', $city->type);

        $this->actingAs($manager)->post(route('gh.geo-areas.store'), [
            'parent_id' => $city->id,
            'name_ar' => 'حي',
            'name_en' => 'District UX',
            'status' => GhCatalogStatus::ACTIVE,
        ])->assertRedirect();

        $district = GhGeoArea::query()->where('name_en', 'District UX')->firstOrFail();
        $this->assertSame('area', $district->type);
        $this->assertFalse(GhZone::query()->where('geo_area_id', $district->id)->exists());

        $this->actingAs($manager)->post(route('gh.geo-areas.store'), [
            'parent_id' => $district->id,
            'name_ar' => 'فرعي',
            'name_en' => 'Sub UX',
            'status' => GhCatalogStatus::ACTIVE,
        ])->assertRedirect();

        $sub = GhGeoArea::query()->where('name_en', 'Sub UX')->firstOrFail();
        $this->assertSame('subdivision', $sub->type);

        $this->actingAs($manager)->post(route('gh.zones.store'), [
            'geo_area_id' => $sub->id,
            'min_order_amount' => '18.00',
            'min_order_policy' => GhMinOrderPolicy::VALIDATION_ONLY,
            'status' => GhCatalogStatus::ACTIVE,
        ])->assertRedirect(route('gh.zones.index', ['geo_area_id' => $sub->id]));

        $this->assertTrue(GhZone::query()->where('geo_area_id', $sub->id)->exists());
        $this->assertNull(GhZone::query()->where('geo_area_id', $sub->id)->value('emirate_id'));
    }

    public function test_arabic_labels_and_search_keeps_hierarchy_context(): void
    {
        $manager = User::factory()->manager()->create();
        $uae = GhGeoArea::query()->whereNull('parent_id')->where('name_en', 'UAE')->firstOrFail();
        $dubai = GhGeoArea::query()->where('parent_id', $uae->id)->where('name_en', 'Dubai')->firstOrFail();

        $ar = $this->actingAs($manager)->withSession(['locale' => 'ar'])
            ->get(route('gh.zones.index', ['geo_area_id' => $uae->id]))
            ->assertOk();
        $ar->assertSee('الجغرافيا', false);
        $ar->assertSee('إضافة إمارة تحت', false);
        $ar->assertSee('الإمارات', false);
        $ar->assertSee('خدمة التوصيل', false);
        $ar->assertDontSee('emirate_id', false);
        $ar->assertDontSee('name="type" value="emirate"', false);
        $html = $ar->getContent();
        $this->assertDoesNotMatchRegularExpression('/>(country|emirate|area|region)</i', $html);

        $search = $this->actingAs($manager)->withSession(['locale' => 'en'])
            ->get(route('gh.zones.index', ['geo_area_id' => $uae->id, 'q' => 'Dub']))
            ->assertOk();
        $search->assertSee('Dubai', false);
        $search->assertSee('geo_area_id" value="'.$uae->id, false);
    }

    public function test_existing_inventory_labels_when_present_and_delivery_panel_distinct(): void
    {
        $manager = User::factory()->manager()->create();
        $z1 = GhZone::query()->find(1);
        if ($z1 === null || $z1->geo_area_id === null) {
            $this->markTestSkipped('TEST inventory zone 1 not present in scratch DB.');
        }

        $page = $this->actingAs($manager)->withSession(['locale' => 'en'])
            ->get(route('gh.zones.index', ['geo_area_id' => $z1->geo_area_id]))
            ->assertOk();
        $page->assertSee('gh-geo-browse__service', false);
        $page->assertSee('Delivery service', false);
        $page->assertSee($z1->name_en, false);
    }
}
