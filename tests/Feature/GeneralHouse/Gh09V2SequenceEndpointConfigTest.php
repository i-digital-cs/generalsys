<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Detects missing / undefined frontend sequencing endpoint configuration (UAT /service/gh/undefined).
 */
class Gh09V2SequenceEndpointConfigTest extends TestCase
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

    public function test_rendered_sequence_board_exposes_registered_apply_and_undo_urls(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $zone = GhZone::factory()->create();
        $this->seedPickup($driver, $zone);

        $apply = route('gh.orders.sequence.apply');
        $undo = route('gh.orders.sequence.undo');
        $this->assertTrue(Route::has('gh.orders.sequence.apply'));
        $this->assertTrue(Route::has('gh.orders.sequence.undo'));
        $this->assertStringNotContainsString('undefined', $apply);
        $this->assertStringNotContainsString('undefined', $undo);

        $html = $this->actingAs($manager)
            ->get(route('gh.orders.index', ['tab' => 'daily', 'mode' => 'sequence', 'ops_driver_id' => $driver->id]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-gh-global-mixed', $html);
        $this->assertStringContainsString('data-apply-url="'.e($apply).'"', $html);
        $this->assertStringContainsString('data-undo-url="'.e($undo).'"', $html);
        $this->assertStringNotContainsString('data-apply-url=""', $html);
        $this->assertStringNotContainsString('data-undo-url=""', $html);
        $this->assertStringNotContainsString('/undefined', $html);
        $this->assertStringNotContainsString('data-reorder-url', $html);
    }

    public function test_legacy_driver_sort_skips_sequence_roots_in_source(): void
    {
        $sortJs = file_get_contents(resource_path('js/pages/gh-driver-sort.js'));
        $seqJs = file_get_contents(resource_path('js/pages/gh-route-sequence.js'));

        $this->assertStringContainsString("closest('[data-gh-sequence-root]')", $sortJs);
        $this->assertStringContainsString('reorderUrl', $sortJs);
        $this->assertStringContainsString("url === 'undefined'", $sortJs);

        $this->assertStringContainsString('function endpointUrl', $seqJs);
        $this->assertStringContainsString('endpointUrl(root.dataset.applyUrl)', $seqJs);
        $this->assertStringContainsString('endpointUrl(root.dataset.undoUrl)', $seqJs);
    }

    public function test_js_endpoint_guard_rejects_undefined_string(): void
    {
        $script = <<<'JS'
function endpointUrl(raw) {
  const url = String(raw || '').trim();
  if (!url || url === 'undefined' || url === 'null') return '';
  return url;
}
const cases = [
  [undefined, ''],
  [null, ''],
  ['undefined', ''],
  ['', ''],
  ['https://example.test/service/gh/orders/sequence/apply', 'https://example.test/service/gh/orders/sequence/apply'],
];
for (const [input, expected] of cases) {
  const got = endpointUrl(input);
  if (got !== expected) {
    console.error('FAIL', input, got, expected);
    process.exit(1);
  }
}
console.log('ok');
JS;
        $tmp = sys_get_temp_dir().'/gh09_endpoint_guard_'.uniqid().'.js';
        file_put_contents($tmp, $script);
        try {
            $out = shell_exec('node '.escapeshellarg($tmp).' 2>&1');
            $this->assertStringContainsString('ok', (string) $out);
        } finally {
            @unlink($tmp);
        }
    }

    private function seedPickup(User $driver, GhZone $zone): GhOrder
    {
        $customer = GhCustomer::factory()->create();
        $address = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
        ]);
        $start = Carbon::now('UTC')->addHour();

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
