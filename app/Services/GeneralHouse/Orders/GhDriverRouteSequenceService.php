<?php

namespace App\Services\GeneralHouse\Orders;

use App\Models\GeneralHouse\GhOrder;
use App\Models\GeneralHouse\GhZone;
use App\Models\User;
use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * GH-09 compatibility facade — projections from GH-09 V2 global mixed SSOT.
 * Mutations go through GhOpsGlobalSequenceService (no independent legacy writes).
 */
class GhDriverRouteSequenceService
{
    public const FALLBACK_GROUP = '_unassigned';

    public function __construct(
        private readonly GhDriverWorkspaceService $workspace,
        private readonly GhPickupEligibilityService $eligibility,
        private readonly GhOpsGlobalSequenceService $global,
    ) {}

    public function geographicGroupKey(GhOrder $order): string
    {
        return $this->global->geographicGroupKey($order);
    }

    /**
     * @return array{
     *   revision: int,
     *   undo_available: bool,
     *   groups: list<array{group_key: string, name: string, geo_name: string, order_ids: list<int>, orders: Collection<int, GhOrder>}>,
     *   flat_order_ids: list<int>
     * }
     */
    public function effectiveRoute(User $driver, string $listType): array
    {
        $listType = $this->assertListType($listType);
        $flatIds = $this->global->projectOrderIdsForDriver($driver, $listType);
        $orders = $this->actionableOrders($driver, $listType)->keyBy(fn (GhOrder $o) => (int) $o->id);

        $globalState = $this->global->effectiveGlobal();
        $groupPos = [];
        foreach ($globalState['groups'] as $i => $g) {
            $groupPos[(string) $g['group_key']] = $i;
        }

        $opByOrder = [];
        foreach ($globalState['groups'] as $g) {
            foreach ($g['tasks'] as $t) {
                if ((string) $t['task_type'] !== $listType) {
                    continue;
                }
                if ((int) ($t['driver_user_id'] ?? 0) !== (int) $driver->id) {
                    continue;
                }
                $opByOrder[(int) $t['order_id']] = (string) $g['group_key'];
            }
        }

        $buckets = [];
        $flat = [];
        foreach ($flatIds as $oid) {
            /** @var GhOrder|null $order */
            $order = $orders->get($oid);
            if ($order === null) {
                continue;
            }
            $geoKey = $this->geographicGroupKey($order);
            $key = $opByOrder[$oid] ?? $geoKey;
            $buckets[$key] ??= [
                'group_key' => $key,
                'name' => $this->groupLabel($key, $order),
                'geo_name' => $this->groupLabel($geoKey, $order),
                'order_ids' => [],
                'orders' => collect(),
            ];
            $buckets[$key]['order_ids'][] = $oid;
            $buckets[$key]['orders']->push($order);
            $order->setAttribute('sequence_group_key', $key);
            $order->setAttribute('sequence_geo_key', $geoKey);
            $order->setAttribute('sequence_routed', $key !== $geoKey);
            $flat[] = $oid;
        }

        // Preserve relative group order from global when possible.
        uksort($buckets, function (string $a, string $b) use ($groupPos) {
            return ($groupPos[$a] ?? PHP_INT_MAX) <=> ($groupPos[$b] ?? PHP_INT_MAX);
        });

        return [
            'revision' => $this->global->currentRevision(),
            'undo_available' => $this->global->undoAvailable(auth()->user()),
            'groups' => array_values($buckets),
            'flat_order_ids' => $flat,
        ];
    }

    /**
     * Apply a full route snapshot for one driver + list.
     *
     * @param  list<array{group_key: string, order_ids: list<int|string>}>  $groups
     * @return array{revision: int, undo_available: bool}
     */
    public function apply(User $actor, User $driver, string $listType, array $groups, ?int $expectedRevision): array
    {
        $listType = $this->assertListType($listType);

        return $this->global->applyDriverPhaseCompat($actor, $driver, $listType, $groups, $expectedRevision);
    }

    /**
     * @return array{revision: int, undo_available: bool}
     */
    public function undo(User $actor, User $driver, string $listType, ?int $expectedRevision): array
    {
        // GH-09 V2: single global undo (driver/list args retained for route compat).
        return $this->global->undo($actor, $expectedRevision);
    }

