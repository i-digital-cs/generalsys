<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Services\GeneralHouse\Orders\GhOpsGlobalSequenceService;
use App\Services\GeneralHouse\Orders\GhOrderBoardService;
use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Gh10NonConsecutiveCustomerGroupingTest extends TestCase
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

    public function test_non_consecutive_same_customer_forms_one_group_preserving_sequences(): void
    {
        $cards = [
            ['id' => 6, 'customer_id' => 10, 'customer_name' => 'A', 'sequence' => 1, 'address_line' => 'Addr A1'],
            ['id' => 7, 'customer_id' => 20, 'customer_name' => 'B', 'sequence' => 2, 'address_line' => 'Addr B'],
            ['id' => 8, 'customer_id' => 10, 'customer_name' => 'A', 'sequence' => 3, 'address_line' => 'Addr A2'],
        ];

        $units = GhOrderBoardService::customerIdGroupUnits($cards);

        $this->assertCount(2, $units);
        $this->assertSame('group', $units[0]['type']);
        $this->assertSame(10, $units[0]['customer_id']);
        $this->assertSame([6, 8], array_column($units[0]['cards'], 'id'));
        $this->assertSame([1, 3], array_column($units[0]['cards'], 'sequence'));
        $this->assertSame('single', $units[1]['type']);
        $this->assertSame(7, $units[1]['cards'][0]['id']);
        $this->assertSame(2, $units[1]['cards'][0]['sequence']);
    }

    public function test_grouping_does_not_write_sequence_tables_and_admin_driver_render(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $custA = GhCustomer::factory()->create(['name_en' => 'Customer A']);
        $custB = GhCustomer::factory()->create(['name_en' => 'Customer B']);
        $addrA1 = GhCustomerAddress::factory()->create(['customer_id' => $custA->id, 'zone_id' => $zone->id]);
        $addrB = GhCustomerAddress::factory()->create(['customer_id' => $custB->id, 'zone_id' => $zone->id]);
        $addrA2 = GhCustomerAddress::factory()->create(['customer_id' => $custA->id, 'zone_id' => $zone->id]);

        $o6 = $this->mk($driver, $zone, $custA, $addrA1, 'GH-ORD-000006', '2026-11-29 10:00:00');
        $o7 = $this->mk($driver, $zone, $custB, $addrB, 'GH-ORD-000007', '2026-11-29 08:00:00');
        $o8 = $this->mk($driver, $zone, $custA, $addrA2, 'GH-ORD-000008', '2026-11-29 08:30:00');

        app(GhOpsGlobalSequenceService::class)->apply($manager, [[
            'group_key' => 'z'.$zone->id,
            'tasks' => [
                ['order_id' => $o6->id, 'task_type' => 'PICKUP'],
                ['order_id' => $o7->id, 'task_type' => 'PICKUP'],
                ['order_id' => $o8->id, 'task_type' => 'PICKUP'],
            ],
        ]], 0);

        $before = DB::table('gh_ops_task_positions')->orderBy('position')->get()->map(fn ($r) => [
            'order_id' => (int) $r->order_id,
            'position' => (int) $r->position,
        ])->all();

        $board = app(GhOrderBoardService::class)->boardForAdmin(['tab' => 'daily', 'ops_driver_id' => $driver->id]);
        $cards = collect($board['groups'])->flatMap(fn ($g) => $g['orders'])->values();
        $this->assertSame([1, 2, 3], $cards->pluck('sequence')->all());
        $this->assertSame(
            ['GH-ORD-000006', 'GH-ORD-000007', 'GH-ORD-000008'],
            $cards->pluck('reference')->all()
        );

        $units = GhOrderBoardService::customerIdGroupUnits($cards->all());
        $this->assertSame('group', $units[0]['type']);
        $this->assertSame([$o6->id, $o8->id], array_column($units[0]['cards'], 'id'));
        $this->assertSame([1, 3], array_column($units[0]['cards'], 'sequence'));
        $this->assertSame('single', $units[1]['type']);

        $adminHtml = $this->actingAs($manager)->withSession(['locale' => 'en'])
            ->get(route('gh.orders.index', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSee('data-gh-customer-group', false)
            ->assertSee('data-expanded="false"', false)
            ->assertSee('data-gh-group-front', false)
            ->assertSee('GH-ORD-000006', false)
            ->assertSee('GH-ORD-000007', false)
            ->assertSee('GH-ORD-000008', false)
            ->getContent();

        $this->assertSame(1, substr_count($adminHtml, 'data-gh-customer-group'));
        $this->assertStringContainsString('data-group-count="2"', $adminHtml);
        // Single B remains a standalone card (no second group wrapper for B).
        $this->assertStringContainsString((string) $addrA1->fullAddressText() ?: 'gh-order-card__cell--address', $adminHtml);

        $driverHtml = $this->actingAs($driver)
            ->get(route('gh.driver.dashboard', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSee('data-gh-customer-group', false)
            ->assertSee('data-gh-quick-action', false)
            ->getContent();
        $this->assertStringNotContainsString(route('gh.orders.edit', $o6, false), $driverHtml);

        $after = DB::table('gh_ops_task_positions')->orderBy('position')->get()->map(fn ($r) => [
            'order_id' => (int) $r->order_id,
            'position' => (int) $r->position,
        ])->all();
        $this->assertSame($before, $after);
    }

    public function test_single_order_customer_is_standalone_without_group_chrome(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create();
        $addr = GhCustomerAddress::factory()->create(['customer_id' => $customer->id, 'zone_id' => $zone->id]);
        $this->mk($driver, $zone, $customer, $addr, 'GH-SOLO-01', '2026-11-29 09:00:00');

        $html = $this->actingAs($manager)
            ->get(route('gh.orders.index', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSee('GH-SOLO-01', false)
            ->getContent();

        $this->assertStringNotContainsString('data-gh-customer-group', $html);
        $this->assertStringNotContainsString('gh-customer-group__peek', $html);
        $this->assertStringContainsString('gh-order-card', $html);
    }

    public function test_identical_names_different_ids_stay_separate(): void
    {
        $cards = [
            ['id' => 1, 'customer_id' => 10, 'customer_name' => 'Same', 'sequence' => 1],
            ['id' => 2, 'customer_id' => 10, 'customer_name' => 'Same', 'sequence' => 2],
            ['id' => 3, 'customer_id' => 11, 'customer_name' => 'Same', 'sequence' => 3],
            ['id' => 4, 'customer_id' => 11, 'customer_name' => 'Same', 'sequence' => 4],
        ];
        $units = GhOrderBoardService::customerIdGroupUnits($cards);
        $this->assertCount(2, $units);
        $this->assertSame(10, $units[0]['customer_id']);
        $this->assertSame(11, $units[1]['customer_id']);
    }

    private function mk(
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
