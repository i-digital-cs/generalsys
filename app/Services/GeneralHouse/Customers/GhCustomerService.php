<?php

namespace App\Services\GeneralHouse\Customers;

use App\Models\GeneralHouse\GhCustomer;
use App\Support\GeneralHouse\GhCatalogStatus;
use App\Support\GeneralHouse\GhCustomerType;
use App\Support\GeneralHouse\GhPhone;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GhCustomerService
{
    public function __construct(
        private readonly GhCustomerAddressService $addresses,
    ) {}

    public const SELECTOR_LIMIT = 25;

    /**
     * @param  array{q?: string, status?: string, type?: string}  $filters
     * @return LengthAwarePaginator<int, GhCustomer>
     */
    public function paginate(array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $perPage = max(1, min(50, $perPage));
        $q = GhCustomer::query()->withCount('addresses')->orderBy('name_ar');

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $this->applyTextSearch($q, $search);
        }

        $status = (string) ($filters['status'] ?? '');
        if (in_array($status, GhCatalogStatus::ALL, true)) {
            $q->where('status', $status);
        }

        $type = (string) ($filters['type'] ?? '');
        if (in_array($type, GhCustomerType::ALL, true)) {
            $q->where('type', $type);
        }

        return $q->paginate($perPage)->withQueryString();
    }

    /**
     * Compact live search / browse for order-create customer selector (ACTIVE only).
     * Empty query returns the first page (deterministic name_ar order) — GH-12.
     * Optional type filter: B2C / B2B / all — GH-13.
     * One row per customer even when several addresses match.
     *
     * @return list<array{
     *     id: int,
     *     name: string,
     *     phone: ?string,
     *     type: string,
     *     address_count: int,
     *     address_label: ?string,
     *     address_text: ?string,
     *     match_source: string
     * }>
     */
    public function searchSelector(string $query, int $limit = self::SELECTOR_LIMIT, string $type = ''): array
    {
        $term = trim($query);
        $limit = max(1, min(50, $limit));
        $typeFilter = $this->normalizeSelectorType($type);

        $customers = GhCustomer::query()
            ->where('status', GhCatalogStatus::ACTIVE)
            ->when($typeFilter !== null, fn ($q) => $q->where('type', $typeFilter))
            ->when($term !== '', fn ($q) => $this->applyTextSearch($q, $term))
            ->withCount('addresses')
            ->with(['addresses' => fn ($q) => $q->orderByDesc('is_default')->orderBy('id')])
            ->orderBy('name_ar')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        return $customers
            ->map(fn (GhCustomer $customer) => $this->selectorPayload($customer, $term))
            ->values()
            ->all();
    }

    /** @return ?string B2C|B2B or null for all */
    private function normalizeSelectorType(string $type): ?string
    {
        $type = strtoupper(trim($type));
        if ($type === '' || $type === 'ALL') {
            return null;
        }

        return in_array($type, GhCustomerType::ALL, true) ? $type : null;
    }

    /**
     * Name / phone / email / tax + all saved address fields (incl. legacy building/street/area).
     *
     * @param  Builder<GhCustomer>  $query
     */
    private function applyTextSearch($query, string $term): void
    {
        $like = '%'.$this->escapeLike($term).'%';
        $digits = preg_replace('/\D+/', '', $term) ?? '';

        $query->where(function ($outer) use ($like, $digits) {
            $outer->where('name_ar', 'like', $like)
                ->orWhere('name_en', 'like', $like)
                ->orWhere('phone', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('tax_registration_number', 'like', $like);

            if ($digits !== '') {
                $outer->orWhere('phone', 'like', '%'.$this->escapeLike($digits).'%');
            }

            $outer->orWhereHas('addresses', function ($addresses) use ($like) {
                $addresses->where(function ($inner) use ($like) {
                    $inner->where('directions', 'like', $like)
                        ->orWhere('building', 'like', $like)
                        ->orWhere('street', 'like', $like)
                        ->orWhere('area', 'like', $like)
                        ->orWhere('label', 'like', $like);
                });
            });
        });
    }

    /**
     * @return array{
     *     id: int,
     *     name: string,
     *     phone: ?string,
     *     type: string,
     *     address_count: int,
     *     address_label: ?string,
     *     address_text: ?string,
     *     match_source: string
     * }
     */
    private function selectorPayload(GhCustomer $customer, string $term): array
    {
        $matchSource = $term === '' ? 'browse' : 'profile';
        $address = null;

        if ($term !== '') {
            $matched = $customer->addresses->first(fn ($addr) => $this->addressMatchesTerm($addr, $term));
            if ($matched !== null) {
                $address = $matched;
                $matchSource = 'address';
            }
        }

        if ($address === null) {
            $address = $customer->addresses->firstWhere('is_default', true)
                ?? $customer->addresses->first();
        }

        return [
            'id' => (int) $customer->id,
            'name' => $customer->localizedName(),
            'phone' => $customer->phone,
            'type' => (string) $customer->type,
            'address_count' => (int) $customer->addresses_count,
            'address_label' => $address?->label,
            'address_text' => $address?->fullAddressText() ?: null,
            'match_source' => $matchSource,
        ];
    }

    private function addressMatchesTerm(object $address, string $term): bool
    {
        $needle = mb_strtolower($term);
        foreach (['directions', 'building', 'street', 'area', 'label'] as $field) {
            $value = mb_strtolower(trim((string) ($address->{$field} ?? '')));
            if ($value !== '' && str_contains($value, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /**
     * Live lookup for create form: phone matches (normalized) + optional name suggestions.
     *
     * @return array{phone_matches: list<array<string, mixed>>, name_matches: list<array<string, mixed>>}
     */
    public function lookupDuplicates(?string $phone, ?string $nameAr = null, ?string $nameEn = null, ?int $exceptId = null): array
    {
        return [
            'phone_matches' => $this->findByNormalizedPhone($phone, $exceptId)
                ->map(fn (GhCustomer $c) => $this->duplicatePayload($c))
                ->values()
                ->all(),
            'name_matches' => $this->suggestByName($nameAr, $nameEn, $exceptId)
                ->map(fn (GhCustomer $c) => $this->duplicatePayload($c))
                ->values()
                ->all(),
        ];
    }

    /**
     * @return Collection<int, GhCustomer>
     */
    public function findByNormalizedPhone(?string $phone, ?int $exceptId = null, bool $lockForUpdate = false): Collection
    {
        $normalized = GhPhone::normalize($phone);
        if ($normalized === null) {
            return collect();
        }

        // Narrow candidates by trailing local digits before PHP normalize filter.
        $suffix = strlen($normalized) >= 9 ? substr($normalized, -9) : $normalized;

        $q = GhCustomer::query()
            ->when($exceptId, fn ($inner) => $inner->where('id', '!=', $exceptId))
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->where('phone', 'like', '%'.$suffix.'%')
            ->orderBy('id');

        if ($lockForUpdate) {
            $q->lockForUpdate();
        }

        return $q->get()
            ->filter(fn (GhCustomer $c) => GhPhone::normalize($c->phone) === $normalized)
            ->values();
    }

    /**
     * @return Collection<int, GhCustomer>
     */
    public function suggestByName(?string $nameAr, ?string $nameEn, ?int $exceptId = null): Collection
    {
        $terms = collect([$nameAr, $nameEn])
            ->map(fn ($v) => trim((string) $v))
            ->filter(fn ($v) => mb_strlen($v) >= 3)
            ->unique()
            ->values();
        if ($terms->isEmpty()) {
            return collect();
        }

        $q = GhCustomer::query()->when($exceptId, fn ($inner) => $inner->where('id', '!=', $exceptId));
        $q->where(function ($outer) use ($terms) {
            foreach ($terms as $term) {
                $like = '%'.$term.'%';
                $outer->orWhere('name_ar', 'like', $like)->orWhere('name_en', 'like', $like);
            }
        });

        return $q->orderBy('id')->limit(8)->get();
    }

    /**
     * @param  array{
     *     type: string,
     *     name_ar: string,
     *     name_en?: ?string,
     *     phone?: ?string,
     *     email?: ?string,
     *     billing_name?: ?string,
     *     billing_address?: ?string,
     *     tax_registration_number?: ?string,
     *     status?: string,
     *     notes?: ?string,
     *     allow_duplicate_phone?: bool,
     *     zone_id?: int,
     *     building?: ?string,
     *     full_address?: ?string
     * }  $data
     */
    public function create(array $data): GhCustomer
    {
        $type = $this->normalizeType($data['type']);
        $phone = isset($data['phone']) ? trim((string) $data['phone']) : null;
        $phone = $phone === '' ? null : $phone;
        $allowDuplicate = (bool) ($data['allow_duplicate_phone'] ?? false);

        return DB::transaction(function () use ($data, $type, $phone, $allowDuplicate) {
            // Re-check under row locks to reduce concurrent double-create races.
            $matches = $this->findByNormalizedPhone($phone, null, true);
            if ($matches->isNotEmpty() && ! $allowDuplicate) {
                throw ValidationException::withMessages([
                    'phone' => [__('gh.errors.customer_phone_exists')],
                ]);
            }

            $customer = GhCustomer::query()->create([
                'type' => $type,
                'name_ar' => $data['name_ar'],
                'name_en' => $data['name_en'] ?? null,
                'phone' => $phone,
                'email' => $data['email'] ?? null,
                'billing_name' => $data['billing_name'] ?? null,
                'billing_address' => $data['billing_address'] ?? null,
                'tax_registration_number' => $data['tax_registration_number'] ?? null,
                'status' => $data['status'] ?? GhCatalogStatus::ACTIVE,
                'notes' => $data['notes'] ?? null,
            ]);

            if (isset($data['zone_id'])) {
                $this->addresses->create($customer, [
                    'zone_id' => (int) $data['zone_id'],
                    'label' => __('gh.customers.primary_address_label'),
                    'full_address' => (string) ($data['full_address'] ?? ''),
                    'latitude' => $data['latitude'] ?? null,
                    'longitude' => $data['longitude'] ?? null,
                    'is_default' => true,
                ]);
            }

            return $customer->refresh();
        });
    }

    /** @return array{id: int, type: string, name: string, phone: ?string, url: string} */
    private function duplicatePayload(GhCustomer $customer): array
    {
        return [
            'id' => (int) $customer->id,
            'type' => (string) $customer->type,
            'name' => $customer->localizedName(),
            'phone' => $customer->phone,
            'url' => route('gh.customers.show', $customer),
        ];
    }

    /**
     * @param  array{type: string, name_ar: string, name_en?: ?string, phone?: ?string, email?: ?string, billing_name?: ?string, billing_address?: ?string, tax_registration_number?: ?string, status?: string, notes?: ?string}  $data
     */
    public function update(GhCustomer $customer, array $data): GhCustomer
    {
        $type = $this->normalizeType($data['type']);
        if ($customer->type === GhCustomerType::B2B && $type === GhCustomerType::B2C && $customer->contracts()->exists()) {
            throw ValidationException::withMessages([
                'type' => [__('gh.errors.customer_has_contracts')],
            ]);
        }

        $customer->update([
            'type' => $type,
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'billing_name' => $data['billing_name'] ?? null,
            'billing_address' => $data['billing_address'] ?? null,
            'tax_registration_number' => $data['tax_registration_number'] ?? null,
            'status' => $data['status'] ?? $customer->status,
            'notes' => $data['notes'] ?? null,
        ]);

        return $customer->refresh();
    }

    public function delete(GhCustomer $customer): void
    {
        if ($customer->addresses()->exists() || $customer->contracts()->exists()) {
            throw ValidationException::withMessages([
                'customer' => [__('gh.errors.customer_has_history')],
            ]);
        }

        $customer->delete();
    }

    private function normalizeType(string $type): string
    {
        if (! in_array($type, GhCustomerType::ALL, true)) {
            throw ValidationException::withMessages([
                'type' => [__('gh.errors.customer_type_invalid')],
            ]);
        }

        return $type;
    }
}
