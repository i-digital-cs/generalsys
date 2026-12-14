<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhOpsTaskAcceptance;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhProductOffering;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Models\ValuationAssignment;
use App\Services\GeneralHouse\Orders\GhDriverWorkspaceService;
use App\Services\GeneralHouse\Orders\GhOpsGlobalSequenceService;
use App\Services\GeneralHouse\Orders\GhOrderAcceptanceService;
use App\Services\GeneralHouse\Orders\GhOrderAssignmentService;
use App\Services\GeneralHouse\Orders\GhOrderBoardService;
use App\Services\GeneralHouse\Orders\GhOrderService;
use App\Services\GeneralHouse\Orders\GhOrderStateService;
use App\Support\AppModule;
use App\Support\GeneralHouse\GhAcceptRole;
use App\Support\GeneralHouse\GhCustomerType;
use App\Support\GeneralHouse\GhOpsArrangementStatus;
use App\Support\GeneralHouse\GhOpsTaskType;
use App\Support\GeneralHouse\GhOrderBoardTab;
use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Gh15LifecycleAndDailyMovementTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Dubai';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.timezone' => 'Africa/Cairo', 'general_house.timezone' => self::TZ]);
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

    public function test_future_order_appears_only_in_later(): void
    {
        $this->freeze('2026-11-18 10:00:00');
        $order = $this->createViaService('2026-11-20 11:00');
        $this->assertSame(GhOrderStatus::LATER, $order->status);

        $board = app(GhOrderBoardService::class);
        $this->assertContains($order->id, $this->ids($board->boardForAdmin(['tab' => GhOrderBoardTab::LATER])));
        $this->assertNotContains($order->id, $this->ids($board->boardForAdmin(['tab' => GhOrderBoardTab::ACTIONS])));
        $this->assertNotContains($order->id, $this->ids($board->boardForAdmin([
            'tab' => GhOrderBoardTab::DAILY_MOVEMENT,
            'ops_driver_id' => $order->pickup_driver_id,
        ])));
        $this->assertNotContains($order->id, $this->ids($board->boardForAdmin(['tab' => GhOrderBoardTab::PICKUP])));
    }

    public function test_same_day_create_before_and_after_0800(): void
    {
        $this->freeze('2026-11-18 07:59:00');
        $early = $this->createViaService('2026-11-18 16:00');
        $this->assertSame(GhOrderStatus::LATER, $early->status);

        $this->freeze('2026-11-18 08:00:00');
        $atEight = $this->createViaService('2026-11-18 17:00');
        $this->assertSame(GhOrderStatus::ACTION, $atEight->status);

        $this->freeze('2026-11-18 08:01:00');
        $after = $this->createViaService('2026-11-18 18:00');
        $this->assertSame(GhOrderStatus::ACTION, $after->status);
    }

    public function test_scheduler_promotes_later_to_action_at_dubai_0800_not_midnight(): void
    {
        $this->freeze('2026-11-18 18:00:00');
        $order = $this->createViaService('2026-11-19 10:00');
        $this->assertSame(GhOrderStatus::LATER, $order->status);

        $this->freeze('2026-11-19 00:00:00');
        $this->assertSame(0, app(GhOrderStateService::class)->promoteEligibleLaterOrders());
        $this->assertSame(GhOrderStatus::LATER, $order->fresh()->status);

        $this->freeze('2026-11-19 07:59:59');
        $this->assertSame(0, app(GhOrderStateService::class)->promoteEligibleLaterOrders());

        $this->freeze('2026-11-19 08:00:00');
        $this->assertSame(1, app(GhOrderStateService::class)->promoteEligibleLaterOrders());
        $this->assertSame(GhOrderStatus::ACTION, $order->fresh()->status);
        $this->assertSame(0, app(GhOrderStateService::class)->promoteEligibleLaterOrders());
        $this->assertSame(GhOrderStatus::ACTION, $order->fresh()->status);
    }

    public function test_missed_and_overdue_later_catch_up_and_held_stays_held(): void
    {
        $this->freeze('2026-11-18 09:00:00');
        $overdue = $this->makeOrder([
            'status' => GhOrderStatus::LATER,
            'pickup_starts_at' => Carbon::parse('2026-11-17 10:00:00', self::TZ)->utc(),
            'pickup_ends_at' => Carbon::parse('2026-11-17 12:00:00', self::TZ)->utc(),
        ]);
        $held = $this->makeOrder([
            'status' => GhOrderStatus::LATER,
            'auto_promote_held' => true,
            'pickup_starts_at' => Carbon::parse('2026-11-18 10:00:00', self::TZ)->utc(),
            'pickup_ends_at' => Carbon::parse('2026-11-18 12:00:00', self::TZ)->utc(),
        ]);

        $this->freeze('2026-11-18 11:30:00');
        $promoted = app(GhOrderStateService::class)->promoteEligibleLaterOrders();
        $this->assertSame(1, $promoted);
        $this->assertSame(GhOrderStatus::ACTION, $overdue->fresh()->status);
        $this->assertSame(GhOrderStatus::LATER, $held->fresh()->status);
    }

    public function test_early_manual_promotion_and_action_never_auto_pickup(): void
    {
        $this->freeze('2026-11-18 07:30:00');
        $order = $this->createViaService('2026-11-18 15:00');
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager)->post(route('gh.orders.manual-status', $order), [
            'to_status' => GhOrderStatus::ACTION,
            'reason' => 'too early',
        ])->assertSessionHasErrors('to_status');
        $this->assertSame(GhOrderStatus::LATER, $order->fresh()->status);

        $this->freeze('2026-11-18 09:00:00');
        app(GhOrderStateService::class)->promoteEligibleLaterOrders();
        $this->assertSame(GhOrderStatus::ACTION, $order->fresh()->status);
        app(GhOrderStateService::class)->promoteEligibleLaterOrders();
        $this->assertSame(GhOrderStatus::ACTION, $order->fresh()->status);
    }

    public function test_accept_permissions_and_pending_visibility(): void
    {
        $this->freeze('2026-11-18 09:00:00');
        $manager = User::factory()->manager()->create();
        $care = $this->care();
        $driver = User::factory()->driver()->create();
        $other = User::factory()->driver()->create();

        $staffOrder = $this->makeAction($driver);
        $this->actingAs($manager)->post(route('gh.orders.accept', $staffOrder))->assertRedirect();
        $staffOrder->refresh();
        $this->assertSame(GhOrderStatus::PICKUP, $staffOrder->status);
        $row = GhOpsTaskAcceptance::query()->where('order_id', $staffOrder->id)->firstOrFail();
        $this->assertSame(GhAcceptRole::MANAGER, $row->accepted_role);
        $this->assertSame(GhOpsArrangementStatus::PENDING, $row->arrangement_status);
        $this->assertTrue((bool) $row->driver_visible);

        $dailyStaff = $this->ids(app(GhOrderBoardService::class)->boardForAdmin([
            'tab' => GhOrderBoardTab::DAILY_MOVEMENT,
            'ops_driver_id' => $driver->id,
        ]));
        $this->assertSame($staffOrder->id, $dailyStaff[0] ?? null);

        $driverDaily = collect(app(GhOrderBoardService::class)->boardForDriver($driver, GhOrderBoardTab::DAILY_MOVEMENT)['groups'])
            ->flatMap(fn ($g) => collect($g['orders'])->pluck('id'))
            ->all();
        $this->assertContains($staffOrder->id, $driverDaily);
        $this->actingAs($driver)->get(route('gh.driver.pickup', $staffOrder))->assertOk();
        $this->actingAs($other)->get(route('gh.driver.pickup', $staffOrder))->assertForbidden();
        $this->actingAs($other)->post(route('gh.orders.accept', $staffOrder))->assertForbidden();
        $this->actingAs($driver)->post(route('gh.orders.confirm-pickup', $staffOrder), ['notes' => 'pending'])
            ->assertSessionHasErrors('order');

        $driverOrder = $this->makeAction($driver);
        $this->actingAs($driver)->post(route('gh.orders.accept', $driverOrder))->assertRedirect();
        $driverRow = GhOpsTaskAcceptance::query()->where('order_id', $driverOrder->id)->firstOrFail();
        $this->assertTrue((bool) $driverRow->driver_visible);
        $driverDaily2 = collect(app(GhOrderBoardService::class)->boardForDriver($driver, GhOrderBoardTab::DAILY_MOVEMENT)['groups'])
            ->flatMap(fn ($g) => collect($g['orders'])->pluck('id'))
            ->all();
        $this->assertContains($driverOrder->id, $driverDaily2);

        $careOrder = $this->makeAction($driver);
        $this->actingAs($care)->post(route('gh.orders.accept', $careOrder))->assertRedirect();
        $this->assertSame(GhAcceptRole::CUSTOMER_CARE, GhOpsTaskAcceptance::query()->where('order_id', $careOrder->id)->value('accepted_role'));

        $this->actingAs($manager)->post(route('gh.orders.accept', $staffOrder))->assertRedirect();
        $this->assertSame(1, GhOpsTaskAcceptance::query()->where('order_id', $staffOrder->id)->count());

        $missing = $this->makeAction($driver);
        $missing->forceFill(['pickup_driver_id' => null])->save();
        $this->actingAs($manager)->postJson(route('gh.orders.accept', $missing))->assertStatus(422);
    }

    public function test_arrangement_clears_pending_and_unrelated_reorder_does_not(): void
    {
        $this->freeze('2026-11-18 09:00:00');
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $legacy = $this->makeOrder([
            'status' => GhOrderStatus::PICKUP,
            'pickup_driver_id' => $driver->id,
        ]);
        $pending = $this->makeAction($driver);
        app(GhOrderAcceptanceService::class)->accept($pending, $manager);

        $svc = app(GhOpsGlobalSequenceService::class);
        $key = 'z'.$legacy->zone_id;
        $svc->apply($manager, [[
            'group_key' => $key,
            'tasks' => [['order_id' => $legacy->id, 'task_type' => 'PICKUP']],
        ]], 0, $driver->id, null, []);
        $this->assertSame(GhOpsArrangementStatus::PENDING, GhOpsTaskAcceptance::query()->where('order_id', $pending->id)->value('arrangement_status'));

        $this->actingAs($manager)->post(route('gh.orders.confirm-pickup', $pending), ['notes' => 'too soon'])
            ->assertSessionHasErrors('order');

        $svc->apply($manager, [[
            'group_key' => $key,
            'tasks' => [
                ['order_id' => $pending->id, 'task_type' => 'PICKUP'],
                ['order_id' => $legacy->id, 'task_type' => 'PICKUP'],
            ],
        ]], 1, $driver->id, null, [GhOpsTaskType::key((int) $pending->id, GhOpsTaskType::PICKUP)]);

        $arranged = GhOpsTaskAcceptance::query()->where('order_id', $pending->id)->firstOrFail();
        $this->assertSame(GhOpsArrangementStatus::SEQUENCED, $arranged->arrangement_status);
        $this->assertTrue((bool) $arranged->driver_visible);
        $this->assertNotNull($arranged->sequenced_at);

        $this->actingAs($manager)->post(route('gh.orders.confirm-pickup', $pending), ['notes' => 'ok'])
            ->assertRedirect();
        $this->assertSame(GhOrderStatus::WORKING, $pending->fresh()->status);
    }

    public function test_reassignment_shows_pending_to_new_driver_and_revokes_previous(): void
    {
        $this->freeze('2026-11-18 09:00:00');
        $manager = User::factory()->manager()->create();
        $first = User::factory()->driver()->create();
        $second = User::factory()->driver()->create();
        $order = $this->makeAction($first);
        app(GhOrderAcceptanceService::class)->accept($order, $manager);
        $accepted = GhOpsTaskAcceptance::query()->where('order_id', $order->id)->firstOrFail();
        $acceptedAt = $accepted->accepted_at?->toIso8601String();

        app(GhOrderAssignmentService::class)->assignPickup($order->fresh(), $second->id, $manager);
        $row = GhOpsTaskAcceptance::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertSame(GhOpsArrangementStatus::PENDING, $row->arrangement_status);
        $this->assertSame(GhAcceptRole::MANAGER, $row->accepted_role);
        $this->assertSame((int) $manager->id, (int) $row->accepted_by);
        $this->assertSame($acceptedAt, $row->accepted_at?->toIso8601String());
        $this->assertTrue((bool) $row->driver_visible);

        $firstDaily = collect(app(GhOrderBoardService::class)->boardForDriver($first, GhOrderBoardTab::DAILY_MOVEMENT)['groups'])
            ->flatMap(fn ($g) => collect($g['orders'])->pluck('id'))
            ->all();
        $secondDaily = collect(app(GhOrderBoardService::class)->boardForDriver($second, GhOrderBoardTab::DAILY_MOVEMENT)['groups'])
            ->flatMap(fn ($g) => collect($g['orders'])->pluck('id'))
            ->all();
        $this->assertNotContains($order->id, $firstDaily);
        $this->assertContains($order->id, $secondDaily);
        $this->actingAs($first)->get(route('gh.driver.pickup', $order))->assertForbidden();
        $this->actingAs($second)->get(route('gh.driver.pickup', $order))->assertOk();
        $this->actingAs($second)->post(route('gh.orders.confirm-pickup', $order), ['notes' => 'pending'])
            ->assertSessionHasErrors('order');
    }

    public function test_daily_excludes_non_operational_and_hides_for_all_drivers(): void
    {
        $this->freeze('2026-11-18 12:00:00');
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $pickup = $this->makeOrder(['status' => GhOrderStatus::PICKUP, 'pickup_driver_id' => $driver->id]);
        $delivery = $this->makeOrder([
            'status' => GhOrderStatus::DELIVERY,
            'pickup_driver_id' => $driver->id,
            'delivery_driver_id' => $driver->id,
            'picked_up_at' => now(),
            'scheduled_delivery_at' => Carbon::parse('2026-11-18 18:00:00', self::TZ)->utc(),
        ]);
        $working = $this->makeOrder(['status' => GhOrderStatus::WORKING, 'pickup_driver_id' => $driver->id, 'picked_up_at' => now()]);
        $completed = $this->makeOrder([
            'status' => GhOrderStatus::COMPLETED,
            'pickup_driver_id' => $driver->id,
            'delivery_driver_id' => $driver->id,
            'picked_up_at' => now(),
            'delivered_at' => now(),
        ]);
        $later = $this->makeOrder(['status' => GhOrderStatus::LATER, 'pickup_driver_id' => $driver->id]);
        $action = $this->makeAction($driver);
        $cancelled = $this->makeOrder(['status' => GhOrderStatus::CANCELLED, 'pickup_driver_id' => $driver->id]);

        $ids = $this->ids(app(GhOrderBoardService::class)->boardForAdmin([
            'tab' => GhOrderBoardTab::DAILY_MOVEMENT,
            'ops_driver_id' => $driver->id,
        ]));
        $this->assertContains($pickup->id, $ids);
        $this->assertContains($delivery->id, $ids);
        foreach ([$working, $completed, $later, $action, $cancelled] as $excluded) {
            $this->assertNotContains($excluded->id, $ids);
        }

        $this->actingAs($manager)->get(route('gh.orders.index', ['tab' => 'daily']))
            ->assertRedirect(route('gh.orders.index', ['tab' => 'pickup']));
        $html = $this->actingAs($manager)->get(route('gh.orders.index', [
            'tab' => 'daily',
            'ops_driver_id' => $driver->id,
        ]))->assertOk()->getContent();
        $this->assertStringContainsString($pickup->reference, $html);
        $this->assertStringNotContainsString($working->reference, $html);
    }

    public function test_care_and_driver_may_reorder_own_tasks_only(): void
    {
        $this->freeze('2026-11-18 09:00:00');
        $care = $this->care();
        $driver = User::factory()->driver()->create();
        $other = User::factory()->driver()->create();
        $mine = $this->makeOrder(['status' => GhOrderStatus::PICKUP, 'pickup_driver_id' => $driver->id]);
        $theirs = $this->makeOrder(['status' => GhOrderStatus::PICKUP, 'pickup_driver_id' => $other->id]);
        $payload = [
            'expected_revision' => 0,
            'filter_driver_user_id' => $driver->id,
            'groups' => [[
                'group_key' => 'z'.$mine->zone_id,
                'tasks' => [['order_id' => $mine->id, 'task_type' => 'PICKUP']],
            ]],
        ];
        $this->actingAs($care)->postJson(route('gh.orders.sequence.apply'), $payload)->assertOk();
        $payload['expected_revision'] = 1;
        $this->actingAs($driver)->postJson(route('gh.orders.sequence.apply'), $payload)->assertOk();
        $this->actingAs($driver)->postJson(route('gh.orders.sequence.apply'), [
            'expected_revision' => 2,
            'filter_driver_user_id' => $other->id,
            'groups' => [[
                'group_key' => 'z'.$theirs->zone_id,
                'tasks' => [['order_id' => $theirs->id, 'task_type' => 'PICKUP']],
            ]],
        ])->assertStatus(422);
        $this->actingAs($driver)->postJson(route('gh.orders.sequence.undo'), ['expected_revision' => 2])->assertForbidden();
    }

    public function test_working_to_delivery_does_not_create_pending_state(): void
    {
        $this->freeze('2026-11-18 09:00:00');
        $driver = User::factory()->driver()->create();
        $order = $this->makeOrder([
            'status' => GhOrderStatus::WORKING,
            'pickup_driver_id' => $driver->id,
            'delivery_driver_id' => $driver->id,
            'picked_up_at' => Carbon::parse('2026-11-18 07:00:00', self::TZ)->utc(),
            'scheduled_delivery_at' => Carbon::parse('2026-11-18 18:00:00', self::TZ)->utc(),
        ]);
        app(GhOrderStateService::class)->promoteEligibleWorkingToDelivery();
        $this->assertSame(GhOrderStatus::DELIVERY, $order->fresh()->status);
        $this->assertSame(0, GhOpsTaskAcceptance::query()->where('order_id', $order->id)->count());
    }

    public function test_legacy_pickup_without_acceptance_remains_operational(): void
    {
        $driver = User::factory()->driver()->create();
        $order = $this->makeOrder(['status' => GhOrderStatus::PICKUP, 'pickup_driver_id' => $driver->id]);
        $this->assertFalse(app(GhOrderAcceptanceService::class)->isPendingArrangement($order));
        $this->assertTrue(app(GhOrderAcceptanceService::class)->isDriverVisiblePickup($order));
        $this->assertContains($order->id, app(GhDriverWorkspaceService::class)->actionablePickupsQuery($driver)->pluck('id')->all());
        $this->actingAs($driver)->post(route('gh.orders.confirm-pickup', $order), ['notes' => 'legacy'])->assertRedirect();
    }

    public function test_stale_sequence_rejected(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $order = $this->makeOrder(['status' => GhOrderStatus::PICKUP, 'pickup_driver_id' => $driver->id]);
        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), [
            'expected_revision' => 99,
            'groups' => [[
                'group_key' => 'z'.$order->zone_id,
                'tasks' => [['order_id' => $order->id, 'task_type' => 'PICKUP']],
            ]],
        ])->assertStatus(409);
    }

    /** @param  array<string, mixed>  $board */
    private function ids(array $board): array
    {
        return collect($board['groups'])->flatMap(fn ($g) => collect($g['orders'])->pluck('id'))->all();
    }

    private function freeze(string $local): void
    {
        Carbon::setTestNow(Carbon::parse($local, self::TZ));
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

    private function makeAction(User $driver): GhOrder
    {
        return $this->makeOrder([
            'status' => GhOrderStatus::ACTION,
            'pickup_driver_id' => $driver->id,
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
        $start = $overrides['pickup_starts_at'] ?? Carbon::parse('2026-11-18 10:00:00', self::TZ)->utc();
        $end = $overrides['pickup_ends_at'] ?? Carbon::parse($start)->addHours(2);

        return GhOrder::factory()->create(array_merge([
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'zone_id' => $zone->id,
            'status' => GhOrderStatus::PICKUP,
            'pickup_starts_at' => $start,
            'pickup_ends_at' => $end,
            'scheduled_delivery_at' => Carbon::parse($start)->addDay(),
        ], $overrides));
    }

    private function createViaService(string $pickupLocal): GhOrder
    {
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create(['type' => GhCustomerType::B2C]);
        $address = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
        ]);
        $offering = GhProductOffering::factory()->create(['standard_price' => '25.00']);
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();

        return app(GhOrderService::class)->create([
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'lines' => [['offering_id' => $offering->id, 'quantity' => 1]],
            'scheduled_pickup_at' => $pickupLocal,
            'scheduled_delivery_at' => '2026-12-01 16:00',
            'pickup_driver_id' => $driver->id,
        ], $manager);
    }
}
