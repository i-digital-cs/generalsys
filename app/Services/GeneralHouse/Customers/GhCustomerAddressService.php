<?php

namespace App\Services\GeneralHouse\Customers;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GhCustomerAddressService
{
    public function __construct(
        private readonly GhZoneService $zones,
        private readonly GhGeoAreaService $geoAreas,
    ) {}

    /**
     * Compact address cards for order-create selection (GH-07).
     *
     * @return list<array{
     *     id: int,
     *     label: string,
     *     full_address: string,
     *     geo_path: string,
     *     is_default: bool,
     *     serviceable: bool,
     *     zone_id: int
     * }>
     */
    public function orderSelectionCards(GhCustomer $customer): array
    {
        $customer->loadMissing(['addresses.zone.geoArea']);
        $locale = app()->getLocale() === 'ar' ? 'ar' : 'en';

        return $customer->addresses
            ->sortBy([
                fn (GhCustomerAddress $a) => $a->is_default ? 0 : 1,
                fn (GhCustomerAddress $a) => $a->id,
            ])
            ->values()
            ->map(function (GhCustomerAddress $address) use ($locale) {
                $zone = $address->zone;
                $geoPath = '';
                if ($zone?->geoArea !== null) {
                    $geoPath = $this->geoAreas->breadcrumb($zone->geoArea, $locale);
                } elseif ($zone !== null) {
                    $geoPath = $zone->localizedName();
                }

                return [
                    'id' => (int) $address->id,
                    'label' => (string) $address->label,
                    'full_address' => $address->fullAddressText(),
                    'geo_path' => $geoPath,
                    'is_default' => (bool) $address->is_default,
                    'serviceable' => $this->zones->isServiceableZoneId((int) $address->zone_id),
                    'zone_id' => (int) $address->zone_id,
                ];
            })
            ->all();
    }

    /**
     * Default / sole eligible address id for order create, or null when none serviceable.
     *
     * @param  list<array{id: int, is_default: bool, serviceable: bool}>  $cards
     */
    public function preferredSelectableAddressId(array $cards): ?int
    {
        $eligible = array_values(array_filter($cards, fn (array $c) => (bool) ($c['serviceable'] ?? false)));
        if ($eligible === []) {
            return null;
        }
        if (count($eligible) === 1) {
            return (int) $eligible[0]['id'];
        }
        foreach ($eligible as $card) {
            if (! empty($card['is_default'])) {
                return (int) $card['id'];
            }
        }

        return (int) $eligible[0]['id'];
    }

    /**
     * @param  array{
     *     zone_id: int,
     *     label: string,
     *     building?: ?string,
     *     full_address?: ?string,
     *     street?: ?string,
     *     area?: ?string,
     *     directions?: ?string,
     *     latitude?: mixed,
     *     longitude?: mixed,
     *     is_default?: bool
     * }  $data
     */
    public function create(GhCustomer $customer, array $data): GhCustomerAddress
    {
        $this->assertZoneCompatibility($data);
        $normalized = $this->normalizePayload($data);

        return DB::transaction(function () use ($customer, $data, $normalized) {
            // Serialize default flips for this customer (concurrent set-default / create).
            GhCustomer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();

            $makeDefault = (bool) ($data['is_default'] ?? false)
                || ! $customer->addresses()->lockForUpdate()->exists();

            if ($makeDefault) {
                $this->clearDefaults($customer->id);
            }

            return GhCustomerAddress::query()->create([
                'customer_id' => $customer->id,
                'zone_id' => (int) $data['zone_id'],
                'label' => $normalized['label'],
                'building' => $normalized['building'],
                'street' => $normalized['street'],
                'area' => $normalized['area'],
                'directions' => $normalized['directions'],
                'latitude' => $this->nullableCoord($data['latitude'] ?? null),
                'longitude' => $this->nullableCoord($data['longitude'] ?? null),
                'is_default' => $makeDefault,
                'default_for_customer_id' => $makeDefault ? $customer->id : null,
            ]);
        });
    }

    /**
     * @param  array{
     *     zone_id: int,
     *     label: string,
     *     building?: ?string,
     *     full_address?: ?string,
     *     street?: ?string,
     *     area?: ?string,
     *     directions?: ?string,
     *     latitude?: mixed,
     *     longitude?: mixed,
     *     is_default?: bool
     * }  $data
     */
    public function update(GhCustomerAddress $address, array $data): GhCustomerAddress
    {
        $this->assertZoneCompatibility($data);
        $this->assertBelongs($address);
        $this->assertEditable($address);
        $normalized = $this->normalizePayload($data);

        return DB::transaction(function () use ($address, $data, $normalized) {
            GhCustomer::query()->whereKey($address->customer_id)->lockForUpdate()->firstOrFail();
            $address = GhCustomerAddress::query()->whereKey($address->id)->lockForUpdate()->firstOrFail();

            $makeDefault = (bool) ($data['is_default'] ?? false);
            if ($makeDefault) {
                $this->clearDefaults($address->customer_id, $address->id);
            } elseif ($address->is_default && ! $makeDefault) {
                $others = GhCustomerAddress::query()
                    ->where('customer_id', $address->customer_id)
                    ->where('id', '!=', $address->id)
                    ->count();
                if ($others === 0) {
                    $makeDefault = true;
                }
            }

            $address->update([
                'zone_id' => (int) $data['zone_id'],
                'label' => $normalized['label'],
                'building' => $normalized['building'],
                'street' => $normalized['street'],
                'area' => $normalized['area'],
                'directions' => $normalized['directions'],
                'latitude' => $this->nullableCoord($data['latitude'] ?? null),
                'longitude' => $this->nullableCoord($data['longitude'] ?? null),
                'is_default' => $makeDefault,
                'default_for_customer_id' => $makeDefault ? $address->customer_id : null,
            ]);

            return $address->refresh();
        });
    }

