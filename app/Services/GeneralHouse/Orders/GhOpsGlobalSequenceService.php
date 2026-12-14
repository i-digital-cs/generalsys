<?php

namespace App\Services\GeneralHouse\Orders;

use App\Models\GeneralHouse\GhOrder;
use App\Models\User;
use App\Support\GeneralHouse\GhOpsTaskType;
use App\Support\GeneralHouse\GhOrderAccess;
use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * GH-09 V2 SSOT — one mixed global sequence of (order_id, task_type) across all drivers.
 * Driver routes are read-only projections. Legacy gh_driver_list_* is not writable.
 */
class GhOpsGlobalSequenceService
{
    public const FALLBACK_GROUP = '_unassigned';

    public const REVISION_ROW_ID = 1;

    public function __construct(
        private readonly GhPickupEligibilityService $eligibility,
        private readonly GhDailyMovementEligibility $dailyEligibility,
        private readonly GhOrderAcceptanceService $acceptance,
    ) {}

    public function geographicGroupKey(GhOrder $order): string
    {
        $zoneId = $order->zone_id ?? $order->address?->zone_id;

        return $zoneId !== null ? 'z'.(int) $zoneId : self::FALLBACK_GROUP;
    }

    public function currentRevision(): int
    {
        $row = DB::table('gh_ops_global_revisions')->where('id', self::REVISION_ROW_ID)->first();

        return $row ? (int) $row->revision : 0;
    }

    public function undoAvailable(?User $actor = null): bool
    {
        $undo = DB::table('gh_ops_global_undos')->where('id', self::REVISION_ROW_ID)->first();
        if ($undo === null || $undo->consumed_at !== null) {
            return false;
        }
        if ((int) $undo->after_revision !== $this->currentRevision()) {
            return false;
        }
        if ($actor !== null && (int) $undo->actor_user_id !== (int) $actor->id) {
            return false;
        }

        return true;
    }

    /**
     * All currently eligible operational tasks (PICKUP + DELIVERY), keyed by identity.
     *
     * @return Collection<string, array{order: GhOrder, task_type: string, driver_user_id: ?int, group_key: string, task_key: string}>
     */
    public function eligibleTasks(): Collection
    {
        $pickups = GhOrder::query()
            ->with(['customer', 'address.zone', 'zone', 'pickupDriver', 'deliveryDriver', 'invoice', 'acceptance'])
            ->where('status', GhOrderStatus::PICKUP)
            ->get();

        $deliveries = GhOrder::query()
            ->with(['customer', 'address.zone', 'zone', 'pickupDriver', 'deliveryDriver', 'invoice'])
            ->where('status', GhOrderStatus::DELIVERY)
            ->get();

        $out = collect();
        foreach ($pickups as $order) {
            $type = GhOpsTaskType::PICKUP;
            $key = GhOpsTaskType::key((int) $order->id, $type);
            $out[$key] = [
                'order' => $order,
                'task_type' => $type,
                'driver_user_id' => $order->pickup_driver_id !== null ? (int) $order->pickup_driver_id : null,
                'group_key' => $this->geographicGroupKey($order),
                'task_key' => $key,
            ];
        }
        foreach ($deliveries as $order) {
            $type = GhOpsTaskType::DELIVERY;
            $key = GhOpsTaskType::key((int) $order->id, $type);
            $out[$key] = [
                'order' => $order,
                'task_type' => $type,
                'driver_user_id' => $order->delivery_driver_id !== null ? (int) $order->delivery_driver_id : null,
                'group_key' => $this->geographicGroupKey($order),
                'task_key' => $key,
            ];
        }

        return $out;
    }

    /**
     * Daily Movement projection of the canonical operational set.
     *
     * @return Collection<string, array{order: GhOrder, task_type: string, driver_user_id: ?int, group_key: string, task_key: string}>
     */
    public function dailyMovementTasks(): Collection
    {
        return $this->eligibleTasks()->filter(
            fn (array $meta) => $this->dailyEligibility->isEligible($meta['order'])
        );
    }