    /**
     * GH-03 compatibility: linear order_ids → geo-based groups, then apply.
     *
     * @param  list<int|string>  $orderIds
     * @param  list<int|string>|null  $previousOrderIds
     */
    public function applyLinearCompat(User $actor, User $driver, string $listType, array $orderIds, ?array $previousOrderIds = null): void
    {
        $listType = $this->assertListType($listType);
        $route = $this->effectiveRoute($driver, $listType);
        if ($previousOrderIds !== null) {
            $expected = array_values(array_map('intval', $previousOrderIds));
            if ($expected !== [] && $expected !== $route['flat_order_ids']) {
                throw ValidationException::withMessages([
                    'order_ids' => [__('gh.driver.reorder_stale')],
                ]);
            }
        }

        $ids = array_values(array_unique(array_map('intval', $orderIds)));
        $column = $listType === GhDriverWorkspaceService::LIST_PICKUP
            ? 'pickup_driver_id'
            : 'delivery_driver_id';
        $ownedCount = GhOrder::query()->whereIn('id', $ids)->where($column, (int) $driver->id)->count();
        if ($ownedCount !== count($ids)) {
            throw new AuthorizationException;
        }

        $actionable = $this->actionableOrders($driver, $listType)->keyBy(fn (GhOrder $o) => (int) $o->id);
        $actionableIds = $actionable->keys()->map(fn ($id) => (int) $id)->all();
        if (array_diff($ids, $actionableIds) !== []) {
            throw ValidationException::withMessages([
                'order_ids' => [__('gh.driver.reorder_invalid')],
            ]);
        }
        $final = array_merge($ids, array_values(array_diff($actionableIds, $ids)));

        $buckets = [];
        foreach ($final as $oid) {
            /** @var GhOrder $order */
            $order = $actionable->get($oid);
            $existing = DB::table('gh_driver_list_positions')
                ->where('driver_user_id', (int) $driver->id)
                ->where('list_type', $listType)
                ->where('order_id', $oid)
                ->value('operational_group_key');
            $key = is_string($existing) && $existing !== ''
                ? $existing
                : $this->geographicGroupKey($order);
            $buckets[$key] ??= ['group_key' => $key, 'order_ids' => []];
            $buckets[$key]['order_ids'][] = $oid;
        }

        // Preserve prior group order when possible.
        $groupOrder = DB::table('gh_driver_list_group_positions')
            ->where('driver_user_id', (int) $driver->id)
            ->where('list_type', $listType)
            ->orderBy('position')
            ->pluck('group_key')
            ->all();
        $orderedGroups = [];
        foreach ($groupOrder as $gk) {
            if (isset($buckets[$gk])) {
                $orderedGroups[] = $buckets[$gk];
                unset($buckets[$gk]);
            }
        }
        foreach ($buckets as $g) {
            $orderedGroups[] = $g;
        }

        $this->apply($actor, $driver, $listType, $orderedGroups, $route['revision']);
    }

    /** @return Collection<int, GhOrder> */
    public function actionableOrders(User $driver, string $listType): Collection
    {
        $query = $listType === GhDriverWorkspaceService::LIST_PICKUP
            ? $this->workspace->actionablePickupsQuery($driver)
            : $this->workspace->actionableDeliveriesQuery($driver);

        return $query
            ->with(['customer', 'address.zone', 'zone', 'pickupDriver', 'deliveryDriver', 'invoice'])
            ->get();
    }