    public function makeDefault(GhCustomerAddress $address): GhCustomerAddress
    {
        $this->assertBelongs($address);

        return DB::transaction(function () use ($address) {
            GhCustomer::query()->whereKey($address->customer_id)->lockForUpdate()->firstOrFail();
            $address = GhCustomerAddress::query()->whereKey($address->id)->lockForUpdate()->firstOrFail();

            $this->clearDefaults($address->customer_id, $address->id);
            $address->update([
                'is_default' => true,
                'default_for_customer_id' => $address->customer_id,
            ]);

            return $address->refresh();
        });
    }

    public function delete(GhCustomerAddress $address): void
    {
        $this->assertBelongs($address);

        DB::transaction(function () use ($address) {
            GhCustomer::query()->whereKey($address->customer_id)->lockForUpdate()->firstOrFail();
            $address = GhCustomerAddress::query()->whereKey($address->id)->lockForUpdate()->firstOrFail();

            if ($this->isReferencedByOrders($address)) {
                throw ValidationException::withMessages([
                    'address' => [__('gh.errors.address_in_use')],
                ]);
            }

            $remaining = GhCustomerAddress::query()
                ->where('customer_id', $address->customer_id)
                ->where('id', '!=', $address->id)
                ->count();
            if ($remaining === 0) {
                throw ValidationException::withMessages([
                    'address' => [__('gh.errors.address_last_required')],
                ]);
            }

            $customerId = $address->customer_id;
            $wasDefault = $address->is_default;
            $address->delete();

            if ($wasDefault) {
                $next = GhCustomerAddress::query()
                    ->where('customer_id', $customerId)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->first();
                if ($next !== null) {
                    $next->update([
                        'is_default' => true,
                        'default_for_customer_id' => $customerId,
                    ]);
                }
            }
        });
    }

    public function isReferencedByOrders(GhCustomerAddress $address): bool
    {
        return GhOrder::withTrashed()->where('address_id', $address->id)->exists();
    }

    /** Own + currently serviceable zone (order create / update). */
    public function assertOwnedAndServiceable(GhCustomer $customer, int $addressId): GhCustomerAddress
    {
        $address = GhCustomerAddress::query()->find($addressId);
        if ($address === null || (int) $address->customer_id !== (int) $customer->id) {
            throw ValidationException::withMessages([
                'address_id' => [__('gh.errors.address_not_owned')],
            ]);
        }

        $this->zones->assertEligibleZoneId((int) $address->zone_id);

        return $address;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{label: string, building: ?string, street: ?string, area: ?string, directions: ?string}
     */
    private function normalizePayload(array $data): array
    {
        $label = trim((string) ($data['label'] ?? ''));
        if ($label === '') {
            throw ValidationException::withMessages([
                'label' => [__('validation.required', ['attribute' => 'label'])],
            ]);
        }

        // Customer profile forms send full_address only (no building / street / floor).
        // Order booking / Excel import keep legacy street/area/directions fields.
        if (array_key_exists('full_address', $data)) {
            $full = trim((string) ($data['full_address'] ?? ''));
            if ($full === '') {
                throw ValidationException::withMessages([
                    'full_address' => [__('gh.errors.customer_full_address_required')],
                ]);
            }
            $full = mb_substr($full, 0, 500);

            return [
                'label' => mb_substr($label, 0, 80),
                // Do not invent building values; clear on simplified saves.
                'building' => null,
                'street' => mb_substr($full, 0, 190),
                'area' => null,
                'directions' => $full,
            ];
        }

        $building = isset($data['building']) ? trim((string) $data['building']) : null;
        $street = isset($data['street']) ? trim((string) $data['street']) : null;
        $area = isset($data['area']) ? trim((string) $data['area']) : null;
        $directions = isset($data['directions']) ? trim((string) $data['directions']) : null;

        return [
            'label' => mb_substr($label, 0, 80),
            'building' => $building === '' ? null : ($building !== null ? mb_substr($building, 0, 120) : null),
            'street' => $street === '' ? null : ($street !== null ? mb_substr($street, 0, 190) : null),
            'area' => $area === '' ? null : ($area !== null ? mb_substr($area, 0, 120) : null),
            'directions' => $directions === '' ? null : ($directions !== null ? mb_substr($directions, 0, 500) : null),
        ];
    }

    private function clearDefaults(int $customerId, ?int $exceptId = null): void
    {
        $q = GhCustomerAddress::query()->where('customer_id', $customerId);
        if ($exceptId !== null) {
            $q->where('id', '!=', $exceptId);
        }
        $q->update([
            'is_default' => false,
            'default_for_customer_id' => null,
        ]);
    }

    /** @param  array{zone_id: int}  $data */
    private function assertZoneCompatibility(array $data): void
    {
        $this->zones->assertEligibleZoneId((int) $data['zone_id']);
    }

    private function assertBelongs(GhCustomerAddress $address): void
    {
        if ($address->customer_id < 1) {
            throw ValidationException::withMessages([
                'address' => [__('gh.errors.address_invalid')],
            ]);
        }
    }

    private function assertEditable(GhCustomerAddress $address): void
    {
        if ($this->isReferencedByOrders($address)) {
            throw ValidationException::withMessages([
                'address' => [__('gh.errors.address_edit_locked')],
            ]);
        }
    }

    private function nullableCoord(mixed $raw): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (! is_numeric($raw)) {
            throw ValidationException::withMessages([
                'latitude' => [__('gh.errors.coords_invalid')],
            ]);
        }

        return number_format((float) $raw, 7, '.', '');
    }
}