    /**
     * Canonical flat task keys in Manager order (eligible only; missing stored rows append by id).
     *
     * @return list<string>
     */
    public function flatTaskKeys(?Collection $eligible = null): array
    {
        $eligible ??= $this->eligibleTasks();
        $eligibleKeys = $eligible->keys()->all();

        $stored = DB::table('gh_ops_task_positions')
            ->orderBy('position')
            ->get(['order_id', 'task_type', 'position']);

        $ordered = [];
        $seen = [];
        foreach ($stored as $row) {
            $key = GhOpsTaskType::key((int) $row->order_id, (string) $row->task_type);
            if (! isset($eligible[$key]) || isset($seen[$key])) {
                continue;
            }
            $ordered[] = $key;
            $seen[$key] = true;
        }
        $pending = [];
        foreach ($this->acceptance->pendingPickupOrderIds() as $orderId) {
            $key = GhOpsTaskType::key($orderId, GhOpsTaskType::PICKUP);
            if (isset($eligible[$key]) && ! isset($seen[$key])) {
                $pending[] = $key;
                $seen[$key] = true;
            }
        }
        $missing = array_values(array_diff($eligibleKeys, array_keys($seen)));
        sort($missing, SORT_STRING);

        return array_values(array_merge($pending, $ordered, $missing));
    }

    /**
     * @return array{
     *   revision: int,
     *   undo_available: bool,
     *   flat_task_keys: list<string>,
     *   groups: list<array{group_key: string, name: string, tasks: list<array<string, mixed>>}>
     * }
     */
    public function effectiveGlobal(?User $actor = null, ?int $filterDriverUserId = null): array
    {
        return $this->effectiveFromEligible($this->eligibleTasks(), $actor, $filterDriverUserId);
    }

    /**
     * Daily Movement sequence: today's Dubai eligible tasks in canonical relative order.
     *
     * @return array{
     *   revision: int,
     *   undo_available: bool,
     *   flat_task_keys: list<string>,
     *   groups: list<array{group_key: string, name: string, tasks: list<array<string, mixed>>}>
     * }
     */
    public function effectiveDailyGlobal(?User $actor = null, ?int $filterDriverUserId = null): array
    {
        return $this->effectiveFromEligible($this->dailyMovementTasks(), $actor, $filterDriverUserId);
    }

    /**
     * @param  Collection<string, array<string, mixed>>  $eligible
     * @return array{
     *   revision: int,
     *   undo_available: bool,
     *   flat_task_keys: list<string>,
     *   groups: list<array{group_key: string, name: string, tasks: list<array<string, mixed>>}>
     * }
     */
    private function effectiveFromEligible(Collection $eligible, ?User $actor, ?int $filterDriverUserId): array
    {
        $flat = $this->flatTaskKeys($eligible);

        if ($filterDriverUserId !== null && $filterDriverUserId > 0) {
            $flat = array_values(array_filter(
                $flat,
                fn (string $key) => (int) ($eligible[$key]['driver_user_id'] ?? 0) === $filterDriverUserId
            ));
        }

        $groupPos = DB::table('gh_ops_task_group_positions')
            ->pluck('position', 'group_key')
            ->map(fn ($p) => (int) $p)
            ->all();

        $opOverrides = DB::table('gh_ops_task_positions')
            ->get(['order_id', 'task_type', 'operational_group_key'])
            ->keyBy(fn ($r) => GhOpsTaskType::key((int) $r->order_id, (string) $r->task_type));

        $buckets = [];
        foreach ($flat as $taskKey) {
            $meta = $eligible[$taskKey] ?? null;
            if ($meta === null) {
                continue;
            }
            /** @var GhOrder $order */
            $order = $meta['order'];
            $override = $opOverrides[$taskKey]->operational_group_key ?? null;
            $groupKey = is_string($override) && $override !== ''
                ? $override
                : $meta['group_key'];
            $zone = $order->zone ?? $order->address?->zone;
            $name = $groupKey === self::FALLBACK_GROUP
                ? __('gh.board.unassigned_area')
                : ($zone?->localizedName() ?? $groupKey);
            $buckets[$groupKey] ??= [
                'group_key' => $groupKey,
                'name' => $name,
                'sort_hint' => $groupPos[$groupKey] ?? PHP_INT_MAX,
                'tasks' => [],
            ];
            $buckets[$groupKey]['tasks'][] = $this->presentTask($meta, $groupKey);
        }

        uasort($buckets, function (array $a, array $b) {
            if ($a['sort_hint'] !== $b['sort_hint']) {
                return $a['sort_hint'] <=> $b['sort_hint'];
            }

            return strcmp((string) $a['name'], (string) $b['name']);
        });

        $groups = [];
        foreach ($buckets as $b) {
            unset($b['sort_hint']);
            $groups[] = $b;
        }

        return [
            'revision' => $this->currentRevision(),
            'undo_available' => $this->undoAvailable($actor),
            'flat_task_keys' => $flat,
            'groups' => $groups,
        ];
    }

