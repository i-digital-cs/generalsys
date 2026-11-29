<?php

namespace App\Services\GeneralHouse\Catalog;

use App\Models\GeneralHouse\GhPriceList;
use App\Models\GeneralHouse\GhPriceListOffering;
use App\Models\GeneralHouse\GhProductOffering;
use App\Support\GeneralHouse\GhCatalogStatus;
use App\Support\GeneralHouse\GhMoney;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GhPriceListService
{
    public function __construct(
        private readonly GhSellableCatalogService $sellable,
    ) {}

    /** @param  array{q?: string, status?: string}  $filters */
    public function paginate(array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $perPage = max(1, min(50, $perPage));
        $q = GhPriceList::query()->withCount(['offerings', 'customers'])->orderBy('name_ar');

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $like = '%'.$search.'%';
            $q->where(function ($outer) use ($like) {
                $outer->where('name_ar', 'like', $like)->orWhere('name_en', 'like', $like);
            });
        }

        $status = (string) ($filters['status'] ?? '');
        if (in_array($status, GhCatalogStatus::ALL, true)) {
            $q->where('status', $status);
        }

        return $q->paginate($perPage)->withQueryString();
    }

    /** @return list<array{id: int, label: string}> */
    public function activeOptions(): array
    {
        return GhPriceList::query()
            ->where('status', GhCatalogStatus::ACTIVE)
            ->orderBy('name_ar')
            ->get()
            ->map(fn (GhPriceList $list) => [
                'id' => (int) $list->id,
                'label' => $list->localizedName(),
            ])
            ->all();
    }

    /**
     * @param  array{name_ar: string, name_en?: ?string, status?: string, notes?: ?string}  $data
     */
    public function create(array $data): GhPriceList
    {
        return GhPriceList::query()->create([
            'name_ar' => trim((string) $data['name_ar']),
            'name_en' => $this->nullableString($data['name_en'] ?? null),
            'status' => $data['status'] ?? GhCatalogStatus::ACTIVE,
            'notes' => $this->nullableString($data['notes'] ?? null),
        ]);
    }

    /**
     * @param  array{name_ar: string, name_en?: ?string, status?: string, notes?: ?string}  $data
     */
    public function update(GhPriceList $list, array $data): GhPriceList
    {
        $list->fill([
            'name_ar' => trim((string) $data['name_ar']),
            'name_en' => $this->nullableString($data['name_en'] ?? null),
            'status' => $data['status'] ?? $list->status,
            'notes' => $this->nullableString($data['notes'] ?? null),
        ]);
        $list->save();

        return $list->fresh();
    }

    public function delete(GhPriceList $list): void
    {
        if ($list->customers()->exists()) {
            throw ValidationException::withMessages([
                'price_list' => [__('gh.errors.price_list_has_customers')],
            ]);
        }

        DB::transaction(function () use ($list) {
            $list->offerings()->delete();
            $list->delete();
        });
    }

    /**
     * @param  array{offering_id: int, unit_price: mixed, currency?: string, status?: string}  $data
     */
    public function upsertOffering(GhPriceList $list, array $data): GhPriceListOffering
    {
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

        $row = GhPriceListOffering::query()->firstOrNew([
            'price_list_id' => $list->id,
            'offering_id' => $offeringId,
        ]);
        $row->unit_price = $price;
        $row->currency = strtoupper(trim((string) ($data['currency'] ?? 'AED'))) ?: 'AED';
        $row->status = $data['status'] ?? GhCatalogStatus::ACTIVE;
        $row->save();

        return $row->fresh(['offering.product', 'offering.treatment']);
    }

    public function deleteOffering(GhPriceList $list, GhPriceListOffering $row): void
    {
        if ((int) $row->price_list_id !== (int) $list->id) {
            throw ValidationException::withMessages([
                'offering' => [__('gh.errors.price_list_offering_mismatch')],
            ]);
        }
        $row->delete();
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : $value;
    }
}
