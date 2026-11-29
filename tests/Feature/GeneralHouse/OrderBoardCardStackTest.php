<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Models\ValuationAssignment;
use App\Services\GeneralHouse\Orders\GhDriverWorkspaceService;
use App\Services\GeneralHouse\Orders\GhOrderBoardService;
use App\Support\AppModule;
use App\Support\GeneralHouse\GhOrderBoardTab;
use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * GH-10 Board Card Stack (UI) — Admin Daily Movement customer stacks.
 * Distinct from financial GH-10 (credit notes / refunds).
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
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_customer_stack_units_preserves_relative_order_and_singles(): void
    {
        $cards = [
            ['id' => 1, 'customer_id' => 10, 'customer_name' => 'A', 'reference' => 'R1'],
            ['id' => 2, 'customer_id' => 20, 'customer_name' => 'B', 'reference' => 'R2'],
            ['id' => 3, 'customer_id' => 10, 'customer_name' => 'A', 'reference' => 'R3'],
            ['id' => 4, 'customer_id' => 10, 'customer_name' => 'A', 'reference' => 'R4'],
            ['id' => 5, 'customer_id' => 30, 'customer_name' => 'C', 'reference' => 'R5'],
        ];

        $units = GhOrderBoardService::customerStackUnits($cards);

        $this->assertCount(3, $units);
        $this->assertSame('stack', $units[0]['type']);
        $this->assertSame(10, $units[0]['customer_id']);
        $this->assertSame([1, 3, 4], array_column($units[0]['cards'], 'id'));
        $this->assertSame('single', $units[1]['type']);
        $this->assertSame(2, $units[1]['cards'][0]['id']);
        $this->assertSame('single', $units[2]['type']);
        $this->assertSame(5, $units[2]['cards'][0]['id']);
    }

    public function test_admin_daily_stacks_multi_order_customer(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create(['name_en' => 'Marina Stack', 'sort_order' => 1]);
        $customer = GhCustomer::factory()->create(['name_en' => 'Stack Customer', 'name_ar' => 'عميل المكدس']);

        $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-000001', '09:00');
        $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-000002', '10:00');
        $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-000003', '11:00');

        $adminHtml = $this->actingAs($manager)
            ->withSession(['locale' => 'en'])
            ->get(route('gh.orders.index', ['tab' => 'daily']))
            ->assertOk()
            ->assertSee('data-gh-card-stack', false)
            ->assertSee('GH-STK-000001', false)
            ->assertSee('GH-STK-000002', false)
            ->assertSee('GH-STK-000003', false)
            ->assertSee(__('gh.board.stack_expand'), false)
            ->getContent();

        $this->assertSame(1, substr_count($adminHtml, 'data-gh-card-stack'));
        $this->assertStringContainsString('data-stack-count="3"', $adminHtml);
        $this->assertStringContainsString('is-front', $adminHtml);
        $this->assertStringContainsString('is-behind', $adminHtml);
        $this->assertStringContainsString('inert', $adminHtml);
        $this->assertStringNotContainsString('is-overflow', $adminHtml);
        $this->assertStringNotContainsString('data-gh-stack-more', $adminHtml);
        $this->assertStringContainsString('gh-order-card__ref', $adminHtml);
        $this->assertTrue(
            strpos($adminHtml, 'GH-STK-000001') < strpos($adminHtml, 'GH-STK-000002')
            && strpos($adminHtml, 'GH-STK-000002') < strpos($adminHtml, 'GH-STK-000003')
        );
    }

    public function test_driver_workspace_daily_remains_flat(): void
    {
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create();

        $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-DRV-01', '09:00');
        $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-DRV-02', '10:00');

        $html = $this->actingAs($driver)
            ->get(route('gh.driver.dashboard', ['tab' => 'daily']))
            ->assertOk()
            ->assertSee('GH-STK-DRV-01', false)
            ->assertSee('GH-STK-DRV-02', false)
            ->getContent();

        $this->assertStringNotContainsString('data-gh-card-stack', $html);
        $this->assertStringContainsString('gh-order-card', $html);
    }

    public function test_customer_care_sees_stacks_on_daily_and_cannot_mutate_sequence(): void
    {
        $care = User::factory()->customerCare()->create();
        ValuationAssignment::query()->create([
            'user_id' => $care->id,
            'module' => AppModule::SERVICE,
        ]);
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create();

        $order = $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-CARE-01', '09:00');
        $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-CARE-02', '10:00');

        $html = $this->actingAs($care->fresh())
            ->withSession(['locale' => 'en'])
            ->get(route('gh.orders.index', ['tab' => 'daily']))
            ->assertOk()
            ->assertSee('data-gh-card-stack', false)
            ->assertSee('GH-STK-CARE-01', false)
            ->getContent();

        $this->assertSame(1, substr_count($html, 'data-gh-card-stack'));
        $this->assertStringNotContainsString('data-gh-sequence-root', $html);

        // Care may browse the board but GH-09 mutate endpoints stay forbidden.
        $this->actingAs($care->fresh())
            ->postJson(route('gh.orders.sequence.apply'), [
                'driver_user_id' => $driver->id,
                'list_type' => GhDriverWorkspaceService::LIST_PICKUP,
                'expected_revision' => 0,
                'groups' => [['group_key' => 'z'.$zone->id, 'order_ids' => [$order->id]]],
            ])
            ->assertForbidden();
    }

    public function test_single_order_customer_remains_flat_card(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create();

        $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-SINGLE1', '09:30');

        $html = $this->actingAs($manager)
            ->get(route('gh.orders.index', ['tab' => 'daily']))
            ->assertOk()
            ->assertSee('GH-STK-SINGLE1', false)
            ->getContent();

        $this->assertStringNotContainsString('data-gh-card-stack', $html);
        $this->assertStringContainsString('gh-order-card', $html);
    }

    public function test_identical_customer_names_remain_separate_stacks(): void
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

        $this->makeDailyOrder($zone, $one, $driver, 'GH-STK-NM-A1', '08:00');
        $this->makeDailyOrder($zone, $one, $driver, 'GH-STK-NM-A2', '08:30');
        $this->makeDailyOrder($zone, $two, $driver, 'GH-STK-NM-B1', '09:00');
        $this->makeDailyOrder($zone, $two, $driver, 'GH-STK-NM-B2', '09:30');

        $html = $this->actingAs($manager)
            ->withSession(['locale' => 'en'])
            ->get(route('gh.orders.index', ['tab' => 'daily']))
            ->assertOk()
            ->getContent();

        $this->assertSame(2, substr_count($html, 'data-gh-card-stack'));
        $this->assertSame(2, substr_count($html, 'data-stack-count="2"'));
        $this->assertNotSame($one->id, $two->id);
    }

    public function test_same_customer_different_zones_get_separate_stacks(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zoneA = GhZone::factory()->create(['name_en' => 'Zone Alpha', 'sort_order' => 1]);
        $zoneB = GhZone::factory()->create(['name_en' => 'Zone Beta', 'sort_order' => 2]);
        $customer = GhCustomer::factory()->create(['name_en' => 'Cross Zone Co']);

        $this->makeDailyOrder($zoneA, $customer, $driver, 'GH-STK-ZA-01', '08:00');
        $this->makeDailyOrder($zoneA, $customer, $driver, 'GH-STK-ZA-02', '08:30');
        $this->makeDailyOrder($zoneB, $customer, $driver, 'GH-STK-ZB-01', '09:00');
        $this->makeDailyOrder($zoneB, $customer, $driver, 'GH-STK-ZB-02', '09:30');

        $html = $this->actingAs($manager)
            ->withSession(['locale' => 'en'])
            ->get(route('gh.orders.index', ['tab' => 'daily']))
            ->assertOk()
            ->assertSee('Zone Alpha', false)
            ->assertSee('Zone Beta', false)
            ->assertSee('GH-STK-ZA-01', false)
            ->assertSee('GH-STK-ZB-01', false)
            ->getContent();

        $this->assertSame(2, substr_count($html, 'data-gh-card-stack'));
        $this->assertSame(2, substr_count($html, 'data-stack-count="2"'));
        $this->assertGreaterThanOrEqual(2, substr_count($html, 'gh-board-area'));
    }

    public function test_stack_overflow_indicator_when_more_than_four(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create();

        foreach (range(1, 6) as $i) {
            $this->makeDailyOrder(
                $zone,
                $customer,
                $driver,
                sprintf('GH-STK-OVF-%02d', $i),
                sprintf('%02d:00', 7 + $i)
            );
        }

        $html = $this->actingAs($manager)
            ->withSession(['locale' => 'en'])
            ->get(route('gh.orders.index', ['tab' => 'daily']))
            ->assertOk()
            ->assertSee('data-gh-stack-more', false)
            ->assertSee('+2 more', false)
            ->getContent();

        $this->assertSame(1, substr_count($html, 'data-gh-card-stack'));
        $this->assertSame(2, substr_count($html, 'is-overflow'));
        $this->assertStringContainsString('data-stack-count="6"', $html);
        // Overflow layers remain in markup for expand (all six refs present).
        foreach (range(1, 6) as $i) {
            $this->assertStringContainsString(sprintf('GH-STK-OVF-%02d', $i), $html);
        }
    }

    public function test_pagination_and_zone_filter_scope_stacks_to_visible_slice(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zoneKeep = GhZone::factory()->create(['name_en' => 'Keep Zone', 'sort_order' => 1]);
        $zoneOther = GhZone::factory()->create(['name_en' => 'Other Zone', 'sort_order' => 2]);
        $customer = GhCustomer::factory()->create();

        $this->makeDailyOrder($zoneKeep, $customer, $driver, 'GH-STK-FILT-01', '08:00');
        $this->makeDailyOrder($zoneKeep, $customer, $driver, 'GH-STK-FILT-02', '08:30');
        $this->makeDailyOrder($zoneOther, $customer, $driver, 'GH-STK-FILT-03', '09:00');
        $this->makeDailyOrder($zoneOther, $customer, $driver, 'GH-STK-FILT-04', '09:30');

        $filtered = $this->actingAs($manager)
            ->withSession(['locale' => 'en'])
            ->get(route('gh.orders.index', ['tab' => 'daily', 'zone_id' => $zoneKeep->id]))
            ->assertOk()
            ->assertSee('GH-STK-FILT-01', false)
            ->assertDontSee('GH-STK-FILT-03', false)
            ->getContent();

        $this->assertSame(1, substr_count($filtered, 'data-gh-card-stack'));
        $this->assertStringContainsString('data-stack-count="2"', $filtered);

        // Fill beyond one admin page with distinct customers so stacks stay page-local.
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
            'page' => 1,
        ]);
        $page2 = app(GhOrderBoardService::class)->boardForAdmin([
            'tab' => GhOrderBoardTab::DAILY_MOVEMENT,
            'zone_id' => $zoneKeep->id,
            'page' => 2,
        ]);

        $this->assertSame($perPage, count(collect($page1['groups'])->flatMap(fn ($g) => $g['orders'])));
        $this->assertGreaterThan(0, $page2['pager']['total']);
        $this->assertSame($page1['pager']['total'], $page2['pager']['total']);
        $page1Ids = collect($page1['groups'])->flatMap(fn ($g) => collect($g['orders'])->pluck('id'))->all();
        $page2Ids = collect($page2['groups'])->flatMap(fn ($g) => collect($g['orders'])->pluck('id'))->all();
        $this->assertSame([], array_intersect($page1Ids, $page2Ids));
    }

    public function test_other_tabs_and_sequence_mode_do_not_enable_stacks(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create();

        $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-PICK-01', '10:00');
        $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-PICK-02', '11:00');

        $pickup = $this->actingAs($manager)
            ->get(route('gh.orders.index', ['tab' => 'pickup']))
            ->assertOk()
            ->assertSee('GH-STK-PICK-01', false)
            ->getContent();
        $this->assertStringNotContainsString('data-gh-card-stack', $pickup);

        $this->actingAs($manager)
            ->get(route('gh.orders.index', [
                'tab' => 'pickup',
                'mode' => 'sequence',
            ]))
            ->assertRedirect(route('gh.orders.index', ['tab' => 'daily', 'mode' => 'sequence']));

        $sequence = $this->actingAs($manager)
            ->get(route('gh.orders.index', [
                'tab' => 'daily',
                'mode' => 'sequence',
            ]))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('data-gh-sequence-root', $sequence);
        $this->assertStringContainsString('data-gh-global-mixed', $sequence);
        $this->assertStringNotContainsString('data-gh-card-stack', $sequence);
        $this->assertStringContainsString('data-gh-sortable', $sequence);
        $this->assertGreaterThanOrEqual(2, substr_count($sequence, 'data-sort-item'));
    }

    public function test_arabic_and_english_stack_labels(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create();

        $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-I18N-01', '10:00');
        $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-I18N-02', '11:00');

        $this->actingAs($manager)
            ->withSession(['locale' => 'en'])
            ->get(route('gh.orders.index', ['tab' => 'daily']))
            ->assertOk()
            ->assertSee('Expand', false)
            ->assertSee('data-gh-card-stack', false);

        $this->actingAs($manager)
            ->withSession(['locale' => 'ar'])
            ->get(route('gh.orders.index', ['tab' => 'daily']))
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('توسيع', false)
            ->assertSee('data-gh-card-stack', false);
    }

    public function test_present_card_exposes_customer_id_for_stacking(): void
    {
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create();
        $this->makeDailyOrder($zone, $customer, $driver, 'GH-STK-CID-01', '10:00');

        $board = app(GhOrderBoardService::class)->boardForAdmin(['tab' => GhOrderBoardTab::DAILY_MOVEMENT]);
        $card = $board['groups'][0]['orders'][0];
        $this->assertSame((int) $customer->id, (int) $card['customer_id']);
    }

    private function makeDailyOrder(
        GhZone $zone,
        GhCustomer $customer,
        User $driver,
        string $reference,
        string $dubaiTimeHm,
    ): GhOrder {
        $address = GhCustomerAddress::factory()->create([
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
}