    /**
     * Driver mixed actionable route (PICKUP + DELIVERY) as subsequence of global.
     *
     * @return list<array{order: GhOrder, task_type: string, task_key: string}>
     */
    public function projectMixedForDriver(User $driver): array
    {
        $eligible = $this->eligibleTasks();
        $flat = $this->flatTaskKeys($eligible);
        $did = (int) $driver->id;
        $out = [];
        foreach ($flat as $key) {
            $meta = $eligible[$key] ?? null;
            if ($meta === null) {
                continue;
            }
            if ((int) ($meta['driver_user_id'] ?? 0) !== $did) {
                continue;
            }
            $out[] = [
                'order' => $meta['order'],
                'task_type' => $meta['task_type'],
                'task_key' => $key,
            ];
        }

        return $out;
    }

    /**
     * Phase-filtered projection for a driver (Pickup/Delivery tabs).
     *
     * @return list<int> order ids in global relative order
     */
    public function projectOrderIdsForDriver(User $driver, string $taskType): array
    {
        $taskType = $this->assertTaskType($taskType);
        $did = (int) $driver->id;
        $ids = [];
        foreach ($this->projectMixedForDriver($driver) as $row) {
            if ($row['task_type'] === $taskType) {
                $ids[] = (int) $row['order']->id;
            }
        }

        return $ids;
    }

