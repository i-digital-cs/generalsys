<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Models\ValuationAssignment;
use App\Services\GeneralHouse\Orders\GhOrderBoardService;
use App\Support\AppModule;
use App\Support\GeneralHouse\GhOrderBoardTab;
use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Gh16LimitedEmployeeVisibilityAndDriverTabsTest extends TestCase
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

    public function test_driver_visible_tabs_exclude_later_working_attention_and_history(): void
    {
        $driver = $this->driver();

        foreach (['en', 'ar'] as $locale) {
            $html = $this->actingAs($driver)
                ->withSession(['locale' => $locale])
                ->get(route('gh.driver.dashboard', ['tab' => 'pickup']))
                ->assertOk()
                ->assertSee(__('gh.board.tabs.actions', [], $locale), false)
                ->assertSee(__('gh.board.tabs.daily', [], $locale), false)
                ->assertSee(__('gh.board.tabs.pickup', [], $locale), false)
                ->assertSee(__('gh.board.tabs.delivery', [], $locale), false)
                ->assertSee(__('gh.board.tabs.complete', [], $locale), false)
                ->assertDontSee('data-gh-tab-key="later"', false)
                ->assertDontSee('data-gh-tab-key="working"', false)
                ->assertDontSee('data-gh-tab-key="attention"', false)
                ->assertDontSee(route('gh.driver.history'), false)
                ->getContent();

            $this->assertStringContainsString('data-gh-tab-key="actions"', $html);
            $this->assertStringContainsString('data-gh-tab-key="daily"', $html);
            $this->assertStringContainsString('data-gh-tab-key="pickup"', $html);
            $this->assertStringContainsString('data-gh-tab-key="delivery"', $html);
            $this->assertStringContainsString('data-gh-tab-key="complete"', $html);
        }

        $keys = collect(app(GhOrderBoardService::class)->boardForDriver($driver, GhOrderBoardTab::PICKUP)['tabs'])
            ->pluck('key')
            ->all();
        $this->assertSame(GhOrderBoardTab::DRIVER_VISIBLE, $keys);
    }

    public function test_hidden_driver_tab_bookmarks_redirect_to_daily_movement(): void
    {
        $driver = $this->driver();

        foreach (['later', 'working'] as $tab) {
            $this->actingAs($driver)
                ->get(route('gh.driver.dashboard', ['tab' => $tab]))
                ->assertRedirect(route('gh.driver.dashboard', ['tab' => GhOrderBoardTab::DAILY_MOVEMENT]));
        }

        $this->actingAs($driver)
            ->get(route('gh.driver.history'))
            ->assertRedirect(route('gh.driver.dashboard', ['tab' => GhOrderBoardTab::DAILY_MOVEMENT]));

        $this->actingAs($driver)
            ->get(route('gh.driver.dashboard', ['tab' => 'attention']))
            ->assertRedirect(route('gh.driver.dashboard', ['tab' => GhOrderBoardTab::PICKUP]));
    }

    public function test_manager_and_customer_care_keep_later_and_working_tabs(): void
    {
        $manager = User::factory()->manager()->create();
        $care = $this->care();

        foreach ([$manager, $care] as $actor) {
            $html = $this->actingAs($actor)
                ->get(route('gh.orders.index', ['tab' => 'pickup']))
                ->assertOk()
                ->assertSee('data-gh-tab-key="later"', false)
                ->assertSee('data-gh-tab-key="working"', false)
                ->assertSee(__('gh.board.tabs.later'), false)
                ->assertSee(__('gh.board.tabs.working'), false)
                ->getContent();

            $this->assertStringNotContainsString('data-gh-tab-key="daily"', $html);
            $this->assertStringNotContainsString('data-gh-tab-key="attention"', $html);
        }

        $keys = collect(app(GhOrderBoardService::class)->boardForAdmin()['tabs'])->pluck('key')->all();
        $this->assertSame([
            GhOrderBoardTab::LATER,
            GhOrderBoardTab::ACTIONS,
            GhOrderBoardTab::PICKUP,
            GhOrderBoardTab::WORKING,
            GhOrderBoardTab::DELIVERY,
            GhOrderBoardTab::COMPLETE,
        ], $keys);
    }

    public function test_driver_counters_and_isolation_remain_accurate(): void
    {
        $driver = $this->driver();
        $other = $this->driver();
        $mineAction = $this->makeOrder([
            'status' => GhOrderStatus::ACTION,
            'pickup_driver_id' => $driver->id,
        ]);
        $minePickup = $this->makeOrder([
            'status' => GhOrderStatus::PICKUP,
            'pickup_driver_id' => $driver->id,
        ]);
        $theirsPickup = $this->makeOrder([
            'status' => GhOrderStatus::PICKUP,
            'pickup_driver_id' => $other->id,
        ]);
        $mineDelivery = $this->makeOrder([
            'status' => GhOrderStatus::DELIVERY,
            'pickup_driver_id' => $driver->id,
            'delivery_driver_id' => $driver->id,
            'picked_up_at' => Carbon::now('UTC')->subHour(),
            'scheduled_delivery_at' => Carbon::now(self::TZ)->utc(),
        ]);

        $board = app(GhOrderBoardService::class);
        $tabs = collect($board->boardForDriver($driver, GhOrderBoardTab::PICKUP)['tabs'])->pluck('count', 'key');

        $this->assertSame(1, (int) $tabs[GhOrderBoardTab::ACTIONS]);
        $this->assertSame(1, (int) $tabs[GhOrderBoardTab::PICKUP]);
        $this->assertSame(1, (int) $tabs[GhOrderBoardTab::DELIVERY]);
        $this->assertArrayNotHasKey(GhOrderBoardTab::LATER, $tabs);
        $this->assertArrayNotHasKey(GhOrderBoardTab::WORKING, $tabs);

        $this->actingAs($driver)
            ->get(route('gh.driver.dashboard', ['tab' => 'pickup']))
            ->assertOk()
            ->assertSee($minePickup->reference, false)
            ->assertDontSee($theirsPickup->reference, false);

        $this->actingAs($driver)
            ->get(route('gh.driver.dashboard', ['tab' => 'actions']))
            ->assertOk()
            ->assertSee($mineAction->reference, false);

        $this->actingAs($other)
            ->get(route('gh.driver.dashboard', ['tab' => 'delivery']))
            ->assertOk()
            ->assertDontSee($mineDelivery->reference, false);

        $this->actingAs($driver)
            ->get(route('gh.driver.dashboard', ['tab' => 'delivery']))
            ->assertOk()
            ->assertSee($mineDelivery->reference, false);
    }

    private function driver(): User
    {
        $user = User::factory()->driver()->create();
        ValuationAssignment::query()->create([
            'user_id' => $user->id,
            'module' => AppModule::SERVICE,
        ]);

        return $user->fresh();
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

    /** @param  array<string, mixed>  $overrides */
    private function makeOrder(array $overrides = []): GhOrder
    {
        $zone = GhZone::factory()->create();
        $customer = GhCustomer::factory()->create();
        $address = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
        ]);
        $start = $overrides['pickup_starts_at'] ?? Carbon::parse('2026-12-14 10:00:00', self::TZ)->utc();

        return GhOrder::factory()->create(array_merge([
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'zone_id' => $zone->id,
            'status' => GhOrderStatus::PICKUP,
            'pickup_starts_at' => $start,
            'pickup_ends_at' => Carbon::parse($start)->addHours(2),
            'scheduled_delivery_at' => Carbon::parse($start)->addDay(),
        ], $overrides));
    }
}
