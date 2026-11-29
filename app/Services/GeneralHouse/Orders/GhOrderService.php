<?php

namespace App\Services\GeneralHouse\Orders;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\GeneralHouse\GhCustomerAddress;
use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhOrderLine;
use App\Models\GeneralHouse\GhProductOffering;
use App\Models\User;
use App\Services\GeneralHouse\Catalog\GhPricingResolver;
use App\Services\GeneralHouse\Customers\GhCustomerAddressService;
use App\Services\GeneralHouse\Customers\GhCustomerService;
use App\Support\GeneralHouse\GhCatalogStatus;
use App\Support\GeneralHouse\GhCustomerType;
use App\Support\GeneralHouse\GhMoney;
use App\Support\GeneralHouse\GhOrderEventType;
use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GhOrderService
{
    public function __construct(
        private readonly GhOrderReferenceService $references,
        private readonly GhPickupEligibilityService $eligibility,
        private readonly GhDeliveryEligibilityService $deliveryEligibility,
        private readonly GhPricingResolver $pricing,
        private readonly GhCustomerService $customers,
        private readonly GhCustomerAddressService $addresses,
        private readonly GhOrderAssignmentService $assignments,
        private readonly GhOrderEventService $events,
        private readonly GhDriverEligibilityService $drivers,
        private readonly GhOrderStateService $states,
    ) {}

    /**
     * @param  array{
     *   q?: string,
     *   reference?: string,
     *   customer?: string,
     *   status?: string,
     *   zone_id?: int|string,
     *   pickup_driver_id?: int|string,
     *   pickup_from?: string,
     *   pickup_to?: string
     * }  $filters
     * @return LengthAwarePaginator<int, GhOrder>
     */
    public function paginate(array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $perPage = max(1, min(50, $perPage));
        $q = GhOrder::query()
            ->with(['customer', 'zone', 'pickupDriver', 'deliveryDriver', 'address', 'invoice'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $refOnly = trim((string) ($filters['reference'] ?? ''));
        if ($refOnly !== '') {
            $q->where('reference', 'like', '%'.$refOnly.'%');
        }

        $customer = trim((string) ($filters['customer'] ?? ''));
        if ($customer !== '') {
            $like = '%'.$customer.'%';
            $q->whereHas('customer', function ($c) use ($like) {
                $c->where('name_ar', 'like', $like)
                    ->orWhere('name_en', 'like', $like)
                    ->orWhere('phone', 'like', $like);
            });
        }

        $qCombined = trim((string) ($filters['q'] ?? ''));
        if ($qCombined !== '' && $refOnly === '' && $customer === '') {
            $like = '%'.$qCombined.'%';
            $q->where(function ($inner) use ($like) {
                $inner->where('reference', 'like', $like)
                    ->orWhereHas('customer', function ($c) use ($like) {
                        $c->where('name_ar', 'like', $like)
                            ->orWhere('name_en', 'like', $like)
                            ->orWhere('phone', 'like', $like);
                    });
            });
        }

        $status = (string) ($filters['status'] ?? '');
        if (in_array($status, GhOrderStatus::ALL, true)) {
            $q->where('status', $status);
        }

        $zoneId = (int) ($filters['zone_id'] ?? 0);
        if ($zoneId > 0) {
            $q->where('zone_id', $zoneId);
        }

        $pickupDriverId = (int) ($filters['pickup_driver_id'] ?? 0);
        if ($pickupDriverId > 0) {
            $q->where('pickup_driver_id', $pickupDriverId);
        }

        $from = trim((string) ($filters['pickup_from'] ?? ''));
        if ($from !== '') {
            $q->where(
                'pickup_starts_at',
                '>=',
                $this->eligibility->toUtcSql(Carbon::parse($from, $this->eligibility->timezone())->startOfDay())
            );
        }

        $to = trim((string) ($filters['pickup_to'] ?? ''));
        if ($to !== '') {
            $q->where(
                'pickup_starts_at',
                '<=',
                $this->eligibility->toUtcSql(Carbon::parse($to, $this->eligibility->timezone())->endOfDay())
            );
        }

        return $q->paginate($perPage)->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): GhOrder
    {
        return DB::transaction(function () use ($data, $actor) {
            $customer = $this->resolveCustomer($data);
            $address = $this->resolveAddress($customer, $data);
            $window = $this->parsePickupWindow($data);
            $scheduledDelivery = $this->parseScheduledDelivery($data, $window['starts_at'], $window['timezone'], required: true);
            $linesInput = $this->normalizeLines($data['lines'] ?? []);

            $pickupDriverId = (int) ($data['pickup_driver_id'] ?? 0);
            $this->drivers->assertEligible($pickupDriverId, 'pickup_driver_id');
            // Omitted or empty delivery driver → stay unassigned (never copy pickup driver).
            $deliveryDriverId = array_key_exists('delivery_driver_id', $data)
                && $data['delivery_driver_id'] !== ''
                && $data['delivery_driver_id'] !== null
                ? (int) $data['delivery_driver_id']
                : null;
            $this->drivers->assertOptionalEligible($deliveryDriverId, 'delivery_driver_id');

            $contract = $customer->type === GhCustomerType::B2B
                ? $this->pricing->activeContractFor($customer, $window['starts_at'])
                : null;

            if ($customer->type === GhCustomerType::B2B && $contract === null) {
                throw ValidationException::withMessages([
                    'customer_id' => [__('gh.errors.b2b_no_active_contract')],
                ]);
            }

            $builtLines = $this->buildLines($customer, $linesInput, $window['starts_at'], $contract?->id);
            $estimated = $this->sumEstimates($builtLines);
            $status = $this->eligibility->initialStatus($window['starts_at']);
            $reference = $this->references->nextReference();

            $order = GhOrder::query()->forceCreate([
                'reference' => $reference,
                'customer_id' => $customer->id,
                'address_id' => $address->id,
                'zone_id' => $address->zone_id,
                'contract_id' => $contract?->id,
                'status' => $status,
                'pickup_starts_at' => $window['starts_at'],
                'pickup_ends_at' => $window['ends_at'],
                'scheduled_delivery_at' => $scheduledDelivery,
                'timezone' => $window['timezone'],
                'notes' => $data['notes'] ?? null,
                'scheduling_notes' => $data['scheduling_notes'] ?? null,
                'pickup_driver_id' => null,
                'delivery_driver_id' => null,
                'estimated_subtotal' => $estimated,
                'currency' => 'AED',
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            foreach ($builtLines as $i => $line) {
                GhOrderLine::query()->create(array_merge($line, [
                    'order_id' => $order->id,
                    'sort_order' => $i,
                ]));
            }

            $this->events->record(
                $order,
                GhOrderEventType::ORDER_CREATED,
                $actor,
                null,
                $status,
                [
                    'reference' => $reference,
                    'estimated_subtotal' => $estimated,
                    'line_count' => count($builtLines),
                    'pricing_note' => 'estimate_only',
                ],
            );

            $this->assignments->assignPickup($order, $pickupDriverId, $actor);
            if ($deliveryDriverId !== null) {
                $this->assignments->assignDelivery($order, $deliveryDriverId, $actor);
            }

            return $order->fresh(['customer', 'address', 'zone', 'lines', 'pickupDriver', 'deliveryDriver', 'events']);
        });
    }

    /**
     * Full operational update before physical pickup / invoice.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(GhOrder $order, array $data, User $actor): GhOrder
    {
        $this->assertEditable($order);

        return DB::transaction(function () use ($order, $data, $actor) {
            $order = GhOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertEditable($order);

            $customer = $order->customer()->firstOrFail();
            $address = $this->resolveAddressForUpdate($order, $customer, $data);
            $window = $this->parsePickupWindow($data);
            $scheduledDelivery = $this->parseScheduledDelivery($data, $window['starts_at'], $window['timezone'], required: true);
            // Booking UI no longer posts lines — omit key preserves existing estimate lines.
            // Explicit lines (including []) still replaces them for API/import compatibility.
            $replaceLines = array_key_exists('lines', $data);

            $pickupDriverId = (int) ($data['pickup_driver_id'] ?? 0);
            $this->drivers->assertEligible($pickupDriverId, 'pickup_driver_id');

            $contract = $customer->type === GhCustomerType::B2B
                ? $this->pricing->activeContractFor($customer, $window['starts_at'])
                : null;

            if ($customer->type === GhCustomerType::B2B && $contract === null) {
                throw ValidationException::withMessages([
                    'customer_id' => [__('gh.errors.b2b_no_active_contract')],
                ]);
            }

            $builtLines = [];
            $estimated = (string) $order->estimated_subtotal;
            if ($replaceLines) {
                $linesInput = $this->normalizeLines($data['lines'] ?? []);
                $builtLines = $this->buildLines($customer, $linesInput, $window['starts_at'], $contract?->id);
                $estimated = $this->sumEstimates($builtLines);
            }

            $windowChanged = ! $order->pickup_starts_at->equalTo($window['starts_at'])
                || ! $order->pickup_ends_at->equalTo($window['ends_at']);

            // Status is never written here — reevaluatePrePickupStatus owns LATER/PICKUP flips.
            $order->forceFill([
                'address_id' => $address->id,
                'zone_id' => $address->zone_id,
                'contract_id' => $contract?->id,
                'pickup_starts_at' => $window['starts_at'],
                'pickup_ends_at' => $window['ends_at'],
                'scheduled_delivery_at' => $scheduledDelivery,
                'timezone' => $window['timezone'],
                'notes' => $data['notes'] ?? null,
                'scheduling_notes' => $data['scheduling_notes'] ?? null,
                'estimated_subtotal' => $estimated,
                'updated_by' => $actor->id,
            ])->save();

            if ($replaceLines) {
                $order->lines()->delete();
                foreach ($builtLines as $i => $line) {
                    GhOrderLine::query()->create(array_merge($line, [
                        'order_id' => $order->id,
                        'sort_order' => $i,
                    ]));
                }
            }

            $this->events->record($order, GhOrderEventType::ORDER_UPDATED, $actor, null, null, [
                'fields' => $replaceLines
                    ? ['address', 'window', 'lines', 'notes', 'drivers']
                    : ['address', 'window', 'notes', 'drivers'],
            ]);
            if ($replaceLines) {
                $this->events->record($order, GhOrderEventType::LINES_REPLACED, $actor, null, null, [
                    'line_count' => count($builtLines),
                    'estimated_subtotal' => $estimated,
                ]);
            }
            if ($windowChanged) {
                $this->events->record($order, GhOrderEventType::PICKUP_WINDOW_CHANGED, $actor, null, null, [
                    'pickup_starts_at' => $window['starts_at']->toIso8601String(),
                    'pickup_ends_at' => $window['ends_at']->toIso8601String(),
                ]);
            }

            $this->states->reevaluatePrePickupStatus($order->fresh(), $actor);
            $this->assignments->assignPickup($order, $pickupDriverId, $actor);
            // Explicit key only: omitted preserves assignment; empty string clears (Unassigned).
            if (array_key_exists('delivery_driver_id', $data)) {
                $deliveryDriverId = $data['delivery_driver_id'] !== '' && $data['delivery_driver_id'] !== null
                    ? (int) $data['delivery_driver_id']
                    : null;
                $this->drivers->assertOptionalEligible($deliveryDriverId, 'delivery_driver_id');
                $this->assignments->assignDelivery($order, $deliveryDriverId, $actor);
            }

            return $order->fresh(['customer', 'address', 'zone', 'lines', 'pickupDriver', 'deliveryDriver', 'events']);
        });
    }

    /**
     * Restricted post-pickup update: notes + delivery driver + optional delivery appointment.
     *
     * @param  array{notes?: ?string, scheduling_notes?: ?string, delivery_driver_id?: int|string|null, scheduled_delivery_at?: string|null, scheduled_delivery_date?: string|null}  $data
     */
    public function updateRestricted(GhOrder $order, array $data, User $actor): GhOrder
    {
        if ($order->invoice_issued_at !== null) {
            throw ValidationException::withMessages([
                'order' => [__('gh.errors.order_locked_invoiced')],
            ]);
        }

        if ($order->isEditableOperationally()) {
            throw ValidationException::withMessages([
                'order' => [__('gh.errors.order_use_full_edit')],
            ]);
        }

        return DB::transaction(function () use ($order, $data, $actor) {
            $order = GhOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $fields = ['notes', 'delivery_driver'];
            $deliveryChanged = false;

            if (array_key_exists('scheduled_delivery_at', $data) || array_key_exists('scheduled_delivery_date', $data)) {
                $scheduledDelivery = $this->parseScheduledDelivery(
                    $data,
                    $order->pickup_starts_at,
                    (string) ($order->timezone ?: $this->eligibility->timezone()),
                );
                $before = $order->scheduled_delivery_at;
                $deliveryChanged = ($before === null) !== ($scheduledDelivery === null)
                    || ($before !== null && $scheduledDelivery !== null && ! $before->equalTo($scheduledDelivery));

                $order->forceFill([
                    'scheduled_delivery_at' => $scheduledDelivery,
                ]);
                $fields[] = 'scheduled_delivery_at';
            }

            $order->forceFill([
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $order->notes,
                'scheduling_notes' => array_key_exists('scheduling_notes', $data)
                    ? $data['scheduling_notes']
                    : $order->scheduling_notes,
                'updated_by' => $actor->id,
            ])->save();

            if (array_key_exists('delivery_driver_id', $data)) {
                $deliveryDriverId = $data['delivery_driver_id'] !== '' && $data['delivery_driver_id'] !== null
                    ? (int) $data['delivery_driver_id']
                    : null;
                $this->drivers->assertOptionalEligible($deliveryDriverId, 'delivery_driver_id');
                $this->assignments->assignDelivery($order, $deliveryDriverId, $actor);
            }

            $this->events->record($order, GhOrderEventType::ORDER_UPDATED, $actor, null, null, [
                'fields' => $fields,
                'mode' => 'restricted_post_pickup',
                'scheduled_delivery_at' => $order->scheduled_delivery_at?->toIso8601String(),
            ]);

            $fresh = $order->fresh(['customer', 'address', 'zone', 'lines', 'pickupDriver', 'deliveryDriver', 'events']);
            if ($deliveryChanged && $fresh !== null) {
                // Recalculate automatic eligibility without inventing a schedule.
                $this->states->promoteOneToDelivery($fresh, $actor, 'schedule_reevaluation');
            }

            return $fresh?->fresh(['customer', 'address', 'zone', 'lines', 'pickupDriver', 'deliveryDriver', 'events'])
                ?? $order->fresh(['customer', 'address', 'zone', 'lines', 'pickupDriver', 'deliveryDriver', 'events']);
        });
    }

    public function assertEditable(GhOrder $order): void
    {
        if ($order->invoice_issued_at !== null) {
            throw ValidationException::withMessages([
                'order' => [__('gh.errors.order_locked_invoiced')],
            ]);
        }

        if ($order->picked_up_at !== null || ! GhOrderStatus::isPrePickup($order->status)) {
            throw ValidationException::withMessages([
                'order' => [__('gh.errors.order_locked_after_pickup')],
            ]);
        }
    }

    /**
     * Resolve scheduled delivery appointment (local date+time → UTC).
     * Never invents a same-day default or a time.
     * When $required is true (create / full edit), empty input is rejected.
     * When false (restricted post-pickup notes), empty → null for legacy orders.
     *
     * @param  array<string, mixed>  $data
     */
    public function parseScheduledDelivery(array $data, Carbon $pickupStartsAt, string $timezone, bool $required = false): ?Carbon
    {
        $tz = $this->deliveryEligibility->displayTimezone($timezone);
        $rawDate = trim((string) ($data['scheduled_delivery_date'] ?? ''));
        $rawTime = trim((string) ($data['scheduled_delivery_time'] ?? ''));
        $rawAt = trim((string) ($data['scheduled_delivery_at'] ?? ''));

        if ($rawAt !== '') {
            $rawAt = str_replace('T', ' ', $rawAt);
            if (preg_match('/^(\d{4}-\d{2}-\d{2})[ ](\d{2}:\d{2})/', $rawAt, $m)) {
                $rawDate = $m[1];
                $rawTime = $m[2];
            } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawAt)) {
                throw ValidationException::withMessages([
                    'scheduled_delivery_at' => [__('gh.errors.delivery_time_required')],
                ]);
            } else {
                throw ValidationException::withMessages([
                    'scheduled_delivery_at' => [__('gh.errors.delivery_date_invalid')],
                ]);
            }
        }

        if ($rawDate === '' && $rawTime === '') {
            if ($required) {
                throw ValidationException::withMessages([
                    'scheduled_delivery_at' => [__('gh.errors.delivery_schedule_required_on_create')],
                ]);
            }

            return null;
        }

        if ($rawDate === '' || $rawTime === '') {
            throw ValidationException::withMessages([
                'scheduled_delivery_at' => [$required
                    ? __('gh.errors.delivery_schedule_required_on_create')
                    : __('gh.errors.delivery_appointment_incomplete')],
            ]);
        }

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate) || ! preg_match('/^\d{2}:\d{2}$/', $rawTime)) {
            throw ValidationException::withMessages([
                'scheduled_delivery_at' => [__('gh.errors.delivery_date_invalid')],
            ]);
        }

        $pickupDay = $pickupStartsAt->copy()->timezone($tz)->toDateString();
        if ($rawDate < $pickupDay) {
            throw ValidationException::withMessages([
                'scheduled_delivery_at' => [__('gh.errors.delivery_before_pickup')],
            ]);
        }

        return $this->deliveryEligibility->scheduledDeliveryFromLocal($rawDate, $rawTime, $timezone);
    }

    /**
     * Accepts a single scheduled pickup datetime (preferred) or legacy date+start[+optional end].
     * Missing end is derived as start + configured slot minutes for schema/compat only.
     *
     * @param  array<string, mixed>  $data
     * @return array{starts_at: Carbon, ends_at: Carbon, timezone: string}
     */
    public function parsePickupWindow(array $data): array
    {
        $tz = $this->eligibility->timezone();
        $scheduled = trim((string) ($data['scheduled_pickup_at'] ?? ''));
        $date = trim((string) ($data['pickup_date'] ?? ''));
        $start = trim((string) ($data['pickup_window_start'] ?? ''));
        $end = trim((string) ($data['pickup_window_end'] ?? ''));

        if ($scheduled !== '') {
            $scheduled = str_replace('T', ' ', $scheduled);
            if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $scheduled)) {
                $scheduled = substr($scheduled, 0, 16);
            }
            if (! preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $scheduled)) {
                throw ValidationException::withMessages([
                    'scheduled_pickup_at' => [__('gh.errors.pickup_time_invalid')],
                ]);
            }
            try {
                $startsAt = Carbon::createFromFormat('Y-m-d H:i', $scheduled, $tz);
            } catch (\Throwable) {
                throw ValidationException::withMessages([
                    'scheduled_pickup_at' => [__('gh.errors.pickup_window_ambiguous')],
                ]);
            }
            if ($startsAt === false || $startsAt->format('Y-m-d H:i') !== $scheduled) {
                throw ValidationException::withMessages([
                    'scheduled_pickup_at' => [__('gh.errors.pickup_window_ambiguous')],
                ]);
            }
            $slot = max(15, (int) config('general_house.pickup_default_slot_minutes', 60));
            $endsAt = $startsAt->copy()->addMinutes($slot);

            return [
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'timezone' => $tz,
            ];
        }

        if ($date === '' || $start === '') {
            throw ValidationException::withMessages([
                'scheduled_pickup_at' => [__('gh.errors.pickup_window_required')],
            ]);
        }

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw ValidationException::withMessages([
                'pickup_date' => [__('gh.errors.pickup_date_invalid')],
            ]);
        }

        if (! preg_match('/^\d{2}:\d{2}$/', $start) || ($end !== '' && ! preg_match('/^\d{2}:\d{2}$/', $end))) {
            throw ValidationException::withMessages([
                'pickup_window_start' => [__('gh.errors.pickup_time_invalid')],
            ]);
        }

        try {
            $startsAt = Carbon::createFromFormat('Y-m-d H:i', $date.' '.$start, $tz);
            if ($end !== '') {
                $endsAt = Carbon::createFromFormat('Y-m-d H:i', $date.' '.$end, $tz);
            } else {
                $slot = max(15, (int) config('general_house.pickup_default_slot_minutes', 60));
                $endsAt = $startsAt instanceof Carbon
                    ? $startsAt->copy()->addMinutes($slot)
                    : false;
            }
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'scheduled_pickup_at' => [__('gh.errors.pickup_window_ambiguous')],
            ]);
        }

        if ($startsAt === false || $endsAt === false) {
            throw ValidationException::withMessages([
                'scheduled_pickup_at' => [__('gh.errors.pickup_window_ambiguous')],
            ]);
        }

        if ($startsAt->format('Y-m-d H:i') !== $date.' '.$start) {
            throw ValidationException::withMessages([
                'scheduled_pickup_at' => [__('gh.errors.pickup_window_ambiguous')],
            ]);
        }

        if ($end !== '' && $endsAt->format('Y-m-d H:i') !== $date.' '.$end) {
            throw ValidationException::withMessages([
                'scheduled_pickup_at' => [__('gh.errors.pickup_window_ambiguous')],
            ]);
        }

        if ($endsAt->lessThanOrEqualTo($startsAt)) {
            throw ValidationException::withMessages([
                'pickup_window_end' => [__('gh.errors.pickup_window_end_before_start')],
            ]);
        }

        return [
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'timezone' => $tz,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveCustomer(array $data): GhCustomer
    {
        if (! empty($data['customer_id'])) {
            $customer = GhCustomer::query()->find((int) $data['customer_id']);
            if ($customer === null) {
                throw ValidationException::withMessages([
                    'customer_id' => [__('gh.errors.customer_missing')],
                ]);
            }
            if ($customer->status !== GhCatalogStatus::ACTIVE) {
                throw ValidationException::withMessages([
                    'customer_id' => [__('gh.errors.customer_inactive')],
                ]);
            }

            return $customer;
        }

        $new = $data['new_customer'] ?? null;
        if (! is_array($new)) {
            throw ValidationException::withMessages([
                'customer_id' => [__('gh.errors.customer_required')],
            ]);
        }

        $type = $new['type'] ?? GhCustomerType::B2C;
        if ($type === GhCustomerType::B2B) {
            throw ValidationException::withMessages([
                'new_customer.type' => [__('gh.errors.order_new_b2b_needs_contract')],
            ]);
        }

        return $this->customers->create([
            'type' => $type,
            'name_ar' => $new['name_ar'] ?? '',
            'name_en' => $new['name_en'] ?? null,
            'phone' => $new['phone'] ?? null,
            'email' => $new['email'] ?? null,
            'billing_name' => $new['billing_name'] ?? null,
            'billing_address' => $new['billing_address'] ?? null,
            'tax_registration_number' => $new['tax_registration_number'] ?? null,
            'status' => GhCatalogStatus::ACTIVE,
            'notes' => $new['notes'] ?? null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveAddress(GhCustomer $customer, array $data): GhCustomerAddress
    {
        if (! empty($data['address_id'])) {
            return $this->addresses->assertOwnedAndServiceable($customer, (int) $data['address_id']);
        }

        $new = $data['new_address'] ?? null;
        if (! is_array($new)) {
            throw ValidationException::withMessages([
                'address_id' => [__('gh.errors.address_required')],
            ]);
        }

        return $this->addresses->create($customer, $new);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveAddressForUpdate(GhOrder $order, GhCustomer $customer, array $data): GhCustomerAddress
    {
        if (! empty($data['address_id'])) {
            return $this->addresses->assertOwnedAndServiceable($customer, (int) $data['address_id']);
        }

        if (! empty($data['new_address']) && is_array($data['new_address'])) {
            return $this->addresses->create($customer, $data['new_address']);
        }

        return $order->address()->firstOrFail();
    }

    /**
     * Normalize optional estimate lines. Empty is valid — booking does not require garments.
     *
     * @return list<array{offering_id: int, quantity: int}>
     */
    private function normalizeLines(mixed $lines): array
    {
        if (! is_array($lines) || $lines === []) {
            return [];
        }

        $normalized = [];
        foreach ($lines as $i => $row) {
            if (! is_array($row)) {
                continue;
            }
            $offeringId = (int) ($row['offering_id'] ?? 0);
            $qty = (int) ($row['quantity'] ?? 0);
            if ($offeringId < 1 || $qty < 1) {
                throw ValidationException::withMessages([
                    "lines.$i.quantity" => [__('gh.errors.order_line_invalid')],
                ]);
            }
            // Keep same product×different treatments as separate lines — never merge by product.
            $normalized[] = [
                'offering_id' => $offeringId,
                'quantity' => $qty,
            ];
        }

        return $normalized;
    }

    /**
     * @param  list<array{offering_id: int, quantity: int}>  $lines
     * @return list<array<string, mixed>>
     */
    private function buildLines(GhCustomer $customer, array $lines, Carbon $onDate, ?int $contractId): array
    {
        $built = [];
        foreach ($lines as $i => $row) {
            $offering = GhProductOffering::query()
                ->with(['product.category', 'treatment'])
                ->find($row['offering_id']);

            if ($offering === null) {
                throw ValidationException::withMessages([
                    "lines.$i.offering_id" => [__('gh.errors.offering_missing')],
                ]);
            }

            // Client-supplied prices are ignored — resolver is SSOT for estimates.
            $resolved = $this->pricing->resolvePrice($customer, $offering, $onDate);
            $product = $offering->product;
            $treatment = $offering->treatment;
            $category = $product?->category;

            $built[] = [
                'offering_id' => $offering->id,
                'category_id' => $category?->id,
                'product_id' => $product?->id,
                'treatment_id' => $treatment?->id,
                'quantity' => $row['quantity'],
                'unit_price_estimate' => $resolved['unit_price'],
                'currency' => $resolved['currency'],
                'price_source' => $resolved['source'],
                'contract_id' => $resolved['source'] === 'CONTRACT' ? $contractId : null,
                'product_name_ar' => $product?->name_ar ?? '',
                'product_name_en' => $product?->name_en ?? '',
                'treatment_name_ar' => $treatment?->name_ar ?? '',
                'treatment_name_en' => $treatment?->name_en ?? '',
                'category_name_ar' => $category?->name_ar,
                'category_name_en' => $category?->name_en,
            ];
        }

        return $built;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function sumEstimates(array $lines): string
    {
        $sum = '0';
        foreach ($lines as $line) {
            $lineTotal = GhMoney::mul(
                GhMoney::of((string) $line['unit_price_estimate']),
                (string) (int) $line['quantity'],
            );
            $sum = GhMoney::add($sum, $lineTotal);
        }

        return GhMoney::roundHalfUp($sum);
    }
}
