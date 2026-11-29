<?php

namespace App\Services\GeneralHouse\Customers;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhOrder;
use App\Models\User;
use App\Support\GeneralHouse\GhMapsUrl;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
     *     zone_id: int,
     *     has_location: bool,
     *     latitude: ?string,
     *     longitude: ?string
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
                $hasLocation = GhMapsUrl::hasCoordinates($address->latitude, $address->longitude);

                return [
                    'id' => (int) $address->id,
                    'label' => (string) $address->label,
                    'full_address' => $address->fullAddressText(),
                    'geo_path' => $geoPath,
                    'is_default' => (bool) $address->is_default,
                    'serviceable' => $this->zones->isServiceableZoneId((int) $address->zone_id),
                    'zone_id' => (int) $address->zone_id,
                    'has_location' => $hasLocation,
                    'latitude' => $hasLocation ? GhMapsUrl::formatCoord($address->latitude) : null,
                    'longitude' => $hasLocation ? GhMapsUrl::formatCoord($address->longitude) : null,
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

            [$lat, $lng] = $this->pairCoords($data['latitude'] ?? null, $data['longitude'] ?? null);

            return GhCustomerAddress::query()->create([
                'customer_id' => $customer->id,
                'zone_id' => (int) $data['zone_id'],
                'label' => $normalized['label'],
                'building' => $normalized['building'],
                'street' => $normalized['street'],
                'area' => $normalized['area'],
                'directions' => $normalized['directions'],
                'latitude' => $lat,
                'longitude' => $lng,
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
    public function update(GhCustomerAddress $address, array $data, ?User $actor = null): GhCustomerAddress
    {
        $this->assertBelongs($address);

        if ($this->isReferencedByOrders($address)) {
            return $this->updateReferencedSafe($address, $data, $actor);
        }

        $this->assertZoneCompatibility($data);
        $normalized = $this->normalizePayload($data);

        return DB::transaction(function () use ($address, $data, $normalized) {
            GhCustomer::query()->whereKey($address->customer_id)->lockForUpdate()->firstOrFail();
            $address = GhCustomerAddress::query()->whereKey($address->id)->lockForUpdate()->firstOrFail();

            $makeDefault = $this->resolveDefaultFlag($address, $data);

            [$lat, $lng] = $this->pairCoords($data['latitude'] ?? null, $data['longitude'] ?? null);

            $address->update([
                'zone_id' => (int) $data['zone_id'],
                'label' => $normalized['label'],
                'building' => $normalized['building'],
                'street' => $normalized['street'],
                'area' => $normalized['area'],
                'directions' => $normalized['directions'],
                'latitude' => $lat,
                'longitude' => $lng,
                'is_default' => $makeDefault,
                'default_for_customer_id' => $makeDefault ? $address->customer_id : null,
            ]);

            return $address->refresh();
        });
    }

    /**
     * Referenced addresses: label (+ optional default) and/or GPS only.
     * Zone and textual address cannot change (historical order integrity).
     *
     * @param  array<string, mixed>  $data
     */
    public function updateReferencedSafe(GhCustomerAddress $address, array $data, ?User $actor = null): GhCustomerAddress
    {
        $this->assertBelongs($address);

        return DB::transaction(function () use ($address, $data, $actor) {
            GhCustomer::query()->whereKey($address->customer_id)->lockForUpdate()->firstOrFail();
            $locked = GhCustomerAddress::query()->whereKey($address->id)->lockForUpdate()->firstOrFail();

            if (array_key_exists('zone_id', $data) && (int) $data['zone_id'] !== (int) $locked->zone_id) {
                throw ValidationException::withMessages([
                    'zone_id' => [__('gh.errors.address_zone_locked')],
                ]);
            }
            if (array_key_exists('full_address', $data)) {
                $incoming = trim((string) $data['full_address']);
                if ($incoming !== '' && $incoming !== $locked->fullAddressText()) {
                    throw ValidationException::withMessages([
                        'full_address' => [__('gh.errors.address_text_locked')],
                    ]);
                }
            }

            $label = trim((string) ($data['label'] ?? $locked->label));
            if ($label === '') {
                throw ValidationException::withMessages([
                    'label' => [__('validation.required', ['attribute' => 'label'])],
                ]);
            }

            $makeDefault = $this->resolveDefaultFlag($locked, $data);
            $payload = [
                'label' => mb_substr($label, 0, 80),
                'is_default' => $makeDefault,
                'default_for_customer_id' => $makeDefault ? $locked->customer_id : null,
            ];

            if (array_key_exists('latitude', $data) || array_key_exists('longitude', $data)) {
                [$lat, $lng] = $this->pairCoords($data['latitude'] ?? null, $data['longitude'] ?? null);
                $before = [
                    'latitude' => $locked->latitude !== null ? (string) $locked->latitude : null,
                    'longitude' => $locked->longitude !== null ? (string) $locked->longitude : null,
                ];
                $payload['latitude'] = $lat;
                $payload['longitude'] = $lng;
                $locked->update($payload);
                $event = ($lat === null && $lng === null)
                    ? 'gh.customer_address.location_cleared'
                    : 'gh.customer_address.location_updated';
                $this->auditLocationChange($locked, $actor, $before, [
                    'latitude' => $lat,
                    'longitude' => $lng,
                ], $event);

                return $locked->refresh();
            }

            $locked->update($payload);

            return $locked->refresh();
        });
    }

    /**
     * Coords-only update (including clear when both null).
     *
     * @param  array{latitude?: mixed, longitude?: mixed}  $data
     */
    public function updateLocationOnly(GhCustomerAddress $address, array $data, ?User $actor): GhCustomerAddress
    {
        $this->assertBelongs($address);

        return DB::transaction(function () use ($address, $data, $actor) {
            $locked = GhCustomerAddress::query()->whereKey($address->id)->lockForUpdate()->firstOrFail();
            [$lat, $lng] = $this->pairCoords($data['latitude'] ?? null, $data['longitude'] ?? null);

            $before = [
                'latitude' => $locked->latitude !== null ? (string) $locked->latitude : null,
                'longitude' => $locked->longitude !== null ? (string) $locked->longitude : null,
            ];

            $locked->update([
                'latitude' => $lat,
                'longitude' => $lng,
            ]);

            $event = ($lat === null && $lng === null)
                ? 'gh.customer_address.location_cleared'
                : 'gh.customer_address.location_updated';

            $this->auditLocationChange($locked, $actor, $before, [
                'latitude' => $lat,
                'longitude' => $lng,
            ], $event);

            return $locked->refresh();
        });
    }

    /** Clear GPS only — never deletes the address row. */
    public function clearLocation(GhCustomerAddress $address, ?User $actor): GhCustomerAddress
    {
        return $this->updateLocationOnly($address, [
            'latitude' => null,
            'longitude' => null,
        ], $actor);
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

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveDefaultFlag(GhCustomerAddress $address, array $data): bool
    {
        $makeDefault = (bool) ($data['is_default'] ?? false);
        if ($makeDefault) {
            $this->clearDefaults($address->customer_id, $address->id);

            return true;
        }
        if ($address->is_default && ! $makeDefault) {
            $others = GhCustomerAddress::query()
                ->where('customer_id', $address->customer_id)
                ->where('id', '!=', $address->id)
                ->count();
            if ($others === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array{latitude: ?string, longitude: ?string}  $before
     * @param  array{latitude: ?string, longitude: ?string}  $after
     */
    private function auditLocationChange(
        GhCustomerAddress $address,
        ?User $actor,
        array $before,
        array $after,
        string $event,
    ): void {
        Log::info($event, [
            'event' => $event,
            'address_id' => (int) $address->id,
            'customer_id' => (int) $address->customer_id,
            'actor_id' => $actor?->id,
            'occurred_at' => now('UTC')->toIso8601String(),
            'before' => $before,
            'after' => $after,
            'referenced_by_orders' => $this->isReferencedByOrders($address),
        ]);
    }

    /**
     * Both coordinates together or neither.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function pairCoords(mixed $latRaw, mixed $lngRaw): array
    {
        $latEmpty = $latRaw === null || $latRaw === '';
        $lngEmpty = $lngRaw === null || $lngRaw === '';
        if ($latEmpty && $lngEmpty) {
            return [null, null];
        }
        if ($latEmpty || $lngEmpty) {
            throw ValidationException::withMessages([
                'latitude' => [__('gh.errors.coords_pair_required')],
            ]);
        }

        return [$this->nullableCoord($latRaw, 'latitude'), $this->nullableCoord($lngRaw, 'longitude')];
    }

    private function nullableCoord(mixed $raw, string $field = 'latitude'): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (! is_numeric($raw)) {
            throw ValidationException::withMessages([
                $field => [__('gh.errors.coords_invalid')],
            ]);
        }
        $value = (float) $raw;
        if ($field === 'latitude' && ($value < -90.0 || $value > 90.0)) {
            throw ValidationException::withMessages([
                $field => [__('gh.errors.coords_invalid')],
            ]);
        }
        if ($field === 'longitude' && ($value < -180.0 || $value > 180.0)) {
            throw ValidationException::withMessages([
                $field => [__('gh.errors.coords_invalid')],
            ]);
        }

        return number_format($value, 7, '.', '');
    }
}
