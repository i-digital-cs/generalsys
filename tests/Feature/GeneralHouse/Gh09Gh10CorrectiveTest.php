<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Services\GeneralHouse\Orders\GhOpsGlobalSequenceService;
use App\Services\GeneralHouse\Orders\GhOrderBoardService;
use App\Support\GeneralHouse\GhOpsTaskType;
use App\Support\GeneralHouse\GhOrderBoardTab;
use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * GH-09 V2 / GH-10 corrective: driver Daily follows gh_ops SSOT; consecutive customer groups.
 */
class Gh09Gh10CorrectiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-29 12:00:00', 'Asia/Dubai'));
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

    public function test_admin_sequence_006_before_007_on_driver_daily_and_pickup(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create(['sort_order' => 1]);
        $o6 = $this->pickup($driver, $zone, 'GH-ORD-000006', '2026-11-29 10:00:00');
        $o7 = $this->pickup($driver, $zone, 'GH-ORD-000007', '2026-11-29 08:00:00');

        app(GhOpsGlobalSequenceService::class)->apply($manager, [[
            'group_key' => 'z'.$zone->id,
            'tasks' => [
                ['order_id' => $o6->id, 'task_type' => 'PICKUP'],
                ['order_id' => $o7->id, 'task_type' => 'PICKUP'],
            ],
        ]], 0);

        $board = app(GhOrderBoardService::class);
        $pickup = $this->flatRefs($board->boardForDriver($driver, GhOrderBoardTab::PICKUP, 1));
        $daily = $this->flatRefs($board->boardForDriver($driver, GhOrderBoardTab::DAILY_MOVEMENT, 1));

        $this->assertSame(['GH-ORD-000006', 'GH-ORD-000007'], $pickup);
        $this->assertSame(['GH-ORD-000006', 'GH-ORD-000007'], $daily);
        $this->assertSame($pickup, $daily);
    }

    public function test_mixed_pickup_delivery_and_interleaved_zones_preserve_order(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zoneLate = GhZone::factory()->create(['name_en' => 'Late', 'sort_order' => 90]);
        $zoneEarly = GhZone::factory()->create(['name_en' => 'Early', 'sort_order' => 1]);
        $p1 = $this->pickup($driver, $zoneLate, 'GH-MIX-P1', '2026-11-29 09:00:00');
        $d1 = $this->delivery($driver, $zoneEarly, 'GH-MIX-D1', '2026-11-29 11:00:00');
        $p2 = $this->pickup($driver, $zoneLate, 'GH-MIX-P2', '2026-11-29 08:00:00');

        // Persist interleaved flat positions (unique group_key table cannot store Late twice).
        $now = now();
        DB::table('gh_ops_task_positions')->delete();
        DB::table('gh_ops_task_group_positions')->delete();
        DB::table('gh_ops_task_positions')->insert([
            ['order_id' => $p1->id, 'task_type' => 'PICKUP', 'position' => 0, 'operational_group_key' => null, 'created_at' => $now, 'updated_at' => $now],
            ['order_id' => $d1->id, 'task_type' => 'DELIVERY', 'position' => 1, 'operational_group_key' => null, 'created_at' => $now, 'updated_at' => $now],
            ['order_id' => $p2->id, 'task_type' => 'PICKUP', 'position' => 2, 'operational_group_key' => null, 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('gh_ops_task_group_positions')->insert([
            ['group_key' => 'z'.$zoneLate->id, 'position' => 0, 'created_at' => $now, 'updated_at' => $now],
            ['group_key' => 'z'.$zoneEarly->id, 'position' => 1, 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('gh_ops_global_revisions')->where('id', 1)->update(['revision' => 1, 'updated_at' => $now]);

        $daily = app(GhOrderBoardService::class)->boardForDriver($driver, GhOrderBoardTab::DAILY_MOVEMENT, 1);
        $refs = $this->flatRefs($daily);
        $this->assertSame(['GH-MIX-P1', 'GH-MIX-D1', 'GH-MIX-P2'], $refs);

        // Consecutive zone sections: Late, Early, Late — not regrouped into one Late block.
        $keys = array_column($daily['groups'], 'key');
        $this->assertSame(
            ['z'.$zoneLate->id, 'z'.$zoneEarly->id, 'z'.$zoneLate->id],
            $keys
        );
    }

    public function test_filtered_driver_reorder_updates_canonical_and_refresh_stable(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $other = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $a = $this->pickup($driver, $zone, 'GH-FILT-A', '2026-11-29 09:00:00');
        $b = $this->pickup($driver, $zone, 'GH-FILT-B', '2026-11-29 10:00:00');
        $c = $this->pickup($other, $zone, 'GH-FILT-C', '2026-11-29 08:00:00');

        $svc = app(GhOpsGlobalSequenceService::class);
        $svc->apply($manager, [[
            'group_key' => 'z'.$zone->id,
            'tasks' => [
                ['order_id' => $c->id, 'task_type' => 'PICKUP'],
                ['order_id' => $a->id, 'task_type' => 'PICKUP'],
                ['order_id' => $b->id, 'task_type' => 'PICKUP'],
            ],
        ]], 0);

        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), [
            'expected_revision' => 1,
            'filter_driver_user_id' => $driver->id,
            'groups' => [[
                'group_key' => 'z'.$zone->id,
                'tasks' => [
                    ['order_id' => $b->id, 'task_type' => 'PICKUP'],
                    ['order_id' => $a->id, 'task_type' => 'PICKUP'],
                ],
            ]],
        ])->assertOk();

        // Other driver's relative slot preserved at front; filtered merge swaps A/B.
        $this->assertSame([$c->id], $svc->projectOrderIdsForDriver($other, GhOpsTaskType::PICKUP));
        $this->assertSame([$b->id, $a->id], $svc->projectOrderIdsForDriver($driver, GhOpsTaskType::PICKUP));
        $globalPickupIds = [];
        foreach ($svc->flatTaskKeys() as $key) {
            [$oid, $type] = explode(':', $key, 2);
            if ($type === 'PICKUP' && in_array((int) $oid, [$a->id, $b->id, $c->id], true)) {
                $globalPickupIds[] = (int) $oid;
            }
        }
        $this->assertSame([$c->id, $b->id, $a->id], $globalPickupIds);

        $board = app(GhOrderBoardService::class);
        $first = $this->flatRefs($board->boardForDriver($driver, GhOrderBoardTab::DAILY_MOVEMENT, 1));
        $second = $this->flatRefs($board->boardForDriver($driver, GhOrderBoardTab::DAILY_MOVEMENT, 1));
        $this->assertSame(['GH-FILT-B', 'GH-FILT-A'], $first);
        $this->assertSame($first, $second);
    }

    public function test_reassignment_does_not_reset_canonical_priority(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $a = $this->pickup($driver, $zone, 'GH-REASS-A', '2026-11-29 09:00:00');
        $b = $this->pickup($driver, $zone, 'GH-REASS-B', '2026-11-29 10:00:00');

        $svc = app(GhOpsGlobalSequenceService::class);
        $svc->apply($manager, [[
            'group_key' => 'z'.$zone->id,
            'tasks' => [
                ['order_id' => $b->id, 'task_type' => 'PICKUP'],
                ['order_id' => $a->id, 'task_type' => 'PICKUP'],
            ],
        ]], 0);

        $before = DB::table('gh_ops_task_positions')->where('order_id', $b->id)->value('position');
        $b->forceFill(['pickup_driver_id' => $driver->id])->save();
        $after = DB::table('gh_ops_task_positions')->where('order_id', $b->id)->value('position');
        $this->assertSame((int) $before, (int) $after);
        $this->assertSame(
            [$b->id, $a->id],
            $svc->projectOrderIdsForDriver($driver, GhOpsTaskType::PICKUP)
        );
    }

    public function test_customer_id_groups_gather_non_consecutive_and_keep_sequences(): void
    {
        $cards = [
            ['id' => 1, 'customer_id' => 10, 'customer_name' => 'A', 'sequence' => 1, 'address_line' => 'Addr1', 'reference' => 'R1'],
            ['id' => 2, 'customer_id' => 10, 'customer_name' => 'A', 'sequence' => 2, 'address_line' => 'Addr1', 'reference' => 'R2'],
            ['id' => 3, 'customer_id' => 20, 'customer_name' => 'B', 'sequence' => 3, 'address_line' => 'Addr2', 'reference' => 'R3'],
            ['id' => 4, 'customer_id' => 10, 'customer_name' => 'A', 'sequence' => 4, 'address_line' => 'Addr1', 'reference' => 'R4'],
            ['id' => 5, 'customer_id' => 10, 'customer_name' => 'A', 'sequence' => 5, 'address_line' => 'Other', 'reference' => 'R5'],
        ];

        $units = GhOrderBoardService::customerIdGroupUnits($cards);
        $this->assertCount(2, $units);
        $this->assertSame('group', $units[0]['type']);
        $this->assertSame([1, 2, 4, 5], array_column($units[0]['cards'], 'id'));
        $this->assertSame([1, 2, 4, 5], array_column($units[0]['cards'], 'sequence'));
        $this->assertSame('single', $units[1]['type']);
        $this->assertSame(3, $units[1]['cards'][0]['id']);
    }

    public function test_admin_and_driver_daily_render_compact_groups_not_stacks(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create(['name_en' => 'Group Cust']);
        $addr = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
        ]);
        $this->makeDaily($zone, $customer, $driver, 'GH-GRP-01', '09:00', $addr);
        $this->makeDaily($zone, $customer, $driver, 'GH-GRP-02', '10:00', $addr);

        $adminHtml = $this->actingAs($manager)
            ->withSession(['locale' => 'en'])
            ->get(route('gh.orders.index', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSee('data-gh-customer-group', false)
            ->assertDontSee('data-gh-card-stack', false)
            ->assertSee(__('gh.board.group_expand'), false)
            ->getContent();
        $this->assertStringContainsString('data-group-count="2"', $adminHtml);
        $this->assertStringContainsString('data-expanded="false"', $adminHtml);
        $this->assertStringContainsString('data-gh-group-front', $adminHtml);
        $this->assertStringNotContainsString('is-behind', $adminHtml);

        // Seed ops order so driver daily includes both.
        $ids = GhOrder::query()->whereIn('reference', ['GH-GRP-01', 'GH-GRP-02'])->orderBy('reference')->pluck('id');
        app(GhOpsGlobalSequenceService::class)->apply($manager, [[
            'group_key' => 'z'.$zone->id,
            'tasks' => $ids->map(fn ($id) => ['order_id' => (int) $id, 'task_type' => 'PICKUP'])->all(),
        ]], 0);

        $driverHtml = $this->actingAs($driver)
            ->get(route('gh.driver.dashboard', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSee('data-gh-customer-group', false)
            ->assertDontSee('data-gh-card-stack', false)
            ->assertDontSee(route('gh.orders.edit', $ids[0], false), false)
            ->getContent();
        $this->assertStringContainsString('data-gh-quick-action', $driverHtml);
        $this->assertStringContainsString('GH-GRP-01', $driverHtml);
    }

    public function test_driver_cannot_mutate_sequence_and_arabic_group_labels(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create();
        $addr = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
        ]);
        $a = $this->makeDaily($zone, $customer, $driver, 'GH-PERM-01', '09:00', $addr);
        $this->makeDaily($zone, $customer, $driver, 'GH-PERM-02', '10:00', $addr);

        $this->actingAs($driver)->postJson(route('gh.orders.sequence.apply'), [
            'expected_revision' => 0,
            'groups' => [[
                'group_key' => 'z'.$zone->id,
                'tasks' => [['order_id' => $a->id, 'task_type' => 'PICKUP']],
            ]],
        ])->assertStatus(422);

        $this->actingAs($manager)->withSession(['locale' => 'ar'])
            ->get(route('gh.orders.index', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee(__('gh.board.group_expand', [], 'ar'), false);
    }

    /**
     * @param  array<string, mixed>  $board
     * @return list<string>
     */
    private function flatRefs(array $board): array
    {
        return collect($board['groups'])
            ->flatMap(fn ($g) => collect($g['orders'])->pluck('reference'))
            ->values()
            ->all();
    }

    private function pickup(User $driver, GhZone $zone, string $ref, string $utc): GhOrder
    {
        $c = GhCustomer::factory()->create();
        $a = GhCustomerAddress::factory()->create(['customer_id' => $c->id, 'zone_id' => $zone->id]);
        $start = Carbon::parse($utc, 'UTC');

        return GhOrder::factory()->create([
            'reference' => $ref,
            'customer_id' => $c->id,
            'address_id' => $a->id,
            'zone_id' => $zone->id,
            'status' => GhOrderStatus::PICKUP,
            'pickup_driver_id' => $driver->id,
            'pickup_starts_at' => $start,
            'pickup_ends_at' => $start->copy()->addHours(2),
        ]);
    }

    private function delivery(User $driver, GhZone $zone, string $ref, string $utc): GhOrder
    {
        $c = GhCustomer::factory()->create();
        $a = GhCustomerAddress::factory()->create(['customer_id' => $c->id, 'zone_id' => $zone->id]);
        $at = Carbon::parse($utc, 'UTC');

        return GhOrder::factory()->create([
            'reference' => $ref,
            'customer_id' => $c->id,
            'address_id' => $a->id,
            'zone_id' => $zone->id,
            'status' => GhOrderStatus::DELIVERY,
            'pickup_driver_id' => $driver->id,
            'delivery_driver_id' => $driver->id,
            'pickup_starts_at' => $at->copy()->subDay(),
            'pickup_ends_at' => $at->copy()->subDay()->addHours(2),
            'scheduled_delivery_at' => $at,
            'picked_up_at' => $at->copy()->subHours(6),
        ]);
    }

    private function makeDaily(
        GhZone $zone,
        GhCustomer $customer,
        User $driver,
        string $ref,
        string $hm,
        ?GhCustomerAddress $address = null,
    ): GhOrder {
        $address ??= GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
        ]);
        $start = Carbon::parse('2026-11-29 '.$hm.':00', 'Asia/Dubai')->utc();

        return GhOrder::factory()->create([
            'reference' => $ref,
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
