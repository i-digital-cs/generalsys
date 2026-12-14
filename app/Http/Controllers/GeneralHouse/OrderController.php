<?php

namespace App\Http\Controllers\GeneralHouse;

use App\Http\Controllers\Controller;
use App\Http\Requests\GeneralHouse\AcceptGhOrderRequest;
use App\Http\Requests\GeneralHouse\ApplyGhDriverRouteSequenceRequest;
use App\Http\Requests\GeneralHouse\StoreGhOrderRequest;
use App\Http\Requests\GeneralHouse\UndoGhDriverRouteSequenceRequest;
use App\Http\Requests\GeneralHouse\UpdateGhOrderRequest;
use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Services\GeneralHouse\Customers\GhCustomerAddressService;
use App\Services\GeneralHouse\Customers\GhZoneService;
use App\Services\GeneralHouse\Orders\GhDriverEligibilityService;
use App\Services\GeneralHouse\Orders\GhDriverRouteSequenceService;
use App\Services\GeneralHouse\Orders\GhDriverWorkspaceService;
use App\Services\GeneralHouse\Orders\GhOpsGlobalSequenceService;
use App\Services\GeneralHouse\Orders\GhOrderAcceptanceService;
use App\Services\GeneralHouse\Orders\GhOrderBoardService;
use App\Services\GeneralHouse\Orders\GhOrderDeletionService;
use App\Services\GeneralHouse\Orders\GhOrderManualTransitionService;
use App\Services\GeneralHouse\Orders\GhOrderService;
use App\Services\GeneralHouse\Orders\GhOrderWarningService;
use App\Services\GeneralHouse\Orders\GhPickupEligibilityService;
use App\Services\GeneralHouse\Payments\GhOrderFinancialSummaryService;
use App\Support\GeneralHouse\GhCatalogStatus;
use App\Support\GeneralHouse\GhCustomerType;
use App\Support\GeneralHouse\GhOrderAccess;
use App\Support\GeneralHouse\GhOrderBoardTab;
use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function __construct(
        private readonly GhOrderService $orders,
        private readonly GhDriverEligibilityService $drivers,
        private readonly GhPickupEligibilityService $eligibility,
        private readonly GhDriverWorkspaceService $workspace,
        private readonly GhOrderBoardService $board,
        private readonly GhOrderWarningService $orderWarnings,
        private readonly GhOrderManualTransitionService $manualTransitions,
        private readonly GhOrderDeletionService $deletions,
        private readonly GhOrderFinancialSummaryService $financialSummary,
        private readonly GhZoneService $zoneService,
        private readonly GhCustomerAddressService $customerAddresses,
        private readonly GhDriverRouteSequenceService $sequences,
        private readonly GhOrderAcceptanceService $acceptance,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        $this->authorize('viewAny', GhOrder::class);

        $opsDriverId = (int) $request->query('ops_driver_id', 0);
        $requestedTab = $request->query('tab');
        if (GhOrderBoardTab::isObsoleteAttention(is_string($requestedTab) ? $requestedTab : null)) {
            return redirect()->route('gh.orders.index', array_filter([
                'tab' => GhOrderBoardTab::PICKUP,
                'q' => $request->query('q'),
                'zone_id' => $request->query('zone_id'),
                'ops_driver_id' => $opsDriverId > 0 ? $opsDriverId : null,
            ], fn ($v) => $v !== null && $v !== ''));
        }
        $tab = $requestedTab === null || $requestedTab === ''
            ? ($opsDriverId > 0 ? GhOrderBoardTab::DAILY_MOVEMENT : GhOrderBoardTab::PICKUP)
            : GhOrderBoardTab::normalize((string) $requestedTab);

        $mode = strtolower(trim((string) $request->query('mode', '')));
        if ($opsDriverId < 1 && ($tab === GhOrderBoardTab::DAILY_MOVEMENT || $mode === 'sequence')) {
            return redirect()->route('gh.orders.index', array_filter([
                'tab' => GhOrderBoardTab::PICKUP,
                'q' => $request->query('q'),
                'zone_id' => $request->query('zone_id'),
                'ops_driver_id' => $request->query('ops_driver_id'),
            ], fn ($v) => $v !== null && $v !== ''));
        }
        // GH-09 V2: primary editor is Daily Movement mixed sequence; Pickup/Delivery redirect.
        if ($mode === 'sequence' && in_array($tab, [GhOrderBoardTab::PICKUP, GhOrderBoardTab::DELIVERY], true)) {
            return redirect()->route('gh.orders.index', array_filter([
                'tab' => GhOrderBoardTab::DAILY_MOVEMENT,
                'mode' => 'sequence',
                'q' => $request->query('q'),
                'zone_id' => $request->query('zone_id'),
                'ops_driver_id' => $request->query('ops_driver_id'),
                'pickup_driver_id' => $request->query('pickup_driver_id'),
                'delivery_driver_id' => $request->query('delivery_driver_id'),
            ], fn ($v) => $v !== null && $v !== ''));
        }
        if ($mode === 'sequence' && $tab !== GhOrderBoardTab::DAILY_MOVEMENT) {
            $mode = '';
        }

        $filters = [
            'tab' => $tab,
            'mode' => $mode,
            'q' => trim((string) $request->query('q', '')),
            'reference' => trim((string) $request->query('reference', '')),
            'customer' => trim((string) $request->query('customer', '')),
            'status' => trim((string) $request->query('status', '')),
            'zone_id' => $request->query('zone_id', ''),
            'ops_driver_id' => $opsDriverId > 0 ? $opsDriverId : '',
            'pickup_driver_id' => $request->query('pickup_driver_id', ''),
            'delivery_driver_id' => $request->query('delivery_driver_id', ''),
            'created_from' => trim((string) $request->query('created_from', '')),
            'created_to' => trim((string) $request->query('created_to', '')),
            'pickup_from' => trim((string) $request->query('pickup_from', '')),
            'pickup_to' => trim((string) $request->query('pickup_to', '')),
            'sequence_driver_user_id' => $opsDriverId > 0 ? $opsDriverId : $request->query('sequence_driver_user_id', ''),
            'page' => max(1, (int) $request->query('page', 1)),
        ];

        return view('gh.orders.index', [
            'board' => $this->board->boardForAdmin($filters),
            'filters' => $filters,
            'zones' => GhZone::query()->orderBy('sort_order')->orderBy('name_ar')->get(),
            'drivers' => $this->drivers->eligibleDrivers(),
        ]);
    }

    public function accept(AcceptGhOrderRequest $request, GhOrder $order): RedirectResponse|JsonResponse
    {
        $fresh = $this->acceptance->accept($order, $request->user());

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => __('gh.flash.order_accepted'),
                'order_id' => (int) $fresh->id,
                'status' => (string) $fresh->status,
            ]);
        }

        return back()->with('success', __('gh.flash.order_accepted'));
    }

    public function applySequence(ApplyGhDriverRouteSequenceRequest $request): JsonResponse
    {
        $data = $request->validated();

        // GH-09 V2 global mixed apply (preferred).
        if (isset($data['groups'][0]['tasks']) || array_key_exists('filter_driver_user_id', $data)) {
            $result = app(GhOpsGlobalSequenceService::class)->apply(
                $request->user(),
                $data['groups'],
                (int) $data['expected_revision'],
                isset($data['filter_driver_user_id']) ? (int) $data['filter_driver_user_id'] : null,
                null,
                array_values($data['arranged_pending_keys'] ?? []),
            );

            return response()->json(['ok' => true] + $result);
        }

        // Legacy phase+driver payload → filtered merge into global.
        $driver = User::query()->findOrFail((int) $data['driver_user_id']);
        $result = $this->sequences->apply(
            $request->user(),
            $driver,
            (string) $data['list_type'],
            $data['groups'],
            (int) $data['expected_revision'],
        );

        return response()->json(['ok' => true] + $result);
    }

    public function undoSequence(UndoGhDriverRouteSequenceRequest $request): JsonResponse
    {
        $data = $request->validated();
        $result = app(GhOpsGlobalSequenceService::class)->undo(
            $request->user(),
            (int) $data['expected_revision'],
        );

        return response()->json(['ok' => true] + $result);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', GhOrder::class);

        $customerId = (int) $request->query('customer_id', 0);
        $customer = $customerId > 0
            ? GhCustomer::query()->with('addresses.zone.geoArea')->find($customerId)
            : null;
        if ($customer !== null && $customer->status !== GhCatalogStatus::ACTIVE) {
            $customer = null;
        }

        $addressCards = $customer !== null
            ? $this->customerAddresses->orderSelectionCards($customer)
            : [];
        $preferredAddressId = $customer !== null
            ? $this->customerAddresses->preferredSelectableAddressId($addressCards)
            : null;

        return view('gh.orders.form', [
            'order' => null,
            'customer' => $customer,
            'serviceableZones' => $this->zoneService->serviceableOptions(),
            'zones' => $this->zoneService->activeOrdered(),
            'drivers' => $this->drivers->eligibleDrivers(),
            'fullEdit' => true,
            'customerTypes' => GhCustomerType::ALL,
            'customerSearchUrl' => route('gh.customers.search'),
            'addressCards' => $addressCards,
            'preferredAddressId' => $preferredAddressId,
            'addressStoreUrl' => $customer !== null
                ? route('gh.customers.addresses.store', $customer)
                : null,
        ]);
    }

    public function store(StoreGhOrderRequest $request): RedirectResponse
    {
        $order = $this->orders->create($request->validated(), $request->user());

        return redirect()
            ->route('gh.orders.index')
            ->with('success', __('gh.flash.order_created'));
    }

    public function show(GhOrder $order): View
    {
        $this->authorize('view', $order);
        $order->load([
            'customer',
            'address.zone',
            'zone',
            'contract',
            'lines',
            'receivedLines',
            'invoice',
            'attempts.actor',
            'pickupDriver',
            'deliveryDriver',
            'pickupConfirmedByUser',
            'deliveredByUser',
            'assignments.driver',
            'assignments.assignedByUser',
            'events.actor',
        ]);

        $user = request()->user();

        $audience = GhOrderAccess::mayOperate($user)
            ? GhOrderWarningService::AUDIENCE_ADMIN
            : GhOrderWarningService::AUDIENCE_DRIVER;

        return view('gh.orders.show', [
            'order' => $order,
            'drivers' => $this->drivers->eligibleDrivers(),
            'eligibility' => $this->eligibility,
            'canConfirmPickup' => GhOrderAccess::mayConfirmPickup($user, $order)
                && ! $this->acceptance->isPendingArrangement($order),
            'canAcceptOrder' => $order->status === GhOrderStatus::ACTION
                && GhOrderAccess::mayAcceptOrder($user, $order),
            'pickupPendingArrangement' => $this->acceptance->isPendingArrangement($order),
            'canConfirmDelivery' => GhOrderAccess::mayConfirmDelivery($user, $order)
                && $order->status === GhOrderStatus::DELIVERY,
            'canManageLogistics' => GhOrderAccess::mayAssignDrivers($user),
            'canDeleteOrder' => $this->deletions->isDeletable($user, $order),
            'displayTz' => $this->eligibility->displayTimezone($order->timezone),
            'warnings' => $this->orderWarnings->forOrder($order, $audience),
            'manualStatusDestinations' => GhOrderAccess::mayManage($user)
                ? $this->manualTransitions->permittedDestinations($order)
                : [],
            'manualStatusReasonFlags' => GhOrderAccess::mayManage($user)
                ? collect($this->manualTransitions->permittedDestinations($order))
                    ->mapWithKeys(fn (string $to) => [$to => $this->manualTransitions->requiresReason($order, $to)])
                    ->all()
                : [],
            'autoPromoteHeld' => (bool) $order->auto_promote_held,
            'financial' => GhOrderAccess::mayOperate($user) ? $this->financialSummary->forOrder($order) : null,
        ]);
    }

    public function history(GhOrder $order): View
    {
        $this->authorize('view', $order);
        $order->load(['events.actor', 'customer']);

        return view('gh.orders.history', ['order' => $order]);
    }

    public function edit(GhOrder $order): View
    {
        $this->authorize('update', $order);
        $order->load(['customer.addresses.zone.geoArea', 'lines', 'address', 'pickupDriver', 'deliveryDriver']);

        $addressCards = $this->customerAddresses->orderSelectionCards($order->customer);
        $preferredAddressId = $this->customerAddresses->preferredSelectableAddressId($addressCards);

        return view('gh.orders.form', [
            'order' => $order,
            'customer' => $order->customer,
            'customers' => collect([$order->customer]),
            'serviceableZones' => $this->zoneService->serviceableOptions(),
            'zones' => $this->zoneService->activeOrdered(),
            'drivers' => $this->drivers->eligibleDrivers(),
            'fullEdit' => $order->isEditableOperationally(),
            'customerTypes' => GhCustomerType::ALL,
            'customerSearchUrl' => route('gh.customers.search'),
            'addressCards' => $addressCards,
            'preferredAddressId' => old('address_id', $order->address_id) ?: $preferredAddressId,
            'addressStoreUrl' => route('gh.customers.addresses.store', $order->customer),
        ]);
    }

    public function update(UpdateGhOrderRequest $request, GhOrder $order): RedirectResponse
    {
        $this->authorize('update', $order);

        if ($order->isEditableOperationally()) {
            $this->orders->update($order, $request->validated(), $request->user());
        } else {
            $this->orders->updateRestricted($order, $request->validated(), $request->user());
        }

        return redirect()
            ->route('gh.orders.index')
            ->with('success', __('gh.flash.order_updated'));
    }
}
