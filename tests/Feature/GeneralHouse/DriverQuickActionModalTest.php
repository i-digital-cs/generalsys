<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhDriverCashCollection;
use App\Models\GeneralHouse\GhInvoice;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhPayment;
use App\Models\GeneralHouse\GhProductOffering;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Services\GeneralHouse\Invoices\GhInvoiceIssuanceService;
use App\Services\GeneralHouse\Invoices\GhInvoiceService;
use App\Services\GeneralHouse\Orders\GhOrderStateService;
use App\Services\GeneralHouse\Payments\GhPaymentService;
use App\Support\GeneralHouse\GhCustomerType;
use App\Support\GeneralHouse\GhInvoicePaymentStatus;
use App\Support\GeneralHouse\GhMinOrderPolicy;
use App\Support\GeneralHouse\GhOrderStatus;
use App\Support\GeneralHouse\GhPaymentMethod;
use App\Support\GeneralHouse\GhPaymentStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * GH-11 — Driver quick action modals (JSON context + confirm).
 */
class DriverQuickActionModalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['orders', 'invoices', 'payments'] as $seq) {
            if (! DB::table('gh_sequences')->where('name', $seq)->exists()) {
                DB::table('gh_sequences')->insert([
                    'name' => $seq,
                    'next_value' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
        config([
            'general_house.min_order_surcharge_tax_class' => null,
            'general_house.min_order.surcharge_enabled' => false,
            'general_house.payments.cash_enabled' => true,
            'general_house.payments.online_initiation_enabled' => false,
            'general_house.payments.online_gateway_confirm_enabled' => false,
            'general_house.payments.bank_transfer_enabled' => false,
            'general_house.payments.partial_payments_enabled' => true,
            'general_house.payments.overpayment_allowed' => false,
            'general_house.payments.driver_collection_enabled' => false,
            'general_house.payments.driver_delivery_payment_enabled' => true,
            'general_house.standard_vat_rate' => '0.00',
        ]);
    }

    public function test_driver_board_exposes_quick_action_without_stacks(): void
    {
        $driver = User::factory()->driver()->create();
        $order = $this->pickupOrder($driver);

        $html = $this->actingAs($driver)
            ->withSession(['locale' => 'en'])
            ->get(route('gh.driver.dashboard', ['tab' => 'pickup']))
            ->assertOk()
            ->assertSee('data-gh-quick-action', false)
            ->assertSee('data-gh-quick-modal', false)
            ->assertSee(__('gh.board.execute_pickup'), false)
            ->getContent();

        $this->assertStringNotContainsString('data-gh-card-stack', $html);
        $this->assertStringContainsString(route('gh.driver.pickup.quick', $order, false), $html);
        $this->assertStringContainsString(route('gh.driver.pickup', $order, false), $html);
    }

    public function test_pickup_quick_context_and_json_confirm(): void
    {
        $driver = User::factory()->driver()->create();
        $stranger = User::factory()->driver()->create();
        $order = $this->pickupOrder($driver);

        $this->actingAs($stranger)
            ->getJson(route('gh.driver.pickup.quick', $order))
            ->assertForbidden();

        $ctx = $this->actingAs($driver)
            ->getJson(route('gh.driver.pickup.quick', $order))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('can_confirm', true)
            ->assertJsonPath('task_type', 'pickup')
            ->json();

        $this->assertSame($order->reference, $ctx['reference']);
        $this->assertArrayNotHasKey('show_payment_collection', $ctx);

        $this->actingAs($driver)
            ->postJson(route('gh.orders.confirm-pickup', $order), [
                'notes' => 'quick pickup',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('status', GhOrderStatus::WORKING)
            ->assertJsonPath('task_type', 'pickup');

        $this->assertSame(GhOrderStatus::WORKING, $order->fresh()->status);
        $this->assertNotNull($order->fresh()->picked_up_at);
    }

    public function test_delivery_quick_hides_payment_without_issued_invoice(): void
    {
        $driver = User::factory()->driver()->create();
        $order = $this->deliveryOrderWithoutInvoice($driver);

        $this->actingAs($driver)
            ->getJson(route('gh.driver.delivery.quick', $order))
            ->assertOk()
            ->assertJsonPath('can_confirm', true)
            ->assertJsonPath('has_issued_invoice', false)
            ->assertJsonPath('show_payment_collection', false)
            ->assertJsonPath('needs_method', false);

        $this->actingAs($driver)
            ->postJson(route('gh.orders.confirm-delivery', $order), [
                'notes' => 'no invoice',
            ])
            ->assertOk()
            ->assertJsonPath('status', GhOrderStatus::COMPLETED);

        $this->assertSame(0, GhPayment::query()->count());
        $this->assertSame(0, GhDriverCashCollection::query()->where('order_id', $order->id)->count());
    }

    public function test_delivery_quick_requires_method_for_unpaid_issued_invoice(): void
    {
        $driver = User::factory()->driver()->create();
        $ctx = $this->deliveryReadyOrder($driver, '100.00');

        $quick = $this->actingAs($driver)
            ->getJson(route('gh.driver.delivery.quick', $ctx['order']))
            ->assertOk()
            ->assertJsonPath('show_payment_collection', true)
            ->assertJsonPath('needs_method', true)
            ->assertJsonPath('remaining_due', '100.00')
            ->json();

        $this->assertSame('0.00', $quick['pending_total']);

        $this->actingAs($driver)
            ->postJson(route('gh.orders.confirm-delivery', $ctx['order']), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['payment_method']);

        $this->actingAs($driver)
            ->postJson(route('gh.orders.confirm-delivery', $ctx['order']), [
                'payment_method' => 'CASH',
                'cash_collected_amount' => '100.00',
            ])
            ->assertOk()
            ->assertJsonPath('status', GhOrderStatus::COMPLETED);

        $payment = GhPayment::query()->where('invoice_id', $ctx['invoice']->id)->sole();
        $this->assertSame(GhPaymentMethod::CASH, $payment->method);
        $this->assertSame(GhPaymentStatus::CONFIRMED, $payment->status);
        $this->assertSame(GhInvoicePaymentStatus::PAID, $ctx['invoice']->fresh()->payment_status);
    }

    public function test_delivery_quick_already_paid_hides_collection(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $ctx = $this->deliveryReadyOrder($driver, '50.00', $manager);

        app(GhPaymentService::class)->recordConfirmedCash($ctx['invoice'], $manager, [
            'amount' => '50.00',
            'idempotency_key' => 'mgr-full-quick',
        ]);

        $this->actingAs($driver)
            ->getJson(route('gh.driver.delivery.quick', $ctx['order']))
            ->assertOk()
            ->assertJsonPath('show_payment_collection', false)
            ->assertJsonPath('already_paid', true)
            ->assertJsonPath('needs_method', false);

        $before = GhPayment::query()->where('invoice_id', $ctx['invoice']->id)->count();

        $this->actingAs($driver)
            ->postJson(route('gh.orders.confirm-delivery', $ctx['order']), [
                'notes' => 'already paid modal',
            ])
            ->assertOk()
            ->assertJsonPath('status', GhOrderStatus::COMPLETED);

        $this->assertSame($before, GhPayment::query()->where('invoice_id', $ctx['invoice']->id)->count());
    }

    public function test_online_quick_confirm_is_operator_recorded_not_gateway(): void
    {
        $driver = User::factory()->driver()->create();
        $ctx = $this->deliveryReadyOrder($driver, '75.00');

        $this->actingAs($driver)
            ->postJson(route('gh.orders.confirm-delivery', $ctx['order']), [
                'payment_method' => 'ONLINE',
                'expected_remaining_due' => '75.00',
            ])
            ->assertOk();

        $payment = GhPayment::query()->where('invoice_id', $ctx['invoice']->id)->sole();
        $this->assertSame(GhPaymentMethod::ONLINE, $payment->method);
        $this->assertSame(GhPaymentStatus::CONFIRMED, $payment->status);
        $this->assertNull($payment->external_ref);
        $this->assertSame(0, GhDriverCashCollection::query()->where('order_id', $ctx['order']->id)->count());
    }

    public function test_stale_expected_remaining_due_rejects_online_confirm(): void
    {
        $manager = User::factory()->manager()->create();
        $driver = User::factory()->driver()->create();
        $ctx = $this->deliveryReadyOrder($driver, '100.00', $manager);

        app(GhPaymentService::class)->recordConfirmedCash($ctx['invoice'], $manager, [
            'amount' => '40.00',
            'idempotency_key' => 'partial-before-driver',
        ]);

        $this->actingAs($driver)
            ->postJson(route('gh.orders.confirm-delivery', $ctx['order']), [
                'payment_method' => 'ONLINE',
                'expected_remaining_due' => '100.00',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['expected_remaining_due']);

        $this->assertSame(1, GhPayment::query()->where('invoice_id', $ctx['invoice']->id)->count());
        $this->assertSame(GhOrderStatus::DELIVERY, $ctx['order']->fresh()->status);

        $this->actingAs($driver)
            ->postJson(route('gh.orders.confirm-delivery', $ctx['order']), [
                'payment_method' => 'ONLINE',
                'expected_remaining_due' => '60.00',
            ])
            ->assertOk()
            ->assertJsonPath('status', GhOrderStatus::COMPLETED);

        $this->assertSame(GhInvoicePaymentStatus::PAID, $ctx['invoice']->fresh()->payment_status);
    }

    public function test_arabic_quick_modal_labels_on_driver_board(): void
    {
        $driver = User::factory()->driver()->create(['language_preference' => 'ar']);
        $this->pickupOrder($driver);

        $this->actingAs($driver)
            ->withSession(['locale' => 'ar'])
            ->get(route('gh.driver.dashboard', ['tab' => 'pickup']))
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('تأكيد الاستلام', false)
            ->assertSee('data-gh-quick-modal', false)
            ->assertSee('data-gh-tab-key="pickup"', false)
            ->assertSee('data-gh-tab-count="pickup"', false);
    }

    public function test_legacy_form_redirect_confirm_still_works(): void
    {
        $driver = User::factory()->driver()->create();
        $order = $this->pickupOrder($driver);

        $this->actingAs($driver)
            ->from(route('gh.driver.pickup', $order))
            ->post(route('gh.orders.confirm-pickup', $order), [
                'notes' => 'legacy form',
            ])
            ->assertRedirect(route('gh.driver.dashboard', ['tab' => 'pickup']));

        $this->assertSame(GhOrderStatus::WORKING, $order->fresh()->status);
    }

    private function pickupOrder(User $driver): GhOrder
    {
        $zone = GhZone::factory()->create([
            'min_order_amount' => '0.00',
            'min_order_policy' => GhMinOrderPolicy::VALIDATION_ONLY,
        ]);
        $customer = GhCustomer::factory()->create(['type' => GhCustomerType::B2C]);
        $address = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
        ]);

        return GhOrder::factory()->create([
            'status' => GhOrderStatus::PICKUP,
            'pickup_driver_id' => $driver->id,
            'delivery_driver_id' => $driver->id,
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'zone_id' => $zone->id,
            'pickup_starts_at' => now()->subHour(),
            'pickup_ends_at' => now()->addHour(),
            'created_by' => User::factory()->manager()->create()->id,
        ]);
    }

    private function deliveryOrderWithoutInvoice(User $driver): GhOrder
    {
        $zone = GhZone::factory()->create([
            'min_order_amount' => '0.00',
            'min_order_policy' => GhMinOrderPolicy::VALIDATION_ONLY,
        ]);
        $customer = GhCustomer::factory()->create(['type' => GhCustomerType::B2C]);
        $address = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
        ]);

        return GhOrder::factory()->create([
            'status' => GhOrderStatus::DELIVERY,
            'picked_up_at' => now('UTC')->subHours(3),
            'scheduled_delivery_at' => now('UTC')->subHour(),
            'pickup_driver_id' => $driver->id,
            'delivery_driver_id' => $driver->id,
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'zone_id' => $zone->id,
            'created_by' => User::factory()->manager()->create()->id,
        ]);
    }

    /**
     * @return array{order: GhOrder, invoice: GhInvoice}
     */
    private function deliveryReadyOrder(User $driver, string $unitPrice, ?User $manager = null): array
    {
        $manager ??= User::factory()->manager()->create();
        $zone = GhZone::factory()->create([
            'min_order_amount' => '0.00',
            'min_order_policy' => GhMinOrderPolicy::VALIDATION_ONLY,
        ]);
        $customer = GhCustomer::factory()->create(['type' => GhCustomerType::B2C]);
        $address = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
        ]);
        $offering = GhProductOffering::factory()->create([
            'standard_price' => $unitPrice,
            'tax_class' => 'STANDARD_RATED',
        ]);
        $pickedUp = now('UTC')->subHours(3);
        $order = GhOrder::factory()->create([
            'status' => GhOrderStatus::WORKING,
            'picked_up_at' => $pickedUp,
            'scheduled_delivery_at' => $pickedUp,
            'pickup_driver_id' => $driver->id,
            'delivery_driver_id' => $driver->id,
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'zone_id' => $zone->id,
            'created_by' => $manager->id,
        ]);

        $draft = app(GhInvoiceService::class)->createDraftFromOrder($order->fresh(['zone', 'customer']), $manager);
        $draft = app(GhInvoiceService::class)->updateDraft($draft, $manager, [
            'draft_version' => $draft->draft_version,
            'invoice_discount_type' => 'NONE',
            'invoice_discount_value' => '0',
            'min_order_effective_amount' => '0.00',
            'min_order_reason' => 'quick modal test',
            'lines' => [['offering_id' => $offering->id, 'quantity' => 1]],
        ]);
        $invoice = app(GhInvoiceIssuanceService::class)->issue($draft, $manager, (int) $draft->draft_version);
        app(GhOrderStateService::class)
            ->promoteOneToDelivery($order->fresh(), $manager, 'manual');
        $order->refresh();
        $this->assertSame(GhOrderStatus::DELIVERY, $order->status);

        return ['order' => $order, 'invoice' => $invoice];
    }
}
