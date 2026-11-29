<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhB2bContract;
use App\Models\GeneralHouse\GhB2bContractOffering;
use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhProductOffering;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Models\ValuationAssignment;
use App\Support\GeneralHouse\GhCatalogStatus;
use App\Support\GeneralHouse\GhContractStatus;
use App\Support\GeneralHouse\GhCustomerType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * GH-06/12/13: order-create customer browse + search + type filters + auth.
 */
class CustomerSearchSelectorTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_name_phone_address_and_dedupes_customers(): void
    {
        $manager = User::factory()->manager()->create();
        $zone = GhZone::factory()->create(['status' => GhCatalogStatus::ACTIVE]);

        $b2c = GhCustomer::factory()->create([
            'type' => GhCustomerType::B2C,
            'status' => GhCatalogStatus::ACTIVE,
            'name_ar' => 'أحمد العتيبي',
            'name_en' => 'Ahmed Alotaibi',
            'phone' => '+971501112233',
        ]);
        GhCustomerAddress::factory()->create([
            'customer_id' => $b2c->id,
            'zone_id' => $zone->id,
            'label' => 'Home',
            'directions' => 'Villa 12 Palm Jumeirah full address text',
            'is_default' => true,
            'default_for_customer_id' => $b2c->id,
        ]);
        GhCustomerAddress::factory()->create([
            'customer_id' => $b2c->id,
            'zone_id' => $zone->id,
            'label' => 'Office',
            'directions' => 'Business Bay tower suite non-default match target',
            'building' => 'LegacyBldg',
            'street' => 'LegacyStreet',
            'area' => 'LegacyArea',
            'is_default' => false,
        ]);

        $b2b = GhCustomer::factory()->create([
            'type' => GhCustomerType::B2B,
            'status' => GhCatalogStatus::ACTIVE,
            'name_ar' => 'شركة المهرة',
            'name_en' => 'Mahra Trading LLC',
            'phone' => '0509998877',
        ]);
        GhCustomerAddress::factory()->create([
            'customer_id' => $b2b->id,
            'zone_id' => $zone->id,
            'label' => 'HQ',
            'directions' => 'Sharjah industrial area warehouse 7',
            'is_default' => true,
            'default_for_customer_id' => $b2b->id,
        ]);

        $inactive = GhCustomer::factory()->create([
            'status' => GhCatalogStatus::INACTIVE,
            'name_en' => 'Ahmed Hidden',
            'phone' => '0501112233',
        ]);

        $noAddress = GhCustomer::factory()->create([
            'status' => GhCatalogStatus::ACTIVE,
            'name_en' => 'No Address Person',
            'phone' => '0504445566',
        ]);

        $this->actingAs($manager)->getJson(route('gh.customers.search', ['q' => 'أحمد']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $b2c->id);

        $this->actingAs($manager)->getJson(route('gh.customers.search', ['q' => 'Alotaibi']))
            ->assertOk()
            ->assertJsonPath('data.0.name', $b2c->localizedName());

        $this->actingAs($manager)->getJson(route('gh.customers.search', ['q' => '501112233']))
            ->assertOk()
            ->assertJsonPath('data.0.id', $b2c->id);

        $this->actingAs($manager)->getJson(route('gh.customers.search', ['q' => '+971 50 111']))
            ->assertOk()
            ->assertJsonPath('data.0.id', $b2c->id);

        $nonDefault = $this->actingAs($manager)
            ->getJson(route('gh.customers.search', ['q' => 'Business Bay tower']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->json('data.0');
        $this->assertSame($b2c->id, $nonDefault['id']);
        $this->assertSame('address', $nonDefault['match_source']);
        $this->assertSame(2, $nonDefault['address_count']);
        $this->assertStringContainsString('Business Bay', (string) $nonDefault['address_text']);

        $this->actingAs($manager)->getJson(route('gh.customers.search', ['q' => 'LegacyStreet']))
            ->assertOk()
            ->assertJsonPath('data.0.id', $b2c->id);

        $this->actingAs($manager)->getJson(route('gh.customers.search', ['q' => 'Mahra Trading']))
            ->assertOk()
            ->assertJsonPath('data.0.type', GhCustomerType::B2B)
            ->assertJsonPath('data.0.id', $b2b->id);

        $this->actingAs($manager)->getJson(route('gh.customers.search', ['q' => 'No Address']))
            ->assertOk()
            ->assertJsonPath('data.0.id', $noAddress->id)
            ->assertJsonPath('data.0.address_count', 0);

        $ids = collect($this->actingAs($manager)
            ->getJson(route('gh.customers.search', ['q' => 'Ahmed']))
            ->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($b2c->id));
        $this->assertFalse($ids->contains($inactive->id));

        $this->actingAs($manager)->getJson(route('gh.customers.search', ['q' => 'zzz-no-such-customer']))
            ->assertOk()
            ->assertJsonPath('data', []);

        $this->actingAs($manager)
            ->get(route('gh.customers.index', ['q' => 'Sharjah industrial']))
            ->assertOk()
            ->assertSee($b2b->name_ar, false);
    }

    public function test_empty_query_browses_active_customers_including_b2b_without_phone(): void
    {
        $manager = User::factory()->manager()->create();
        $zone = GhZone::factory()->create();

        $b2c = GhCustomer::factory()->create([
            'type' => GhCustomerType::B2C,
            'status' => GhCatalogStatus::ACTIVE,
            'name_ar' => 'ألفرد',
            'name_en' => 'Alfred',
            'phone' => '0501110001',
        ]);
        $company = GhCustomer::factory()->create([
            'type' => GhCustomerType::B2B,
            'status' => GhCatalogStatus::ACTIVE,
            'name_ar' => 'ذا كير',
            'name_en' => 'The care',
            'phone' => null,
        ]);
        GhCustomerAddress::factory()->create([
            'customer_id' => $company->id,
            'zone_id' => $zone->id,
            'is_default' => true,
            'default_for_customer_id' => $company->id,
        ]);
        GhCustomer::factory()->create([
            'status' => GhCatalogStatus::INACTIVE,
            'name_ar' => 'مخفي',
            'name_en' => 'Hidden Inactive',
        ]);

        $payload = $this->actingAs($manager)
            ->getJson(route('gh.customers.search', ['q' => '', 'limit' => 25]))
            ->assertOk()
            ->json('data');

        $ids = collect($payload)->pluck('id');
        $this->assertTrue($ids->contains($b2c->id));
        $this->assertTrue($ids->contains($company->id));
        $this->assertFalse($ids->contains(
            GhCustomer::query()->where('name_en', 'Hidden Inactive')->value('id')
        ));

        $companyRow = collect($payload)->firstWhere('id', $company->id);
        $this->assertSame(GhCustomerType::B2B, $companyRow['type']);
        $this->assertNull($companyRow['phone']);
        $this->assertSame('browse', $companyRow['match_source']);

        // Omitted q behaves like empty browse.
        $this->actingAs($manager)
            ->getJson(route('gh.customers.search', ['limit' => 25]))
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_type_filter_all_individuals_companies(): void
    {
        $manager = User::factory()->manager()->create();
        $b2c = GhCustomer::factory()->create([
            'type' => GhCustomerType::B2C,
            'status' => GhCatalogStatus::ACTIVE,
            'name_en' => 'Filter Person',
            'name_ar' => 'شخص فلتر',
        ]);
        $b2b = GhCustomer::factory()->create([
            'type' => GhCustomerType::B2B,
            'status' => GhCatalogStatus::ACTIVE,
            'name_en' => 'Filter Corp',
            'name_ar' => 'شركة فلتر',
            'phone' => null,
        ]);

        $all = collect($this->actingAs($manager)
            ->getJson(route('gh.customers.search', ['type' => 'all']))
            ->assertOk()
            ->json('data'))->pluck('id');
        $this->assertTrue($all->contains($b2c->id));
        $this->assertTrue($all->contains($b2b->id));

        $individuals = collect($this->actingAs($manager)
            ->getJson(route('gh.customers.search', ['type' => 'B2C']))
            ->assertOk()
            ->json('data'))->pluck('id');
        $this->assertTrue($individuals->contains($b2c->id));
        $this->assertFalse($individuals->contains($b2b->id));

        $companies = collect($this->actingAs($manager)
            ->getJson(route('gh.customers.search', ['type' => 'B2B', 'q' => 'Filter']))
            ->assertOk()
            ->json('data'))->pluck('id');
        $this->assertTrue($companies->contains($b2b->id));
        $this->assertFalse($companies->contains($b2c->id));
    }

    public function test_search_finds_beyond_initial_browse_page(): void
    {
        $manager = User::factory()->manager()->create();
        for ($i = 0; $i < 30; $i++) {
            GhCustomer::factory()->create([
                'status' => GhCatalogStatus::ACTIVE,
                'type' => GhCustomerType::B2C,
                'name_ar' => 'تصفح '.$i,
                'name_en' => 'Browse '.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'phone' => '050200'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
            ]);
        }
        $tail = GhCustomer::factory()->create([
            'status' => GhCatalogStatus::ACTIVE,
            'type' => GhCustomerType::B2B,
            'name_ar' => 'زاي الشركة الفريدة',
            'name_en' => 'ZZ Unique Company',
            'phone' => null,
        ]);

        $browse = $this->actingAs($manager)
            ->getJson(route('gh.customers.search', ['limit' => 25]))
            ->assertOk()
            ->assertJsonCount(25, 'data')
            ->json('data');
        $browseIds = collect($browse)->pluck('id');
        $this->assertFalse($browseIds->contains($tail->id), 'Unique company should sit past first 25 by name_ar order');

        $this->actingAs($manager)
            ->getJson(route('gh.customers.search', ['q' => 'ZZ Unique', 'limit' => 25]))
            ->assertOk()
            ->assertJsonPath('data.0.id', $tail->id)
            ->assertJsonPath('data.0.type', GhCustomerType::B2B);
    }

    public function test_authorization_manager_care_driver_and_cross_module(): void
    {
        $manager = User::factory()->manager()->create();
        $care = User::factory()->customerCare()->create();
        ValuationAssignment::query()->create(['user_id' => $care->id, 'module' => 'service']);
        $careNoService = User::factory()->customerCare()->create();
        $driver = User::factory()->driver()->create();
        $employee = User::factory()->employee()->create();

        GhCustomer::factory()->create([
            'status' => GhCatalogStatus::ACTIVE,
            'name_en' => 'Selectable One',
            'phone' => '0501234567',
        ]);

        $this->actingAs($manager)->getJson(route('gh.customers.search', ['q' => 'Selectable']))
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($care)->getJson(route('gh.customers.search'))
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($careNoService)->getJson(route('gh.customers.search', ['q' => 'Selectable']))
            ->assertForbidden();
        $this->actingAs($driver)->getJson(route('gh.customers.search', ['q' => 'Selectable']))
            ->assertForbidden();
        $this->actingAs($employee)->getJson(route('gh.customers.search', ['q' => 'Selectable']))
            ->assertForbidden();

        $this->actingAs($care)->getJson(route('gross.customers.search', ['q' => 'Selectable']))
            ->assertForbidden();
    }

    public function test_order_create_exposes_selector_filters_and_labels(): void
    {
        $manager = User::factory()->manager()->create();

        $en = $this->actingAs($manager)
            ->withSession(['locale' => 'en'])
            ->get(route('gh.orders.create'))
            ->assertOk()
            ->assertSee('data-gh-customer-selector', false)
            ->assertSee('data-gh-customer-type-filters', false)
            ->assertSee('data-gh-customer-type="B2B"', false)
            ->assertSee('Individuals', false)
            ->assertSee('Companies', false)
            ->assertDontSee('<select id="customer_id_load"', false);

        $ar = $this->actingAs($manager)
            ->withSession(['locale' => 'ar'])
            ->get(route('gh.orders.create'))
            ->assertOk();
        $ar->assertSee('dir="rtl"', false);
        $ar->assertSee('أفراد', false);
        $ar->assertSee('شركات', false);
        $ar->assertSee('الكل', false);
    }

    public function test_b2b_without_phone_selectable_and_order_create_with_contract(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-25 09:00:00', config('app.timezone')));
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->b2b()->create([
            'status' => GhCatalogStatus::ACTIVE,
            'phone' => null,
            'name_en' => 'Silent Company',
            'name_ar' => 'شركة صامتة',
        ]);
        $address = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
            'is_default' => true,
            'default_for_customer_id' => $customer->id,
        ]);
        $offering = GhProductOffering::factory()->create(['standard_price' => '20.00']);
        $contract = GhB2bContract::factory()->create([
            'customer_id' => $customer->id,
            'status' => GhContractStatus::ACTIVE,
            'effective_from' => '2026-01-01',
            'effective_to' => null,
        ]);
        GhB2bContractOffering::factory()->create([
            'contract_id' => $contract->id,
            'offering_id' => $offering->id,
            'contract_price' => '15.50',
            'status' => GhCatalogStatus::ACTIVE,
        ]);

        $this->actingAs($manager)
            ->getJson(route('gh.customers.search', ['q' => 'Silent Company']))
            ->assertOk()
            ->assertJsonPath('data.0.id', $customer->id)
            ->assertJsonPath('data.0.phone', null);

        $this->actingAs($manager)
            ->get(route('gh.orders.create', ['customer_id' => $customer->id]))
            ->assertOk()
            ->assertSee('name="customer_id"', false)
            ->assertSee((string) $address->id, false);

        $this->actingAs($manager)->post(route('gh.orders.store'), [
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'pickup_date' => '2026-10-28',
            'pickup_window_start' => '10:00',
            'pickup_window_end' => '11:00',
            'scheduled_delivery_at' => '2026-10-28 18:00',
            'pickup_driver_id' => $driver->id,
        ])->assertRedirect();

        $order = GhOrder::query()->firstOrFail();
        $this->assertSame((int) $customer->id, (int) $order->customer_id);
        $this->assertSame((int) $contract->id, (int) $order->contract_id);
        $this->assertSame(0, $order->lines()->count());

        Carbon::setTestNow();
    }

    public function test_b2c_order_create_still_works(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-25 09:00:00', config('app.timezone')));
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create([
            'type' => GhCustomerType::B2C,
            'status' => GhCatalogStatus::ACTIVE,
        ]);
        $address = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
        ]);

        $this->actingAs($manager)->post(route('gh.orders.store'), [
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'pickup_date' => '2026-10-28',
            'pickup_window_start' => '10:00',
            'pickup_window_end' => '11:00',
            'scheduled_delivery_at' => '2026-10-28 16:00',
            'pickup_driver_id' => $driver->id,
        ])->assertRedirect();

        $this->assertSame(1, GhOrder::query()->count());
        Carbon::setTestNow();
    }

    public function test_search_is_bounded_and_reports_query_budget(): void
    {
        $manager = User::factory()->manager()->create();
        $zone = GhZone::factory()->create();
        for ($i = 0; $i < 40; $i++) {
            $c = GhCustomer::factory()->create([
                'status' => GhCatalogStatus::ACTIVE,
                'name_en' => 'Batch Customer '.$i,
                'phone' => '050100'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
            ]);
            GhCustomerAddress::factory()->create([
                'customer_id' => $c->id,
                'zone_id' => $zone->id,
                'directions' => 'Shared address keyword plaza '.$i,
                'is_default' => true,
                'default_for_customer_id' => $c->id,
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $started = microtime(true);
        $response = $this->actingAs($manager)
            ->getJson(route('gh.customers.search', ['q' => 'Shared address keyword', 'limit' => 25]))
            ->assertOk();
        $elapsedMs = (microtime(true) - $started) * 1000;
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $response->assertJsonCount(25, 'data');
        $this->assertLessThanOrEqual(8, count($queries), 'Selector search should stay near-constant query count (no N+1).');
        $this->assertLessThan(2000, $elapsedMs, 'Selector search should complete quickly on TEST-sized data.');

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($manager)->getJson(route('gh.customers.search', ['limit' => 25]))->assertOk();
        $browseQueries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertLessThanOrEqual(8, count($browseQueries));
    }
}