    /**
     * Batch effective routes for many drivers (admin sequencing board).
     *
     * @param  Collection<int, User>|list<User>  $drivers
     * @return array<int, array{revision: int, undo_available: bool, groups: list<array<string, mixed>>, flat_order_ids: list<int>}>
     */
    public function effectiveRoutesForDrivers(iterable $drivers, string $listType): array
    {
        $listType = $this->assertListType($listType);
        $driverModels = collect($drivers)->keyBy(fn (User $u) => (int) $u->id);
        $driverIds = $driverModels->keys()->all();
        if ($driverIds === []) {
            return [];
        }

        $with = ['customer', 'address.zone', 'zone', 'pickupDriver', 'deliveryDriver', 'invoice'];
        $ordersByDriver = $this->actionableOrdersForDrivers($driverIds, $listType, $with);

        $allOrderIds = collect($ordersByDriver)->flatten(1)->pluck('id')->map(fn ($id) => (int) $id)->all();

        $posByDriver = DB::table('gh_driver_list_positions')
            ->whereIn('driver_user_id', $driverIds)
            ->where('list_type', $listType)
            ->when($allOrderIds !== [], fn ($q) => $q->whereIn('order_id', $allOrderIds))
            ->get()
            ->groupBy(fn ($r) => (int) $r->driver_user_id);

        $groupPosByDriver = DB::table('gh_driver_list_group_positions')
            ->whereIn('driver_user_id', $driverIds)
            ->where('list_type', $listType)
            ->get()
            ->groupBy(fn ($r) => (int) $r->driver_user_id);

        $revisions = DB::table('gh_driver_list_revisions')
            ->whereIn('driver_user_id', $driverIds)
            ->where('list_type', $listType)
            ->get()
            ->keyBy(fn ($r) => (int) $r->driver_user_id);

        $undos = DB::table('gh_driver_list_undos')
            ->whereIn('driver_user_id', $driverIds)
            ->where('list_type', $listType)
            ->whereNull('consumed_at')
            ->get()
            ->keyBy(fn ($r) => (int) $r->driver_user_id);

        $out = [];
        foreach ($driverIds as $did) {
            $orders = $ordersByDriver[$did] ?? collect();
            $posRows = collect($posByDriver->get($did) ?? [])->keyBy(fn ($r) => (int) $r->order_id);
            $groupPos = collect($groupPosByDriver->get($did) ?? [])
                ->pluck('position', 'group_key')
                ->all();

            $enriched = [];
            foreach ($orders as $order) {
                $geoKey = $this->geographicGroupKey($order);
                $row = $posRows->get((int) $order->id);
                $opKey = $row?->operational_group_key;
                $effectiveKey = is_string($opKey) && $opKey !== '' ? $opKey : $geoKey;
                $position = $row !== null ? (int) $row->position : PHP_INT_MAX;
                $enriched[] = [
                    'order' => $order,
                    'geo_key' => $geoKey,
                    'group_key' => $effectiveKey,
                    'position' => $position,
                    'routed' => $effectiveKey !== $geoKey,
                ];
            }

            usort($enriched, function (array $a, array $b) use ($groupPos) {
                $ga = $groupPos[$a['group_key']] ?? PHP_INT_MAX;
                $gb = $groupPos[$b['group_key']] ?? PHP_INT_MAX;
                if ($ga !== $gb) {
                    return $ga <=> $gb;
                }
                if ($a['position'] !== $b['position']) {
                    return $a['position'] <=> $b['position'];
                }

                return ((int) $a['order']->id) <=> ((int) $b['order']->id);
            });

            $buckets = [];
            foreach ($enriched as $item) {
                $key = $item['group_key'];
                $buckets[$key] ??= [
                    'group_key' => $key,
                    'name' => $this->groupLabel($key, $item['order']),
                    'geo_name' => $this->groupLabel($item['geo_key'], $item['order']),
                    'order_ids' => [],
                    'orders' => collect(),
                ];
                $buckets[$key]['order_ids'][] = (int) $item['order']->id;
                $buckets[$key]['orders']->push($item['order']);
                $item['order']->setAttribute('sequence_group_key', $key);
                $item['order']->setAttribute('sequence_geo_key', $item['geo_key']);
                $item['order']->setAttribute('sequence_routed', $item['routed']);
            }

            $groups = array_values($buckets);
            $flat = [];
            foreach ($groups as $g) {
                foreach ($g['order_ids'] as $id) {
                    $flat[] = $id;
                }
            }

            $rev = isset($revisions[$did]) ? (int) $revisions[$did]->revision : 0;
            $undo = $undos->get($did);
            $undoOk = $undo !== null && (int) $undo->after_revision === $rev;

            $out[$did] = [
                'revision' => $rev,
                'undo_available' => $undoOk,
                'groups' => $groups,
                'flat_order_ids' => $flat,
            ];
        }

        return $out;
    }

