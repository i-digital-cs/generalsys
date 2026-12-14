<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Models\ValuationAssignment;
use App\Services\GeneralHouse\Orders\GhOpsGlobalSequenceService;
use App\Support\AppModule;
use App\Support\GeneralHouse\GhOpsTaskType;
use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Gh09V2GlobalMixedSequenceTest extends TestCase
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

    public function test_daily_shows_reorder_and_allows_mode_sequence(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $this->actingAs($manager)
            ->get(route('gh.orders.index', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSee(__('gh.board.reorder_orders'), false);

        $this->actingAs($manager)
            ->get(route('gh.orders.index', ['tab' => 'daily', 'mode' => 'sequence', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSee('data-gh-global-mixed', false);
    }

    public function test_owner_example_global_and_filtered_merge(): void
    {
        $manager = User::factory()->manager()->create();
        $ahmed = User::factory()->driver()->create(['name_en' => 'Ahmed']);
        $kareem = User::factory()->driver()->create(['name_en' => 'Kareem']);
        $khaled = User::factory()->driver()->create(['name_en' => 'Khaled']);
        $zone = GhZone::factory()->create();

        // Numbers map to pickup tasks for simplicity (mixed identity still order_id:PICKUP).
        $o = [];
        foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9] as $n) {
            $driver = match (true) {
                in_array($n, [1, 3, 4, 6], true) => $ahmed,
                in_array($n, [7, 8, 9], true) => $kareem,
                default => $khaled,
            };
            $o[$n] = $this->pickup($driver, $zone, $n);
        }

        $key = 'z'.$zone->id;
        $svc = app(GhOpsGlobalSequenceService::class);

        // Seed global: 6,4,5,2,9,3,1,7,8
        $seedOrder = [6, 4, 5, 2, 9, 3, 1, 7, 8];
        $groups = [[
            'group_key' => $key,
            'tasks' => array_map(fn ($n) => [
                'order_id' => $o[$n]->id,
                'task_type' => GhOpsTaskType::PICKUP,
            ], $seedOrder),
        ]];
        $svc->apply($manager, $groups, 0, null);

        $flat = $svc->flatTaskKeys();
        $this->assertSame(
            array_map(fn ($n) => GhOpsTaskType::key((int) $o[$n]->id, GhOpsTaskType::PICKUP), $seedOrder),
            $flat
        );

        $this->assertSame(
            [$o[9]->id, $o[7]->id, $o[8]->id],
            $svc->projectOrderIdsForDriver($kareem, GhOpsTaskType::PICKUP)
        );
        $this->assertSame(
            [$o[6]->id, $o[4]->id, $o[3]->id, $o[1]->id],
            $svc->projectOrderIdsForDriver($ahmed, GhOpsTaskType::PICKUP)
        );
        $this->assertSame(
            [$o[5]->id, $o[2]->id],
            $svc->projectOrderIdsForDriver($khaled, GhOpsTaskType::PICKUP)
        );

        // Ahmed filter: 1,6,4,3 → global 1,6,5,2,9,4,3,7,8
        $ahmedNew = [1, 6, 4, 3];
        $svc->apply($manager, [[
            'group_key' => $key,
            'tasks' => array_map(fn ($n) => [
                'order_id' => $o[$n]->id,
                'task_type' => GhOpsTaskType::PICKUP,
            ], $ahmedNew),
        ]], 1, (int) $ahmed->id);

        $expected = [1, 6, 5, 2, 9, 4, 3, 7, 8];
        $this->assertSame(
            array_map(fn ($n) => GhOpsTaskType::key((int) $o[$n]->id, GhOpsTaskType::PICKUP), $expected),
            $svc->flatTaskKeys()
        );
        $this->assertSame(
            [$o[9]->id, $o[7]->id, $o[8]->id],
            $svc->projectOrderIdsForDriver($kareem, GhOpsTaskType::PICKUP)
        );
        $this->assertSame(
            [$o[5]->id, $o[2]->id],
            $svc->projectOrderIdsForDriver($khaled, GhOpsTaskType::PICKUP)
        );
    }

    public function test_mixed_pickup_and_delivery_identity(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $pickup = $this->pickup($driver, $zone, 1);
        $delivery = $this->delivery($driver, $zone, 2);
        $key = 'z'.$zone->id;

        app(GhOpsGlobalSequenceService::class)->apply($manager, [[
            'group_key' => $key,
            'tasks' => [
                ['order_id' => $delivery->id, 'task_type' => GhOpsTaskType::DELIVERY],
                ['order_id' => $pickup->id, 'task_type' => GhOpsTaskType::PICKUP],
            ],
        ]], 0);

        $mixed = app(GhOpsGlobalSequenceService::class)->projectMixedForDriver($driver);
        $this->assertCount(2, $mixed);
        $this->assertSame(GhOpsTaskType::DELIVERY, $mixed[0]['task_type']);
        $this->assertSame((int) $delivery->id, (int) $mixed[0]['order']->id);
        $this->assertSame(GhOpsTaskType::PICKUP, $mixed[1]['task_type']);
    }

    public function test_care_and_driver_may_mutate_own_eligible_tasks(): void
    {
        $care = User::factory()->customerCare()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $order = $this->pickup($driver, $zone, 1);
        $payload = [
            'expected_revision' => 0,
            'groups' => [[
                'group_key' => 'z'.$zone->id,
                'tasks' => [['order_id' => $order->id, 'task_type' => 'PICKUP']],
            ]],
        ];
        ValuationAssignment::query()->create(['user_id' => $care->id, 'module' => AppModule::SERVICE]);
        $this->actingAs($care->fresh())->postJson(route('gh.orders.sequence.apply'), $payload)->assertOk();
        $payload['expected_revision'] = 1;
        $this->actingAs($driver)->postJson(route('gh.orders.sequence.apply'), $payload)->assertOk();
    }

    public function test_stale_revision_conflict_and_undo(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $a = $this->pickup($driver, $zone, 1);
        $b = $this->pickup($driver, $zone, 2);
        $key = 'z'.$zone->id;
        $svc = app(GhOpsGlobalSequenceService::class);

        $svc->apply($manager, [[
            'group_key' => $key,
            'tasks' => [
                ['order_id' => $b->id, 'task_type' => 'PICKUP'],
                ['order_id' => $a->id, 'task_type' => 'PICKUP'],
            ],
        ]], 0);

        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), [
            'expected_revision' => 0,
            'groups' => [[
                'group_key' => $key,
                'tasks' => [
                    ['order_id' => $a->id, 'task_type' => 'PICKUP'],
                    ['order_id' => $b->id, 'task_type' => 'PICKUP'],
                ],
            ]],
        ])->assertStatus(409);

        $this->actingAs($manager)->postJson(route('gh.orders.sequence.undo'), [
            'expected_revision' => 1,
        ])->assertOk();

        $this->assertSame(
            [$a->id, $b->id],
            $svc->projectOrderIdsForDriver($driver, GhOpsTaskType::PICKUP)
        );
    }

    public function test_pickup_tab_sequence_redirects_to_daily(): void
    {
        $manager = User::factory()->manager()->create();
        $response = $this->actingAs($manager)
            ->get(route('gh.orders.index', ['tab' => 'pickup', 'mode' => 'sequence']));
        $response->assertRedirect();
        $this->assertStringContainsString('tab=pickup', $response->headers->get('Location'));
        $this->assertStringNotContainsString('mode=sequence', (string) $response->headers->get('Location'));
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