    /**
     * Apply full global snapshot or filtered driver merge.
     *
     * @param  list<array{group_key: string, tasks: list<array{order_id: int|string, task_type: string}>}>  $groups
     * @return array{revision: int, undo_available: bool}
     */
    public function apply(
        User $actor,
        array $groups,
        ?int $expectedRevision,
        ?int $filterDriverUserId = null,
        ?string $filterTaskType = null,
        array $arrangedPendingKeys = [],
    ): array {
        if (! GhOrderAccess::mayReorderDriverLists($actor)) {
            throw new AuthorizationException;
        }
        if ($actor->isDriver()) {
            $filterDriverUserId = (int) $actor->id;
        }

        $filterTaskType = $filterTaskType !== null ? $this->assertTaskType($filterTaskType) : null;
        $arrangedPendingKeys = array_values(array_unique(array_map('strval', $arrangedPendingKeys)));

        return DB::transaction(function () use ($actor, $groups, $expectedRevision, $filterDriverUserId, $filterTaskType, $arrangedPendingKeys) {
            $this->lockRevision();
            $currentRev = $this->currentRevision();
            if ($expectedRevision !== null && (int) $expectedRevision !== $currentRev) {
                $this->throwStale();
            }

            $eligible = $this->eligibleTasks();
            $dailyMembership = ($filterDriverUserId !== null && $filterDriverUserId > 0 && $filterTaskType === null)
                || $actor->isDriver();
            $membershipSource = $dailyMembership ? $this->dailyMovementTasks() : $eligible;
            $pendingKeys = [];
            foreach ($this->acceptance->pendingPickupOrderIds() as $pendingId) {
                $pk = GhOpsTaskType::key($pendingId, GhOpsTaskType::PICKUP);
                if (isset($membershipSource[$pk])) {
                    $pendingKeys[] = $pk;
                }
            }
            $normalized = $this->normalizeGroupsPayload($groups);
            $submittedKeys = [];
            foreach ($normalized as $g) {
                foreach ($g['tasks'] as $t) {
                    $submittedKeys[] = GhOpsTaskType::key($t['order_id'], $t['task_type']);
                }
            }
            if (count($submittedKeys) !== count(array_unique($submittedKeys))) {
                throw ValidationException::withMessages([
                    'groups' => [__('gh.driver.reorder_invalid')],
                ]);
            }

            foreach ($arrangedPendingKeys as $arrangedKey) {
                if (! in_array($arrangedKey, $submittedKeys, true)) {
                    throw ValidationException::withMessages([
                        'groups' => [__('gh.driver.reorder_invalid')],
                    ]);
                }
            }
            $stillPending = array_values(array_diff($pendingKeys, $arrangedPendingKeys));
            $membershipEligible = $membershipSource->except($stillPending);
            $writeEligible = $eligible->except($stillPending);
            $globalFlat = array_values(array_filter(
                $this->flatTaskKeys($eligible),
                fn (string $k) => isset($writeEligible[$k])
            ));

            if ($filterDriverUserId !== null && $filterDriverUserId > 0) {
                $driverKeys = array_values(array_filter(
                    $globalFlat,
                    function (string $k) use ($eligible, $membershipEligible, $filterDriverUserId, $filterTaskType) {
                        if (! isset($membershipEligible[$k])) {
                            return false;
                        }
                        if ((int) ($eligible[$k]['driver_user_id'] ?? 0) !== $filterDriverUserId) {
                            return false;
                        }
                        if ($filterTaskType !== null) {
                            return ($eligible[$k]['task_type'] ?? '') === $filterTaskType;
                        }

                        return true;
                    }
                ));
                $submittedSorted = $submittedKeys;
                sort($submittedSorted);
                $driverSorted = $driverKeys;
                sort($driverSorted);
                if ($submittedSorted !== $driverSorted) {
                    throw ValidationException::withMessages([
                        'groups' => [__('gh.driver.reorder_invalid')],
                    ]);
                }
                $merged = $this->mergeDriverSubsequence($globalFlat, $driverKeys, $submittedKeys);
                $groupMap = $this->taskGroupMapFromNormalized($normalized, $eligible);
                $fullGroups = $this->rebuildGroupsForFlat($merged, $writeEligible, $groupMap, $filterDriverUserId);
            } else {
                $eligibleKeys = $membershipEligible->keys()->all();
                sort($eligibleKeys);
                $submittedSorted = $submittedKeys;
                sort($submittedSorted);
                if ($submittedSorted !== $eligibleKeys) {
                    throw ValidationException::withMessages([
                        'groups' => [__('gh.driver.reorder_invalid')],
                    ]);
                }
                $fullGroups = $normalized;
            }

            $before = [
                'groups' => $this->snapshotGroups(),
                'acceptance' => $this->acceptance->snapshotPickupArrangements(),
            ];

            $this->writeGlobal($fullGroups, $writeEligible);
            $this->acceptance->completePendingArrangement($arrangedPendingKeys, $actor);

            $afterRev = $currentRev + 1;
            $this->setRevision($afterRev);
            $this->storeUndo((int) $actor->id, $currentRev, $afterRev, $before);

            return [
                'revision' => $afterRev,
                'undo_available' => true,
            ];
        });
    }

