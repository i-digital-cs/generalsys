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

class Gh15dSequenceSaveContractTest extends TestCase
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

    public function test_javascript_payload_builder_contract(): void
    {
        $out = $this->runNode(base_path('tests/js/gh15d-sequence-payload.test.mjs'));
        $this->assertStringContainsString('ok', $out);
    }

    public function test_pending_only_rendered_board_reproduces_empty_groups_and_is_blocked(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $pending = $this->pickup($driver, '2026-12-14 10:00:00');
        $this->markPending($pending, $manager);

        $html = $this->sequenceHtml($manager, $driver);
        $this->assertStringContainsString('data-gh-pending-tray', $html);
        $this->assertStringContainsString('data-pending-place-message', $html);

        $built = $this->jsPayload($html, 'collect');
        $this->assertSame([], $built['payload']['groups']);
        $this->assertSame('pending', $built['block']);
        $this->assertGreaterThan(0, $built['pending_in_tray']);
        $this->assertGreaterThan(0, $built['pending_styled']);

        $this->actingAs($manager)
            ->withSession(['locale' => 'ar'])
            ->postJson(route('gh.orders.sequence.apply'), $built['payload'])
            ->assertStatus(422)
            ->assertJsonPath('errors.groups.0', 'حقل groups مطلوب.');
    }

    public function test_manager_javascript_payload_saves_and_refresh_keeps_order(): void
    {
        $this->assertRoleJavascriptSave(User::factory()->manager()->create());
    }

    public function test_customer_care_javascript_payload_saves(): void
    {
        $this->assertRoleJavascriptSave($this->care());
    }

    public function test_driver_javascript_payload_saves_own_tasks(): void
    {
        $driver = User::factory()->driver()->create();
        [$first, $second] = $this->twoPickupsSameZone($driver);

        $html = $this->actingAs($driver)
            ->get(route('gh.driver.dashboard', ['tab' => 'daily', 'mode' => 'sequence']))
            ->assertOk()
            ->getContent();
        $built = $this->jsPayload($html, 'move-down');
        $this->assertNull($built['block']);
        $this->assertNotEmpty($built['payload']['groups']);
        $this->assertSame((int) $driver->id, $built['payload']['filter_driver_user_id']);

        $this->actingAs($driver)
            ->postJson(route('gh.orders.sequence.apply'), $built['payload'])
            ->assertOk();

        $refresh = $this->jsPayload(
            $this->actingAs($driver)
                ->get(route('gh.driver.dashboard', ['tab' => 'daily', 'mode' => 'sequence']))
                ->assertOk()
                ->getContent(),
            'collect'
        );
        $this->assertSame(
            array_column($built['payload']['groups'][0]['tasks'], 'order_id'),
            array_column($refresh['payload']['groups'][0]['tasks'], 'order_id')
        );
        $this->assertContains($first->id, array_column($refresh['payload']['groups'][0]['tasks'], 'order_id'));
        $this->assertContains($second->id, array_column($refresh['payload']['groups'][0]['tasks'], 'order_id'));
    }

    public function test_pending_placement_javascript_payload_clears_only_arranged_task(): void
    {
        $manager = User::factory()->manager()->create();
        $care = $this->care();
        $driver = User::factory()->driver()->create();
        $arranged = $this->pickup($driver, '2026-12-14 09:00:00');
        $pending = $this->pickup($driver, '2026-12-14 10:00:00');
        $this->markPending($pending, $manager);

        $html = $this->sequenceHtml($care, $driver);
        $placed = $this->jsPayload($html, 'move-pending-into-group');
        $this->assertNull($placed['block']);
        $this->assertContains(GhOpsTaskType::key((int) $pending->id, GhOpsTaskType::PICKUP), $placed['payload']['arranged_pending_keys']);
        $this->assertContains($arranged->id, array_column($placed['payload']['groups'][0]['tasks'], 'order_id'));
        $this->assertContains($pending->id, array_column($placed['payload']['groups'][0]['tasks'], 'order_id'));

        $this->actingAs($care)
            ->postJson(route('gh.orders.sequence.apply'), $placed['payload'])
            ->assertOk();

        $row = GhOpsTaskAcceptance::query()->where('order_id', $pending->id)->firstOrFail();
        $this->assertSame(GhOpsArrangementStatus::SEQUENCED, $row->arrangement_status);

        $refreshHtml = $this->sequenceHtml($manager, $driver);
        $this->assertStringNotContainsString('data-gh-pending-tray', $refreshHtml);
        $refresh = $this->jsPayload($refreshHtml, 'collect');
        $this->assertContains($pending->id, array_column($refresh['payload']['groups'][0]['tasks'], 'order_id'));
    }

    public function test_one_task_and_empty_lists_and_same_customer_group(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $emptyDriver = User::factory()->driver()->create();

        $emptyHtml = $this->sequenceHtml($manager, $emptyDriver);
        $empty = $this->jsPayload($emptyHtml, 'collect');
        $this->assertSame([], $empty['payload']['groups']);
        $this->assertSame('empty', $empty['block']);

        $only = $this->pickup($driver, '2026-12-14 10:00:00');
        $one = $this->jsPayload($this->sequenceHtml($manager, $driver), 'collect');
        $this->assertNull($one['block']);
        $this->assertSame($only->id, $one['payload']['groups'][0]['tasks'][0]['order_id']);
        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), $one['payload'])->assertOk();

        $customer = GhCustomer::factory()->create();
        $zone = GhZone::factory()->create();
        $address = GhCustomerAddress::factory()->create(['customer_id' => $customer->id, 'zone_id' => $zone->id]);
        $a = $this->makeOrder([
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'zone_id' => $zone->id,
            'pickup_driver_id' => $driver->id,
            'pickup_starts_at' => $this->utc('2026-12-14 11:00:00'),
            'pickup_ends_at' => $this->utc('2026-12-14 13:00:00'),
        ]);
        $b = $this->makeOrder([
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'zone_id' => $zone->id,
            'pickup_driver_id' => $driver->id,
            'pickup_starts_at' => $this->utc('2026-12-14 12:00:00'),
            'pickup_ends_at' => $this->utc('2026-12-14 14:00:00'),
        ]);
        $same = $this->jsPayload($this->sequenceHtml($manager, $driver), 'collect');
        $ids = collect($same['payload']['groups'])->flatMap(fn ($g) => array_column($g['tasks'], 'order_id'))->all();
        $this->assertContains($a->id, $ids);
        $this->assertContains($b->id, $ids);
        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), $same['payload'])->assertOk();
    }

    public function test_mixed_pickup_delivery_and_date_filtered_canonical_slots(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $other = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $todayPickup = $this->pickupOnZone($driver, $zone, '2026-12-14 10:00:00');
        $todayDelivery = $this->deliveryOnZone($driver, $zone, '2026-12-14 16:00:00', '2026-12-13 09:00:00');
        $overdue = $this->pickup($driver, '2026-12-13 10:00:00');
        $theirs = $this->pickup($other, '2026-12-14 10:00:00');

        app(GhOpsGlobalSequenceService::class)->apply($manager, [
            ['group_key' => 'z'.$zone->id, 'tasks' => [
                ['order_id' => $todayPickup->id, 'task_type' => 'PICKUP'],
                ['order_id' => $todayDelivery->id, 'task_type' => 'DELIVERY'],
            ]],
            ['group_key' => 'z'.$overdue->zone_id, 'tasks' => [
                ['order_id' => $overdue->id, 'task_type' => 'PICKUP'],
            ]],
            ['group_key' => 'z'.$theirs->zone_id, 'tasks' => [
                ['order_id' => $theirs->id, 'task_type' => 'PICKUP'],
            ]],
        ], 0);

        $before = DB::table('gh_ops_task_positions')->orderBy('position')->get(['order_id', 'position']);
        $overduePos = (int) $before->firstWhere('order_id', $overdue->id)->position;
        $otherPos = (int) $before->firstWhere('order_id', $theirs->id)->position;

        $html = $this->sequenceHtml($manager, $driver);
        $this->assertStringNotContainsString($overdue->reference, $html);
        $built = $this->jsPayload($html, 'drag-reorder');
        $types = collect($built['payload']['groups'])->flatMap(fn ($g) => array_column($g['tasks'], 'task_type'))->all();
        $this->assertContains('PICKUP', $types);
        $this->assertContains('DELIVERY', $types);
        $this->assertNull($built['block']);

        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), $built['payload'])->assertOk();

        $after = DB::table('gh_ops_task_positions')->orderBy('position')->get(['order_id', 'position']);
        $this->assertSame($overduePos, (int) $after->firstWhere('order_id', $overdue->id)->position);
        $this->assertSame($otherPos, (int) $after->firstWhere('order_id', $theirs->id)->position);
    }

    public function test_missing_invalid_groups_stale_revision_and_cross_driver_are_rejected(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $other = User::factory()->driver()->create();
        $mine = $this->pickup($driver, '2026-12-14 10:00:00');
        $theirs = $this->pickup($other, '2026-12-14 11:00:00');

        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), [
            'expected_revision' => 0,
            'filter_driver_user_id' => $driver->id,
        ])->assertStatus(422)->assertJsonValidationErrors(['groups']);

        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), [
            'expected_revision' => 0,
            'filter_driver_user_id' => $driver->id,
            'groups' => [['group_key' => 'bad', 'tasks' => [['order_id' => $mine->id, 'task_type' => 'PICKUP']]]],
        ])->assertStatus(422);

        $valid = [
            'expected_revision' => 0,
            'filter_driver_user_id' => $driver->id,
            'groups' => [[
                'group_key' => 'z'.$mine->zone_id,
                'tasks' => [['order_id' => $mine->id, 'task_type' => 'PICKUP']],
            ]],
        ];
        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), $valid)->assertOk();

        $this->actingAs($manager)->postJson(route('gh.orders.sequence.apply'), $valid)->assertStatus(409);

        $this->actingAs($driver)->postJson(route('gh.orders.sequence.apply'), [
            'expected_revision' => 1,
            'filter_driver_user_id' => $other->id,
            'groups' => [[
                'group_key' => 'z'.$theirs->zone_id,
                'tasks' => [['order_id' => $theirs->id, 'task_type' => 'PICKUP']],
            ]],
        ])->assertStatus(422);
    }

    public function test_frontend_source_uses_payload_builder_and_does_not_post_empty_groups(): void
    {
        $js = file_get_contents(resource_path('js/pages/gh-route-sequence.js'));
        $payload = file_get_contents(resource_path('js/pages/gh-route-sequence-payload.js'));
        $this->assertStringContainsString('buildSequenceApplyPayload', $js);
        $this->assertStringContainsString('sequencePayloadBlockReason', $js);
        $this->assertStringContainsString('JSON.stringify(body)', $js);
        $this->assertStringNotContainsString('window.setTimeout(() => window.location.reload(), 700)', $js);
        $this->assertStringContainsString('groups.*.tasks', file_get_contents(app_path('Http/Requests/GeneralHouse/ApplyGhDriverRouteSequenceRequest.php')));
        $this->assertStringContainsString('sequencePayloadBlockReason', $payload);
    }

    private function assertRoleJavascriptSave(User $actor): void
    {
        $driver = User::factory()->driver()->create();
        [$first, $second] = $this->twoPickupsSameZone($driver);
        $html = $this->sequenceHtml($actor, $driver);
        $built = $this->jsPayload($html, 'move-down');
        $this->assertNull($built['block']);
        $this->assertSame(
            [$second->id, $first->id],
            array_column($built['payload']['groups'][0]['tasks'], 'order_id')
        );

        $this->actingAs($actor)
            ->postJson(route('gh.orders.sequence.apply'), $built['payload'])
            ->assertOk();

        $refresh = $this->jsPayload($this->sequenceHtml($actor, $driver), 'collect');
        $this->assertSame([$second->id, $first->id], array_column($refresh['payload']['groups'][0]['tasks'], 'order_id'));

        $otherViewer = $actor->isCustomerCare() ? User::factory()->manager()->create() : $this->care();
        $shared = $this->jsPayload($this->sequenceHtml($otherViewer, $driver), 'collect');
        $this->assertSame([$second->id, $first->id], array_column($shared['payload']['groups'][0]['tasks'], 'order_id'));
    }

    private function sequenceHtml(User $actor, User $driver): string
    {
        return $this->actingAs($actor)
            ->get(route('gh.orders.index', ['tab' => 'daily', 'mode' => 'sequence', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->getContent();
    }

    /** @return array<string, mixed> */
    private function jsPayload(string $html, string $action): array
    {
        $path = sys_get_temp_dir().'/gh15d_seq_'.uniqid('', true).'.html';
        file_put_contents($path, $html);
        try {
            $out = $this->runNode(base_path('tests/js/gh15d-sequence-payload-runner.mjs').' '.escapeshellarg($path).' '.escapeshellarg($action), true);

            return json_decode($out, true, 512, JSON_THROW_ON_ERROR);
        } finally {
            @unlink($path);
        }
    }

    private function runNode(string $command, bool $alreadyEscaped = false): string
    {
        $cmd = $alreadyEscaped ? 'node '.$command : 'node '.escapeshellarg($command);
        $out = [];
        $code = 0;
        exec($cmd.' 2>&1', $out, $code);
        $text = implode("\n", $out);
        $this->assertSame(0, $code, $text);

        return $text;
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
            'status' => GhOrderStatus::PICKUP,
            'pickup_driver_id' => $driver->id,
            'pickup_starts_at' => $this->utc($local),
            'pickup_ends_at' => Carbon::parse($local, self::TZ)->addHours(2)->utc(),
        ]);
    }

    private function pickupOnZone(User $driver, GhZone $zone, string $local): GhOrder
    {
        $customer = GhCustomer::factory()->create();
        $address = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
        ]);

        return $this->makeOrder([
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'zone_id' => $zone->id,
            'status' => GhOrderStatus::PICKUP,
            'pickup_driver_id' => $driver->id,
            'pickup_starts_at' => $this->utc($local),
            'pickup_ends_at' => Carbon::parse($local, self::TZ)->addHours(2)->utc(),
        ]);
    }

    private function deliveryOnZone(User $driver, GhZone $zone, string $deliveryLocal, string $pickupLocal): GhOrder
    {
        $customer = GhCustomer::factory()->create();
        $address = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
        ]);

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

    /** @param  array<string, mixed>  $overrides */
    private function makeOrder(array $overrides = []): GhOrder
    {
        $zoneId = $overrides['zone_id'] ?? null;
        $customerId = $overrides['customer_id'] ?? null;
        $addressId = $overrides['address_id'] ?? null;
        if ($zoneId === null || $customerId === null || $addressId === null) {
            $zone = GhZone::factory()->create();
            $customer = GhCustomer::factory()->create();
            $address = GhCustomerAddress::factory()->create([
                'customer_id' => $customer->id,
                'zone_id' => $zone->id,
            ]);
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