    /**
     * @param  list<int>  $driverIds
     * @param  list<string>  $with
     * @return array<int, Collection<int, GhOrder>>
     */
    private function actionableOrdersForDrivers(array $driverIds, string $listType, array $with): array
    {
        if ($driverIds === []) {
            return [];
        }

        if ($listType === GhDriverWorkspaceService::LIST_PICKUP) {
            $cutoff = $this->eligibility->eligibleCutoffUtcSql();
            $orders = GhOrder::query()
                ->whereIn('pickup_driver_id', $driverIds)
                ->where(function ($q) use ($cutoff) {
                    $q->where('status', GhOrderStatus::PICKUP)
                        ->orWhere(function ($later) use ($cutoff) {
                            $later->where('status', GhOrderStatus::LATER)
                                ->where('pickup_starts_at', '<', $cutoff);
                        });
                })
                ->with($with)
                ->orderBy('id')
                ->get()
                ->groupBy(fn (GhOrder $o) => (int) $o->pickup_driver_id);
        } else {
            $orders = GhOrder::query()
                ->whereIn('delivery_driver_id', $driverIds)
                ->where('status', GhOrderStatus::DELIVERY)
                ->with($with)
                ->orderBy('id')
                ->get()
                ->groupBy(fn (GhOrder $o) => (int) $o->delivery_driver_id);
        }

        $out = [];
        foreach ($driverIds as $did) {
            $out[$did] = $orders->get($did) ?? collect();
        }

        return $out;
    }

    public function currentRevision(int $driverUserId, string $listType): int
    {
        $row = DB::table('gh_driver_list_revisions')
            ->where('driver_user_id', $driverUserId)
            ->where('list_type', $listType)
            ->first();

        return $row ? (int) $row->revision : 0;
    }

    public function undoAvailable(int $driverUserId, string $listType): bool
    {
        $undo = DB::table('gh_driver_list_undos')
            ->where('driver_user_id', $driverUserId)
            ->where('list_type', $listType)
            ->whereNull('consumed_at')
            ->first();
        if ($undo === null) {
            return false;
        }

        return (int) $undo->after_revision === $this->currentRevision($driverUserId, $listType);
    }

    private function assertListType(string $listType): string
    {
        if (! in_array($listType, [
            GhDriverWorkspaceService::LIST_PICKUP,
            GhDriverWorkspaceService::LIST_DELIVERY,
        ], true)) {
            throw new \InvalidArgumentException('Unknown list type.');
        }

        return $listType;
    }

    private function assertOwned(GhOrder $order, User $driver, string $listType): void
    {
        $column = $listType === GhDriverWorkspaceService::LIST_PICKUP
            ? 'pickup_driver_id'
            : 'delivery_driver_id';
        if ((int) $order->{$column} !== (int) $driver->id) {
            throw new AuthorizationException;
        }
    }

    /**
     * @param  list<array{group_key?: mixed, order_ids?: mixed}>  $groups
     * @return list<array{group_key: string, order_ids: list<int>}>
     */
    private function normalizeGroupsPayload(array $groups): array
    {
        if ($groups === []) {
            throw ValidationException::withMessages([
                'groups' => [__('gh.driver.reorder_invalid')],
            ]);
        }

        $out = [];
        foreach ($groups as $i => $g) {
            if (! is_array($g)) {
                throw ValidationException::withMessages([
                    "groups.$i" => [__('gh.driver.reorder_invalid')],
                ]);
            }
            $key = trim((string) ($g['group_key'] ?? ''));
            if ($key === '' || strlen($key) > 40 || ! preg_match('/^(z\d+|_unassigned)$/', $key)) {
                throw ValidationException::withMessages([
                    "groups.$i.group_key" => [__('gh.board.sequence_group_invalid')],
                ]);
            }
            $ids = $g['order_ids'] ?? [];
            if (! is_array($ids) || $ids === []) {
                throw ValidationException::withMessages([
                    "groups.$i.order_ids" => [__('gh.driver.reorder_invalid')],
                ]);
            }
            $out[] = [
                'group_key' => $key,
                'order_ids' => array_values(array_map('intval', $ids)),
            ];
        }

        return $out;
    }

