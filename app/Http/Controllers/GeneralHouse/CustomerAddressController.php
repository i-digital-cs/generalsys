<?php

namespace App\Http\Controllers\GeneralHouse;

use App\Http\Controllers\Controller;
use App\Http\Requests\GeneralHouse\ResolveGhMapsLinkRequest;
use App\Http\Requests\GeneralHouse\StoreGhCustomerAddressRequest;
use App\Http\Requests\GeneralHouse\UpdateGhCustomerAddressLocationRequest;
use App\Http\Requests\GeneralHouse\UpdateGhCustomerAddressRequest;
use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Services\GeneralHouse\Customers\GhCustomerAddressService;
use App\Services\GeneralHouse\Customers\GhMapsShortLinkResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class CustomerAddressController extends Controller
{
    public function __construct(
        private readonly GhCustomerAddressService $addresses,
        private readonly GhMapsShortLinkResolver $mapsLinks,
    ) {}

    public function store(StoreGhCustomerAddressRequest $request, GhCustomer $customer): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $customer);
        $address = $this->addresses->create($customer, $request->validated());

        if ($request->expectsJson()) {
            $customer->unsetRelation('addresses');
            $cards = $this->addresses->orderSelectionCards($customer->fresh());
            $card = collect($cards)->firstWhere('id', $address->id);

            return response()->json([
                'data' => $card,
                'addresses' => $cards,
                'preferred_address_id' => $this->addresses->preferredSelectableAddressId($cards),
            ], 201);
        }

        return redirect()
            ->route('gh.customers.show', $customer)
            ->with('success', __('gh.flash.address_created'));
    }

    public function update(UpdateGhCustomerAddressRequest $request, GhCustomer $customer, GhCustomerAddress $address): RedirectResponse
    {
        $this->authorize('update', $customer);
        abort_unless($address->customer_id === $customer->id, 404);
        $this->addresses->update($address, $request->validated(), $request->user());

        return redirect()
            ->route('gh.customers.show', $customer)
            ->with('success', __('gh.flash.address_updated'));
    }

    public function destroy(GhCustomer $customer, GhCustomerAddress $address): RedirectResponse
    {
        $this->authorize('update', $customer);
        abort_unless($address->customer_id === $customer->id, 404);
        $this->addresses->delete($address);

        return redirect()
            ->route('gh.customers.show', $customer)
            ->with('success', __('gh.flash.address_deleted'));
    }

    public function makeDefault(GhCustomer $customer, GhCustomerAddress $address): RedirectResponse
    {
        $this->authorize('update', $customer);
        abort_unless($address->customer_id === $customer->id, 404);
        $this->addresses->makeDefault($address);

        return redirect()
            ->route('gh.customers.show', $customer)
            ->with('success', __('gh.flash.address_default_set'));
    }

    /** Coords-only update — allowed even when the address is referenced by orders. */
    public function updateLocation(
        UpdateGhCustomerAddressLocationRequest $request,
        GhCustomer $customer,
        GhCustomerAddress $address,
    ): RedirectResponse {
        $this->authorize('update', $customer);
        abort_unless($address->customer_id === $customer->id, 404);
        $this->addresses->updateLocationOnly($address, $request->validated(), $request->user());

        return redirect()
            ->route('gh.customers.show', $customer)
            ->with('success', __('gh.flash.address_location_updated'));
    }

    /** Clear GPS only — textual address preserved. */
    public function clearLocation(GhCustomer $customer, GhCustomerAddress $address): RedirectResponse
    {
        $this->authorize('update', $customer);
        abort_unless($address->customer_id === $customer->id, 404);
        $this->addresses->clearLocation($address, request()->user());

        return redirect()
            ->route('gh.customers.show', $customer)
            ->with('success', __('gh.flash.address_location_cleared'));
    }

    /** Parse / resolve a Google Maps URL to coordinates (Manager + Customer Care). */
    public function resolveMapsLink(ResolveGhMapsLinkRequest $request): JsonResponse
    {
        $resolved = $this->mapsLinks->resolve((string) $request->validated('maps_url'));

        return response()->json([
            'latitude' => $resolved['lat'],
            'longitude' => $resolved['lng'],
            'resolved_url' => $resolved['resolved_url'] ?? null,
        ]);
    }
}
