<?php

namespace App\Services\GeneralHouse\Catalog;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerOfferingPrice;
use App\Models\GeneralHouse\GhPriceList;
use App\Models\GeneralHouse\GhProductOffering;
use App\Support\GeneralHouse\GhCatalogStatus;
use App\Support\GeneralHouse\GhCustomerType;
use App\Support\GeneralHouse\GhMoney;
use Illuminate\Validation\ValidationException;

/**
 * GH-14: assign reusable price lists and manage B2C per-customer overrides.
 */
class GhCustomerPricingService
{
    public function __construct(
        private readonly GhSellableCatalogService $sellable,
    ) {}

    public function assignPriceList(GhCustomer $customer, ?int $priceListId): GhCustomer
    {
        if ($customer->type !== GhCustomerType::B2C) {
            throw ValidationException::withMessages([
                'price_list_id' => [__('gh.errors.price_list_b2c_only')],
            ]);
        }

        if ($priceListId === null || $priceListId < 1) {
            $customer->price_list_id = null;
            $customer->save();

            return $customer->fresh();
        }

        $list = GhPriceList::query()->find($priceListId);
        if ($list === null || ! $list->isActive()) {
            throw ValidationException::withMessages([
                'price_list_id' => [__('gh.errors.price_list_missing')],
            ]);
        }

        $customer->price_list_id = $list->id;
        $customer->save();

        return $customer->fresh(['priceList']);
    }

    /**
     * @param  array{offering_id: int, unit_price: mixed, currency?: string, status?: string}  $data
     */
    public function upsertOverride(GhCustomer $customer, array $data): GhCustomerOfferingPrice
    {
        if ($customer->type !== GhCustomerType::B2C) {
            throw ValidationException::withMessages([
                'customer_id' => [__('gh.errors.price_override_b2c_only')],
            ]);
        }

        $offeringId = (int) $data['offering_id'];
        $offering = GhProductOffering::query()->find($offeringId);
        if ($offering === null || ! $this->sellable->isSellable($offering)) {
            throw ValidationException::withMessages([
                'offering_id' => [__('gh.errors.offering_not_sellable')],
            ]);
        }

        $price = GhMoney::of($data['unit_price'] ?? '0');
        if (GhMoney::cmp($price, '0') < 0) {
            throw ValidationException::withMessages([
                'unit_price' => [__('gh.errors.invoice_unit_price_invalid')],
            ]);
        }

        $row = GhCustomerOfferingPrice::query()->firstOrNew([
            'customer_id' => $customer->id,
            'offering_id' => $offeringId,
        ]);
        $row->unit_price = $price;
        $row->currency = strtoupper(trim((string) ($data['currency'] ?? 'AED'))) ?: 'AED';
        $row->status = $data['status'] ?? GhCatalogStatus::ACTIVE;
        $row->save();

        return $row->fresh(['offering.product', 'offering.treatment']);
    }

    public function deleteOverride(GhCustomer $customer, GhCustomerOfferingPrice $row): void
    {
        if ((int) $row->customer_id !== (int) $customer->id) {
            throw ValidationException::withMessages([
                'override' => [__('gh.errors.price_override_mismatch')],
            ]);
        }
        $row->delete();
    }
}
