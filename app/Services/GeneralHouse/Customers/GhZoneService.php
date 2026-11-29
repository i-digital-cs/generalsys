<?php

namespace App\Services\GeneralHouse\Customers;

use App\Models\GeneralHouse\GhGeoArea;
use App\Models\GeneralHouse\GhInvoice;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhZone;
use App\Support\GeneralHouse\GhCatalogStatus;
use App\Support\GeneralHouse\GhMinOrderPolicy;
use App\Support\GeneralHouse\GhMoney;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GhZoneService
{
    public function __construct(private readonly GhGeoAreaService $geoAreas) {}

    /**
     * @param  array{q?: string, status?: string, geo_area_id?: int|string, emirate_id?: int|string}  $filters
     * @return LengthAwarePaginator<int, GhZone>
     */
    public function paginate(array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $perPage = max(1, min(50, $perPage));
        $q = GhZone::query()
            ->with(['emirate', 'geoArea'])
            ->orderBy('sort_order')
            ->orderBy('name_en');

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $like = '%'.$search.'%';
            $q->where(function ($inner) use ($like) {
                $inner->where('name_ar', 'like', $like)->orWhere('name_en', 'like', $like);
            });
        }

        $status = (string) ($filters['status'] ?? '');
        if (in_array($status, GhCatalogStatus::ALL, true)) {
            $q->where('status', $status);
        }

        if (($filters['geo_area_id'] ?? '') !== '' && $filters['geo_area_id'] !== null) {
            $q->where('geo_area_id', (int) $filters['geo_area_id']);
        }

        if (($filters['emirate_id'] ?? '') !== '' && $filters['emirate_id'] !== null) {
            $q->where('emirate_id', (int) $filters['emirate_id']);
        }

        return $q->paginate($perPage)->withQueryString();
    }

    /** @return Collection<int, GhZone> */
    public function activeOrdered(): Collection
    {
        return GhZone::query()
            ->with(['emirate', 'geoArea.parent'])
            ->where('status', GhCatalogStatus::ACTIVE)
            ->whereNotNull('geo_area_id')
            ->orderBy('sort_order')
            ->orderBy('name_en')
            ->get();
    }

    /** @return Collection<int, GhZone> */
    public function allOrdered(): Collection
    {
        return GhZone::query()
            ->with(['emirate', 'geoArea'])
            ->orderBy('sort_order')
            ->orderBy('name_en')
            ->get();
    }

    /**
     * Serviceable zones for address pickers (active + mapped geo).
     *
     * @return list<array{zone_id: int, geo_area_id: int, name_ar: string, name_en: string, path_ar: string, path_en: string, min_order_amount: string, min_order_policy: string}>
     */
    public function serviceableOptions(): array
    {
        $options = [];
        foreach ($this->activeOrdered() as $zone) {
            if ($zone->geoArea === null) {
                continue;
            }
            $options[] = [
                'zone_id' => (int) $zone->id,
                'geo_area_id' => (int) $zone->geo_area_id,
                'name_ar' => (string) $zone->name_ar,
                'name_en' => (string) $zone->name_en,
                'path_ar' => $this->geoAreas->breadcrumb($zone->geoArea, 'ar'),
                'path_en' => $this->geoAreas->breadcrumb($zone->geoArea, 'en'),
                'min_order_amount' => (string) $zone->min_order_amount,
                'min_order_policy' => (string) $zone->min_order_policy,
            ];
        }

        return $options;
    }

    /**
     * @param  array{geo_area_id: int, name_ar?: string, name_en?: string, min_order_amount?: mixed, min_order_policy?: string, status?: string, sort_order?: int}  $data
     */
    public function create(array $data): GhZone
    {
        return DB::transaction(function () use ($data) {
            $geo = GhGeoArea::query()->find((int) $data['geo_area_id']);
            if ($geo === null) {
                throw ValidationException::withMessages([
                    'geo_area_id' => [__('gh.errors.geo_parent_missing')],
                ]);
            }

            $this->assertGeoEligibleForService($geo);

            if (GhZone::query()->where('geo_area_id', $geo->id)->exists()) {
                throw ValidationException::withMessages([
                    'geo_area_id' => [__('gh.errors.zone_geo_already_attached')],
                ]);
            }

            $emirateId = $this->geoAreas->resolveLegacyEmirateId($geo);
            $nameAr = (string) ($data['name_ar'] ?? $geo->name_ar);
            $nameEn = (string) ($data['name_en'] ?? $geo->name_en);
            $this->assertUniqueNames($emirateId, $nameAr, $nameEn);

            return GhZone::query()->create([
                'emirate_id' => $emirateId,
                'geo_area_id' => $geo->id,
                'name_ar' => $nameAr,
                'name_en' => $nameEn,
                'min_order_amount' => $this->normalizeAmount($data['min_order_amount'] ?? 0),
                'min_order_policy' => $this->normalizePolicy($data['min_order_policy'] ?? GhMinOrderPolicy::DEFAULT),
                'status' => $data['status'] ?? GhCatalogStatus::ACTIVE,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
            ]);
        });
    }

    /**
     * @param  array{geo_area_id?: int, name_ar: string, name_en: string, min_order_amount?: mixed, min_order_policy?: string, status?: string, sort_order?: int}  $data
     */
    public function update(GhZone $zone, array $data): GhZone
    {
        return DB::transaction(function () use ($zone, $data) {
            $geoAreaId = (int) ($data['geo_area_id'] ?? $zone->geo_area_id);
            $geo = GhGeoArea::query()->find($geoAreaId);
            if ($geo === null) {
                throw ValidationException::withMessages([
                    'geo_area_id' => [__('gh.errors.geo_parent_missing')],
                ]);
            }

            $this->assertGeoEligibleForService($geo);

            $other = GhZone::query()
                ->where('geo_area_id', $geo->id)
                ->where('id', '!=', $zone->id)
                ->exists();
            if ($other) {
                throw ValidationException::withMessages([
                    'geo_area_id' => [__('gh.errors.zone_geo_already_attached')],
                ]);
            }

            $emirateId = $this->geoAreas->resolveLegacyEmirateId($geo);
            $this->assertUniqueNames($emirateId, (string) $data['name_ar'], (string) $data['name_en'], $zone->id);

            $zone->update([
                'emirate_id' => $emirateId,
                'geo_area_id' => $geo->id,
                'name_ar' => $data['name_ar'],
                'name_en' => $data['name_en'],
                'min_order_amount' => $this->normalizeAmount($data['min_order_amount'] ?? $zone->min_order_amount),
                'min_order_policy' => $this->normalizePolicy($data['min_order_policy'] ?? $zone->min_order_policy),
                'status' => $data['status'] ?? $zone->status,
                'sort_order' => (int) ($data['sort_order'] ?? $zone->sort_order),
            ]);

            return $zone->refresh();
        });
    }

    public function delete(GhZone $zone): void
    {
        if ($zone->addresses()->exists()) {
            throw ValidationException::withMessages([
                'zone' => [__('gh.errors.zone_has_addresses')],
            ]);
        }

        if (GhOrder::query()->where('zone_id', $zone->id)->exists()) {
            throw ValidationException::withMessages([
                'zone' => [__('gh.errors.zone_has_orders')],
            ]);
        }

        if (GhInvoice::query()->where('zone_id', $zone->id)->exists()) {
            throw ValidationException::withMessages([
                'zone' => [__('gh.errors.zone_has_invoices')],
            ]);
        }

        $zone->delete();
    }

    public function assertEligibleZoneId(int $zoneId): GhZone
    {
        $zone = GhZone::query()->with('geoArea')->find($zoneId);
        if ($zone === null || $zone->geo_area_id === null) {
            throw ValidationException::withMessages([
                'zone_id' => [__('gh.errors.zone_missing')],
            ]);
        }
        if ($zone->status !== GhCatalogStatus::ACTIVE) {
            throw ValidationException::withMessages([
                'zone_id' => [__('gh.errors.zone_not_serviceable')],
            ]);
        }

        return $zone;
    }

    /** Active zone mapped to geo — used for order-create address eligibility cards. */
    public function isServiceableZoneId(int $zoneId): bool
    {
        $zone = GhZone::query()->find($zoneId);

        return $zone !== null
            && $zone->geo_area_id !== null
            && $zone->status === GhCatalogStatus::ACTIVE;
    }

    /**
     * Resolve zone by geo path (preferred) or unambiguous English zone name.
     */
    public function resolveIdByGeoPathOrName(string $zoneNameEn, ?string $geoPathEn = null): int
    {
        if ($geoPathEn !== null && trim($geoPathEn) !== '') {
            $geo = $this->geoAreas->resolveByPathEn($geoPathEn);
            $zoneId = GhZone::query()->where('geo_area_id', $geo->id)->value('id');
            if ($zoneId === null) {
                throw ValidationException::withMessages([
                    'zone_id' => [__('gh.errors.zone_missing')],
                ]);
            }

            return (int) $zoneId;
        }

        $zoneName = mb_strtolower(trim($zoneNameEn));
        $ids = GhZone::query()->whereRaw('LOWER(name_en) = ?', [$zoneName])->pluck('id');
        if ($ids->count() === 1) {
            return (int) $ids->first();
        }
        if ($ids->isEmpty()) {
            throw ValidationException::withMessages([
                'zone_id' => [__('gh.errors.zone_missing')],
            ]);
        }

        throw ValidationException::withMessages([
            'zone_id' => [__('gh.errors.zone_name_ambiguous')],
        ]);
    }

    private function assertGeoEligibleForService(GhGeoArea $geo): void
    {
        if ($geo->status !== GhCatalogStatus::ACTIVE) {
            throw ValidationException::withMessages([
                'geo_area_id' => [__('gh.errors.geo_not_serviceable')],
            ]);
        }
    }

    private function assertUniqueNames(?int $emirateId, string $nameAr, string $nameEn, ?int $ignoreId = null): void
    {
        $enQ = GhZone::query()->whereRaw('LOWER(name_en) = ?', [mb_strtolower($nameEn)]);
        $arQ = GhZone::query()->where('name_ar', $nameAr);
        if ($emirateId === null) {
            $enQ->whereNull('emirate_id');
            $arQ->whereNull('emirate_id');
        } else {
            $enQ->where('emirate_id', $emirateId);
            $arQ->where('emirate_id', $emirateId);
        }

        if ($ignoreId !== null) {
            $enQ->where('id', '!=', $ignoreId);
            $arQ->where('id', '!=', $ignoreId);
        }

        if ($enQ->exists()) {
            throw ValidationException::withMessages([
                'name_en' => [__('gh.errors.zone_name_duplicate')],
            ]);
        }
        if ($arQ->exists()) {
            throw ValidationException::withMessages([
                'name_ar' => [__('gh.errors.zone_name_duplicate')],
            ]);
        }
    }

    private function normalizeAmount(mixed $raw): string
    {
        if (! is_numeric($raw) || GhMoney::cmp(GhMoney::of((string) $raw), '0') < 0) {
            throw ValidationException::withMessages([
                'min_order_amount' => [__('gh.errors.min_order_amount_invalid')],
            ]);
        }

        return GhMoney::of((string) $raw);
    }

    private function normalizePolicy(string $policy): string
    {
        if (! in_array($policy, GhMinOrderPolicy::ALL, true)) {
            throw ValidationException::withMessages([
                'min_order_policy' => [__('gh.errors.min_order_policy_invalid')],
            ]);
        }

        return $policy;
    }
}
