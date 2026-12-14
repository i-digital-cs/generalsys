<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Services\GeneralHouse\Orders\GhOpsGlobalSequenceService;
use App\Services\GeneralHouse\Orders\GhOrderBoardService;
use App\Support\GeneralHouse\GhOrderBoardTab;
use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Second UAT corrective: Admin Daily SSOT + playing-card groups + impersonation parity.
 */
class Gh09Gh10SecondUatCorrectiveTest extends TestCase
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

    public function test_owner_006_007_008_admin_daily_matches_driver_daily_and_pickup(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create(['sort_order' => 1]);
        // Mirror TEST: 007 earlier clock than 006; 008 between them on schedule.
        $o6 = $this->pickup($driver, $zone, 'GH-ORD-000006', '2026-11-29 10:00:00');
        $o7 = $this->pickup($driver, $zone, 'GH-ORD-000007', '2026-11-29 08:00:00');
        $o8 = $this->pickup($driver, $zone, 'GH-ORD-000008', '2026-11-29 08:30:00');

        app(GhOpsGlobalSequenceService::class)->apply($manager, [[
            'group_key' => 'z'.$zone->id,
            'tasks' => [
                ['order_id' => $o6->id, 'task_type' => 'PICKUP'],
                ['order_id' => $o7->id, 'task_type' => 'PICKUP'],
                ['order_id' => $o8->id, 'task_type' => 'PICKUP'],
            ],
        ]], 0);

        $board = app(GhOrderBoardService::class);
        $adminDaily = $this->flatRefs($board->boardForAdmin(['tab' => 'daily', 'ops_driver_id' => $driver->id]));
        $driverDaily = $this->flatRefs($board->boardForDriver($driver, GhOrderBoardTab::DAILY_MOVEMENT, 1));
        $driverPickup = $this->flatRefs($board->boardForDriver($driver, GhOrderBoardTab::PICKUP, 1));

        $expected = ['GH-ORD-000006', 'GH-ORD-000007', 'GH-ORD-000008'];
        $this->assertSame($expected, $adminDaily);
        $this->assertSame($expected, $driverDaily);
        $this->assertSame($expected, $driverPickup);
        $this->assertSame($adminDaily, $driverDaily);
    }

    public function test_impersonation_and_direct_driver_share_board_projection(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $o6 = $this->pickup($driver, $zone, 'GH-IMP-006', '2026-11-29 10:00:00');
        $o7 = $this->pickup($driver, $zone, 'GH-IMP-007', '2026-11-29 08:00:00');

        app(GhOpsGlobalSequenceService::class)->apply($manager, [[
            'group_key' => 'z'.$zone->id,
            'tasks' => [
                ['order_id' => $o6->id, 'task_type' => 'PICKUP'],
                ['order_id' => $o7->id, 'task_type' => 'PICKUP'],
            ],
        ]], 0);

        $board = app(GhOrderBoardService::class);
        $direct = $this->flatRefs($board->boardForDriver($driver, GhOrderBoardTab::DAILY_MOVEMENT, 1));

        // Manager "View as driver" uses the same boardForDriver($driver) service path.
        $this->assertSame(
            ['GH-IMP-006', 'GH-IMP-007'],
            $direct
        );
        $this->assertSame(
            $direct,
            $this->flatRefs($board->boardForDriver($driver, GhOrderBoardTab::PICKUP, 1))
        );

        $this->actingAs($driver)
            ->get(route('gh.driver.dashboard', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSeeInOrder(['GH-IMP-006', 'GH-IMP-007'], false);

        $this->actingAs($manager)
            ->get(route('gh.orders.index', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSeeInOrder(['GH-IMP-006', 'GH-IMP-007'], false);
    }

    public function test_playing_card_collapsed_keeps_front_card_and_expanded_lists_all(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create(['name_en' => 'Stack Cust']);
        $addr = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
        ]);
        $a = $this->pickupAt($driver, $zone, $customer, $addr, 'GH-PC-001', '2026-11-29 09:00:00');
        $b = $this->pickupAt($driver, $zone, $customer, $addr, 'GH-PC-002', '2026-11-29 10:00:00');
        $c = $this->pickupAt($driver, $zone, $customer, $addr, 'GH-PC-003', '2026-11-29 11:00:00');

        app(GhOpsGlobalSequenceService::class)->apply($manager, [[
            'group_key' => 'z'.$zone->id,
            'tasks' => [
                ['order_id' => $a->id, 'task_type' => 'PICKUP'],
                ['order_id' => $b->id, 'task_type' => 'PICKUP'],
                ['order_id' => $c->id, 'task_type' => 'PICKUP'],
            ],
        ]], 0);

        $html = $this->actingAs($manager)->withSession(['locale' => 'en'])
            ->get(route('gh.orders.index', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSee('data-gh-customer-group', false)
            ->assertSee('data-expanded="false"', false)
            ->assertSee('data-gh-group-front', false)
            ->assertSee('data-gh-group-rest', false)
            ->assertSee(__('gh.board.group_expand'), false)
            ->assertSee('GH-PC-001', false)
            ->assertSee('GH-PC-002', false)
            ->assertSee('GH-PC-003', false)
            ->getContent();

        $this->assertStringContainsString('data-group-count="3"', $html);
        $this->assertStringContainsString('gh-customer-group__peek', $html);
        $this->assertStringContainsString('gh-customer-group__front', $html);
        // Collapsed must not hide the front order card via display:none on the whole body.
        $this->assertStringNotContainsString('gh-customer-group__rows', $html);
        $this->assertSame(1, substr_count($html, 'data-gh-group-front'));
        $this->assertStringContainsString('data-gh-quick-action', $this->actingAs($driver)
            ->get(route('gh.driver.dashboard', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->getContent());
    }

    public function test_non_consecutive_same_customer_form_one_group(): void
    {
        $cards = [
            ['id' => 1, 'customer_id' => 10, 'customer_name' => 'A', 'sequence' => 1, 'address_line' => 'X'],
            ['id' => 2, 'customer_id' => 20, 'customer_name' => 'B', 'sequence' => 2, 'address_line' => 'Y'],
            ['id' => 3, 'customer_id' => 10, 'customer_name' => 'A', 'sequence' => 3, 'address_line' => 'X'],
        ];
        $units = GhOrderBoardService::customerIdGroupUnits($cards);
        $this->assertCount(2, $units);
        $this->assertSame('group', $units[0]['type']);
        $this->assertSame([1, 3], array_column($units[0]['cards'], 'id'));
        $this->assertSame([1, 3], array_column($units[0]['cards'], 'sequence'));
        $this->assertSame('single', $units[1]['type']);
        $this->assertSame(2, $units[1]['cards'][0]['id']);
    }

    public function test_driver_has_no_admin_edit_on_grouped_cards(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create();
        $addr = GhCustomerAddress::factory()->create(['customer_id' => $customer->id, 'zone_id' => $zone->id]);
        $o = $this->pickupAt($driver, $zone, $customer, $addr, 'GH-ROLE-01', '2026-11-29 09:00:00');
        $o2 = $this->pickupAt($driver, $zone, $customer, $addr, 'GH-ROLE-02', '2026-11-29 10:00:00');

        app(GhOpsGlobalSequenceService::class)->apply($manager, [[
            'group_key' => 'z'.$zone->id,
            'tasks' => [
                ['order_id' => $o->id, 'task_type' => 'PICKUP'],
                ['order_id' => $o2->id, 'task_type' => 'PICKUP'],
            ],
        ]], 0);

        $html = $this->actingAs($driver)
            ->get(route('gh.driver.dashboard', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString(route('gh.orders.edit', $o, false), $html);
        $this->assertStringContainsString('data-gh-customer-group', $html);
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

        return $this->pickupAt($driver, $zone, $c, $a, $ref, $utc);
    }

    private function pickupAt(
        User $driver,
        GhZone $zone,
        GhCustomer $customer,
        GhCustomerAddress $address,
        string $ref,
        string $utc,
    ): GhOrder {
        $start = Carbon::parse($utc, 'UTC');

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
