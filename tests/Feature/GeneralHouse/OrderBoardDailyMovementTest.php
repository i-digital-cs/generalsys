<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Services\GeneralHouse\Orders\GhOrderBoardService;
use App\Support\GeneralHouse\GhOrderBoardTab;
use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * GH-04: tab order/labels, Action admin-only, Daily Movement Dubai-day filter.
 */
class OrderBoardDailyMovementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Mid-day Dubai so yesterday/tomorrow bounds are unambiguous.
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

    public function test_tab_order_and_labels_en_ar(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();

        $en = $this->actingAs($manager)->withSession(['locale' => 'en'])
            ->get(route('gh.orders.index'))
            ->assertOk();
        $enKeys = collect(app(GhOrderBoardService::class)->boardForAdmin()['tabs'])->pluck('key')->all();
        $this->assertSame([
            GhOrderBoardTab::LATER,
            GhOrderBoardTab::ACTIONS,
            GhOrderBoardTab::PICKUP,
            GhOrderBoardTab::WORKING,
            GhOrderBoardTab::DELIVERY,
            GhOrderBoardTab::COMPLETE,
        ], $enKeys);
        $enHtml = $en->getContent();
        preg_match_all('/gh-board-tab-label">([^<]+)</', $enHtml, $enLabels);
        $this->assertSame([
            'Later',
            'Action',
            'Pickup',
            'In Progress',
            'Delivery',
            'Completed',
        ], $enLabels[1]);

        $ar = $this->actingAs($manager)->withSession(['locale' => 'ar'])
            ->get(route('gh.orders.index'))
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('لاحقاً', false)
            ->assertSee('أكشن', false)
            ->assertDontSee('تنبيهات', false)
            ->assertDontSee('الحركة اليومية', false)
            ->assertSee('قيد العمل', false)
            ->assertSee('مكتمل', false);

        $driverTabs = collect(app(GhOrderBoardService::class)->boardForDriver($driver, GhOrderBoardTab::PICKUP)['tabs'])
            ->pluck('key')
            ->all();
        $this->assertSame([
            GhOrderBoardTab::ACTIONS,
            GhOrderBoardTab::DAILY_MOVEMENT,
            GhOrderBoardTab::PICKUP,
            GhOrderBoardTab::DELIVERY,
            GhOrderBoardTab::COMPLETE,
        ], $driverTabs);
        $this->assertContains(GhOrderBoardTab::ACTIONS, $driverTabs);
        $this->assertNotContains('attention', $driverTabs);
    }

    public function test_action_tab_remains_and_obsolete_attention_redirects_to_pickup(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $this->makeOrder([
            'status' => GhOrderStatus::PICKUP,
            'pickup_driver_id' => null,
            'pickup_starts_at' => Carbon::parse('2026-11-15 09:00:00', 'Asia/Dubai')->utc(),
            'pickup_ends_at' => Carbon::parse('2026-11-15 11:00:00', 'Asia/Dubai')->utc(),
        ]);

        $this->actingAs($manager)
            ->get(route('gh.orders.index', ['tab' => 'actions']))
            ->assertOk()
            ->assertSee(__('gh.board.tabs.actions'), false)
            ->assertDontSee('Attention', false);

        $attention = $this->actingAs($manager)
            ->get(route('gh.orders.index', ['tab' => 'attention', 'ops_driver_id' => $driver->id]));
        $attention->assertRedirect();
        $location = (string) $attention->headers->get('Location');
        $this->assertStringContainsString('tab=pickup', $location);
        $this->assertStringContainsString('ops_driver_id='.$driver->id, $location);

        $this->actingAs($driver)
            ->get(route('gh.driver.dashboard', ['tab' => 'actions']))
            ->assertOk();
        $this->actingAs($driver)
            ->get(route('gh.driver.dashboard', ['tab' => 'attention']))
            ->assertRedirect(route('gh.driver.dashboard', ['tab' => 'pickup']));
    }

    public function test_daily_movement_dubai_day_boundaries_and_dedupe(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();

        $pickupToday = $this->makeOrder([
            'status' => GhOrderStatus::PICKUP,
            'pickup_driver_id' => $driver->id,
            'pickup_starts_at' => Carbon::parse('2026-11-15 10:00:00', 'Asia/Dubai')->utc(),
            'pickup_ends_at' => Carbon::parse('2026-11-15 12:00:00', 'Asia/Dubai')->utc(),
            'scheduled_delivery_at' => Carbon::parse('2026-11-16 18:00:00', 'Asia/Dubai')->utc(),
            'created_at' => Carbon::parse('2026-11-14 08:00:00', 'Asia/Dubai')->utc(),
        ]);

        $deliveryToday = $this->makeOrder([
            'status' => GhOrderStatus::DELIVERY,
            'pickup_driver_id' => $driver->id,
            'delivery_driver_id' => $driver->id,
            'pickup_starts_at' => Carbon::parse('2026-11-14 10:00:00', 'Asia/Dubai')->utc(),
            'pickup_ends_at' => Carbon::parse('2026-11-14 12:00:00', 'Asia/Dubai')->utc(),
            'picked_up_at' => Carbon::parse('2026-11-14 10:30:00', 'Asia/Dubai')->utc(),
            'scheduled_delivery_at' => Carbon::parse('2026-11-15 16:00:00', 'Asia/Dubai')->utc(),
            'created_at' => Carbon::parse('2026-11-13 08:00:00', 'Asia/Dubai')->utc(),
        ]);

        $bothToday = $this->makeOrder([
            'status' => GhOrderStatus::PICKUP,
            'pickup_driver_id' => $driver->id,
            'pickup_starts_at' => Carbon::parse('2026-11-15 08:00:00', 'Asia/Dubai')->utc(),
            'pickup_ends_at' => Carbon::parse('2026-11-15 10:00:00', 'Asia/Dubai')->utc(),
            'scheduled_delivery_at' => Carbon::parse('2026-11-15 20:00:00', 'Asia/Dubai')->utc(),
        ]);

        $completedToday = $this->makeOrder([
            'status' => GhOrderStatus::COMPLETED,
            'pickup_driver_id' => $driver->id,
            'delivery_driver_id' => $driver->id,
            'pickup_starts_at' => Carbon::parse('2026-11-14 09:00:00', 'Asia/Dubai')->utc(),
            'pickup_ends_at' => Carbon::parse('2026-11-14 11:00:00', 'Asia/Dubai')->utc(),
            'scheduled_delivery_at' => Carbon::parse('2026-11-14 18:00:00', 'Asia/Dubai')->utc(),
            'picked_up_at' => Carbon::parse('2026-11-14 09:30:00', 'Asia/Dubai')->utc(),
            'delivered_at' => Carbon::parse('2026-11-15 11:00:00', 'Asia/Dubai')->utc(),
        ]);

        $yesterdayOnly = $this->makeOrder([
            'status' => GhOrderStatus::COMPLETED,
            'pickup_driver_id' => $driver->id,
            'delivery_driver_id' => $driver->id,
            'pickup_starts_at' => Carbon::parse('2026-11-14 09:00:00', 'Asia/Dubai')->utc(),
            'pickup_ends_at' => Carbon::parse('2026-11-14 11:00:00', 'Asia/Dubai')->utc(),
            'scheduled_delivery_at' => Carbon::parse('2026-11-14 18:00:00', 'Asia/Dubai')->utc(),
            'picked_up_at' => Carbon::parse('2026-11-14 09:30:00', 'Asia/Dubai')->utc(),
            'delivered_at' => Carbon::parse('2026-11-14 19:00:00', 'Asia/Dubai')->utc(),
        ]);

        $tomorrowOnly = $this->makeOrder([
            'status' => GhOrderStatus::LATER,
            'pickup_driver_id' => $driver->id,
            'pickup_starts_at' => Carbon::parse('2026-11-16 10:00:00', 'Asia/Dubai')->utc(),
            'pickup_ends_at' => Carbon::parse('2026-11-16 12:00:00', 'Asia/Dubai')->utc(),
            'scheduled_delivery_at' => Carbon::parse('2026-11-16 18:00:00', 'Asia/Dubai')->utc(),
        ]);

        // Just after Dubai midnight in UTC (2026-11-14 20:00 UTC = 2026-11-15 00:00 Dubai).
        $afterDubaiMidnight = $this->makeOrder([
            'status' => GhOrderStatus::PICKUP,
            'pickup_driver_id' => $driver->id,
            'pickup_starts_at' => Carbon::parse('2026-11-15 00:15:00', 'Asia/Dubai')->utc(),
            'pickup_ends_at' => Carbon::parse('2026-11-15 02:00:00', 'Asia/Dubai')->utc(),
        ]);

        $board = app(GhOrderBoardService::class)->boardForAdmin([
            'tab' => GhOrderBoardTab::DAILY_MOVEMENT,
            'ops_driver_id' => $driver->id,
        ]);
        $ids = collect($board['groups'])->flatMap(fn ($g) => collect($g['orders'])->pluck('id'))->all();
        $counts = collect($board['tabs'])->pluck('count', 'key');

        $this->assertContains($pickupToday->id, $ids);
        $this->assertContains($deliveryToday->id, $ids);
        $this->assertContains($bothToday->id, $ids);
        $this->assertNotContains($completedToday->id, $ids);
        $this->assertContains($afterDubaiMidnight->id, $ids);
        $this->assertNotContains($yesterdayOnly->id, $ids);
        $this->assertNotContains($tomorrowOnly->id, $ids);
        $this->assertSame(1, collect($ids)->filter(fn ($id) => $id === $bothToday->id)->count());
        $this->assertSame(count($ids), (int) $counts[GhOrderBoardTab::DAILY_MOVEMENT]);
        $this->assertSame($board['total'], (int) $counts[GhOrderBoardTab::DAILY_MOVEMENT]);

        $overdue = $this->makeOrder([
            'status' => GhOrderStatus::PICKUP,
            'pickup_driver_id' => $driver->id,
            'pickup_starts_at' => Carbon::parse('2026-11-14 09:00:00', 'Asia/Dubai')->utc(),
            'pickup_ends_at' => Carbon::parse('2026-11-14 11:00:00', 'Asia/Dubai')->utc(),
        ]);
        $pickupTab = app(GhOrderBoardService::class)->boardForAdmin(['tab' => GhOrderBoardTab::PICKUP]);
        $pickupIds = collect($pickupTab['groups'])->flatMap(fn ($g) => collect($g['orders'])->pluck('id'))->all();
        $this->assertContains($overdue->id, $pickupIds);
        $dailyAfter = app(GhOrderBoardService::class)->boardForAdmin([
            'tab' => GhOrderBoardTab::DAILY_MOVEMENT,
            'ops_driver_id' => $driver->id,
        ]);
        $dailyIds = collect($dailyAfter['groups'])->flatMap(fn ($g) => collect($g['orders'])->pluck('id'))->all();
        $this->assertNotContains($overdue->id, $dailyIds);

        $this->actingAs($manager)->get(route('gh.orders.index', ['tab' => 'all', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSee($pickupToday->reference, false)
            ->assertDontSee($tomorrowOnly->reference, false);
    }

    public function test_legacy_all_query_normalizes_to_daily(): void
    {
        $this->assertSame(GhOrderBoardTab::DAILY_MOVEMENT, GhOrderBoardTab::normalize('all'));
        $this->assertSame(GhOrderBoardTab::DAILY_MOVEMENT, GhOrderBoardTab::normalize(null));
    }

    /** @param  array<string, mixed>  $overrides */
    private function makeOrder(array $overrides = []): GhOrder
    {
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create();
        $address = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
        ]);
        $start = $overrides['pickup_starts_at'] ?? Carbon::parse('2026-11-15 10:00:00', 'Asia/Dubai')->utc();
        $end = $overrides['pickup_ends_at'] ?? Carbon::parse($start)->addHours(2);

        return GhOrder::factory()->create(array_merge([
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'zone_id' => $zone->id,
            'status' => GhOrderStatus::PICKUP,
            'pickup_starts_at' => $start,
            'pickup_ends_at' => $end,
        ], $overrides));
    }
}
