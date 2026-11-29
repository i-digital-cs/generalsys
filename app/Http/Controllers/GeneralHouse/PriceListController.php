<?php

namespace App\Http\Controllers\GeneralHouse;

use App\Http\Controllers\Controller;
use App\Http\Requests\GeneralHouse\StoreGhPriceListOfferingRequest;
use App\Http\Requests\GeneralHouse\StoreGhPriceListRequest;
use App\Http\Requests\GeneralHouse\UpdateGhPriceListRequest;
use App\Models\GeneralHouse\GhPriceList;
use App\Models\GeneralHouse\GhPriceListOffering;
use App\Services\GeneralHouse\Catalog\GhPriceListService;
use App\Services\GeneralHouse\Catalog\GhSellableCatalogService;
use App\Support\GeneralHouse\GhCatalogStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PriceListController extends Controller
{
    public function __construct(
        private readonly GhPriceListService $lists,
        private readonly GhSellableCatalogService $sellable,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', GhPriceList::class);

        return view('gh.price-lists.index', [
            'lists' => $this->lists->paginate([
                'q' => (string) $request->query('q', ''),
                'status' => (string) $request->query('status', ''),
            ]),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', GhPriceList::class);

        return view('gh.price-lists.form', [
            'list' => null,
            'statuses' => GhCatalogStatus::ALL,
        ]);
    }

    public function store(StoreGhPriceListRequest $request): RedirectResponse
    {
        $list = $this->lists->create($request->validated());

        return redirect()
            ->route('gh.price-lists.show', $list)
            ->with('success', __('gh.flash.price_list_created'));
    }

    public function show(GhPriceList $priceList): View
    {
        $this->authorize('view', $priceList);
        $priceList->load(['offerings.offering.product', 'offerings.offering.treatment']);

        return view('gh.price-lists.show', [
            'list' => $priceList,
            'sellableOfferings' => $this->sellable->activeOfferings(),
            'statuses' => GhCatalogStatus::ALL,
        ]);
    }

    public function edit(GhPriceList $priceList): View
    {
        $this->authorize('update', $priceList);

        return view('gh.price-lists.form', [
            'list' => $priceList,
            'statuses' => GhCatalogStatus::ALL,
        ]);
    }

    public function update(UpdateGhPriceListRequest $request, GhPriceList $priceList): RedirectResponse
    {
        $this->lists->update($priceList, $request->validated());

        return redirect()
            ->route('gh.price-lists.show', $priceList)
            ->with('success', __('gh.flash.price_list_updated'));
    }

    public function destroy(GhPriceList $priceList): RedirectResponse
    {
        $this->authorize('delete', $priceList);
        $this->lists->delete($priceList);

        return redirect()
            ->route('gh.price-lists.index')
            ->with('success', __('gh.flash.price_list_deleted'));
    }

    public function storeOffering(StoreGhPriceListOfferingRequest $request, GhPriceList $priceList): RedirectResponse
    {
        $this->authorize('update', $priceList);
        $this->lists->upsertOffering($priceList, $request->validated());

        return redirect()
            ->route('gh.price-lists.show', $priceList)
            ->with('success', __('gh.flash.price_list_offering_saved'));
    }

    public function destroyOffering(GhPriceList $priceList, GhPriceListOffering $priceListOffering): RedirectResponse
    {
        $this->authorize('update', $priceList);
        $this->lists->deleteOffering($priceList, $priceListOffering);

        return redirect()
            ->route('gh.price-lists.show', $priceList)
            ->with('success', __('gh.flash.price_list_offering_deleted'));
    }
}
