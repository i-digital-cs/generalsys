<?php

namespace Tests\Feature\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhInvoice;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhOrderLine;
use App\Models\GeneralHouse\GhOrderReceivedLine;
use App\Models\GeneralHouse\GhProductOffering;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Models\ValuationAssignment;
use App\Services\GeneralHouse\Invoices\GhInvoiceIssuanceService;
use App\Services\GeneralHouse\Invoices\GhInvoiceService;
use App\Services\GeneralHouse\Orders\GhOrderBoardService;
use App\Services\GeneralHouse\Orders\GhOrderStateService;
use App\Services\Gross\GrossUserPageService;
use App\Support\AppModule;
use App\Support\GeneralHouse\GhAssignmentResponsibility;
use App\Support\GeneralHouse\GhCatalogAccess;
use App\Support\GeneralHouse\GhCatalogStatus;
use App\Support\GeneralHouse\GhCustomerType;
use App\Support\GeneralHouse\GhMinOrderPolicy;
use App\Support\GeneralHouse\GhOrderAccess;
use App\Support\GeneralHouse\GhOrderBoardTab;
use App\Support\GeneralHouse\GhOrderStatus;
use App\Support\GeneralHouse\GhReceivedDiscrepancy;
use App\Support\GeneralHouse\GhServiceMenu;
use App\Support\GrossAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\AssignsGrossPages;
use Tests\TestCase;

/**
 * GH-05: Customer Care role — operate vs administer, module toggles, valuation deny.
 */
class CustomerCareRoleAccessTest extends TestCase
{
    use AssignsGrossPages;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-15 12:00:00', 'Asia/Dubai'));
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
            'general_house.standard_vat_rate' => '5.00',
            'general_house.payments.cash_enabled' => true,
            'general_house.payments.online_initiation_enabled' => false,
            'general_house.payments.partial_payments_enabled' => true,
            'general_house.payments.overpayment_allowed' => false,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_helpers_split_operate_and_manage(): void
    {
        $manager = User::factory()->manager()->create();
        $care = $this->customerCareWith(['service']);
        $careNeither = User::factory()->customerCare()->create();

        $this->assertTrue(GhCatalogAccess::mayManage($manager));
        $this->assertTrue(GhCatalogAccess::mayOperate($manager));
        $this->assertFalse(GhCatalogAccess::mayManage($care));
        $this->assertTrue(GhCatalogAccess::mayOperate($care));
        $this->assertFalse(GhCatalogAccess::mayOperate($careNeither));
        $this->assertTrue(GhOrderAccess::mayAssignDrivers($care));
        $this->assertTrue(GhOrderAccess::mayReorderDriverLists($care));
    }

    public function test_module_matrix_gh_only_mahra_only_both_neither(): void
    {
        $manager = User::factory()->manager()->create();

        $ghOnly = $this->customerCareWith(['service']);
        $this->assertTrue(AppModule::mayAccessModule($ghOnly, AppModule::SERVICE));
        $this->assertFalse(AppModule::mayAccessModule($ghOnly, AppModule::PRODUCT));
        $this->assertContains(AppModule::SERVICE, AppModule::navItems($ghOnly));
        $this->assertNotContains(AppModule::PRODUCT, AppModule::navItems($ghOnly));

        $mahraOnly = $this->customerCareWith(['product']);
        $this->assignGrossPages($mahraOnly, ['customers', 'sales']);
        $this->assertFalse(AppModule::mayAccessModule($mahraOnly, AppModule::SERVICE));
        $this->assertTrue(AppModule::mayAccessModule($mahraOnly, AppModule::PRODUCT));
        $this->assertTrue(GrossAccess::mayPage($mahraOnly->fresh(), 'sales'));
        $this->assertFalse(GrossAccess::mayPage($mahraOnly->fresh(), 'treasury'));
        $this->assertFalse(GhCatalogAccess::mayOperate($mahraOnly));

        $both = $this->customerCareWith(['service', 'product']);
        $this->assignGrossPages($both, ['customers', 'sales']);
        $this->assertTrue(AppModule::mayAccessModule($both, AppModule::SERVICE));
        $this->assertTrue(AppModule::mayAccessModule($both, AppModule::PRODUCT));
        $this->assertTrue(GhCatalogAccess::mayOperate($both));

        $neither = User::factory()->customerCare()->create();
        $this->assertFalse(AppModule::mayAccessModule($neither, AppModule::SERVICE));
        $this->assertFalse(AppModule::mayAccessModule($neither, AppModule::PRODUCT));
        $this->assertFalse(GhCatalogAccess::mayOperate($neither));
        $this->actingAs($neither)->get(route('gh.customers.index'))->assertForbidden();
        $this->actingAs($neither)->get(route('gross.customers.index'))->assertForbidden();

        $this->assertTrue(AppModule::mayAccessModule($manager, AppModule::SERVICE));
        $this->assertTrue(AppModule::mayAccessModule($manager, AppModule::PRODUCT));
    }

