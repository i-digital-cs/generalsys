<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhOpsTaskAcceptance;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Models\ValuationAssignment;
use App\Services\GeneralHouse\Orders\GhDriverWorkspaceService;
use App\Services\GeneralHouse\Orders\GhOrderAcceptanceService;
use App\Services\GeneralHouse\Orders\GhOrderAssignmentService;
use App\Services\GeneralHouse\Orders\GhOrderBoardService;
use App\Support\AppModule;
use App\Support\GeneralHouse\GhAcceptRole;
use App\Support\GeneralHouse\GhOpsArrangementStatus;
use App\Support\GeneralHouse\GhOpsTaskType;
use App\Support\GeneralHouse\GhOrderBoardTab;
use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Gh15aOwnerUatCorrectionsTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Dubai';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.timezone' => 'Africa/Cairo', 'general_house.timezone' => self::TZ]);
        Carbon::setTestNow(Carbon::parse('2026-11-18 09:00:00', self::TZ));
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

    public function test_attention_tab_is_absent_and_obsolete_urls_redirect_to_pickup(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();

        $html = $this->actingAs($manager)
            ->withSession(['locale' => 'en'])
            ->get(route('gh.orders.index', ['tab' => 'pickup']))
            ->assertOk()
            ->assertSee(__('gh.board.tabs.actions'), false)
            ->assertDontSee('Attention', false)
            ->getContent();
        $this->assertStringNotContainsString('tab=attention', $html);

        $tabs = collect(app(GhOrderBoardService::class)->boardForAdmin(['tab' => 'pickup'])['tabs']);
        $this->assertNotContains('attention', $tabs->pluck('key')->all());
        $this->assertFalse($tabs->contains(fn (array $tab) => array_key_exists('attention', $tab)));
        $this->assertContains(GhOrderBoardTab::ACTIONS, $tabs->pluck('key')->all());

        $redirect = $this->actingAs($manager)
            ->get(route('gh.orders.index', ['tab' => 'attention']));
        $redirect->assertRedirect();
        $this->assertStringContainsString('tab=pickup', (string) $redirect->headers->get('Location'));

        $this->actingAs($manager)->get(route('gh.orders.index', ['tab' => 'actions']))->assertOk();
    }

    public function test_pending_visibility_is_unified_for_manager_care_and_driver_accept(): void
    {
        $manager = User::factory()->manager()->create();
        $care = $this->care();
        $driver = User::factory()->driver()->create();
        $other = User::factory()->driver()->create();

        $managerOrder = $this->accept($this->makeAction($driver), $manager);
        $careOrder = $this->accept($this->makeAction($driver), $care);
        $driverOrder = $this->accept($this->makeAction($driver), $driver);

        foreach ([$managerOrder, $careOrder, $driverOrder] as $order) {
            $row = GhOpsTaskAcceptance::query()->where('order_id', $order->id)->firstOrFail();
            $this->assertSame(GhOpsArrangementStatus::PENDING, $row->arrangement_status);
            $this->assertTrue((bool) $row->driver_visible);
        }

        $staffIds = $this->ids(app(GhOrderBoardService::class)->boardForAdmin([
            'tab' => GhOrderBoardTab::DAILY_MOVEMENT,
            'ops_driver_id' => $driver->id,
        ]));
        $driverIds = $this->driverDailyIds($driver);
        $pickupIds = app(GhDriverWorkspaceService::class)->actionablePickupsQuery($driver)->pluck('id')->all();

        foreach ([$managerOrder, $careOrder, $driverOrder] as $order) {
            $this->assertContains($order->id, $staffIds);
            $this->assertContains($order->id, $driverIds);
            $this->assertContains($order->id, $pickupIds);
            $this->actingAs($driver)->get(route('gh.driver.pickup', $order))->assertOk();
            $this->actingAs($other)->get(route('gh.driver.pickup', $order))->assertForbidden();
            $this->actingAs($driver)->post(route('gh.orders.confirm-pickup', $order), ['notes' => 'pending'])
                ->assertSessionHasErrors('order');
        }

        $this->assertSame(
            [$driverOrder->id, $careOrder->id, $managerOrder->id],
            array_slice($driverIds, 0, 3)
        );
        $this->assertNotContains($managerOrder->id, $this->driverDailyIds($other));
    }

    public function test_assigned_driver_can_arrange_staff_accepted_pending_task(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $legacy = $this->makeOrder(['status' => GhOrderStatus::PICKUP, 'pickup_driver_id' => $driver->id]);
        $pending = $this->accept($this->makeAction($driver), $manager);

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
        $this->assertSame((int) $driver->id, (int) $row->sequenced_by);
        $this->actingAs($driver)->post(route('gh.orders.confirm-pickup', $pending), ['notes' => 'ok'])
            ->assertRedirect();
    }

    public function test_existing_hidden_pending_records_remain_visible_to_assigned_driver(): void
    {
        $driver = User::factory()->driver()->create();
        $order = $this->makeOrder(['status' => GhOrderStatus::PICKUP, 'pickup_driver_id' => $driver->id]);
        GhOpsTaskAcceptance::query()->create([
            'order_id' => $order->id,
            'task_type' => GhOpsTaskType::PICKUP,
            'accepted_at' => now(),
            'accepted_by' => User::factory()->manager()->create()->id,
            'accepted_role' => GhAcceptRole::MANAGER,
            'arrangement_status' => GhOpsArrangementStatus::PENDING,
            'driver_visible' => false,
        ]);

        $this->assertTrue(app(GhOrderAcceptanceService::class)->isPendingArrangement($order->fresh()));
        $this->assertContains($order->id, $this->driverDailyIds($driver));
        $this->assertContains(
            $order->id,
            app(GhDriverWorkspaceService::class)->actionablePickupsQuery($driver)->pluck('id')->all()
        );
        $this->actingAs($driver)->get(route('gh.driver.pickup', $order))->assertOk();
        $this->actingAs($driver)->post(route('gh.orders.confirm-pickup', $order), ['notes' => 'pending'])
            ->assertSessionHasErrors('order');
    }

    public function test_sequence_undo_does_not_restore_obsolete_hidden_visibility(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $order = $this->makeOrder(['status' => GhOrderStatus::PICKUP, 'pickup_driver_id' => $driver->id]);
        GhOpsTaskAcceptance::query()->create([
            'order_id' => $order->id,
            'task_type' => GhOpsTaskType::PICKUP,
            'accepted_at' => now(),
            'accepted_by' => $manager->id,
            'accepted_role' => GhAcceptRole::MANAGER,
            'arrangement_status' => GhOpsArrangementStatus::PENDING,
            'driver_visible' => false,
        ]);

        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), [
            'expected_revision' => 0,
            'filter_driver_user_id' => $driver->id,
            'groups' => [[
                'group_key' => 'z'.$order->zone_id,
                'tasks' => [['order_id' => $order->id, 'task_type' => 'PICKUP']],
            ]],
            'arranged_pending_keys' => [GhOpsTaskType::key((int) $order->id, GhOpsTaskType::PICKUP)],
        ])->assertOk();

        $this->actingAs($manager)->postJson(route('gh.orders.sequence.undo'), [
            'expected_revision' => 1,
        ])->assertOk();

        $row = GhOpsTaskAcceptance::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertSame(GhOpsArrangementStatus::PENDING, $row->arrangement_status);
        $this->assertTrue((bool) $row->driver_visible);
        $this->assertContains($order->id, $this->driverDailyIds($driver));
        $this->actingAs($driver)->get(route('gh.driver.pickup', $order))->assertOk();
    }

    public function test_reassigned_pending_is_visible_to_new_driver_only(): void
    {
        $manager = User::factory()->manager()->create();
        $first = User::factory()->driver()->create();
        $second = User::factory()->driver()->create();
        $order = $this->accept($this->makeAction($first), $manager);

        app(GhOrderAssignmentService::class)->assignPickup($order->fresh(), $second->id, $manager);
        $row = GhOpsTaskAcceptance::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertSame(GhOpsArrangementStatus::PENDING, $row->arrangement_status);
        $this->assertSame(GhAcceptRole::MANAGER, $row->accepted_role);

        $this->assertNotContains($order->id, $this->driverDailyIds($first));
        $this->assertContains($order->id, $this->driverDailyIds($second));
        $this->actingAs($first)->get(route('gh.driver.pickup', $order))->assertForbidden();
        $this->actingAs($second)->get(route('gh.driver.pickup', $order))->assertOk();
        $this->actingAs($first)->postJson(route('gh.orders.sequence.apply'), [
            'expected_revision' => 0,
            'filter_driver_user_id' => $first->id,
            'groups' => [[
                'group_key' => 'z'.$order->zone_id,
                'tasks' => [['order_id' => $order->id, 'task_type' => 'PICKUP']],
            ]],
            'arranged_pending_keys' => [GhOpsTaskType::key((int) $order->id, GhOpsTaskType::PICKUP)],
        ])->assertStatus(422);
    }

    private function accept(GhOrder $order, User $actor): GhOrder
    {
        return app(GhOrderAcceptanceService::class)->accept($order, $actor);
    }

    /** @return list<int> */
    private function driverDailyIds(User $driver): array
    {
        return collect(app(GhOrderBoardService::class)->boardForDriver($driver, GhOrderBoardTab::DAILY_MOVEMENT)['groups'])
            ->flatMap(fn ($g) => collect($g['orders'])->pluck('id'))
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** @param  array<string, mixed>  $board */
    private function ids(array $board): array
    {
        return collect($board['groups'])->flatMap(fn ($g) => collect($g['orders'])->pluck('id'))->all();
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
}