    /**
     * @return array{revision: int, undo_available: bool}
     */
    public function undo(User $actor, ?int $expectedRevision): array
    {
        if (! GhOrderAccess::mayReorderDriverLists($actor)) {
            throw new AuthorizationException;
        }
        if ($actor->isDriver()) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($actor, $expectedRevision) {
            $this->lockRevision();
            $currentRev = $this->currentRevision();
            if ($expectedRevision !== null && (int) $expectedRevision !== $currentRev) {
                $this->throwStale();
            }

            $undo = DB::table('gh_ops_global_undos')
                ->where('id', self::REVISION_ROW_ID)
                ->lockForUpdate()
                ->first();

            if ($undo === null || $undo->consumed_at !== null) {
                throw ValidationException::withMessages([
                    'undo' => [__('gh.board.sequence_undo_unavailable')],
                ]);
            }
            if ((int) $undo->after_revision !== $currentRev) {
                $this->throwStale();
            }
            if ((int) $undo->actor_user_id !== (int) $actor->id) {
                throw ValidationException::withMessages([
                    'undo' => [__('gh.board.sequence_undo_forbidden')],
                ]);
            }

            $snapshot = json_decode((string) $undo->snapshot, true);
            if (! is_array($snapshot) || ! isset($snapshot['groups']) || ! is_array($snapshot['groups'])) {
                throw ValidationException::withMessages([
                    'undo' => [__('gh.board.sequence_undo_unavailable')],
                ]);
            }

            $eligible = $this->eligibleTasks();
            $normalized = $this->normalizeGroupsPayload($snapshot['groups']);
            $this->writeGlobal($normalized, $eligible);
            if (isset($snapshot['acceptance']) && is_array($snapshot['acceptance'])) {
                $this->acceptance->restorePickupArrangements($snapshot['acceptance']);
            }

            $newRev = $currentRev + 1;
            $this->setRevision($newRev);
            DB::table('gh_ops_global_undos')->where('id', self::REVISION_ROW_ID)->update([
                'consumed_at' => now(),
                'updated_at' => now(),
            ]);

            return [
                'revision' => $newRev,
                'undo_available' => false,
            ];
        });
    }

    /**
     * Compatibility: manager reorders one driver's phase list → filtered merge into global.
     *
     * @param  list<array{group_key: string, order_ids: list<int|string>}>  $groups
     * @return array{revision: int, undo_available: bool}
     */
    public function applyDriverPhaseCompat(
        User $actor,
        User $driver,
        string $taskType,
        array $groups,
        ?int $expectedRevision,
    ): array {
        $taskType = $this->assertTaskType($taskType);
        $eligible = $this->eligibleTasks();
        $did = (int) $driver->id;
        $taskGroups = [];
        foreach ($groups as $g) {
            $tasks = [];
            foreach ($g['order_ids'] ?? [] as $oid) {
                $key = GhOpsTaskType::key((int) $oid, $taskType);
                if (! isset($eligible[$key]) || (int) ($eligible[$key]['driver_user_id'] ?? 0) !== $did) {
                    throw ValidationException::withMessages([
                        'groups' => [__('gh.driver.reorder_invalid')],
                    ]);
                }
                $tasks[] = ['order_id' => (int) $oid, 'task_type' => $taskType];
            }
            if ($tasks === []) {
                continue;
            }
            $taskGroups[] = [
                'group_key' => (string) ($g['group_key'] ?? self::FALLBACK_GROUP),
                'tasks' => $tasks,
            ];
        }

        return $this->apply($actor, $taskGroups, $expectedRevision, $did, $taskType);
    }

    /**
     * @param  list<string>  $globalFlat
     * @param  list<string>  $driverSlotsInGlobalOrder  driver's keys as currently in global
     * @param  list<string>  $newDriverFlat
     * @return list<string>
     */
    public function mergeDriverSubsequence(array $globalFlat, array $driverSlotsInGlobalOrder, array $newDriverFlat): array
    {
        $slots = [];
        foreach ($globalFlat as $i => $key) {
            if (in_array($key, $driverSlotsInGlobalOrder, true)) {
                $slots[] = $i;
            }
        }
        if (count($slots) !== count($newDriverFlat)) {
            throw ValidationException::withMessages([
                'groups' => [__('gh.driver.reorder_invalid')],
            ]);
        }
        $result = $globalFlat;
        foreach ($slots as $k => $i) {
            $result[$i] = $newDriverFlat[$k];
        }

        return $result;
    }

    /**
     * @param  array{order: GhOrder, task_type: string, driver_user_id: ?int, group_key: string, task_key: string}  $meta
     * @return array<string, mixed>
     */
    private function presentTask(array $meta, string $groupKey): array
    {
        /** @var GhOrder $order */
        $order = $meta['order'];
        $driver = $meta['task_type'] === GhOpsTaskType::PICKUP
            ? $order->pickupDriver
            : $order->deliveryDriver;

        return [
            'task_key' => $meta['task_key'],
            'order_id' => (int) $order->id,
            'task_type' => $meta['task_type'],
            'reference' => $order->reference,
            'driver_user_id' => $meta['driver_user_id'],
            'driver_name' => $driver?->localizedName(),
            'group_key' => $groupKey,
            'geo_group_key' => $meta['group_key'],
            'assigned' => $meta['driver_user_id'] !== null,
            'order' => $order,
        ];
    }

    /**
     * @param  list<array{group_key?: mixed, tasks?: mixed}>  $groups
     * @return list<array{group_key: string, tasks: list<array{order_id: int, task_type: string}>}>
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
            $tasksIn = $g['tasks'] ?? null;
            // Compat: order_ids + implicit task_type on wrapper
            if ($tasksIn === null && isset($g['order_ids']) && is_array($g['order_ids'])) {
                $implicit = (string) ($g['task_type'] ?? '');
                $tasksIn = [];
                foreach ($g['order_ids'] as $oid) {
                    $tasksIn[] = ['order_id' => $oid, 'task_type' => $implicit];
                }
            }
            if (! is_array($tasksIn) || $tasksIn === []) {
                throw ValidationException::withMessages([
                    "groups.$i.tasks" => [__('gh.driver.reorder_invalid')],
                ]);
            }
            $tasks = [];
            foreach ($tasksIn as $t) {
                if (! is_array($t)) {
                    throw ValidationException::withMessages([
                        "groups.$i.tasks" => [__('gh.driver.reorder_invalid')],
                    ]);
                }
                $oid = (int) ($t['order_id'] ?? 0);
                $type = strtoupper(trim((string) ($t['task_type'] ?? '')));
                if ($oid < 1 || ! GhOpsTaskType::isValid($type)) {
                    throw ValidationException::withMessages([
                        "groups.$i.tasks" => [__('gh.driver.reorder_invalid')],
                    ]);
                }
                $tasks[] = ['order_id' => $oid, 'task_type' => $type];
            }
            $out[] = ['group_key' => $key, 'tasks' => $tasks];
        }

        return $out;
    }

    /**
     * @param  list<array{group_key: string, tasks: list<array{order_id: int, task_type: string}>}>  $normalized
     * @param  Collection<string, array<string, mixed>>  $eligible
     * @return array<string, string> task_key => group_key
     */
    private function taskGroupMapFromNormalized(array $normalized, Collection $eligible): array
    {
        $map = [];
        foreach ($normalized as $g) {
            foreach ($g['tasks'] as $t) {
                $tk = GhOpsTaskType::key($t['order_id'], $t['task_type']);
                $map[$tk] = $g['group_key'];
            }
        }

        return $map;
    }

    /**
     * Rebuild full grouped payload after filtered merge (preserve other drivers' group keys).
     *
     * @param  list<string>  $flat
     * @param  Collection<string, array<string, mixed>>  $eligible
     * @param  array<string, string>  $filterGroupOverrides
     * @return list<array{group_key: string, tasks: list<array{order_id: int, task_type: string}>}>
     */
    private function rebuildGroupsForFlat(
        array $flat,
        Collection $eligible,
        array $filterGroupOverrides,
        int $filterDriverUserId,
    ): array {
        $storedOp = DB::table('gh_ops_task_positions')
            ->get(['order_id', 'task_type', 'operational_group_key'])
            ->keyBy(fn ($r) => GhOpsTaskType::key((int) $r->order_id, (string) $r->task_type));

        $buckets = [];
        $order = [];
        foreach ($flat as $taskKey) {
            $meta = $eligible[$taskKey];
            $parsed = GhOpsTaskType::parseKey($taskKey);
            $isFiltered = (int) ($meta['driver_user_id'] ?? 0) === $filterDriverUserId;
            if ($isFiltered && isset($filterGroupOverrides[$taskKey])) {
                $gk = $filterGroupOverrides[$taskKey];
            } else {
                $override = $storedOp[$taskKey]->operational_group_key ?? null;
                $gk = is_string($override) && $override !== ''
                    ? $override
                    : (string) $meta['group_key'];
            }
            if (! isset($buckets[$gk])) {
                $buckets[$gk] = [];
                $order[] = $gk;
            }
            $buckets[$gk][] = [
                'order_id' => $parsed['order_id'],
                'task_type' => $parsed['task_type'],
            ];
        }

        $groups = [];
        foreach ($order as $gk) {
            $groups[] = ['group_key' => $gk, 'tasks' => $buckets[$gk]];
        }

        return $groups;
    }

    /**
     * @return list<array{group_key: string, tasks: list<array{order_id: int, task_type: string}>}>
     */
    private function snapshotGroups(): array
    {
        $state = $this->effectiveGlobal();
        $groups = [];
        foreach ($state['groups'] as $g) {
            $tasks = [];
            foreach ($g['tasks'] as $t) {
                $tasks[] = [
                    'order_id' => (int) $t['order_id'],
                    'task_type' => (string) $t['task_type'],
                ];
            }
            if ($tasks === []) {
                continue;
            }
            $groups[] = [
                'group_key' => (string) $g['group_key'],
                'tasks' => $tasks,
            ];
        }

        return $groups;
    }

    /**
     * @param  list<array{group_key: string, tasks: list<array{order_id: int, task_type: string}>}>  $groups
     * @param  Collection<string, array<string, mixed>>  $eligible
     */
    private function writeGlobal(array $groups, Collection $eligible): void
    {
        $now = now();
        $taskRows = [];
        $groupRows = [];
        $flatPos = 0;
        foreach ($groups as $gi => $g) {
            $groupRows[] = [
                'group_key' => $g['group_key'],
                'position' => $gi,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            foreach ($g['tasks'] as $t) {
                $key = GhOpsTaskType::key($t['order_id'], $t['task_type']);
                $meta = $eligible[$key];
                $geo = (string) $meta['group_key'];
                $op = $g['group_key'] === $geo ? null : $g['group_key'];
                $taskRows[] = [
                    'order_id' => $t['order_id'],
                    'task_type' => $t['task_type'],
                    'position' => $flatPos++,
                    'operational_group_key' => $op,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::table('gh_ops_task_positions')->delete();
        DB::table('gh_ops_task_group_positions')->delete();
        foreach (array_chunk($taskRows, 100) as $chunk) {
            DB::table('gh_ops_task_positions')->insert($chunk);
        }
        foreach (array_chunk($groupRows, 100) as $chunk) {
            DB::table('gh_ops_task_group_positions')->insert($chunk);
        }
    }

    private function storeUndo(int $actorUserId, int $beforeRev, int $afterRev, array $before): void
    {
        DB::table('gh_ops_global_undos')->updateOrInsert(
            ['id' => self::REVISION_ROW_ID],
            [
                'actor_user_id' => $actorUserId,
                'before_revision' => $beforeRev,
                'after_revision' => $afterRev,
                'snapshot' => json_encode($before, JSON_THROW_ON_ERROR),
                'consumed_at' => null,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );
    }

    private function lockRevision(): void
    {
        $row = DB::table('gh_ops_global_revisions')
            ->where('id', self::REVISION_ROW_ID)
            ->lockForUpdate()
            ->first();
        if ($row === null) {
            DB::table('gh_ops_global_revisions')->insert([
                'id' => self::REVISION_ROW_ID,
                'revision' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('gh_ops_global_revisions')
                ->where('id', self::REVISION_ROW_ID)
                ->lockForUpdate()
                ->first();
        }
    }

    private function setRevision(int $revision): void
    {
        DB::table('gh_ops_global_revisions')->updateOrInsert(
            ['id' => self::REVISION_ROW_ID],
            ['revision' => $revision, 'updated_at' => now(), 'created_at' => now()]
        );
    }

    private function assertTaskType(string $taskType): string
    {
        $taskType = strtoupper(trim($taskType));
        if (! GhOpsTaskType::isValid($taskType)) {
            throw new \InvalidArgumentException('Unknown task type.');
        }

        return $taskType;
    }

    private function throwStale(): never
    {
        throw new HttpResponseException(response()->json([
            'message' => __('gh.driver.reorder_stale'),
            'error' => 'stale_revision',
        ], 409));
    }
}
