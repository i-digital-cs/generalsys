<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Models\ValuationAssignment;
use App\Services\GeneralHouse\Orders\GhDailyMovementEligibility;
use App\Services\GeneralHouse\Orders\GhDriverWorkspaceService;
use App\Services\GeneralHouse\Orders\GhOpsGlobalSequenceService;
use App\Services\GeneralHouse\Orders\GhOrderAcceptanceService;
use App\Services\GeneralHouse\Orders\GhOrderBoardService;
use App\Support\AppModule;
use App\Support\GeneralHouse\GhOpsTaskType;
use App\Support\GeneralHouse\GhOrderBoardTab;
use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Gh15bStrictDailyMovementDateEligibilityTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Dubai';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.timezone' => 'Africa/Cairo', 'general_house.timezone' => self::TZ]);
        Carbon::setTestNow(Carbon::parse('2026-12-13 12:00:00', self::TZ));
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

    public function test_today_pickup_and_delivery_are_included(): void
    {
        $driver = User::factory()->driver()->create();
        $pickup = $this->pickup($driver, '2026-12-13 10:00:00');
        $delivery = $this->delivery($driver, '2026-12-13 16:00:00', '2026-12-12 10:00:00');

        $ids = $this->staffDailyIds($driver);
        $this->assertContains($pickup->id, $ids);
        $this->assertContains($delivery->id, $ids);
    }

    public function test_overdue_and_future_tasks_are_excluded_from_daily_but_remain_on_phase_tabs(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $yesterdayPickup = $this->pickup($driver, '2026-12-12 09:00:00');
        $yesterdayDelivery = $this->delivery($driver, '2026-12-12 18:00:00', '2026-12-11 10:00:00');
        $futurePickup = $this->pickup($driver, '2026-12-14 10:00:00');
        $futureDelivery = $this->delivery($driver, '2026-12-14 16:00:00', '2026-12-13 10:00:00');

        $daily = $this->staffDailyIds($driver);
        foreach ([$yesterdayPickup, $yesterdayDelivery, $futurePickup, $futureDelivery] as $excluded) {
            $this->assertNotContains($excluded->id, $daily);
        }

        $pickupTab = $this->ids(app(GhOrderBoardService::class)->boardForAdmin(['tab' => GhOrderBoardTab::PICKUP]));
        $deliveryTab = $this->ids(app(GhOrderBoardService::class)->boardForAdmin(['tab' => GhOrderBoardTab::DELIVERY]));
        $this->assertContains($yesterdayPickup->id, $pickupTab);
        $this->assertContains($futurePickup->id, $pickupTab);
        $this->assertContains($yesterdayDelivery->id, $deliveryTab);
        $this->assertContains($futureDelivery->id, $deliveryTab);

        $driverPickup = app(GhDriverWorkspaceService::class)->actionablePickupsQuery($driver)->pluck('id')->all();
        $driverDelivery = app(GhDriverWorkspaceService::class)->actionableDeliveriesQuery($driver)->pluck('id')->all();
        $this->assertContains($yesterdayPickup->id, $driverPickup);
        $this->assertContains($yesterdayDelivery->id, $driverDelivery);

        $this->actingAs($manager)
            ->get(route('gh.orders.index', ['tab' => 'pickup']))
            ->assertOk()
            ->assertSee($yesterdayPickup->reference, false);
        $this->actingAs($manager)
            ->get(route('gh.orders.index', ['tab' => 'delivery']))
            ->assertOk()
            ->assertSee($yesterdayDelivery->reference, false);
    }

    public function test_non_operational_statuses_are_excluded(): void
    {
        $driver = User::factory()->driver()->create();
        $excluded = [];
        foreach ([
            GhOrderStatus::LATER,
            GhOrderStatus::ACTION,
            GhOrderStatus::WORKING,
            GhOrderStatus::COMPLETED,
            GhOrderStatus::CANCELLED,
        ] as $status) {
            $excluded[] = $this->makeOrder([
                'status' => $status,
                'pickup_driver_id' => $driver->id,
                'delivery_driver_id' => $driver->id,
                'pickup_starts_at' => $this->utc('2026-12-13 10:00:00'),
                'scheduled_delivery_at' => $this->utc('2026-12-13 16:00:00'),
                'picked_up_at' => $status === GhOrderStatus::WORKING || $status === GhOrderStatus::COMPLETED
                    ? $this->utc('2026-12-13 11:00:00')
                    : null,
                'delivered_at' => $status === GhOrderStatus::COMPLETED ? $this->utc('2026-12-13 17:00:00') : null,
            ]);
        }

        $ids = $this->staffDailyIds($driver);
        foreach ($excluded as $order) {
            $this->assertNotContains($order->id, $ids);
            $this->assertFalse(app(GhDailyMovementEligibility::class)->isEligible($order));
        }
    }

    public function test_pickup_uses_scheduled_pickup_date_only_and_delivery_uses_scheduled_delivery_date_only(): void
    {
        $driver = User::factory()->driver()->create();
        $pickupWrongDeliveryDate = $this->makeOrder([
            'status' => GhOrderStatus::PICKUP,
            'pickup_driver_id' => $driver->id,
            'pickup_starts_at' => $this->utc('2026-12-12 10:00:00'),
            'scheduled_delivery_at' => $this->utc('2026-12-13 18:00:00'),
            'created_at' => $this->utc('2026-12-13 08:00:00'),
        ]);
        $deliveryWrongPickupDate = $this->makeOrder([
            'status' => GhOrderStatus::DELIVERY,
            'pickup_driver_id' => $driver->id,
            'delivery_driver_id' => $driver->id,
            'pickup_starts_at' => $this->utc('2026-12-13 09:00:00'),
            'scheduled_delivery_at' => $this->utc('2026-12-12 18:00:00'),
            'picked_up_at' => $this->utc('2026-12-13 11:00:00'),
            'created_at' => $this->utc('2026-12-13 08:00:00'),
        ]);
        $missingPickupDate = new GhOrder;
        $missingPickupDate->status = GhOrderStatus::PICKUP;
        $missingPickupDate->pickup_starts_at = null;
        $this->assertFalse(app(GhDailyMovementEligibility::class)->isEligible($missingPickupDate));
        $missingDeliveryDate = $this->makeOrder([
            'status' => GhOrderStatus::DELIVERY,
            'pickup_driver_id' => $driver->id,
            'delivery_driver_id' => $driver->id,
            'pickup_starts_at' => $this->utc('2026-12-13 09:00:00'),
            'scheduled_delivery_at' => null,
            'picked_up_at' => $this->utc('2026-12-13 11:00:00'),
        ]);

        $ids = $this->staffDailyIds($driver);
        foreach ([$pickupWrongDeliveryDate, $deliveryWrongPickupDate, $missingDeliveryDate] as $excluded) {
            $this->assertNotContains($excluded->id, $ids);
        }
    }

    public function test_dubai_midnight_boundary(): void
    {
        $driver = User::factory()->driver()->create();
        $justAfterMidnight = $this->pickup($driver, '2026-12-13 00:00:01');
        $justBeforeMidnight = $this->pickup($driver, '2026-12-12 23:59:59');
        $deliveryMidnight = $this->delivery($driver, '2026-12-13 00:00:01', '2026-12-12 10:00:00');
        $deliveryBefore = $this->delivery($driver, '2026-12-12 23:59:59', '2026-12-12 10:00:00');

        $ids = $this->staffDailyIds($driver);
        $this->assertContains($justAfterMidnight->id, $ids);
        $this->assertContains($deliveryMidnight->id, $ids);
        $this->assertNotContains($justBeforeMidnight->id, $ids);
        $this->assertNotContains($deliveryBefore->id, $ids);
    }

    public function test_pending_today_is_first_and_pending_outside_today_is_excluded(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $today = $this->makeAction($driver, '2026-12-13 10:00:00');
        $overdue = $this->makeAction($driver, '2026-12-12 10:00:00');
        app(GhOrderAcceptanceService::class)->accept($today, $manager);
        app(GhOrderAcceptanceService::class)->accept($overdue, $manager);

        $staff = $this->staffDailyBoard($driver);
        $staffIds = $this->ids($staff);
        $this->assertSame($today->id, $staffIds[0] ?? null);
        $this->assertNotContains($overdue->id, $staffIds);
        $this->assertTrue((bool) collect($staff['groups'])->flatMap(fn ($g) => $g['orders'])->firstWhere('id', $today->id)['pending_arrangement']);

        $driverIds = $this->driverDailyIds($driver);
        $this->assertSame($today->id, $driverIds[0] ?? null);
        $this->assertNotContains($overdue->id, $driverIds);

        $sequence = app(GhOrderBoardService::class)->boardForAdmin([
            'tab' => GhOrderBoardTab::DAILY_MOVEMENT,
            'mode' => 'sequence',
            'ops_driver_id' => $driver->id,
        ]);
        $pendingIds = collect($sequence['pending_tasks'])->pluck('id')->all();
        $this->assertContains($today->id, $pendingIds);
        $this->assertNotContains($overdue->id, $pendingIds);
        $this->assertContains($overdue->id, app(GhDriverWorkspaceService::class)->actionablePickupsQuery($driver)->pluck('id')->all());
    }

    public function test_identical_eligibility_across_manager_care_and_driver(): void
    {
        $manager = User::factory()->manager()->create();
        $care = $this->care();
        $driver = User::factory()->driver()->create();
        $today = $this->pickup($driver, '2026-12-13 10:00:00');
        $overdue = $this->pickup($driver, '2026-11-18 10:00:00');

        $managerIds = $this->actingDailyIds($manager, $driver);
        $careIds = $this->actingDailyIds($care, $driver);
        $driverIds = $this->driverDailyIds($driver);
        $this->assertSame($managerIds, $careIds);
        $this->assertSame($managerIds, $driverIds);
        $this->assertContains($today->id, $managerIds);
        $this->assertNotContains($overdue->id, $managerIds);

        $managerCounts = collect($this->staffDailyBoard($driver)['tabs'])->pluck('count', 'key');
        $driverCounts = collect(app(GhOrderBoardService::class)->boardForDriver($driver, GhOrderBoardTab::DAILY_MOVEMENT)['tabs'])->pluck('count', 'key');
        $this->assertSame(count($managerIds), (int) $managerCounts[GhOrderBoardTab::DAILY_MOVEMENT]);
        $this->assertSame(count($driverIds), (int) $driverCounts[GhOrderBoardTab::DAILY_MOVEMENT]);
    }

    public function test_today_reorder_preserves_excluded_canonical_sequence_and_other_drivers(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $other = User::factory()->driver()->create();
        $todayA = $this->pickup($driver, '2026-12-13 09:00:00');
        $overdue = $this->pickup($driver, '2026-12-12 09:00:00');
        $todayB = $this->pickup($driver, '2026-12-13 11:00:00');
        $theirs = $this->pickup($other, '2026-12-13 10:00:00');
        $key = 'z'.$todayA->zone_id;
        $overdueKey = 'z'.$overdue->zone_id;
        $otherKey = 'z'.$theirs->zone_id;

        app(GhOpsGlobalSequenceService::class)->apply($manager, [
            ['group_key' => $key, 'tasks' => [
                ['order_id' => $todayA->id, 'task_type' => 'PICKUP'],
                ['order_id' => $todayB->id, 'task_type' => 'PICKUP'],
            ]],
            ['group_key' => $overdueKey, 'tasks' => [
                ['order_id' => $overdue->id, 'task_type' => 'PICKUP'],
            ]],
            ['group_key' => $otherKey, 'tasks' => [
                ['order_id' => $theirs->id, 'task_type' => 'PICKUP'],
            ]],
        ], 0);

        $before = DB::table('gh_ops_task_positions')->orderBy('position')->get(['order_id', 'task_type', 'position']);
        $overduePos = (int) $before->firstWhere('order_id', $overdue->id)->position;
        $otherPos = (int) $before->firstWhere('order_id', $theirs->id)->position;

        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), [
            'expected_revision' => 1,
            'filter_driver_user_id' => $driver->id,
            'groups' => [[
                'group_key' => $key,
                'tasks' => [
                    ['order_id' => $todayB->id, 'task_type' => 'PICKUP'],
                    ['order_id' => $todayA->id, 'task_type' => 'PICKUP'],
                ],
            ]],
        ])->assertOk();

        $after = DB::table('gh_ops_task_positions')->orderBy('position')->get(['order_id', 'task_type', 'position']);
        $this->assertSame(4, $after->count());
        $this->assertSame($overduePos, (int) $after->firstWhere('order_id', $overdue->id)->position);
        $this->assertSame($otherPos, (int) $after->firstWhere('order_id', $theirs->id)->position);
        $this->assertSame(
            [$todayB->id, $todayA->id, $overdue->id, $theirs->id],
            $after->pluck('order_id')->map(fn ($id) => (int) $id)->all()
        );
        $this->assertContains($overdue->id, app(GhOpsGlobalSequenceService::class)->projectOrderIdsForDriver($driver, GhOpsTaskType::PICKUP));
        $this->assertNotContains($overdue->id, $this->staffDailyIds($driver));

        $this->actingAs($driver)->postJson(route('gh.orders.sequence.apply'), [
            'expected_revision' => 2,
            'filter_driver_user_id' => $other->id,
            'groups' => [[
                'group_key' => $otherKey,
                'tasks' => [['order_id' => $theirs->id, 'task_type' => 'PICKUP']],
            ]],
        ])->assertStatus(422);
    }

    public function test_care_daily_html_and_refresh_omit_overdue_task(): void
    {
        $care = $this->care();
        $driver = User::factory()->driver()->create();
        $today = $this->pickup($driver, '2026-12-13 10:00:00');
        $overdue = $this->pickup($driver, '2026-12-12 10:00:00');

        $this->actingAs($care)
            ->get(route('gh.orders.index', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSee($today->reference, false)
            ->assertDontSee($overdue->reference, false);

        $this->actingAs($care)
            ->get(route('gh.orders.index', ['tab' => 'daily', 'mode' => 'sequence', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSee($today->reference, false)
            ->assertDontSee($overdue->reference, false);
    }

    /** @return list<int> */
    private function staffDailyIds(User $driver): array
    {
        return $this->ids($this->staffDailyBoard($driver));
    }

    /** @return array<string, mixed> */
    private function staffDailyBoard(User $driver): array
    {
        return app(GhOrderBoardService::class)->boardForAdmin([
            'tab' => GhOrderBoardTab::DAILY_MOVEMENT,
            'ops_driver_id' => $driver->id,
        ]);
    }

    /** @return list<int> */
    private function actingDailyIds(User $actor, User $driver): array
    {
        $this->actingAs($actor)
            ->get(route('gh.orders.index', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk();

        return $this->staffDailyIds($driver);
    }

    /** @return list<int> */
    private function driverDailyIds(User $driver): array
    {
        return $this->ids(app(GhOrderBoardService::class)->boardForDriver($driver, GhOrderBoardTab::DAILY_MOVEMENT));
    }

    /** @param  array<string, mixed>  $board */
    private function ids(array $board): array
    {
        return collect($board['groups'])->flatMap(fn ($g) => collect($g['orders'])->pluck('id'))->map(fn ($id) => (int) $id)->all();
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

    private function delivery(User $driver, string $deliveryLocal, string $pickupLocal): GhOrder
    {
        return $this->makeOrder([
            'status' => GhOrderStatus::DELIVERY,
            'pickup_driver_id' => $driver->id,
            'delivery_driver_id' => $driver->id,
            'pickup_starts_at' => $this->utc($pickupLocal),
            'pickup_ends_at' => Carbon::parse($pickupLocal, self::TZ)->addHours(2)->utc(),
            'scheduled_delivery_at' => $this->utc($deliveryLocal),
            'picked_up_at' => $this->utc($pickupLocal),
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
        $start = $overrides['pickup_starts_at'] ?? $this->utc('2026-12-13 10:00:00');
        $end = $overrides['pickup_ends_at'] ?? ($start !== null ? Carbon::parse($start)->addHours(2) : $this->utc('2026-12-13 12:00:00'));

        return GhOrder::factory()->create(array_merge([
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'zone_id' => $zone->id,
            'status' => GhOrderStatus::PICKUP,
            'pickup_starts_at' => $start,
            'pickup_ends_at' => $end,
            'scheduled_delivery_at' => $start !== null ? Carbon::parse($start)->addDay() : null,
        ], $overrides));
    }

    private function utc(string $local): Carbon
    {
        return Carbon::parse($local, self::TZ)->utc();
    }
}