    /**
     * @param  list<array{group_key: string, order_ids: list<int>}>  $groups
     * @param  Collection<int, GhOrder>  $actionable
     */
    private function writeRoute(int $driverUserId, string $listType, array $groups, Collection $actionable): void
    {
        $now = now();
        $orderRows = [];
        $groupRows = [];
        $flatPos = 0;

        foreach ($groups as $gi => $g) {
            $groupRows[] = [
                'driver_user_id' => $driverUserId,
                'list_type' => $listType,
                'group_key' => $g['group_key'],
                'position' => $gi,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            foreach ($g['order_ids'] as $oid) {
                /** @var GhOrder $order */
                $order = $actionable->get($oid);
                $geo = $this->geographicGroupKey($order);
                $op = $g['group_key'] === $geo ? null : $g['group_key'];
                $orderRows[] = [
                    'driver_user_id' => $driverUserId,
                    'list_type' => $listType,
                    'order_id' => $oid,
                    'position' => $flatPos++,
                    'operational_group_key' => $op,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::table('gh_driver_list_positions')
            ->where('driver_user_id', $driverUserId)
            ->where('list_type', $listType)
            ->delete();
        DB::table('gh_driver_list_group_positions')
            ->where('driver_user_id', $driverUserId)
            ->where('list_type', $listType)
            ->delete();

        if ($orderRows !== []) {
            foreach (array_chunk($orderRows, 100) as $chunk) {
                DB::table('gh_driver_list_positions')->insert($chunk);
            }
        }
        if ($groupRows !== []) {
            foreach (array_chunk($groupRows, 100) as $chunk) {
                DB::table('gh_driver_list_group_positions')->insert($chunk);
            }
        }
    }

    /**
     * @param  Collection<int, GhOrder>  $actionable
     * @return array{groups: list<array{group_key: string, order_ids: list<int>}>}
     */
    private function snapshotState(int $driverUserId, string $listType, Collection $actionable): array
    {
        $route = $this->effectiveRoute(
            User::query()->findOrFail($driverUserId),
            $listType,
        );
        $groups = [];
        foreach ($route['groups'] as $g) {
            $groups[] = [
                'group_key' => $g['group_key'],
                'order_ids' => $g['order_ids'],
            ];
        }
        if ($groups === [] && $actionable->isNotEmpty()) {
            // First-time: snapshot geo buckets in current collection order.
            $buckets = [];
            foreach ($actionable as $order) {
                $key = $this->geographicGroupKey($order);
                $buckets[$key] ??= ['group_key' => $key, 'order_ids' => []];
                $buckets[$key]['order_ids'][] = (int) $order->id;
            }
            $groups = array_values($buckets);
        }

        return ['groups' => $groups];
    }

    private function storeUndo(
        int $driverUserId,
        string $listType,
        int $actorId,
        int $beforeRev,
        int $afterRev,
        array $snapshot,
    ): void {
        DB::table('gh_driver_list_undos')->updateOrInsert(
            [
                'driver_user_id' => $driverUserId,
                'list_type' => $listType,
            ],
            [
                'actor_user_id' => $actorId,
                'before_revision' => $beforeRev,
                'after_revision' => $afterRev,
                'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                'consumed_at' => null,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );
    }

    private function lockRevisionRow(int $driverUserId, string $listType): void
    {
        $row = DB::table('gh_driver_list_revisions')
            ->where('driver_user_id', $driverUserId)
            ->where('list_type', $listType)
            ->lockForUpdate()
            ->first();

        if ($row === null) {
            try {
                DB::table('gh_driver_list_revisions')->insert([
                    'driver_user_id' => $driverUserId,
                    'list_type' => $listType,
                    'revision' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } catch (\Throwable) {
                // Concurrent first-time init — unique key wins.
            }
            DB::table('gh_driver_list_revisions')
                ->where('driver_user_id', $driverUserId)
                ->where('list_type', $listType)
                ->lockForUpdate()
                ->first();
        }
    }

    private function setRevision(int $driverUserId, string $listType, int $revision): void
    {
        DB::table('gh_driver_list_revisions')->updateOrInsert(
            [
                'driver_user_id' => $driverUserId,
                'list_type' => $listType,
            ],
            [
                'revision' => $revision,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );
    }

    private function groupLabel(string $key, GhOrder $sample): string
    {
        if ($key === self::FALLBACK_GROUP) {
            return __('gh.board.unassigned_area');
        }
        if (preg_match('/^z(\d+)$/', $key, $m) === 1) {
            $zone = $sample->zone_id === (int) $m[1]
                ? $sample->zone
                : ($sample->address?->zone_id === (int) $m[1] ? $sample->address?->zone : null);
            if ($zone !== null) {
                return $zone->localizedName();
            }
            $named = GhZone::query()->find((int) $m[1]);

            return $named?->localizedName() ?? $key;
        }

        return $key;
    }

    private function throwStale(): never
    {
        throw new HttpResponseException(response()->json([
            'message' => __('gh.driver.reorder_stale'),
            'error' => 'stale_revision',
        ], 409));
    }
}
