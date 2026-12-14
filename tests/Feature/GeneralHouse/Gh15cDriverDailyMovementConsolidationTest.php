<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhOpsTaskAcceptance;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhOrderEvent;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Models\ValuationAssignment;
use App\Services\GeneralHouse\Orders\GhDriverMovementLogService;
use App\Services\GeneralHouse\Orders\GhOrderAcceptanceService;
use App\Services\GeneralHouse\Orders\GhOrderBoardService;
use App\Support\AppModule;
use App\Support\GeneralHouse\GhOpsArrangementStatus;
use App\Support\GeneralHouse\GhOpsTaskType;
use App\Support\GeneralHouse\GhOrderBoardTab;
use App\Support\GeneralHouse\GhOrderStatus;
use App\Support\GeneralHouse\GhServiceMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Gh15cDriverDailyMovementConsolidationTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Dubai';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.timezone' => 'Africa/Cairo', 'general_house.timezone' => self::TZ]);
        Carbon::setTestNow(Carbon::parse('2026-12-14 12:00:00', self::TZ));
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

    public function test_movement_history_is_absent_and_daily_movement_remains_accessible(): void
    {
        $driver = User::factory()->driver()->create();
        ValuationAssignment::query()->create([
            'user_id' => $driver->id,
            'module' => AppModule::SERVICE,
        ]);

        foreach (['en', 'ar'] as $locale) {
            $html = $this->actingAs($driver)
                ->withSession(['locale' => $locale])
                ->get(route('gh.driver.dashboard', ['tab' => 'daily']))
                ->assertOk()
                ->assertSee(__('gh.board.tabs.daily', [], $locale), false)
                ->assertDontSee('سجل الحركات', false)
                ->assertDontSee('Movement log', false)
                ->getContent();

            $this->assertStringNotContainsString(route('gh.driver.history'), $html);
            $this->assertStringContainsString('data-gh-tab-key="daily"', $html);
            $this->assertStringContainsString('aria-current="page"', $html);
            $this->assertStringContainsString(__('nav.gh_driver_workspace', [], $locale), $html);
        }

        $this->actingAs($driver)
            ->get(route('gh.driver.dashboard', ['tab' => 'actions']))
            ->assertOk();
        $this->actingAs($driver)
            ->get(route('gh.driver.dashboard', ['tab' => 'pickup']))
            ->assertOk();
        $this->actingAs($driver)
            ->get(route('gh.driver.dashboard', ['tab' => 'delivery']))
            ->assertOk();
    }

    public function test_old_history_url_redirects_to_canonical_daily_movement(): void
    {
        $driver = User::factory()->driver()->create();
        $manager = User::factory()->manager()->create();
        $care = $this->care();

        $this->actingAs($driver)
            ->get(route('gh.driver.history'))
            ->assertRedirect(route('gh.driver.dashboard', ['tab' => GhOrderBoardTab::DAILY_MOVEMENT]));

        $this->actingAs($driver)
            ->followingRedirects()
            ->get(route('gh.driver.history'))
            ->assertOk()
            ->assertSee(__('gh.board.tabs.daily'), false);

        $this->actingAs($manager)->get(route('gh.driver.history'))->assertForbidden();
        $this->actingAs($care)->get(route('gh.driver.history'))->assertForbidden();
        $this->app['auth']->logout();
        $this->flushSession();
        $this->get(route('gh.driver.history'))->assertRedirect(route('login'));
    }

    public function test_daily_contains_today_pickup_and_delivery_only(): void
    {
        $driver = User::factory()->driver()->create();
        $todayPickup = $this->pickup($driver, '2026-12-14 10:00:00');
        $todayDelivery = $this->delivery($driver, '2026-12-14 16:00:00');
        $overdue = $this->pickup($driver, '2026-12-13 10:00:00');
        $future = $this->pickup($driver, '2026-12-15 10:00:00');
        $working = $this->makeOrder([
            'status' => GhOrderStatus::WORKING,
            'pickup_driver_id' => $driver->id,
            'picked_up_at' => $this->utc('2026-12-14 09:00:00'),
        ]);

        $html = $this->actingAs($driver)
            ->get(route('gh.driver.dashboard', ['tab' => 'daily']))
            ->assertOk()
            ->assertSee($todayPickup->reference, false)
            ->assertSee($todayDelivery->reference, false)
            ->assertDontSee($overdue->reference, false)
            ->assertDontSee($future->reference, false)
            ->assertDontSee($working->reference, false)
            ->getContent();

        $ids = collect(app(GhOrderBoardService::class)->boardForDriver($driver, GhOrderBoardTab::DAILY_MOVEMENT)['groups'])
            ->flatMap(fn ($g) => collect($g['orders'])->pluck('id'))
            ->all();
        $this->assertContains($todayPickup->id, $ids);
        $this->assertContains($todayDelivery->id, $ids);
        $this->assertNotContains($overdue->id, $ids);
        $this->assertStringContainsString(__('gh.board.reorder_orders'), $html);
    }

    public function test_pending_visibility_reorder_and_driver_isolation(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $other = User::factory()->driver()->create();
        $legacy = $this->pickup($driver, '2026-12-14 11:00:00');
        $pending = $this->makeAction($driver, '2026-12-14 10:00:00');
        $theirs = $this->pickup($other, '2026-12-14 10:00:00');
        app(GhOrderAcceptanceService::class)->accept($pending, $manager);

        $dailyIds = $this->driverDailyIds($driver);
        $this->assertSame($pending->id, $dailyIds[0] ?? null);
        $this->assertContains($legacy->id, $dailyIds);
        $this->assertNotContains($theirs->id, $dailyIds);
        $this->assertNotContains($pending->id, $this->driverDailyIds($other));

        $this->actingAs($driver)
            ->get(route('gh.driver.dashboard', ['tab' => 'daily']))
            ->assertOk()
            ->assertSee($pending->reference, false)
            ->assertDontSee($theirs->reference, false);

        $this->actingAs($driver)
            ->get(route('gh.driver.dashboard', ['tab' => 'daily', 'mode' => 'sequence']))
            ->assertOk()
            ->assertSee('data-gh-sequence-root', false)
            ->assertSee($pending->reference, false);

        $this->actingAs($driver)->postJson(route('gh.orders.sequence.apply'), [
            'expected_revision' => 0,
            'filter_driver_user_id' => $driver->id,
            'groups' => [[
                'group_key' => 'z'.$legacy->zone_id,
                'tasks' => [
                    ['order_id' => $pending->id, 'task_type' => 'PICKUP'],
                    ['order_id' => $legacy->id, 'task_type' => 'PICKUP'],
                ],
            ]],
            'arranged_pending_keys' => [GhOpsTaskType::key((int) $pending->id, GhOpsTaskType::PICKUP)],
        ])->assertOk();

        $row = GhOpsTaskAcceptance::query()->where('order_id', $pending->id)->firstOrFail();
        $this->assertSame(GhOpsArrangementStatus::SEQUENCED, $row->arrangement_status);

        $this->actingAs($driver)->postJson(route('gh.orders.sequence.apply'), [
            'expected_revision' => 1,
            'filter_driver_user_id' => $other->id,
            'groups' => [[
                'group_key' => 'z'.$theirs->zone_id,
                'tasks' => [['order_id' => $theirs->id, 'task_type' => 'PICKUP']],
            ]],
        ])->assertStatus(422);
    }

    public function test_history_redirect_does_not_mutate_historical_records(): void
    {
        $driver = User::factory()->driver()->create();
        $order = $this->makeOrder([
            'status' => GhOrderStatus::COMPLETED,
            'pickup_driver_id' => $driver->id,
            'delivery_driver_id' => $driver->id,
            'pickup_starts_at' => $this->utc('2026-12-13 10:00:00'),
            'picked_up_at' => $this->utc('2026-12-13 11:00:00'),
            'scheduled_delivery_at' => $this->utc('2026-12-13 16:00:00'),
            'delivered_at' => $this->utc('2026-12-13 17:00:00'),
        ]);
        $eventCount = GhOrderEvent::query()->where('order_id', $order->id)->count();
        $before = $order->only(['status', 'picked_up_at', 'delivered_at', 'pickup_driver_id', 'delivery_driver_id']);
        $movesBefore = app(GhDriverMovementLogService::class)->movementsForDriver($driver)->count();

        $this->actingAs($driver)
            ->get(route('gh.driver.history'))
            ->assertRedirect(route('gh.driver.dashboard', ['tab' => 'daily']));

        $fresh = $order->fresh();
        $this->assertSame($before['status'], $fresh->status);
        $this->assertSame((string) $before['picked_up_at'], (string) $fresh->picked_up_at);
        $this->assertSame((string) $before['delivered_at'], (string) $fresh->delivered_at);
        $this->assertSame($eventCount, GhOrderEvent::query()->where('order_id', $order->id)->count());
        $this->assertSame($movesBefore, app(GhDriverMovementLogService::class)->movementsForDriver($driver)->count());
        $this->assertGreaterThan(0, $movesBefore);
    }

    public function test_manager_and_care_navigation_are_unchanged(): void
    {
        $manager = User::factory()->manager()->create();
        $care = $this->care();

        $managerRoutes = array_column(
            GhServiceMenu::filterForUser($manager, config('module_menu.service')),
            'route',
        );
        $this->assertContains('gh.orders.index', $managerRoutes);
        $this->assertNotContains('gh.driver.dashboard', $managerRoutes);
        $this->assertNotContains('gh.driver.history', $managerRoutes);

        $this->actingAs($manager)
            ->get(route('gh.orders.index', ['tab' => 'pickup']))
            ->assertOk()
            ->assertDontSee(route('gh.driver.history'), false);

        $this->actingAs($care)
            ->get(route('gh.orders.index', ['tab' => 'pickup']))
            ->assertOk()
            ->assertDontSee(route('gh.driver.history'), false);
    }

    /** @return list<int> */
    private function driverDailyIds(User $driver): array
    {
        return collect(app(GhOrderBoardService::class)->boardForDriver($driver, GhOrderBoardTab::DAILY_MOVEMENT)['groups'])
            ->flatMap(fn ($g) => collect($g['orders'])->pluck('id'))
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function care(): User
    {
        $user = User::factory()->customerCare()->create();
        ValuationAssignment::query()->create([
            'user_id' => $user->id,
            'module' => AppModule::SERVICE,
        ]);

        return $user->fresh();
    }

    private function pickup(User $driver, string $local): GhOrder
    {
        return $this->makeOrder([
            'status' => GhOrderStatus::PICKUP,
            'pickup_driver_id' => $driver->id,
            'pickup_starts_at' => $this->utc($local),
            'pickup_ends_at' => Carbon::parse($local, self::TZ)->addHours(2)->utc(),
        ]);
    }

    private function delivery(User $driver, string $local): GhOrder
    {
        return $this->makeOrder([
            'status' => GhOrderStatus::DELIVERY,
            'pickup_driver_id' => $driver->id,
            'delivery_driver_id' => $driver->id,
            'pickup_starts_at' => $this->utc('2026-12-13 10:00:00'),
            'scheduled_delivery_at' => $this->utc($local),
            'picked_up_at' => $this->utc('2026-12-13 11:00:00'),
        ]);
    }

    private function makeAction(User $driver, string $local): GhOrder
    {
        return $this->makeOrder([
            'status' => GhOrderStatus::ACTION,
            'pickup_driver_id' => $driver->id,
            'pickup_starts_at' => $this->utc($local),
            'pickup_ends_at' => Carbon::parse($local, self::TZ)->addHours(2)->utc(),
        ]);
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
        $start = $overrides['pickup_starts_at'] ?? $this->utc('2026-12-14 10:00:00');

        return GhOrder::factory()->create(array_merge([
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'zone_id' => $zone->id,
            'status' => GhOrderStatus::PICKUP,
            'pickup_starts_at' => $start,
            'pickup_ends_at' => Carbon::parse($start)->addHours(2),
            'scheduled_delivery_at' => Carbon::parse($start)->addDay(),
        ], $overrides));
    }

    private function utc(string $local): Carbon
    {
        return Carbon::parse($local, self::TZ)->utc();
    }
}
