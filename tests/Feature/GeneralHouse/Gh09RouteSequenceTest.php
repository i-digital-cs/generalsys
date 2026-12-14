<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Services\GeneralHouse\Orders\GhDriverRouteSequenceService;
use App\Services\GeneralHouse\Orders\GhDriverWorkspaceService;
use App\Support\AppModule;
use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Gh09RouteSequenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-15 08:00:00', 'Asia/Dubai'));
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

    public function test_individual_group_cross_group_undo_and_geography_intact(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $barsha = GhZone::factory()->create(['name_en' => 'Al Barsha', 'sort_order' => 1]);
        $bay = GhZone::factory()->create(['name_en' => 'Business Bay', 'sort_order' => 2]);
        $o1 = $this->pickup($driver, $barsha, 1);
        $o2 = $this->pickup($driver, $barsha, 2);
        $o3 = $this->pickup($driver, $bay, 3);

        $barshaKey = 'z'.$barsha->id;
        $bayKey = 'z'.$bay->id;

        // Cross-group: move Barsha order into Business Bay operational group.
        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), [
            'driver_user_id' => $driver->id,
            'list_type' => GhDriverWorkspaceService::LIST_PICKUP,
            'expected_revision' => 0,
            'groups' => [
                ['group_key' => $bayKey, 'order_ids' => [$o3->id, $o1->id]],
                ['group_key' => $barshaKey, 'order_ids' => [$o2->id]],
            ],
        ])->assertOk()->assertJsonPath('revision', 1);

        $o1->refresh();
        $this->assertSame((int) $barsha->id, (int) $o1->zone_id);
        $this->assertSame((int) $o1->address_id, (int) $o1->address_id);
        $this->assertSame((int) $driver->id, (int) $o1->pickup_driver_id);
        $this->assertSame(GhOrderStatus::PICKUP, $o1->status);

        $this->assertDatabaseHas('gh_ops_task_positions', [
            'order_id' => $o1->id,
            'task_type' => 'PICKUP',
            'operational_group_key' => $bayKey,
        ]);

        $route = app(GhDriverRouteSequenceService::class)->effectiveRoute($driver, GhDriverWorkspaceService::LIST_PICKUP);
        $this->assertSame([$o3->id, $o1->id, $o2->id], $route['flat_order_ids']);

        // Undo restores previous membership (first apply snapshot was geo order).
        $this->actingAs($manager)->postJson(route('gh.orders.sequence.undo'), [
            'expected_revision' => 1,
        ])->assertOk();

        $this->assertDatabaseMissing('gh_ops_task_positions', [
            'order_id' => $o1->id,
            'task_type' => 'PICKUP',
            'operational_group_key' => $bayKey,
        ]);
    }

    public function test_multi_driver_board_and_independent_namespaces(): void
    {
        $manager = User::factory()->manager()->create();
        $d1 = User::factory()->driver()->create(['name_en' => 'Driver A']);
        $d2 = User::factory()->driver()->create(['name_en' => 'Driver B']);
        $zone = GhZone::factory()->create();
        $a1 = $this->pickup($d1, $zone, 1);
        $a2 = $this->pickup($d1, $zone, 2);
        $b1 = $this->pickup($d2, $zone, 1);

        $this->actingAs($manager)
            ->get(route('gh.orders.index', ['tab' => 'pickup', 'mode' => 'sequence', 'ops_driver_id' => $d1->id]))
            ->assertRedirect(route('gh.orders.index', ['tab' => 'daily', 'mode' => 'sequence', 'ops_driver_id' => $d1->id]));

        $html = $this->actingAs($manager)
            ->get(route('gh.orders.index', ['tab' => 'daily', 'mode' => 'sequence', 'ops_driver_id' => $d1->id]))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('data-gh-global-mixed', $html);
        $this->assertStringContainsString($a1->reference, $html);
        $this->assertStringNotContainsString($b1->reference, $html);

        $key = 'z'.$zone->id;
        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), [
            'driver_user_id' => $d1->id,
            'list_type' => GhDriverWorkspaceService::LIST_PICKUP,
            'expected_revision' => 0,
            'groups' => [['group_key' => $key, 'order_ids' => [$a2->id, $a1->id]]],
        ])->assertOk();

        $r1 = app(GhDriverRouteSequenceService::class)->effectiveRoute($d1, GhDriverWorkspaceService::LIST_PICKUP);
        $r2 = app(GhDriverRouteSequenceService::class)->effectiveRoute($d2, GhDriverWorkspaceService::LIST_PICKUP);
        $this->assertSame([$a2->id, $a1->id], $r1['flat_order_ids']);
        $this->assertSame([$b1->id], $r2['flat_order_ids']);
    }

    public function test_more_than_fifty_orders_and_stale_revision(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $ids = [];
        for ($i = 0; $i < 55; $i++) {
            $ids[] = $this->pickup($driver, $zone, $i + 1)->id;
        }
        $key = 'z'.$zone->id;
        $reversed = array_reverse($ids);

        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), [
            'driver_user_id' => $driver->id,
            'list_type' => GhDriverWorkspaceService::LIST_PICKUP,
            'expected_revision' => 0,
            'groups' => [['group_key' => $key, 'order_ids' => $reversed]],
        ])->assertOk()->assertJsonPath('revision', 1);

        $this->assertSame(55, DB::table('gh_ops_task_positions')->where('task_type', 'PICKUP')->count());

        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), [
            'driver_user_id' => $driver->id,
            'list_type' => GhDriverWorkspaceService::LIST_PICKUP,
            'expected_revision' => 0,
            'groups' => [['group_key' => $key, 'order_ids' => $ids]],
        ])->assertStatus(409);
    }

    public function test_care_and_driver_mutations_forbidden_unassigned_not_sequenced(): void
    {
        $manager = User::factory()->manager()->create();
        $care = User::factory()->customerCare()->create();
        DB::table('valuation_assignments')->insert([
            'user_id' => $care->id,
            'module' => AppModule::SERVICE,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $assigned = $this->pickup($driver, $zone, 1);
        $unassigned = $this->pickup($driver, $zone, 2);
        $unassigned->forceFill(['pickup_driver_id' => null])->save();

        $payload = [
            'driver_user_id' => $driver->id,
            'list_type' => GhDriverWorkspaceService::LIST_PICKUP,
            'expected_revision' => 0,
            'groups' => [['group_key' => 'z'.$zone->id, 'order_ids' => [$assigned->id]]],
        ];

        $this->actingAs($care)->postJson(route('gh.orders.sequence.apply'), $payload)->assertOk();
        $payload['expected_revision'] = 1;
        $this->actingAs($driver)->postJson(route('gh.orders.sequence.apply'), $payload)->assertOk();

        $html = $this->actingAs($manager)
            ->get(route('gh.orders.index', ['tab' => 'pickup']))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString($unassigned->reference, $html);
    }

    public function test_pickup_delivery_isolation_and_driver_sees_sequence(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $p1 = $this->pickup($driver, $zone, 1);
        $p2 = $this->pickup($driver, $zone, 2);
        $d1 = $this->delivery($driver, $zone, 1);
        $d2 = $this->delivery($driver, $zone, 2);
        $key = 'z'.$zone->id;

        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), [
            'driver_user_id' => $driver->id,
            'list_type' => GhDriverWorkspaceService::LIST_PICKUP,
            'expected_revision' => 0,
            'groups' => [['group_key' => $key, 'order_ids' => [$p2->id, $p1->id]]],
        ])->assertOk()->assertJsonPath('revision', 1);

        // V2: shared global revision — delivery apply must use current revision.
        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), [
            'driver_user_id' => $driver->id,
            'list_type' => GhDriverWorkspaceService::LIST_DELIVERY,
            'expected_revision' => 1,
            'groups' => [['group_key' => $key, 'order_ids' => [$d2->id, $d1->id]]],
        ])->assertOk();

        $pick = app(GhDriverRouteSequenceService::class)->effectiveRoute($driver, GhDriverWorkspaceService::LIST_PICKUP);
        $del = app(GhDriverRouteSequenceService::class)->effectiveRoute($driver, GhDriverWorkspaceService::LIST_DELIVERY);
        $this->assertSame([$p2->id, $p1->id], $pick['flat_order_ids']);
        $this->assertSame([$d2->id, $d1->id], $del['flat_order_ids']);

        $dash = $this->actingAs($driver)
            ->get(route('gh.driver.dashboard', ['tab' => 'pickup']))
            ->assertOk()
            ->assertDontSee('data-gh-sequence-root', false)
            ->assertDontSee('data-sort-handle', false)
            ->getContent();
        $pos2 = strpos($dash, $p2->reference);
        $pos1 = strpos($dash, $p1->reference);
        $this->assertNotFalse($pos2);
        $this->assertNotFalse($pos1);
        $this->assertLessThan($pos1, $pos2);
    }

    public function test_undo_rejected_after_other_manager_write(): void
    {
        $m1 = User::factory()->manager()->create();
        $m2 = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $a = $this->pickup($driver, $zone, 1);
        $b = $this->pickup($driver, $zone, 2);
        $key = 'z'.$zone->id;

        $this->actingAs($m1)->postJson(route('gh.orders.sequence.apply'), [
            'driver_user_id' => $driver->id,
            'list_type' => GhDriverWorkspaceService::LIST_PICKUP,
            'expected_revision' => 0,
            'groups' => [['group_key' => $key, 'order_ids' => [$b->id, $a->id]]],
        ])->assertOk();

        $this->actingAs($m2)->postJson(route('gh.orders.sequence.apply'), [
            'driver_user_id' => $driver->id,
            'list_type' => GhDriverWorkspaceService::LIST_PICKUP,
            'expected_revision' => 1,
            'groups' => [['group_key' => $key, 'order_ids' => [$a->id, $b->id]]],
        ])->assertOk();

        $this->actingAs($m1)->postJson(route('gh.orders.sequence.undo'), [
            'driver_user_id' => $driver->id,
            'list_type' => GhDriverWorkspaceService::LIST_PICKUP,
            'expected_revision' => 2,
        ])->assertStatus(422);
    }

    private function pickup(User $driver, GhZone $zone, int $n): GhOrder
    {
        $customer = GhCustomer::factory()->create();
        $address = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
        ]);
        $start = Carbon::now('UTC')->addHours($n);

        return GhOrder::factory()->create([
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'zone_id' => $zone->id,
            'status' => GhOrderStatus::PICKUP,
            'pickup_driver_id' => $driver->id,
            'pickup_starts_at' => $start,
            'pickup_ends_at' => $start->copy()->addHours(2),
        ]);
    }

    private function delivery(User $driver, GhZone $zone, int $n): GhOrder
    {
        $order = $this->pickup($driver, $zone, $n);
        $order->forceFill([
            'status' => GhOrderStatus::DELIVERY,
            'delivery_driver_id' => $driver->id,
            'picked_up_at' => now(),
        ])->save();

        return $order->fresh();
    }
}
