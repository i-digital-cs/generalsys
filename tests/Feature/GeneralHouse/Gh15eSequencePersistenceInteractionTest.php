<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhOpsTaskAcceptance;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Models\ValuationAssignment;
use App\Services\GeneralHouse\Orders\GhOpsGlobalSequenceService;
use App\Support\AppModule;
use App\Support\GeneralHouse\GhAcceptRole;
use App\Support\GeneralHouse\GhOpsArrangementStatus;
use App\Support\GeneralHouse\GhOpsTaskType;
use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Gh15eSequencePersistenceInteractionTest extends TestCase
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

    public function test_one_pending_task_place_dispatches_valid_apply_and_persists(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $pending = $this->pickup($driver, '2026-12-14 10:00:00');
        $this->markPending($pending, $manager);

        $html = $this->sequenceHtml($manager, $driver);
        $this->assertStringContainsString('data-pending-place', $html);
        $this->assertStringContainsString('data-gh-sequence-drop', $html);
        $this->assertStringContainsString('data-sort-down', $html);
        $this->assertGreaterThan(0, $this->interact($html, 'collect')['drop_targets']);

        $before = DB::table('gh_ops_task_positions')->orderBy('position')->get();
        $failed = $this->interact($html, 'place-first', 'fail');
        $this->assertCount(1, $failed['requests']);
        $this->assertSame(1, $failed['pending_styled']);
        $this->assertStringContainsString('save failed', $failed['status']);

        $interaction = $this->interact($html, 'pending-move-down');
        $this->assertCount(1, $interaction['requests']);
        $payload = $interaction['requests'][0]['body'];
        $this->assertSame(route('gh.orders.sequence.apply'), $interaction['requests'][0]['url']);
        $this->assertNotEmpty($payload['groups']);
        $this->assertSame($pending->id, $payload['groups'][0]['tasks'][0]['order_id']);
        $this->assertContains(GhOpsTaskType::key((int) $pending->id, GhOpsTaskType::PICKUP), $payload['arranged_pending_keys']);
        $this->assertSame(0, $interaction['pending_styled']);

        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), $payload)->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertSame(GhOpsArrangementStatus::SEQUENCED, GhOpsTaskAcceptance::query()->where('order_id', $pending->id)->value('arrangement_status'));
        $refresh = $this->sequenceHtml($manager, $driver);
        $this->assertStringNotContainsString('data-gh-pending-tray', $refresh);
        $this->assertStringContainsString('data-order-id="'.$pending->id.'"', $refresh);
        $this->assertNotSame($before->toJson(), DB::table('gh_ops_task_positions')->orderBy('position')->get()->toJson());
    }

    public function test_multiple_pending_tasks_can_be_arranged_incrementally(): void
    {
        $manager = User::factory()->manager()->create();
        $care = $this->care();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $first = $this->pickupOnZone($driver, $zone, '2026-12-14 10:00:00');
        $second = $this->pickupOnZone($driver, $zone, '2026-12-14 11:00:00');
        $this->markPending($first, $manager);
        $this->markPending($second, $manager);

        $firstPlace = $this->interact($this->sequenceHtml($care, $driver), 'place-first');
        $this->assertNotEmpty($firstPlace['requests']);
        $placedId = (int) $firstPlace['requests'][0]['body']['groups'][0]['tasks'][0]['order_id'];
        $remainingId = $placedId === (int) $first->id ? (int) $second->id : (int) $first->id;
        $this->actingAs($care)->postJson(route('gh.orders.sequence.apply'), $firstPlace['requests'][0]['body'])->assertOk();
        $this->assertSame(GhOpsArrangementStatus::SEQUENCED, GhOpsTaskAcceptance::query()->where('order_id', $placedId)->value('arrangement_status'));
        $this->assertSame(GhOpsArrangementStatus::PENDING, GhOpsTaskAcceptance::query()->where('order_id', $remainingId)->value('arrangement_status'));

        $secondPlace = $this->interact($this->sequenceHtml($care, $driver), 'place-first');
        $this->actingAs($care)->postJson(route('gh.orders.sequence.apply'), $secondPlace['requests'][0]['body'])->assertOk();
        $this->assertSame(GhOpsArrangementStatus::SEQUENCED, GhOpsTaskAcceptance::query()->where('order_id', $second->id)->value('arrangement_status'));
    }

    public function test_mixed_pending_and_arranged_plus_drag_and_roles(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $arranged = $this->pickup($driver, '2026-12-14 09:00:00');
        $pending = $this->pickup($driver, '2026-12-14 10:00:00');
        $this->markPending($pending, $manager);

        $driverHtml = $this->actingAs($driver)
            ->get(route('gh.driver.dashboard', ['tab' => 'daily', 'mode' => 'sequence']))
            ->assertOk()
            ->getContent();
        $placed = $this->interact($driverHtml, 'drag-pending-into-group');
        $this->assertNotEmpty($placed['requests']);
        $payload = $placed['requests'][0]['body'];
        $ids = collect($payload['groups'])->flatMap(fn ($g) => array_column($g['tasks'], 'order_id'))->all();
        $this->assertContains($arranged->id, $ids);
        $this->assertContains($pending->id, $ids);
        $this->actingAs($driver)->postJson(route('gh.orders.sequence.apply'), $payload)->assertOk();
    }

    public function test_arranged_up_down_and_drag_persist_for_manager_and_reload(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        [$first, $second] = $this->twoPickupsSameZone($driver);
        $html = $this->sequenceHtml($manager, $driver);

        $down = $this->interact($html, 'move-down');
        $this->assertSame([$second->id, $first->id], array_column($down['requests'][0]['body']['groups'][0]['tasks'], 'order_id'));
        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), $down['requests'][0]['body'])->assertOk();

        $refreshHtml = $this->sequenceHtml($manager, $driver);
        $drag = $this->interact($refreshHtml, 'drag-reorder');
        $this->assertSame([$first->id, $second->id], array_column($drag['requests'][0]['body']['groups'][0]['tasks'], 'order_id'));
        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), $drag['requests'][0]['body'])->assertOk();

        $after = $this->interact($this->sequenceHtml($manager, $driver), 'collect');
        $this->assertSame([], $after['requests']);
        $reload = $this->sequenceHtml($manager, $driver);
        $this->assertTrue(strpos($reload, 'data-order-id="'.$first->id.'"') < strpos($reload, 'data-order-id="'.$second->id.'"'));
    }

    public function test_mixed_pickup_delivery_date_filter_failed_save_stale_and_cross_driver(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $other = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $pickup = $this->pickupOnZone($driver, $zone, '2026-12-14 10:00:00');
        $delivery = $this->deliveryOnZone($driver, $zone, '2026-12-14 16:00:00', '2026-12-13 09:00:00');
        $overdue = $this->pickup($driver, '2026-12-13 10:00:00');
        $theirs = $this->pickup($other, '2026-12-14 10:00:00');

        app(GhOpsGlobalSequenceService::class)->apply($manager, [
            ['group_key' => 'z'.$zone->id, 'tasks' => [
                ['order_id' => $pickup->id, 'task_type' => 'PICKUP'],
                ['order_id' => $delivery->id, 'task_type' => 'DELIVERY'],
            ]],
            ['group_key' => 'z'.$overdue->zone_id, 'tasks' => [
                ['order_id' => $overdue->id, 'task_type' => 'PICKUP'],
            ]],
            ['group_key' => 'z'.$theirs->zone_id, 'tasks' => [
                ['order_id' => $theirs->id, 'task_type' => 'PICKUP'],
            ]],
        ], 0);
        $before = DB::table('gh_ops_task_positions')->orderBy('position')->get(['order_id', 'position']);

        $html = $this->sequenceHtml($manager, $driver);
        $this->assertStringNotContainsString($overdue->reference, $html);
        $moved = $this->interact($html, 'move-down');
        $types = collect($moved['requests'][0]['body']['groups'])->flatMap(fn ($g) => array_column($g['tasks'], 'task_type'))->all();
        $this->assertContains('PICKUP', $types);
        $this->assertContains('DELIVERY', $types);
        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), $moved['requests'][0]['body'])->assertOk();
        $after = DB::table('gh_ops_task_positions')->orderBy('position')->get(['order_id', 'position']);
        $this->assertSame((int) $before->firstWhere('order_id', $overdue->id)->position, (int) $after->firstWhere('order_id', $overdue->id)->position);
        $this->assertSame((int) $before->firstWhere('order_id', $theirs->id)->position, (int) $after->firstWhere('order_id', $theirs->id)->position);

        $failed = $this->interact($this->sequenceHtml($manager, $driver), 'move-down', 'fail');
        $this->assertNotEmpty($failed['requests']);
        $this->assertStringContainsString('save failed', $failed['status']);

        $stale = $this->interact($this->sequenceHtml($manager, $driver), 'move-down', 'stale');
        $this->assertNotEmpty($stale['requests']);

        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), $moved['requests'][0]['body'])->assertStatus(409);
        $this->actingAs($driver)->postJson(route('gh.orders.sequence.apply'), [
            'expected_revision' => 2,
            'filter_driver_user_id' => $other->id,
            'groups' => [[
                'group_key' => 'z'.$theirs->zone_id,
                'tasks' => [['order_id' => $theirs->id, 'task_type' => 'PICKUP']],
            ]],
        ])->assertStatus(422);
    }

    public function test_rapid_consecutive_reorder_dispatches_follow_up_save(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $this->twoPickupsSameZone($driver);
        $rapid = $this->interact($this->sequenceHtml($manager, $driver), 'rapid-move-down');
        $this->assertGreaterThanOrEqual(1, count($rapid['requests']));
        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), $rapid['requests'][0]['body'])->assertOk();
    }

    public function test_undo_restore_writes_mysql_safe_sequenced_at(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $order = $this->pickup($driver, '2026-12-14 10:00:00');
        $this->markPending($order, $manager);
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

        $stored = (string) DB::table('gh_ops_task_acceptance')->where('order_id', $order->id)->value('sequenced_at');
        if ($stored !== '') {
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $stored);
        }
        $this->assertSame(GhOpsArrangementStatus::PENDING, GhOpsTaskAcceptance::query()->where('order_id', $order->id)->value('arrangement_status'));
    }

    private function sequenceHtml(User $actor, User $driver): string
    {
        return $this->actingAs($actor)
            ->get(route('gh.orders.index', ['tab' => 'daily', 'mode' => 'sequence', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->getContent();
    }

    /** @return array<string, mixed> */
    private function interact(string $html, string $action, string $responseMode = 'ok'): array
    {
        $path = sys_get_temp_dir().'/gh15e_seq_'.uniqid('', true).'.html';
        file_put_contents($path, $html);
        try {
            $out = [];
            $code = 0;
            $stdout = sys_get_temp_dir().'/gh15e_out_'.uniqid('', true).'.json';
            $stderr = sys_get_temp_dir().'/gh15e_err_'.uniqid('', true).'.txt';
            exec('node '.escapeshellarg(base_path('tests/js/gh15e-sequence-interaction.mjs')).' '.escapeshellarg($path).' '.escapeshellarg($action).' '.escapeshellarg($responseMode).' > '.escapeshellarg($stdout).' 2> '.escapeshellarg($stderr), $out, $code);
            $text = (string) file_get_contents($stdout);
            $err = (string) file_get_contents($stderr);
            @unlink($stdout);
            @unlink($stderr);
            $this->assertSame(0, $code, $err !== '' ? $err : $text);

            return json_decode($text, true, 512, JSON_THROW_ON_ERROR);
        } finally {
            @unlink($path);
        }
    }

    private function markPending(GhOrder $order, User $actor): void
    {
        GhOpsTaskAcceptance::query()->create([
            'order_id' => $order->id,
            'task_type' => GhOpsTaskType::PICKUP,
            'accepted_at' => now(),
            'accepted_by' => $actor->id,
            'accepted_role' => GhAcceptRole::MANAGER,
            'arrangement_status' => GhOpsArrangementStatus::PENDING,
            'driver_visible' => true,
        ]);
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

    /** @return array{0: GhOrder, 1: GhOrder} */
    private function twoPickupsSameZone(User $driver): array
    {
        $zone = GhZone::factory()->create();

        return [
            $this->pickupOnZone($driver, $zone, '2026-12-14 10:00:00'),
            $this->pickupOnZone($driver, $zone, '2026-12-14 11:00:00'),
        ];
    }

    private function pickup(User $driver, string $local): GhOrder
    {
        return $this->makeOrder([
            'pickup_driver_id' => $driver->id,
            'pickup_starts_at' => $this->utc($local),
            'pickup_ends_at' => Carbon::parse($local, self::TZ)->addHours(2)->utc(),
        ]);
    }

    private function pickupOnZone(User $driver, GhZone $zone, string $local): GhOrder
    {
        $customer = GhCustomer::factory()->create();
        $address = GhCustomerAddress::factory()->create(['customer_id' => $customer->id, 'zone_id' => $zone->id]);

        return $this->makeOrder([
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'zone_id' => $zone->id,
            'pickup_driver_id' => $driver->id,
            'pickup_starts_at' => $this->utc($local),
            'pickup_ends_at' => Carbon::parse($local, self::TZ)->addHours(2)->utc(),
        ]);
    }

    private function deliveryOnZone(User $driver, GhZone $zone, string $deliveryLocal, string $pickupLocal): GhOrder
    {
        $customer = GhCustomer::factory()->create();
        $address = GhCustomerAddress::factory()->create(['customer_id' => $customer->id, 'zone_id' => $zone->id]);

        return $this->makeOrder([
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'zone_id' => $zone->id,
            'status' => GhOrderStatus::DELIVERY,
            'pickup_driver_id' => $driver->id,
            'delivery_driver_id' => $driver->id,
            'pickup_starts_at' => $this->utc($pickupLocal),
            'pickup_ends_at' => Carbon::parse($pickupLocal, self::TZ)->addHours(2)->utc(),
            'scheduled_delivery_at' => $this->utc($deliveryLocal),
            'picked_up_at' => $this->utc($pickupLocal),
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function makeOrder(array $overrides = []): GhOrder
    {
        $zoneId = $overrides['zone_id'] ?? null;
        $customerId = $overrides['customer_id'] ?? null;
        $addressId = $overrides['address_id'] ?? null;
        if ($zoneId === null || $customerId === null || $addressId === null) {
            $zone = GhZone::factory()->create();
            $customer = GhCustomer::factory()->create();
            $address = GhCustomerAddress::factory()->create(['customer_id' => $customer->id, 'zone_id' => $zone->id]);
            $zoneId = $zone->id;
            $customerId = $customer->id;
            $addressId = $address->id;
        }
        $start = $overrides['pickup_starts_at'] ?? $this->utc('2026-12-14 10:00:00');

        return GhOrder::factory()->create(array_merge([
            'customer_id' => $customerId,
            'address_id' => $addressId,
            'zone_id' => $zoneId,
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
