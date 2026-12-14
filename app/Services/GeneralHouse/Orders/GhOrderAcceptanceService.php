<?php

namespace App\Services\GeneralHouse\Orders;

use App\Models\GeneralHouse\GhOpsTaskAcceptance;
use App\Models\GeneralHouse\GhOrder;
use App\Models\User;
use App\Support\GeneralHouse\GhAcceptRole;
use App\Support\GeneralHouse\GhOpsArrangementStatus;
use App\Support\GeneralHouse\GhOpsTaskType;
use App\Support\GeneralHouse\GhOrderAccess;
use App\Support\GeneralHouse\GhOrderEventType;
use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * GH-15 acceptance + pending arrangement persistence. Boards must read this table,
 * never infer pending state from timestamps or sequence positions.
 */
final class GhOrderAcceptanceService
{
    public function __construct(
        private readonly GhOrderStateService $states,
        private readonly GhOrderEventService $events,
    ) {}

    public function accept(GhOrder $order, User $actor): GhOrder
    {
        if (! GhOrderAccess::mayAcceptOrder($actor, $order)) {
            throw ValidationException::withMessages([
                'order' => [__('gh.errors.accept_forbidden')],
            ]);
        }

        return DB::transaction(function () use ($order, $actor) {
            /** @var GhOrder $locked */
            $locked = GhOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === GhOrderStatus::PICKUP) {
                return $locked->fresh(['pickupDriver', 'deliveryDriver', 'acceptance']);
            }

            if ($locked->status !== GhOrderStatus::ACTION) {
                throw ValidationException::withMessages([
                    'order' => [__('gh.errors.accept_not_action')],
                ]);
            }
            if ($locked->pickup_driver_id === null) {
                throw ValidationException::withMessages([
                    'order' => [__('gh.errors.manual_status_pickup_driver_required')],
                ]);
            }
            if ($actor->isDriver() && (int) $locked->pickup_driver_id !== (int) $actor->id) {
                throw ValidationException::withMessages([
                    'order' => [__('gh.errors.accept_forbidden')],
                ]);
            }

            $role = GhAcceptRole::fromUser($actor);
            $now = Carbon::now('UTC');

            GhOpsTaskAcceptance::query()->updateOrCreate(
                [
                    'order_id' => $locked->id,
                    'task_type' => GhOpsTaskType::PICKUP,
                ],
                [
                    'accepted_at' => $now,
                    'accepted_by' => $actor->id,
                    'accepted_role' => $role,
                    'arrangement_status' => GhOpsArrangementStatus::PENDING,
                    'driver_visible' => true,
                    'sequenced_at' => null,
                    'sequenced_by' => null,
                ],
            );

            $this->states->applyAcceptedPickup($locked, $actor, [
                'accepted_role' => $role,
                'driver_visible' => true,
            ]);

            return $locked->fresh(['pickupDriver', 'deliveryDriver', 'acceptance']);
        });
    }

    public function pickupAcceptance(GhOrder $order): ?GhOpsTaskAcceptance
    {
        if ($order->relationLoaded('acceptance')) {
            return $order->acceptance;
        }

        return GhOpsTaskAcceptance::query()
            ->where('order_id', $order->id)
            ->where('task_type', GhOpsTaskType::PICKUP)
            ->first();
    }

    /** Legacy PICKUP without an acceptance row is cutover-visible and not pending. */
    public function isPendingArrangement(GhOrder $order): bool
    {
        if ($order->status !== GhOrderStatus::PICKUP) {
            return false;
        }
        $row = $this->pickupAcceptance($order);

        return $row !== null && $row->arrangement_status === GhOpsArrangementStatus::PENDING;
    }

    /**
     * GH-15A: pending and sequenced pickup tasks are visible to the currently
     * assigned driver regardless of who accepted the order. Assignment gates
     * remain in workspace/board queries. Legacy PICKUP without a row is visible.
     */
    public function isDriverVisiblePickup(GhOrder $order): bool
    {
        return true;
    }

    public function assertPickupArranged(GhOrder $order): void
    {
        if ($this->isPendingArrangement($order)) {
            throw ValidationException::withMessages([
                'order' => [__('gh.errors.pickup_pending_arrangement')],
            ]);
        }
    }

    /**
     * Mark explicitly arranged pending pickup tasks as sequenced.
     *
     * @param  list<string>  $arrangedTaskKeys
     */
    public function completePendingArrangement(array $arrangedTaskKeys, User $actor): void
    {
        $now = Carbon::now('UTC');
        foreach ($arrangedTaskKeys as $key) {
            [$orderId, $taskType] = array_pad(explode(':', $key, 2), 2, '');
            if ($taskType !== GhOpsTaskType::PICKUP || (int) $orderId < 1) {
                continue;
            }
            $row = GhOpsTaskAcceptance::query()
                ->where('order_id', (int) $orderId)
                ->where('task_type', GhOpsTaskType::PICKUP)
                ->lockForUpdate()
                ->first();
            if ($row === null || $row->arrangement_status !== GhOpsArrangementStatus::PENDING) {
                continue;
            }
            $row->forceFill([
                'arrangement_status' => GhOpsArrangementStatus::SEQUENCED,
                'driver_visible' => true,
                'sequenced_at' => $now,
                'sequenced_by' => $actor->id,
            ])->save();

            $order = GhOrder::query()->find((int) $orderId);
            if ($order !== null) {
                $this->events->record(
                    $order,
                    GhOrderEventType::ARRANGEMENT_SEQUENCED,
                    $actor,
                    null,
                    null,
                    [
                        'task_type' => GhOpsTaskType::PICKUP,
                        'accepted_role' => $row->accepted_role,
                    ],
                    $now,
                );
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function snapshotPickupArrangements(): array
    {
        return GhOpsTaskAcceptance::query()
            ->where('task_type', GhOpsTaskType::PICKUP)
            ->get()
            ->map(fn (GhOpsTaskAcceptance $row) => [
                'order_id' => (int) $row->order_id,
                'arrangement_status' => (string) $row->arrangement_status,
                'driver_visible' => (bool) $row->driver_visible,
                'sequenced_at' => $row->sequenced_at?->toIso8601String(),
                'sequenced_by' => $row->sequenced_by,
            ])
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $snapshot
     */
    public function restorePickupArrangements(array $snapshot): void
    {
        foreach ($snapshot as $row) {
            $orderId = (int) ($row['order_id'] ?? 0);
            if ($orderId < 1) {
                continue;
            }
            $status = (string) ($row['arrangement_status'] ?? GhOpsArrangementStatus::PENDING);
            $sequencedAt = $row['sequenced_at'] ?? null;
            if (is_string($sequencedAt) && $sequencedAt !== '') {
                $sequencedAt = Carbon::parse($sequencedAt)->utc()->format('Y-m-d H:i:s');
            } else {
                $sequencedAt = null;
            }
            GhOpsTaskAcceptance::query()
                ->where('order_id', $orderId)
                ->where('task_type', GhOpsTaskType::PICKUP)
                ->update([
                    'arrangement_status' => $status,
                    // GH-15A: undo must not restore obsolete staff-accept hide flags.
                    'driver_visible' => true,
                    'sequenced_at' => $sequencedAt,
                    'sequenced_by' => $row['sequenced_by'] ?? null,
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * Pending reassignment keeps acceptance history and pending state.
     * Visibility follows the new pickup_driver_id; stored driver_visible stays true.
     */
    public function onPickupReassigned(GhOrder $order): void
    {
        $row = GhOpsTaskAcceptance::query()
            ->where('order_id', $order->id)
            ->where('task_type', GhOpsTaskType::PICKUP)
            ->lockForUpdate()
            ->first();
        if ($row === null || $row->arrangement_status !== GhOpsArrangementStatus::PENDING) {
            return;
        }
        $row->forceFill(['driver_visible' => true])->save();
    }

    /**
     * @return list<int>
     */
    public function pendingPickupOrderIds(): array
    {
        return GhOpsTaskAcceptance::query()
            ->where('task_type', GhOpsTaskType::PICKUP)
            ->where('arrangement_status', GhOpsArrangementStatus::PENDING)
            ->orderByDesc('accepted_at')
            ->orderByDesc('id')
            ->pluck('order_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
