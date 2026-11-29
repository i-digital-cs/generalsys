<?php

namespace App\Http\Controllers\GeneralHouse;

use App\Http\Controllers\Controller;
use App\Http\Requests\GeneralHouse\AssignGhCustomerPriceListRequest;
use App\Http\Requests\GeneralHouse\SearchGhCustomersRequest;
use App\Http\Requests\GeneralHouse\StoreGhCustomerOfferingPriceRequest;
use App\Http\Requests\GeneralHouse\StoreGhCustomerRequest;
use App\Http\Requests\GeneralHouse\UpdateGhCustomerRequest;
use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerOfferingPrice;
use App\Services\GeneralHouse\Catalog\GhCustomerPricingService;
use App\Services\GeneralHouse\Catalog\GhPriceListService;
use App\Services\GeneralHouse\Catalog\GhSellableCatalogService;
use App\Services\GeneralHouse\Customers\GhCustomerAddressService;
use App\Services\GeneralHouse\Customers\GhCustomerService;
use App\Services\GeneralHouse\Customers\GhGeoAreaService;
use App\Services\GeneralHouse\Customers\GhZoneService;
use App\Support\GeneralHouse\GhCatalogAccess;
use App\Support\GeneralHouse\GhCustomerType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function __construct(
        private readonly GhCustomerService $customers,
        private readonly GhZoneService $zones,
        private readonly GhCustomerAddressService $addresses,
        private readonly GhGeoAreaService $geoAreas,
        private readonly GhCustomerPricingService $customerPricing,
        private readonly GhPriceListService $priceLists,
        private readonly GhSellableCatalogService $sellable,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', GhCustomer::class);
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => (string) $request->query('status', ''),
            'type' => (string) $request->query('type', ''),
        ];

        return view('gh.customers.index', [
            'rows' => $this->customers->paginate($filters),
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', GhCustomer::class);

        return view('gh.customers.form', [
            'customer' => null,
            'serviceableZones' => $this->zones->serviceableOptions(),
        ]);
    }

    public function lookup(Request $request): JsonResponse
    {
        $this->authorize('create', GhCustomer::class);

        $exceptId = $request->filled('except_id') ? (int) $request->query('except_id') : null;

        return response()->json($this->customers->lookupDuplicates(
            $request->query('phone'),
            $request->query('name_ar'),
            $request->query('name_en'),
            $exceptId > 0 ? $exceptId : null,
        ));
    }

    /** GH-06/12/13: live customer selector (browse + search; ACTIVE; optional type filter). */
    public function search(SearchGhCustomersRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $limit = (int) ($validated['limit'] ?? GhCustomerService::SELECTOR_LIMIT);
        $type = (string) ($validated['type'] ?? '');

        return response()->json([
            'data' => $this->customers->searchSelector(
                (string) ($validated['q'] ?? ''),
                $limit > 0 ? $limit : GhCustomerService::SELECTOR_LIMIT,
                $type,
            ),
        ]);
    }

    public function store(StoreGhCustomerRequest $request): RedirectResponse
    {
        $customer = $this->customers->create($request->validated());

        return redirect()
            ->route('gh.customers.index')
            ->with('success', __('gh.flash.customer_created'));
    }

    public function show(GhCustomer $customer): View
    {
        $this->authorize('view', $customer);
        $customer->load([
            'addresses.zone.geoArea',
            'contracts' => fn ($q) => $q->orderByDesc('effective_from'),
            'priceList',
            'offeringPrices.offering.product',
            'offeringPrices.offering.treatment',
        ]);

        $addressMeta = [];
        foreach ($customer->addresses as $address) {
            $geo = $address->zone?->geoArea;
            $addressMeta[$address->id] = [
                'path' => $geo ? $this->geoAreas->breadcrumb($geo) : ($address->zone?->localizedName() ?? '—'),
                'referenced' => $this->addresses->isReferencedByOrders($address),
                'full_address' => $address->fullAddressText(),
            ];
        }

        return view('gh.customers.show', [
            'customer' => $customer,
            'serviceableZones' => $this->zones->serviceableOptions(),
            'addressMeta' => $addressMeta,
            'mayManagePricing' => GhCatalogAccess::mayManage(request()->user()),
            'priceListOptions' => $customer->type === GhCustomerType::B2C
                ? $this->priceLists->activeOptions()
                : [],
            'sellableOfferings' => $customer->type === GhCustomerType::B2C
                ? $this->sellable->activeOfferings()
                : collect(),
        ]);
    }

    public function assignPriceList(AssignGhCustomerPriceListRequest $request, GhCustomer $customer): RedirectResponse
    {
        $this->authorize('update', $customer);
        $validated = $request->validated();
        $listId = isset($validated['price_list_id']) && $validated['price_list_id'] !== ''
            ? (int) $validated['price_list_id']
            : null;
        $this->customerPricing->assignPriceList($customer, $listId);

        return redirect()
            ->route('gh.customers.show', $customer)
            ->with('success', __('gh.flash.customer_price_list_assigned'));
    }

    public function storeOfferingPrice(StoreGhCustomerOfferingPriceRequest $request, GhCustomer $customer): RedirectResponse
    {
        $this->authorize('update', $customer);
        $this->customerPricing->upsertOverride($customer, $request->validated());

        return redirect()
            ->route('gh.customers.show', $customer)
            ->with('success', __('gh.flash.customer_price_override_saved'));
    }

    public function destroyOfferingPrice(GhCustomer $customer, GhCustomerOfferingPrice $offeringPrice): RedirectResponse
    {
        $this->authorize('update', $customer);
        abort_unless(GhCatalogAccess::mayManage(request()->user()), 403);
        $this->customerPricing->deleteOverride($customer, $offeringPrice);

        return redirect()
            ->route('gh.customers.show', $customer)
            ->with('success', __('gh.flash.customer_price_override_deleted'));
    }

    public function edit(GhCustomer $customer): View
    {
        $this->authorize('update', $customer);

        return view('gh.customers.form', [
            'customer' => $customer,
            'serviceableZones' => [],
        ]);
    }

    public function update(UpdateGhCustomerRequest $request, GhCustomer $customer): RedirectResponse
    {
        $this->authorize('update', $customer);
        $this->customers->update($customer, $request->validated());

        return redirect()
            ->route('gh.customers.index')
            ->with('success', __('gh.flash.customer_updated'));
    }

    public function destroy(GhCustomer $customer): RedirectResponse
    {
        $this->authorize('delete', $customer);
        $this->customers->delete($customer);

        return redirect()->route('gh.customers.index')->with('success', __('gh.flash.customer_deleted'));
    }
}
