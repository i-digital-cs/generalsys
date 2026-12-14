<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Models\ValuationAssignment;
use App\Services\GeneralHouse\Orders\GhOpsGlobalSequenceService;
use App\Services\GeneralHouse\Orders\GhOrderBoardService;
use App\Support\AppModule;
use App\Support\GeneralHouse\GhOrderBoardTab;
use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * GH-10 compact consecutive customer groups (Admin + Driver Daily).
 */
class OrderBoardCardStackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-15 12:00:00', 'Asia/Dubai'));
        if (! DB::table('gh_sequences')->where('name', 'orders')->exists()) {
            DB::table('gh_sequences')->insert([
                'name' => 'orders',
                'next_value' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        if (! DB::table('gh_ops_global_revisions')->where('id', 1)->exists()) {
            DB::table('gh_ops_global_revisions')->insert([
                'id' => 1,
                'revision' => 0,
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

    public function test_customer_id_groups_gather_non_consecutive_preserving_sequence(): void
    {
        $cards = [
            ['id' => 1, 'customer_id' => 10, 'customer_name' => 'A', 'sequence' => 1, 'address_line' => 'X', 'reference' => 'R1'],
            ['id' => 2, 'customer_id' => 20, 'customer_name' => 'B', 'sequence' => 2, 'address_line' => 'Y', 'reference' => 'R2'],
            ['id' => 3, 'customer_id' => 10, 'customer_name' => 'A', 'sequence' => 3, 'address_line' => 'X', 'reference' => 'R3'],
            ['id' => 4, 'customer_id' => 10, 'customer_name' => 'A', 'sequence' => 4, 'address_line' => 'X', 'reference' => 'R4'],
            ['id' => 5, 'customer_id' => 30, 'customer_name' => 'C', 'sequence' => 5, 'address_line' => 'Z', 'reference' => 'R5'],
        ];

        $units = GhOrderBoardService::customerIdGroupUnits($cards);

        $this->assertCount(3, $units);
        $this->assertSame('group', $units[0]['type']);
        $this->assertSame([1, 3, 4], array_column($units[0]['cards'], 'id'));
        $this->assertSame([1, 3, 4], array_column($units[0]['cards'], 'sequence'));
        $this->assertSame('single', $units[1]['type']);
        $this->assertSame(2, $units[1]['cards'][0]['id']);
        $this->assertSame('single', $units[2]['type']);
        $this->assertSame(5, $units[2]['cards'][0]['id']);
    }

    public function test_admin_daily_groups_multi_order_customer(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create(['name_en' => 'Marina Stack', 'sort_order' => 1]);
        $customer = GhCustomer::factory()->create(['name_en' => 'Stack Customer', 'name_ar' => 'عميل المكدس']);

        $addr = $this->sharedAddress($customer, $zone);
        $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-000001', '09:00', $addr);
        $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-000002', '10:00', $addr);
        $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-000003', '11:00', $addr);

        $adminHtml = $this->actingAs($manager)
            ->withSession(['locale' => 'en'])
            ->get(route('gh.orders.index', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSee('data-gh-customer-group', false)
            ->assertSee('GH-STK-000001', false)
            ->assertSee('GH-STK-000002', false)
            ->assertSee('GH-STK-000003', false)
            ->assertSee(__('gh.board.group_expand'), false)
            ->getContent();

        $this->assertSame(1, substr_count($adminHtml, 'data-gh-customer-group'));
        $this->assertStringContainsString('data-group-count="3"', $adminHtml);
        $this->assertStringContainsString('data-expanded="false"', $adminHtml);
        $this->assertStringContainsString('data-gh-group-front', $adminHtml);
        $this->assertStringContainsString('gh-customer-group__peek', $adminHtml);
        $this->assertStringNotContainsString('data-gh-card-stack', $adminHtml);
        $this->assertStringNotContainsString('is-behind', $adminHtml);
        $this->assertTrue(
            strpos($adminHtml, 'GH-STK-000001') < strpos($adminHtml, 'GH-STK-000002')
            && strpos($adminHtml, 'GH-STK-000002') < strpos($adminHtml, 'GH-STK-000003')
        );
    }

    public function test_driver_workspace_daily_uses_compact_groups(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create();

        $addr = $this->sharedAddress($customer, $zone);
        $o1 = $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-DRV-01', '09:00', $addr);
        $o2 = $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-DRV-02', '10:00', $addr);

        app(GhOpsGlobalSequenceService::class)->apply($manager, [[
            'group_key' => 'z'.$zone->id,
            'tasks' => [
                ['order_id' => $o1->id, 'task_type' => 'PICKUP'],
                ['order_id' => $o2->id, 'task_type' => 'PICKUP'],
            ],
        ]], 0);

        $html = $this->actingAs($driver)
            ->get(route('gh.driver.dashboard', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSee('GH-STK-DRV-01', false)
            ->assertSee('GH-STK-DRV-02', false)
            ->assertSee('data-gh-customer-group', false)
            ->getContent();

        $this->assertStringNotContainsString('data-gh-card-stack', $html);
        $this->assertStringContainsString('gh-order-card', $html);
    }

    public function test_customer_care_sees_groups_on_daily_and_may_mutate_sequence(): void
    {
        $care = User::factory()->customerCare()->create();
        ValuationAssignment::query()->create([
            'user_id' => $care->id,
            'module' => AppModule::SERVICE,
        ]);
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create();

        $addr = $this->sharedAddress($customer, $zone);
        $order = $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-CARE-01', '09:00', $addr);
        $order2 = $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-CARE-02', '10:00', $addr);

        $html = $this->actingAs($care->fresh())
            ->withSession(['locale' => 'en'])
            ->get(route('gh.orders.index', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSee('data-gh-customer-group', false)
            ->assertSee('GH-STK-CARE-01', false)
            ->getContent();

        $this->assertSame(1, substr_count($html, 'data-gh-customer-group'));
        $this->assertStringNotContainsString('data-gh-sequence-root', $html);

        $this->actingAs($care->fresh())
            ->postJson(route('gh.orders.sequence.apply'), [
                'expected_revision' => 0,
                'filter_driver_user_id' => $driver->id,
                'groups' => [[
                    'group_key' => 'z'.$zone->id,
                    'tasks' => [
                        ['order_id' => $order->id, 'task_type' => 'PICKUP'],
                        ['order_id' => $order2->id, 'task_type' => 'PICKUP'],
                    ],
                ]],
            ])
            ->assertOk();
    }

    public function test_single_order_customer_is_standalone_card(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create();

        $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-SINGLE1', '09:30');

        $html = $this->actingAs($manager)
            ->get(route('gh.orders.index', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSee('GH-STK-SINGLE1', false)
            ->getContent();

        $this->assertStringNotContainsString('data-gh-customer-group', $html);
        $this->assertStringNotContainsString('gh-customer-group__peek', $html);
        $this->assertStringNotContainsString('data-gh-card-stack', $html);
        $this->assertStringContainsString('gh-order-card', $html);
    }

    public function test_identical_customer_names_remain_separate_groups(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create(['name_en' => 'Same Name Zone', 'sort_order' => 1]);
        $one = GhCustomer::factory()->create([
            'name_en' => 'Identical Name LLC',
            'name_ar' => 'اسم متطابق',
            'phone' => '+971500000001',
        ]);
        $two = GhCustomer::factory()->create([
            'name_en' => 'Identical Name LLC',
            'name_ar' => 'اسم متطابق',
            'phone' => '+971500000002',
        ]);

        $addrOne = $this->sharedAddress($one, $zone);
        $addrTwo = $this->sharedAddress($two, $zone);
        $this->makeDailyOrder($zone, $one, $driver, 'GH-STK-NM-A1', '08:00', $addrOne);
        $this->makeDailyOrder($zone, $one, $driver, 'GH-STK-NM-A2', '08:30', $addrOne);
        $this->makeDailyOrder($zone, $two, $driver, 'GH-STK-NM-B1', '09:00', $addrTwo);
        $this->makeDailyOrder($zone, $two, $driver, 'GH-STK-NM-B2', '09:30', $addrTwo);

        $html = $this->actingAs($manager)
            ->withSession(['locale' => 'en'])
            ->get(route('gh.orders.index', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->getContent();

        $this->assertSame(2, substr_count($html, 'data-gh-customer-group'));
        $this->assertSame(2, substr_count($html, 'data-group-count="2"'));
        $this->assertNotSame($one->id, $two->id);
    }

    public function test_same_customer_different_zones_get_separate_groups(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zoneA = GhZone::factory()->create(['name_en' => 'Zone Alpha', 'sort_order' => 1]);
        $zoneB = GhZone::factory()->create(['name_en' => 'Zone Beta', 'sort_order' => 2]);
        $customer = GhCustomer::factory()->create(['name_en' => 'Cross Zone Co']);

        $addrA = $this->sharedAddress($customer, $zoneA);
        $addrB = $this->sharedAddress($customer, $zoneB);
        $this->makeDailyOrder($zoneA, $customer, $driver, 'GH-STK-ZA-01', '08:00', $addrA);
        $this->makeDailyOrder($zoneA, $customer, $driver, 'GH-STK-ZA-02', '08:30', $addrA);
        $this->makeDailyOrder($zoneB, $customer, $driver, 'GH-STK-ZB-01', '09:00', $addrB);
        $this->makeDailyOrder($zoneB, $customer, $driver, 'GH-STK-ZB-02', '09:30', $addrB);

        $html = $this->actingAs($manager)
            ->withSession(['locale' => 'en'])
            ->get(route('gh.orders.index', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSee('Zone Alpha', false)
            ->assertSee('Zone Beta', false)
            ->assertSee('GH-STK-ZA-01', false)
            ->assertSee('GH-STK-ZB-01', false)
            ->getContent();

        $this->assertSame(2, substr_count($html, 'data-gh-customer-group'));
        $this->assertSame(2, substr_count($html, 'data-group-count="2"'));
        $this->assertGreaterThanOrEqual(2, substr_count($html, 'gh-board-area'));
    }

    public function test_large_group_shows_all_rows_without_overflow_clip(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create();

        $addr = $this->sharedAddress($customer, $zone);
        foreach (range(1, 6) as $i) {
            $this->makeDailyOrder(
                $zone,
                $customer,
                $driver,
                sprintf('GH-STK-OVF-%02d', $i),
                sprintf('%02d:00', 7 + $i),
                $addr
            );
        }

        $html = $this->actingAs($manager)
            ->withSession(['locale' => 'en'])
            ->get(route('gh.orders.index', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count($html, 'data-gh-customer-group'));
        $this->assertStringContainsString('data-group-count="6"', $html);
        $this->assertStringNotContainsString('data-gh-stack-more', $html);
        $this->assertStringNotContainsString('is-overflow', $html);
        foreach (range(1, 6) as $i) {
            $this->assertStringContainsString(sprintf('GH-STK-OVF-%02d', $i), $html);
        }
    }

    public function test_pagination_and_zone_filter_scope_groups_to_visible_slice(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zoneKeep = GhZone::factory()->create(['name_en' => 'Keep Zone', 'sort_order' => 1]);
        $zoneOther = GhZone::factory()->create(['name_en' => 'Other Zone', 'sort_order' => 2]);
        $customer = GhCustomer::factory()->create();

        $addrKeep = $this->sharedAddress($customer, $zoneKeep);
        $addrOther = $this->sharedAddress($customer, $zoneOther);
        $this->makeDailyOrder($zoneKeep, $customer, $driver, 'GH-STK-FILT-01', '08:00', $addrKeep);
        $this->makeDailyOrder($zoneKeep, $customer, $driver, 'GH-STK-FILT-02', '08:30', $addrKeep);
        $this->makeDailyOrder($zoneOther, $customer, $driver, 'GH-STK-FILT-03', '09:00', $addrOther);
        $this->makeDailyOrder($zoneOther, $customer, $driver, 'GH-STK-FILT-04', '09:30', $addrOther);

        $filtered = $this->actingAs($manager)
            ->withSession(['locale' => 'en'])
            ->get(route('gh.orders.index', ['tab' => 'daily', 'zone_id' => $zoneKeep->id, 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSee('GH-STK-FILT-01', false)
            ->assertDontSee('GH-STK-FILT-03', false)
            ->getContent();

        $this->assertSame(1, substr_count($filtered, 'data-gh-customer-group'));
        $this->assertStringContainsString('data-group-count="2"', $filtered);

        $perPage = GhOrderBoardService::ADMIN_PER_PAGE;
        for ($i = 0; $i < $perPage; $i++) {
            $solo = GhCustomer::factory()->create();
            $this->makeDailyOrder(
                $zoneKeep,
                $solo,
                $driver,
                sprintf('GH-STK-PAGE-%03d', $i),
                sprintf('%02d:%02d', 10 + intdiv($i, 60), $i % 60)
            );
        }

        $page1 = app(GhOrderBoardService::class)->boardForAdmin([
            'tab' => GhOrderBoardTab::DAILY_MOVEMENT,
            'zone_id' => $zoneKeep->id,
            'ops_driver_id' => $driver->id,
            'page' => 1,
        ]);
        $page2 = app(GhOrderBoardService::class)->boardForAdmin([
            'tab' => GhOrderBoardTab::DAILY_MOVEMENT,
            'zone_id' => $zoneKeep->id,
            'ops_driver_id' => $driver->id,
            'page' => 2,
        ]);

        $this->assertSame($perPage, count(collect($page1['groups'])->flatMap(fn ($g) => $g['orders'])));
        $this->assertGreaterThan(0, $page2['pager']['total']);
        $this->assertSame($page1['pager']['total'], $page2['pager']['total']);
        $page1Ids = collect($page1['groups'])->flatMap(fn ($g) => collect($g['orders'])->pluck('id'))->all();
        $page2Ids = collect($page2['groups'])->flatMap(fn ($g) => collect($g['orders'])->pluck('id'))->all();
        $this->assertSame([], array_intersect($page1Ids, $page2Ids));
    }

    public function test_other_tabs_and_sequence_mode_do_not_enable_groups(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create();

        $addr = $this->sharedAddress($customer, $zone);
        $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-PICK-01', '10:00', $addr);
        $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-PICK-02', '11:00', $addr);

        $pickup = $this->actingAs($manager)
            ->get(route('gh.orders.index', ['tab' => 'pickup']))
            ->assertOk()
            ->assertSee('GH-STK-PICK-01', false)
            ->getContent();
        $this->assertStringNotContainsString('data-gh-customer-group', $pickup);

        $this->actingAs($manager)
            ->get(route('gh.orders.index', [
                'tab' => 'pickup',
                'mode' => 'sequence',
                'ops_driver_id' => $driver->id,
            ]))
            ->assertRedirect(route('gh.orders.index', ['tab' => 'daily', 'mode' => 'sequence', 'ops_driver_id' => $driver->id]));

        $sequence = $this->actingAs($manager)
            ->get(route('gh.orders.index', [
                'tab' => 'daily',
                'mode' => 'sequence',
                'ops_driver_id' => $driver->id,
            ]))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('data-gh-sequence-root', $sequence);
        $this->assertStringContainsString('data-gh-global-mixed', $sequence);
        $this->assertStringNotContainsString('data-gh-customer-group', $sequence);
        $this->assertStringContainsString('data-gh-sortable', $sequence);
        $this->assertGreaterThanOrEqual(2, substr_count($sequence, 'data-sort-item'));
    }

    public function test_arabic_and_english_group_labels(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create();

        $addr = $this->sharedAddress($customer, $zone);
        $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-I18N-01', '10:00', $addr);
        $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-I18N-02', '11:00', $addr);

        $this->actingAs($manager)
            ->withSession(['locale' => 'en'])
            ->get(route('gh.orders.index', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSee('Show orders', false)
            ->assertSee('data-gh-customer-group', false);

        $this->actingAs($manager)
            ->withSession(['locale' => 'ar'])
            ->get(route('gh.orders.index', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('عرض الطلبات', false)
            ->assertSee('data-gh-customer-group', false);
    }

    public function test_present_card_exposes_customer_and_address_for_grouping(): void
    {
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create();
        $order = $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-CID-01', '10:00');

        $board = app(GhOrderBoardService::class)->boardForAdmin([
            'tab' => GhOrderBoardTab::DAILY_MOVEMENT,
            'ops_driver_id' => $driver->id,
        ]);
        $card = $board['groups'][0]['orders'][0];
        $this->assertSame((int) $customer->id, (int) $card['customer_id']);
        $this->assertSame((int) $order->address_id, (int) $card['address_id']);
    }

    private function makeDailyOrder(
        GhZone $zone,
        GhCustomer $customer,
        User $driver,
        string $reference,
        string $dubaiTimeHm,
        ?GhCustomerAddress $address = null,
    ): GhOrder {
        $address ??= GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
        ]);
        $start = Carbon::parse('2026-11-15 '.$dubaiTimeHm.':00', 'Asia/Dubai')->utc();

        return GhOrder::factory()->create([
            'reference' => $reference,
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'zone_id' => $zone->id,
            'status' => GhOrderStatus::PICKUP,
            'pickup_driver_id' => $driver->id,
            'pickup_starts_at' => $start,
            'pickup_ends_at' => $start->copy()->addHours(2),
        ]);
    }

    private function sharedAddress(GhCustomer $customer, GhZone $zone): GhCustomerAddress
    {
        return GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
        ]);
    }
}
