<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Services\GeneralHouse\Orders\GhDriverWorkspaceService;
use App\Services\GeneralHouse\Orders\GhOpsGlobalSequenceService;
use App\Support\GeneralHouse\GhOpsTaskType;
use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * GH-09 V2: Manager, Customer Care, and assigned drivers may sequence eligible tasks.
 */
class OrderSequencePermissionsTest extends TestCase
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

    public function test_driver_may_reorder_own_tasks_on_daily_sequence(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $first = $this->makePickup($driver, 1);
        $second = $this->makePickup($driver, 2);
        $key = 'z'.$first->zone_id;

        $this->actingAs($manager)
            ->postJson(route('gh.orders.sequence.apply'), [
                'expected_revision' => 0,
                'groups' => [[
                    'group_key' => $key,
                    'tasks' => [
                        ['order_id' => $second->id, 'task_type' => 'PICKUP'],
                        ['order_id' => $first->id, 'task_type' => 'PICKUP'],
                    ],
                ]],
            ])
            ->assertOk();

        $before = app(GhDriverWorkspaceService::class)
            ->dashboard($driver)['actionable_pickups']->pluck('id')->all();
        $this->assertSame([$second->id, $first->id], $before);

        $this->actingAs($driver)
            ->get(route('gh.driver.dashboard', ['tab' => 'pickup']))
            ->assertOk()
            ->assertDontSee('data-gh-sortable', false)
            ->assertDontSee('data-sort-handle', false)
            ->assertDontSee(__('gh.driver.sort_hint'), false);

        $this->actingAs($driver)
            ->postJson(route('gh.orders.sequence.apply'), [
                'expected_revision' => 1,
                'groups' => [[
                    'group_key' => $key,
                    'tasks' => [
                        ['order_id' => $first->id, 'task_type' => 'PICKUP'],
                        ['order_id' => $second->id, 'task_type' => 'PICKUP'],
                    ],
                ]],
            ])
            ->assertOk();

        $after = app(GhDriverWorkspaceService::class)
            ->dashboard($driver)['actionable_pickups']->pluck('id')->all();
        $this->assertSame([$first->id, $second->id], $after);
        $this->assertSame(
            [$first->id, $second->id],
            app(GhOpsGlobalSequenceService::class)->projectOrderIdsForDriver($driver, GhOpsTaskType::PICKUP)
        );
        $this->assertSame([$first->id, $second->id], $after);
    }

    public function test_admin_board_sortable_en_ar_and_assignment_isolation(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $other = User::factory()->driver()->create();
        $mine = $this->makePickup($driver, 1);
        $theirs = $this->makePickup($other, 1);

        $en = $this->actingAs($manager)->withSession(['locale' => 'en'])
            ->get(route('gh.orders.index', ['tab' => 'daily', 'mode' => 'sequence', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSee('data-gh-sequence-root', false)
            ->assertSee('data-gh-sortable', false)
            ->assertSee('data-apply-url="'.e(route('gh.orders.sequence.apply')).'"', false)
            ->assertSee(__('gh.board.sequence_mode_hint_v2', [], 'en'))
            ->assertSee($mine->reference, false)
            ->assertDontSee($theirs->reference, false);

        $ar = $this->actingAs($manager)->withSession(['locale' => 'ar'])
            ->get(route('gh.orders.index', ['tab' => 'daily', 'mode' => 'sequence', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee(__('gh.board.sequence_mode_hint_v2', [], 'ar'));

        $this->assertNotSame('', $en->getContent());
        $this->assertNotSame('', $ar->getContent());

        $normal = $this->actingAs($manager)
            ->get(route('gh.orders.index', ['tab' => 'daily', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString('data-gh-sequence-root', $normal);
        $this->assertStringNotContainsString('data-gh-sortable', $normal);
    }

    public function test_driver_pickup_confirmation_still_works(): void
    {
        $driver = User::factory()->driver()->create();
        $order = $this->makePickup($driver, 1);

        $this->actingAs($driver)
            ->post(route('gh.orders.confirm-pickup', $order), ['notes' => 'ok'])
            ->assertRedirect(route('gh.driver.dashboard', ['tab' => 'pickup']));

        $this->assertSame(GhOrderStatus::WORKING, $order->fresh()->status);
    }

    private function makePickup(User $driver, int $hoursFromNow): GhOrder
    {
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create();
        $address = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
        ]);
        $start = Carbon::now('UTC')->addHours($hoursFromNow);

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
}