    public function test_gh_ops_allowed_admin_denied_and_payment_recording_allowed(): void
    {
        $manager = User::factory()->manager()->create();
        $care = $this->customerCareWith(['service']);
        $zone = GhZone::factory()->create(['status' => GhCatalogStatus::ACTIVE]);
        $customer = GhCustomer::factory()->create([
            'type' => GhCustomerType::B2C,
            'status' => GhCatalogStatus::ACTIVE,
        ]);

        $this->actingAs($care)->get(route('gh.customers.index'))->assertOk();
        $this->actingAs($care)->get(route('gh.customers.create'))->assertOk();
        $this->actingAs($care)->post(route('gh.customers.store'), [
            'type' => GhCustomerType::B2C,
            'name_ar' => 'عميل خدمة',
            'name_en' => 'CC Customer',
            'phone' => '0500000099',
            'status' => GhCatalogStatus::ACTIVE,
            'zone_id' => $zone->id,
            'full_address' => 'Primary address for new customer',
        ])->assertRedirect();

        $this->actingAs($care)->post(route('gh.customers.addresses.store', $customer), [
            'zone_id' => $zone->id,
            'label' => 'Home',
            'full_address' => 'CC address line',
        ])->assertRedirect(route('gh.customers.show', $customer));

        $this->actingAs($care)->get(route('gh.orders.index'))->assertOk()
            ->assertSee(__('gh.board.tabs.actions'), false);
        $this->actingAs($care)->get(route('gh.orders.index', ['tab' => 'actions']))->assertOk();
        $this->actingAs($care)->get(route('gh.orders.index', ['tab' => 'attention']))
            ->assertRedirect(route('gh.orders.index', ['tab' => 'pickup']));
        $this->actingAs($care)->get(route('gh.orders.create'))->assertOk();

        $tabs = collect(app(GhOrderBoardService::class)->boardForAdmin()['tabs'])->pluck('key')->all();
        $this->assertContains(GhOrderBoardTab::ACTIONS, $tabs);
        $this->assertNotContains('attention', $tabs);
        $this->assertNotContains(GhOrderBoardTab::DAILY_MOVEMENT, $tabs);

        $this->actingAs($care)->get(route('gh.zones.index'))->assertForbidden();
        $this->actingAs($care)->get(route('gh.settings'))->assertForbidden();
        $this->actingAs($care)->get(route('gh.products.index'))->assertForbidden();
        $this->actingAs($care)->get(route('gh.reports.index'))->assertForbidden();
        $this->actingAs($care)->get(route('gh.refunds.index'))->assertForbidden();
        $this->actingAs($care)->get(route('gh.financial-corrections.index'))->assertForbidden();
        $this->actingAs($care)->get(route('gh.dashboard'))->assertForbidden();

        $invoice = $this->issueInvoice($manager);
        $this->actingAs($care)->get(route('gh.invoices.show', $invoice))->assertOk();
        $this->actingAs($care)->get(route('gh.payments.index'))->assertOk();
        $this->actingAs($care)
            ->post(route('gh.payments.cash', $invoice), [
                'amount' => '10.00',
                'idempotency_key' => (string) Str::uuid(),
            ])
            ->assertRedirect(route('gh.invoices.show', $invoice));

        $order = $invoice->order;
        $driver = User::factory()->driver()->create();
        $this->actingAs($care)
            ->post(route('gh.orders.reassign-driver', $order), [
                'responsibility' => GhAssignmentResponsibility::PICKUP,
                'driver_user_id' => $driver->id,
            ])
            ->assertRedirect();

        if (! DB::table('gh_ops_global_revisions')->where('id', 1)->exists()) {
            DB::table('gh_ops_global_revisions')->insert([
                'id' => 1,
                'revision' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $pickup = GhOrder::factory()->create([
            'customer_id' => $order->customer_id,
            'address_id' => $order->address_id,
            'zone_id' => $order->zone_id,
            'status' => GhOrderStatus::PICKUP,
            'pickup_driver_id' => $driver->id,
            'pickup_starts_at' => Carbon::parse('2026-11-15 10:00:00', 'Asia/Dubai')->utc(),
            'pickup_ends_at' => Carbon::parse('2026-11-15 12:00:00', 'Asia/Dubai')->utc(),
            'created_by' => $manager->id,
        ]);
        $this->actingAs($care)
            ->postJson(route('gh.orders.sequence.apply'), [
                'expected_revision' => 0,
                'filter_driver_user_id' => $driver->id,
                'groups' => [[
                    'group_key' => 'z'.$pickup->zone_id,
                    'tasks' => [['order_id' => $pickup->id, 'task_type' => 'PICKUP']],
                ]],
            ])
            ->assertOk();

        $this->actingAs($care)
            ->delete(route('gh.orders.destroy', $order), ['delete_reason' => 'nope'])
            ->assertForbidden();

        $this->assertFalse(GhServiceMenu::userMaySeeRoute($care, 'valuation.sheets.index'));
        $this->assertFalse(GhServiceMenu::userMaySeeRoute($care, 'gh.settings'));
        $this->assertTrue(GhServiceMenu::userMaySeeRoute($care, 'gh.customers.index'));
        $this->assertTrue(GhServiceMenu::userMaySeeRoute($care, 'gh.payments.index'));
        $this->assertFalse(GhServiceMenu::userMaySeeRoute($care, 'gh.zones.index'));
    }

    public function test_valuation_denied_with_service_or_product_assignment(): void
    {
        $serviceCare = $this->customerCareWith(['service']);
        $productCare = $this->customerCareWith(['product']);
        $this->assignGrossPages($productCare, ['customers', 'sales']);

        $this->actingAs($serviceCare)
            ->get(route('valuation.sheets.index', ['module' => 'service']))
            ->assertForbidden();
        $this->actingAs($productCare)
            ->get(route('valuation.sheets.index', ['module' => 'product']))
            ->assertForbidden();
    }

    public function test_mahra_defaults_customers_and_sales_and_treasury_denied(): void
    {
        $care = User::factory()->customerCare()->create();
        ValuationAssignment::query()->create([
            'user_id' => $care->id,
            'module' => 'product',
        ]);
        app(GrossUserPageService::class)->applyRoleDefaults($care);

        $keys = $care->fresh()->grossPages->pluck('page_key')->sort()->values()->all();
        $this->assertSame(['customers', 'sales'], $keys);
        $this->assertTrue(GrossAccess::mayPage($care->fresh(), 'customers'));
        $this->assertTrue(GrossAccess::mayPage($care->fresh(), 'sales'));
        $this->assertFalse(GrossAccess::mayPage($care->fresh(), 'treasury'));

        $this->actingAs($care->fresh())->get(route('gross.customers.index'))->assertOk();
        $this->actingAs($care->fresh())->get(route('gross.sales.index'))->assertOk();
        $this->actingAs($care->fresh())->get(route('gross.treasury.index'))->assertForbidden();
    }

    public function test_manager_may_assign_customer_care_role(): void
    {
        $manager = User::factory()->manager()->create();
        $this->assertContains(User::ROLE_CUSTOMER_CARE, $manager->staffRolesTheyMayAssign());

        $assistant = User::factory()->assistant()->create();
        $this->assertNotContains(User::ROLE_CUSTOMER_CARE, $assistant->staffRolesTheyMayAssign());
    }

    /**
     * @param  list<string>  $modules
     */
    private function customerCareWith(array $modules): User
    {
        $user = User::factory()->customerCare()->create();
        foreach ($modules as $module) {
            ValuationAssignment::query()->create([
                'user_id' => $user->id,
                'module' => $module,
            ]);
        }

        return $user->fresh();
    }

    private function issueInvoice(User $manager): GhInvoice
    {
        $tz = config('general_house.timezone', 'Asia/Dubai');
        $zone = GhZone::factory()->create([
            'min_order_amount' => '0.00',
            'min_order_policy' => GhMinOrderPolicy::SURCHARGE,
        ]);
        $customer = GhCustomer::factory()->create(['type' => GhCustomerType::B2C]);
        $address = GhCustomerAddress::factory()->create([
            'customer_id' => $customer->id,
            'zone_id' => $zone->id,
        ]);
        $offering = GhProductOffering::factory()->create(['standard_price' => '50.00']);
        $pickedUp = Carbon::now('UTC')->subHours(3);

        $order = GhOrder::factory()->create([
            'customer_id' => $customer->id,
            'address_id' => $address->id,
            'zone_id' => $zone->id,
            'timezone' => $tz,
            'status' => GhOrderStatus::WORKING,
            'picked_up_at' => $pickedUp,
            'scheduled_delivery_at' => $pickedUp,
            'pickup_starts_at' => Carbon::now($tz)->subDay()->setTime(10, 0),
            'pickup_ends_at' => Carbon::now($tz)->subDay()->setTime(12, 0),
            'created_by' => $manager->id,
        ]);

        $line = GhOrderLine::factory()->create([
            'order_id' => $order->id,
            'offering_id' => $offering->id,
            'quantity' => 2,
            'unit_price_estimate' => '50.00',
            'product_name_ar' => 'منتج',
            'product_name_en' => 'Product',
            'treatment_name_ar' => 'كي',
            'treatment_name_en' => 'Iron',
        ]);

        GhOrderReceivedLine::query()->create([
            'order_id' => $order->id,
            'order_line_id' => $line->id,
            'offering_id' => $offering->id,
            'quantity' => 2,
            'discrepancy_type' => GhReceivedDiscrepancy::MATCH,
            'sort_order' => 0,
            'product_name_ar' => 'منتج',
            'product_name_en' => 'Product',
            'treatment_name_ar' => 'كي',
            'treatment_name_en' => 'Iron',
            'unit_price_estimate' => '50.00',
            'currency' => 'AED',
            'price_source' => 'STANDARD',
        ]);

        $draft = app(GhInvoiceService::class)->createDraftFromOrder($order, $manager);
        $issued = app(GhInvoiceIssuanceService::class)->issue($draft, $manager, (int) $draft->draft_version);
        app(GhOrderStateService::class)
            ->promoteOneToDelivery($order->fresh(), $manager, 'manual');

        return $issued->fresh(['order']);
    }
}
