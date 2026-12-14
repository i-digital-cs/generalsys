<?php

namespace App\Services\GeneralHouse\Orders;

use App\Models\GeneralHouse\GhOrder;
use App\Models\User;
use App\Support\GeneralHouse\GhDateTimePresenter;
use App\Support\GeneralHouse\GhMapsUrl;
use App\Support\GeneralHouse\GhOrderAccess;
use App\Support\GeneralHouse\GhOrderBoardTab;
use App\Support\GeneralHouse\GhOrderEventType;
use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Card-board read model for Admin/Manager orders index and Driver workspace.
 *
 * Status → tab mapping (UI only; lifecycle stays in GhOrderStateService):
 *
 * | Tab             | Admin/Manager                                      | Driver                                              |
 * |-----------------|----------------------------------------------------|-----------------------------------------------------|
 * | Later           | status = LATER                                     | pickup_driver = me AND status = LATER               |
 * | Action          | status = ACTION (lifecycle queue)                  | pickup_driver = me AND status = ACTION              |
 * | Attention       | operational alerts (manager-only)                  | not available                                       |
 * | Daily Movement  | today's Dubai PICKUP/DELIVERY by scheduled date    | mixed today's PICKUP+DELIVERY projection             |
 * | Pickup          | status = PICKUP                                    | actionable pickups (PICKUP, driver-visible)         |
 * | In Progress     | status = WORKING                                   | WORKING where I am pickup or delivery driver (RO)   |
 * | Delivery        | status = DELIVERY                                  | delivery_driver = me AND status = DELIVERY          |
 * | Completed       | status = COMPLETED                                 | COMPLETED where I was pickup or delivery driver     |
 * Driver CTAs / hrefs require the matching stage assignment (assertCanOpenTask). |
 *
 * Attention (manager-only): overdue PICKUP windows, missing stage driver, or
 * open failed attempts on PICKUP/DELIVERY. Never mixed into the Action queue.
 * Daily Movement is a Dubai-day projection of PICKUP + DELIVERY. Overdue and
 * future scheduled tasks stay on Pickup/Delivery tabs. Historical timestamps
 * do not admit other statuses.
 */
final class GhOrderBoardService
{
    public const FALLBACK_AREA_KEY = '_unassigned';

    public const ADMIN_PER_PAGE = 25;

    public const DRIVER_PER_PAGE = 25;

    public function __construct(
        private readonly GhPickupEligibilityService $eligibility,
        private readonly GhDailyMovementEligibility $dailyEligibility,
        private readonly GhDriverWorkspaceService $workspace,
        private readonly GhOrderWarningService $warnings,
        private readonly GhDriverRouteSequenceService $sequences,
        private readonly GhOpsGlobalSequenceService $globalSequence,
        private readonly GhOrderAcceptanceService $acceptance,
    ) {}

    /**
     * @return list<array{key: string, label: string, count: int}>
     */
    public function tabMeta(?User $driver = null, array $filters = []): array
    {
        $out = [];
        $hideDaily = $driver === null && (int) ($filters['ops_driver_id'] ?? 0) < 1;
        $tabs = $driver !== null ? GhOrderBoardTab::DRIVER_VISIBLE : GhOrderBoardTab::ALL;
        foreach ($tabs as $tab) {
            if ($hideDaily && $tab === GhOrderBoardTab::DAILY_MOVEMENT) {
                continue;
            }
            $out[] = [
                'key' => $tab,
                'label' => __('gh.board.tabs.'.$tab),
                'count' => $this->countForTab($tab, $driver, $filters),
            ];
        }

        return $out;
    }

    public function countForTab(string $tab, ?User $driver = null, array $filters = []): int
    {
        $tab = GhOrderBoardTab::normalize($tab);

        if ($driver !== null) {
            return match ($tab) {
                GhOrderBoardTab::DAILY_MOVEMENT => count($this->driverDailyOrderedOrders($driver)),
                GhOrderBoardTab::LATER => $this->driverLaterQuery($driver)->count(),
                GhOrderBoardTab::ACTIONS => $this->driverActionQuery($driver)->count(),
                GhOrderBoardTab::PICKUP => $this->workspace->actionablePickupsQuery($driver)->count(),
                GhOrderBoardTab::WORKING => $this->driverWorkingQuery($driver)->count(),
                GhOrderBoardTab::DELIVERY => $this->workspace->actionableDeliveriesQuery($driver)->count(),
                GhOrderBoardTab::COMPLETE => $this->driverCompleteQuery($driver)->count(),
                default => 0,
            };
        }

        return $this->adminQueryForTab($tab, $filters)->count();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *   tab: string,
     *   tabs: list<array{key: string, label: string, count: int}>,
     *   groups: list<array{key: string, name: string, sort_order: int, count: int, orders: list<array<string, mixed>>}>,
     *   total: int,
     *   role: string,
     *   pager: array{page: int, per_page: int, total: int, last_page: int, from: int, to: int}
     * }
     */
    public function boardForAdmin(array $filters = []): array
    {
        $tab = GhOrderBoardTab::normalize((string) ($filters['tab'] ?? ''));
        $mode = strtolower(trim((string) ($filters['mode'] ?? '')));

        if ($mode === 'sequence' && $tab === GhOrderBoardTab::DAILY_MOVEMENT) {
            return $this->boardForAdminGlobalSequencing($filters);
        }

        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = self::ADMIN_PER_PAGE;
        $base = $this->adminQueryForTab($tab, $filters);
        $with = [
            'customer',
            'address.zone',
            'zone',
            'pickupDriver',
            'deliveryDriver',
            'invoice',
            'events' => fn ($q) => $q->where('event_type', GhOrderEventType::DELIVERY_READY)
                ->orderByDesc('id'),
            'acceptance',
        ];

        $opsDriverId = (int) ($filters['ops_driver_id'] ?? 0);
        $canOpenSequence = GhOrderAccess::mayReorderDriverLists(auth()->user())
            && $tab === GhOrderBoardTab::DAILY_MOVEMENT
            && $opsDriverId > 0;
        $viewer = auth()->user();

        // GH-09: Admin Daily browse must follow canonical gh_ops order (not schedule).
        if ($tab === GhOrderBoardTab::DAILY_MOVEMENT) {
            $ordered = $this->orderCollectionByGlobalSequence(
                (clone $base)->with($with)->get()
            );
            $total = $ordered->count();
            $pager = $this->pagerMeta($page, $perPage, $total);
            $slice = $ordered->slice(($pager['page'] - 1) * $perPage, $perPage)->values();
            $seq = (($pager['page'] - 1) * $perPage) + 1;

            return [
                'tab' => $tab,
                'tabs' => $this->tabMeta(null, $filters),
                'groups' => $this->consecutiveZoneGroupsFromOrders($slice, $tab, 'admin', $viewer instanceof User ? $viewer : null, $seq),
                'total' => $total,
                'role' => 'admin',
                'sortable' => false,
                'sequencing_mode' => false,
                'can_open_sequencing' => $canOpenSequence,
                'reorder_url' => null,
                'reorder_driver_user_id' => null,
                'driver_lanes' => [],
                'unassigned' => null,
                'list_type' => null,
                'pager' => $pager,
            ];
        }

        $total = (clone $base)->count();
        $pager = $this->pagerMeta($page, $perPage, $total);

        $orders = (clone $base)
            ->with($with)
            ->forPage($pager['page'], $perPage)
            ->get();

        return [
            'tab' => $tab,
            'tabs' => $this->tabMeta(null, $filters),
            'groups' => $this->groupByArea($orders, $tab, role: 'admin', viewer: $viewer instanceof User ? $viewer : null),
            'total' => $total,
            'role' => 'admin',
            'sortable' => false,
            'sequencing_mode' => false,
            'can_open_sequencing' => $canOpenSequence,
            'reorder_url' => null,
            'reorder_driver_user_id' => null,
            'driver_lanes' => [],
            'unassigned' => null,
            'list_type' => null,
            'pager' => $pager,
        ];
    }

    /**
     * GH-09 V2 — Daily Movement mixed global sequencing (no pagination).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function boardForAdminGlobalSequencing(array $filters = []): array
    {
        $canMutate = GhOrderAccess::mayReorderDriverLists(auth()->user());
        $filterDriverId = (int) ($filters['ops_driver_id'] ?? $filters['sequence_driver_user_id'] ?? 0);
        $filterDriverId = $filterDriverId > 0 ? $filterDriverId : null;

        $state = $this->globalSequence->effectiveDailyGlobal(auth()->user(), $filterDriverId);

        $groups = [];
        foreach ($state['groups'] as $g) {
            $tasks = [];
            foreach ($g['tasks'] as $t) {
                /** @var GhOrder $order */
                $order = $t['order'];
                $card = $this->presentCard(
                    $order,
                    GhOrderBoardTab::DAILY_MOVEMENT,
                    'admin',
                    count($tasks) + 1,
                    null,
                );
                $card['task_key'] = $t['task_key'];
                $card['task_type'] = $t['task_type'];
                $card['driver_user_id'] = $t['driver_user_id'];
                $card['driver_name'] = $t['driver_name'];
                $card['assigned'] = $t['assigned'];
                $card['outside_today'] = false;
                $card['pending_arrangement'] = $this->acceptance->isPendingArrangement($order)
                    && $t['task_type'] === 'PICKUP';
                $tasks[] = $card;
            }
            $groups[] = [
                'key' => $g['group_key'],
                'name' => $g['name'],
                'count' => count($tasks),
                'orders' => $tasks,
                'group_drag_enabled' => $filterDriverId === null,
            ];
        }

        $drivers = User::query()
            ->where('role', User::ROLE_DRIVER)
            ->where('status', User::STATUS_ACTIVE)
            ->orderBy('name_ar')
            ->get(['id', 'name_ar', 'name_en']);

        [$groups, $pendingTasks] = $this->splitPendingSequenceTasks($groups);

        return [
            'tab' => GhOrderBoardTab::DAILY_MOVEMENT,
            'tabs' => $this->tabMeta(null, $filters),
            'groups' => [],
            'pending_tasks' => $pendingTasks,
            'total' => count($state['flat_task_keys']),
            'role' => 'admin',
            'sortable' => $canMutate,
            'sequencing_mode' => true,
            'global_mixed_sequence' => true,
            'can_open_sequencing' => $canMutate,
            'can_mutate_sequence' => $canMutate,
            'sequence_groups' => $groups,
            'filter_driver_user_id' => $filterDriverId,
            'sequence_drivers' => $drivers,
            'revision' => $state['revision'],
            'undo_available' => $state['undo_available'],
            'apply_url' => route('gh.orders.sequence.apply'),
            'undo_url' => route('gh.orders.sequence.undo'),
            'list_type' => null,
            'driver_lanes' => [],
            'unassigned' => null,
            'pager' => null,
            'group_drag_enabled' => $filterDriverId === null,
            'filtered_group_drag_disabled_reason' => $filterDriverId !== null
                ? __('gh.board.sequence_filtered_group_drag_disabled')
                : null,
        ];
    }

    /**
     * Legacy GH-09 multi-driver sequencing board (redirected to Daily V2 in controller).
     *
     * @return array<string, mixed>
     */
    public function boardForAdminSequencing(string $tab): array
    {
        $tab = GhOrderBoardTab::normalize($tab);
        $listType = $tab === GhOrderBoardTab::DELIVERY
            ? GhDriverWorkspaceService::LIST_DELIVERY
            : GhDriverWorkspaceService::LIST_PICKUP;
        $canMutate = GhOrderAccess::mayReorderDriverLists(auth()->user());

        $driverColumn = $listType === GhDriverWorkspaceService::LIST_DELIVERY
            ? 'delivery_driver_id'
            : 'pickup_driver_id';

        $driverIds = $this->adminQueryForTab($tab, [])
            ->whereNotNull($driverColumn)
            ->distinct()
            ->pluck($driverColumn)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        $drivers = User::query()
            ->whereIn('id', $driverIds ?: [0])
            ->where('role', User::ROLE_DRIVER)
            ->orderBy('name_en')
            ->orderBy('name_ar')
            ->get()
            ->keyBy('id');

        $routes = $this->sequences->effectiveRoutesForDrivers($drivers, $listType);
        $lanes = [];
        $total = 0;
        foreach ($driverIds as $did) {
            $driver = $drivers->get($did);
            if ($driver === null) {
                continue;
            }
            $route = $routes[$did] ?? [
                'revision' => 0,
                'undo_available' => false,
                'groups' => [],
                'flat_order_ids' => [],
            ];
            $groups = [];
            $seq = 1;
            $presentKeys = [];
            foreach ($route['groups'] as $g) {
                $cards = [];
                foreach ($g['orders'] as $order) {
                    $card = $this->presentCard($order, $tab, 'admin', $seq);
                    $card['geo_group_key'] = (string) $order->getAttribute('sequence_geo_key');
                    $card['group_key'] = (string) $order->getAttribute('sequence_group_key');
                    $card['routed'] = (bool) $order->getAttribute('sequence_routed');
                    $card['geo_label'] = $this->geoLabel($order);
                    $cards[] = $card;
                    $seq++;
                }
                $groups[] = [
                    'key' => $g['group_key'],
                    'name' => $g['name'],
                    'sort_order' => 0,
                    'count' => count($cards),
                    'orders' => $cards,
                ];
                $presentKeys[$g['group_key']] = true;
            }
            // Empty geo shells so Managers can route orders back into origin areas.
            foreach ($route['groups'] as $g) {
                foreach ($g['orders'] as $order) {
                    $geoKey = (string) $order->getAttribute('sequence_geo_key');
                    if ($geoKey === '' || isset($presentKeys[$geoKey])) {
                        continue;
                    }
                    $groups[] = [
                        'key' => $geoKey,
                        'name' => $this->geoLabel($order),
                        'sort_order' => 0,
                        'count' => 0,
                        'orders' => [],
                    ];
                    $presentKeys[$geoKey] = true;
                }
            }
            $count = count($route['flat_order_ids']);
            $total += $count;
            $lanes[] = [
                'driver_user_id' => (int) $driver->id,
                'driver_name' => $driver->localizedName(),
                'count' => $count,
                'revision' => $route['revision'],
                'undo_available' => $canMutate && $route['undo_available'],
                'groups' => $groups,
            ];
        }

        usort($lanes, fn ($a, $b) => strcmp((string) $a['driver_name'], (string) $b['driver_name']));

        $unassignedQuery = $this->adminQueryForTab($tab, [])->whereNull($driverColumn);
        $unassignedOrders = (clone $unassignedQuery)
            ->with(['customer', 'address.zone', 'zone', 'pickupDriver', 'deliveryDriver', 'invoice'])
            ->orderBy('id')
            ->limit(200)
            ->get();
        $unassignedGroups = $this->groupByArea($unassignedOrders, $tab, role: 'admin');
        $unassignedCount = (clone $unassignedQuery)->count();

        return [
            'tab' => $tab,
            'tabs' => $this->tabMeta(null),
            'groups' => [],
            'total' => $total + $unassignedCount,
            'role' => 'admin',
            'sortable' => $canMutate,
            'sequencing_mode' => true,
            'can_open_sequencing' => $canMutate,
            'can_mutate_sequence' => $canMutate,
            'list_type' => $listType,
            'apply_url' => route('gh.orders.sequence.apply'),
            'undo_url' => route('gh.orders.sequence.undo'),
            'reorder_url' => null,
            'reorder_driver_user_id' => null,
            'driver_lanes' => $lanes,
            'unassigned' => [
                'count' => $unassignedCount,
                'groups' => $unassignedGroups,
            ],
            'pager' => [
                'page' => 1,
                'per_page' => max(1, $total + $unassignedCount),
                'total' => $total + $unassignedCount,
                'last_page' => 1,
                'from' => ($total + $unassignedCount) > 0 ? 1 : 0,
                'to' => $total + $unassignedCount,
            ],
        ];
    }

    private function geoLabel(GhOrder $order): string
    {
        $zone = $order->zone ?? $order->address?->zone;

        return $zone !== null ? $zone->localizedName() : __('gh.board.unassigned_area');
    }

    /**
     * @return array{
     *   tab: string,
     *   tabs: list<array{key: string, label: string, count: int}>,
     *   groups: list<array{key: string, name: string, sort_order: int, count: int, orders: list<array<string, mixed>>}>,
     *   total: int,
     *   role: string,
     *   sortable: bool,
     *   reorder_url: ?string,
     *   read_only: bool,
     *   pager: array{page: int, per_page: int, total: int, last_page: int, from: int, to: int}
     * }
     */
    public function boardForDriver(User $driver, string $tab, int $page = 1): array
    {
        $tab = GhOrderBoardTab::normalize($tab);
        $page = max(1, $page);
        $perPage = self::DRIVER_PER_PAGE;
        $with = ['customer', 'address.zone', 'zone', 'pickupDriver', 'deliveryDriver', 'invoice'];

        if ($tab === GhOrderBoardTab::DAILY_MOVEMENT) {
            $flatOrders = collect($this->driverDailyOrderedOrders($driver));
            $total = $flatOrders->count();
            $pager = $this->pagerMeta($page, $perPage, $total);
            $slice = $flatOrders->slice(($pager['page'] - 1) * $perPage, $perPage)->values();
            $seq = (($pager['page'] - 1) * $perPage) + 1;

            return [
                'tab' => $tab,
                'tabs' => $this->tabMeta($driver),
                'groups' => $this->consecutiveZoneGroupsFromOrders($slice, $tab, 'driver', $driver, $seq),
                'total' => $total,
                'role' => 'driver',
                'sortable' => false,
                'sequencing_mode' => false,
                'reorder_url' => null,
                'read_only' => false,
                'pager' => $pager,
            ];
        }

        if (in_array($tab, [GhOrderBoardTab::PICKUP, GhOrderBoardTab::DELIVERY], true)) {
            $listType = $tab === GhOrderBoardTab::DELIVERY
                ? GhDriverWorkspaceService::LIST_DELIVERY
                : GhDriverWorkspaceService::LIST_PICKUP;
            $route = $this->sequences->effectiveRoute($driver, $listType);
            $flatOrders = collect();
            foreach ($route['groups'] as $g) {
                foreach ($g['orders'] as $order) {
                    $flatOrders->push($order);
                }
            }
            $total = $flatOrders->count();
            $pager = $this->pagerMeta($page, $perPage, $total);
            $slice = $flatOrders->slice(($pager['page'] - 1) * $perPage, $perPage)->values();
            $seq = (($pager['page'] - 1) * $perPage) + 1;

            // Consecutive zone sections only — never regroup interleaved zones.
            return [
                'tab' => $tab,
                'tabs' => $this->tabMeta($driver),
                'groups' => $this->consecutiveZoneGroupsFromOrders($slice, $tab, 'driver', $driver, $seq),
                'total' => $total,
                'role' => 'driver',
                'sortable' => false,
                'sequencing_mode' => false,
                'reorder_url' => null,
                'read_only' => false,
                'pager' => $pager,
            ];
        }

        $query = match ($tab) {
            GhOrderBoardTab::LATER => $this->driverLaterQuery($driver),
            GhOrderBoardTab::ACTIONS => $this->driverActionQuery($driver),
            GhOrderBoardTab::WORKING => $this->driverWorkingQuery($driver),
            GhOrderBoardTab::COMPLETE => $this->driverCompleteQuery($driver),
            default => $this->driverLaterQuery($driver),
        };
        $total = (clone $query)->count();
        $pager = $this->pagerMeta($page, $perPage, $total);
        $orders = (clone $query)->with($with)->forPage($pager['page'], $perPage)->get();

        // Non-actionable tabs: schedule browse only (not the ops route SSOT).
        return [
            'tab' => $tab,
            'tabs' => $this->tabMeta($driver),
            'groups' => $this->groupByArea($orders, $tab, role: 'driver', viewer: $driver),
            'total' => $total,
            'role' => 'driver',
            'sortable' => false,
            'sequencing_mode' => false,
            'reorder_url' => null,
            'read_only' => $tab === GhOrderBoardTab::WORKING || $tab === GhOrderBoardTab::COMPLETE || $tab === GhOrderBoardTab::LATER,
            'pager' => $pager,
        ];
    }

    /**
     * @return array{page: int, per_page: int, total: int, last_page: int, from: int, to: int}
     */
    private function pagerMeta(int $page, int $perPage, int $total): array
    {
        $lastPage = max(1, (int) ceil($total / max(1, $perPage)));
        $page = min(max(1, $page), $lastPage);
        $from = $total === 0 ? 0 : (($page - 1) * $perPage) + 1;
        $to = $total === 0 ? 0 : min($total, $page * $perPage);

        return [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'last_page' => $lastPage,
            'from' => $from,
            'to' => $to,
        ];
    }

    /**
     * GH-10: group by customer_id within the current zone/filter slice (non-consecutive OK).
     * Presentation only — preserves each card's canonical sequence; sorts groups/tasks by sequence.
     * Singles stay standalone cards (no cream wrapper).
     *
     * @param  list<array<string, mixed>>  $cards
     * @return list<array{type: string, customer_id?: int, customer_name?: string, cards: list<array<string, mixed>>}>
     */
    public static function customerIdGroupUnits(array $cards): array
    {
        $pending = [];
        $arranged = [];
        foreach ($cards as $card) {
            if (! empty($card['pending_arrangement'])) {
                $pending[] = $card;
            } else {
                $arranged[] = $card;
            }
        }

        $units = [];
        foreach ($pending as $card) {
            $units[] = [
                'type' => 'single',
                'cards' => [$card],
            ];
        }
        foreach (self::customerIdGroupUnitsInternal($arranged) as $unit) {
            $units[] = $unit;
        }

        return $units;
    }

    /**
     * @param  list<array<string, mixed>>  $cards
     * @return list<array{type: string, customer_id?: int, customer_name?: string, cards: list<array<string, mixed>>}>
     */
    private static function customerIdGroupUnitsInternal(array $cards): array
    {
        $buckets = [];
        foreach ($cards as $card) {
            $cid = (int) ($card['customer_id'] ?? 0);
            $buckets[$cid] ??= [];
            $buckets[$cid][] = $card;
        }

        foreach ($buckets as $cid => $group) {
            usort($group, static function (array $a, array $b): int {
                $sa = (int) ($a['sequence'] ?? PHP_INT_MAX);
                $sb = (int) ($b['sequence'] ?? PHP_INT_MAX);
                if ($sa !== $sb) {
                    return $sa <=> $sb;
                }

                return (int) ($a['id'] ?? 0) <=> (int) ($b['id'] ?? 0);
            });
            $buckets[$cid] = $group;
        }

        uasort($buckets, static function (array $a, array $b): int {
            $sa = (int) ($a[0]['sequence'] ?? PHP_INT_MAX);
            $sb = (int) ($b[0]['sequence'] ?? PHP_INT_MAX);
            if ($sa !== $sb) {
                return $sa <=> $sb;
            }

            return (int) ($a[0]['id'] ?? 0) <=> (int) ($b[0]['id'] ?? 0);
        });

        $units = [];
        foreach ($buckets as $cid => $group) {
            if (count($group) === 1) {
                $units[] = [
                    'type' => 'single',
                    'cards' => $group,
                ];

                continue;
            }
            $units[] = [
                'type' => 'group',
                'customer_id' => (int) $cid,
                'customer_name' => (string) ($group[0]['customer_name'] ?? '—'),
                'cards' => $group,
            ];
        }

        return $units;
    }

    /**
     * @deprecated Use customerIdGroupUnits().
     *
     * @param  list<array<string, mixed>>  $cards
     * @return list<array{type: string, customer_id?: int, customer_name?: string, cards: list<array<string, mixed>>}>
     */
    public static function consecutiveCustomerGroupUnits(array $cards): array
    {
        return self::customerIdGroupUnits($cards);
    }

    /**
     * Sort a Daily Movement collection by canonical gh_ops flat order.
     * Orders absent from the sequence keep relative id order after sequenced ones.
     *
     * @param  Collection<int, GhOrder>  $orders
     * @return Collection<int, GhOrder>
     */
    private function orderCollectionByGlobalSequence(Collection $orders): Collection
    {
        $rank = [];
        foreach ($this->globalSequence->flatTaskKeys() as $i => $key) {
            $oid = (int) explode(':', (string) $key, 2)[0];
            if ($oid < 1) {
                continue;
            }
            $rank[$oid] = min($rank[$oid] ?? PHP_INT_MAX, $i);
        }

        return $orders
            ->sort(function (GhOrder $a, GhOrder $b) use ($rank) {
                $ra = $rank[(int) $a->id] ?? PHP_INT_MAX;
                $rb = $rank[(int) $b->id] ?? PHP_INT_MAX;
                if ($ra !== $rb) {
                    return $ra <=> $rb;
                }

                return (int) $a->id <=> (int) $b->id;
            })
            ->values();
    }

    /**
     * @deprecated Use customerIdGroupUnits().
     *
     * @param  list<array<string, mixed>>  $cards
     * @return list<array{type: string, customer_id?: int, customer_name?: string, cards: list<array<string, mixed>>}>
     */
    public static function customerStackUnits(array $cards): array
    {
        return self::customerIdGroupUnits($cards);
    }

    /**
     * Driver Daily: mixed PICKUP+DELIVERY subsequence of gh_ops global order, business-day scoped.
     *
     * @return list<GhOrder>
     */
    private function driverDailyOrderedOrders(User $driver): array
    {
        $out = [];
        foreach ($this->globalSequence->projectMixedForDriver($driver) as $row) {
            /** @var GhOrder $order */
            $order = $row['order'];
            if (! $this->dailyEligibility->isEligible($order)) {
                continue;
            }
            $order->setAttribute('sequence_task_type', (string) $row['task_type']);
            $order->setAttribute('sequence_task_key', (string) $row['task_key']);
            $out[] = $order;
        }

        return $out;
    }

    /**
     * Build zone sections as consecutive runs of the input order (no regroup / no zone.sort_order).
     *
     * @param  Collection<int, GhOrder>  $orders
     * @return list<array{key: string, name: string, sort_order: int, count: int, orders: list<array<string, mixed>>}>
     */
    private function consecutiveZoneGroupsFromOrders(
        Collection $orders,
        string $tab,
        string $role,
        ?User $viewer,
        int $sequenceStart = 1,
    ): array {
        $groups = [];
        $current = null;
        $seq = $sequenceStart;

        foreach ($orders as $order) {
            $zone = $order->zone ?? $order->address?->zone;
            $key = $zone !== null ? 'z'.$zone->id : self::FALLBACK_AREA_KEY;
            $name = $zone !== null
                ? $zone->localizedName()
                : __('gh.board.unassigned_area');

            if ($current === null || $current['key'] !== $key) {
                if ($current !== null) {
                    $current['count'] = count($current['orders']);
                    $groups[] = $current;
                }
                $current = [
                    'key' => $key,
                    'name' => $name,
                    'sort_order' => 0,
                    'orders' => [],
                ];
            }

            $card = $this->presentCard($order, $tab, $role, $seq, $viewer);
            $taskTypeAttr = $order->getAttribute('sequence_task_type');
            if (is_string($taskTypeAttr) && $taskTypeAttr !== '') {
                $card['task_type'] = strtolower($taskTypeAttr) === 'delivery' ? 'delivery' : 'pickup';
                $card['ops_task_type'] = strtoupper($taskTypeAttr);
            }
            $card['geo_label'] = $this->geoLabel($order);
            $current['orders'][] = $card;
            $seq++;
        }

        if ($current !== null) {
            $current['count'] = count($current['orders']);
            $groups[] = $current;
        }

        return $groups;
    }

    /**
     * @param  Collection<int, GhOrder>  $orders
     * @return list<array{key: string, name: string, sort_order: int, count: int, orders: list<array<string, mixed>>}>
     */
    public function groupByArea(
        Collection $orders,
        string $tab,
        string $role,
        bool $preserveInputOrder = false,
        ?User $viewer = null,
    ): array {
        // Browse tabs may schedule-sort. Actionable driver routes use consecutiveZoneGroupsFromOrders
        // / effectiveRoute instead — never call this with ops-sequence lists unless preserveInputOrder.
        $sorted = $preserveInputOrder ? $orders->values() : $this->sortOrdersForTab($orders, $tab);
        $buckets = [];

        foreach ($sorted as $order) {
            $zone = $order->zone ?? $order->address?->zone;
            $key = $zone !== null ? 'z'.$zone->id : self::FALLBACK_AREA_KEY;
            $name = $zone !== null
                ? $zone->localizedName()
                : __('gh.board.unassigned_area');
            $sortOrder = $zone !== null ? (int) $zone->sort_order : PHP_INT_MAX;

            $buckets[$key] ??= [
                'key' => $key,
                'name' => $name,
                'sort_order' => $sortOrder,
                'orders' => [],
            ];
            $buckets[$key]['orders'][] = $order;
        }

        uasort($buckets, function (array $a, array $b) {
            if ($a['sort_order'] !== $b['sort_order']) {
                return $a['sort_order'] <=> $b['sort_order'];
            }

            return strcmp((string) $a['name'], (string) $b['name']);
        });

        $groups = [];
        foreach ($buckets as $bucket) {
            $cards = [];
            $seq = 1;
            foreach ($bucket['orders'] as $order) {
                $cards[] = $this->presentCard($order, $tab, $role, $seq, $viewer);
                $seq++;
            }
            $groups[] = [
                'key' => $bucket['key'],
                'name' => $bucket['name'],
                'sort_order' => $bucket['sort_order'],
                'count' => count($cards),
                'orders' => $cards,
            ];
        }

        return $groups;
    }

    /**
     * @return array<string, mixed>
     */
    public function presentCard(
        GhOrder $order,
        string $tab,
        string $role,
        int $sequence,
        ?User $viewer = null,
    ): array {
        $addr = $order->address;
        $addressLine = $addr?->fullAddressText() ?? '';
        if ($addressLine === '') {
            $addressLine = (string) ($addr?->label ?? '—');
        }

        $isDeliveryStage = in_array($order->status, [GhOrderStatus::DELIVERY, GhOrderStatus::COMPLETED], true)
            || $tab === GhOrderBoardTab::DELIVERY;
        $isWorkingStage = ! $isDeliveryStage && $order->status === GhOrderStatus::WORKING;
        // WORKING cards must not reuse Pickup/Delivery status vocabulary as the schedule kind —
        // that caused admin/driver operators to confuse schedule context with operational status.
        $scheduleKind = match (true) {
            $isDeliveryStage => 'delivery',
            $isWorkingStage => 'working',
            default => 'pickup',
        };
        $scheduled = match (true) {
            $isDeliveryStage, $isWorkingStage => $order->scheduled_delivery_at,
            default => $order->pickup_starts_at,
        };
        $deliveryNotScheduled = $order->scheduled_delivery_at === null;

        $audience = $role === 'driver'
            ? GhOrderWarningService::AUDIENCE_DRIVER
            : GhOrderWarningService::AUDIENCE_ADMIN;
        $warningList = $this->warnings->forOrder($order, $audience);
        $overdue = collect($warningList)->contains(
            fn (array $w) => in_array($w['code'], [
                GhOrderWarningService::CODE_OVERDUE_PICKUP,
                GhOrderWarningService::CODE_OVERDUE_DELIVERY,
            ], true)
        );

        $invoice = $order->invoice;
        $invoiceStatus = match (true) {
            $invoice === null && $order->invoice_issued_at === null => 'NONE',
            $invoice !== null => (string) $invoice->status,
            default => 'ISSUED',
        };
        $deliveryReady = $order->relationLoaded('events')
            ? $order->events->firstWhere('event_type', GhOrderEventType::DELIVERY_READY)
            : null;
        $deliveryTransition = null;
        if ($deliveryReady !== null) {
            $payload = is_array($deliveryReady->payload) ? $deliveryReady->payload : [];
            $deliveryTransition = ($payload['trigger'] ?? null) === 'manual' ? 'manual' : 'automatic';
        }

        $taskType = $tab === GhOrderBoardTab::DELIVERY || $order->status === GhOrderStatus::DELIVERY
            ? 'delivery'
            : 'pickup';

        $viewerId = $viewer !== null ? (int) $viewer->id : null;
        $isPickupAssignee = $viewerId !== null && (int) $order->pickup_driver_id === $viewerId;
        $isDeliveryAssignee = $viewerId !== null && (int) $order->delivery_driver_id === $viewerId;

        $readOnly = $role === 'driver' && in_array($tab, [
            GhOrderBoardTab::WORKING,
            GhOrderBoardTab::COMPLETE,
            GhOrderBoardTab::LATER,
            GhOrderBoardTab::ACTIONS,
        ], true);

        // Action CTAs must match assertCanOpenTask assignment gates — never offer a
        // delivery link when delivery_driver_id is null or belongs to someone else.
        $canExecuteTask = false;
        if ($role === 'driver' && ! $readOnly && $viewerId !== null) {
            $canExecuteTask = match (true) {
                $order->status === GhOrderStatus::PICKUP => $isPickupAssignee
                    && ! $this->acceptance->isPendingArrangement($order),
                $order->status === GhOrderStatus::DELIVERY => $isDeliveryAssignee,
                default => false,
            };
        }

        $canAccept = $order->status === GhOrderStatus::ACTION
            && $viewer !== null
            && GhOrderAccess::mayAcceptOrder($viewer, $order);

        $href = match (true) {
            $role !== 'driver' => route('gh.orders.show', $order),
            $canExecuteTask && $taskType === 'delivery' => route('gh.driver.delivery', $order),
            $canExecuteTask && $taskType === 'pickup' => route('gh.driver.pickup', $order),
            // View-only: pickup assignees may open pickup workspace; delivery assignees
            // open delivery. Never point at a route that assertCanOpenTask would 403.
            $isPickupAssignee => route('gh.driver.pickup', $order),
            $isDeliveryAssignee => route('gh.driver.delivery', $order),
            default => route('gh.driver.dashboard'),
        };

        $taskActionLabel = match (true) {
            ! $canExecuteTask => null,
            $taskType === 'delivery' => __('gh.board.execute_delivery'),
            default => __('gh.board.execute_pickup'),
        };

        $needsDeliveryDriver = $order->status === GhOrderStatus::DELIVERY
            && $order->delivery_driver_id === null;

        $notScheduledLabel = __('gh.orders.delivery_not_scheduled');
        // Dubai 12h strings. UAE badge is applied in Blade only for verified ops fields.
        $fmt = static fn (?Carbon $at, string $empty = '—'): array => GhDateTimePresenter::parts($at, $empty);
        $created = $fmt($order->created_at ? Carbon::parse($order->created_at, 'UTC') : null);
        $pickupSched = $fmt($order->pickup_starts_at);
        $pickupActual = $fmt($order->picked_up_at);
        $deliverySched = $fmt($order->scheduled_delivery_at, $notScheduledLabel);
        $stageScheduled = ($isDeliveryStage || $isWorkingStage)
            ? $fmt($scheduled, $notScheduledLabel)
            : $fmt($scheduled);

        return [
            'id' => (int) $order->id,
            'reference' => (string) $order->reference,
            'sequence' => $sequence,
            'status' => (string) $order->status,
            'status_label' => __('gh.order_status.'.$order->status),
            'invoice_status' => $invoiceStatus,
            'invoice_status_label' => $invoiceStatus === 'NONE'
                ? __('gh.invoice_status_display.NONE')
                : __('gh.invoice_status.'.$invoiceStatus),
            'delivery_transition' => $deliveryTransition,
            'delivery_transition_label' => $deliveryTransition === null
                ? null
                : __('gh.board.delivery_transition.'.$deliveryTransition),
            'customer_id' => (int) ($order->customer_id ?? 0),
            'customer_name' => $order->customer?->localizedName() ?? '—',
            'customer_phone' => $order->customer?->phone,
            'address_id' => (int) ($order->address_id ?? $addr?->id ?? 0),
            'address_line' => $addressLine,
            // Compact board date (d/m) keeps 4-col cells readable; full date in title/tooltip.
            'scheduled_date' => $stageScheduled['short'],
            'scheduled_date_full' => $stageScheduled['full'],
            'scheduled_time' => $stageScheduled['time'],
            'schedule_kind' => $scheduleKind,
            'delivery_not_scheduled' => $deliveryNotScheduled,
            'created_at_short' => $created['short'],
            'created_at_full' => $created['full'],
            'pickup_scheduled_full' => $pickupSched['full'],
            'pickup_actual_full' => $pickupActual['full'],
            'delivery_scheduled_full' => $deliverySched['full'],
            'order_type' => 'NORMAL',
            'order_type_label' => __('gh.board.order_type.NORMAL'),
            'overdue' => $overdue,
            'warnings' => $warningList,
            'href' => $href,
            'task_type' => $taskType,
            'has_location' => GhMapsUrl::hasCoordinates($addr?->latitude, $addr?->longitude),
            'maps_url' => GhMapsUrl::searchUrl($addr?->latitude, $addr?->longitude),
            'maps_directions_url' => GhMapsUrl::directionsUrl($addr?->latitude, $addr?->longitude),
            'pickup_driver' => $order->pickupDriver?->localizedName(),
            'delivery_driver' => $order->deliveryDriver?->localizedName(),
            'needs_delivery_driver' => $needsDeliveryDriver,
            'can_edit' => $role === 'admin' && (
                $order->isEditableOperationally()
                || ($order->invoice_issued_at === null && ! GhOrderStatus::isPrePickup($order->status))
            ),
            'read_only' => $readOnly,
            'can_execute_task' => $canExecuteTask,
            'task_action_label' => $taskActionLabel,
            'pending_arrangement' => $this->acceptance->isPendingArrangement($order),
            'pending_arrangement_label' => __('gh.board.pending_arrangement'),
            'can_accept' => $canAccept,
            'accept_url' => $canAccept ? route('gh.orders.accept', $order) : null,
        ];
    }

    /**
     * @param  Collection<int, GhOrder>  $orders
     * @return Collection<int, GhOrder>
     */
    private function sortOrdersForTab(Collection $orders, string $tab): Collection
    {
        return $orders->sort(function (GhOrder $a, GhOrder $b) use ($tab) {
            $aAt = $this->sortInstant($a, $tab);
            $bAt = $this->sortInstant($b, $tab);
            if ($aAt !== $bAt) {
                return $aAt <=> $bAt;
            }

            return $a->id <=> $b->id;
        })->values();
    }

    private function sortInstant(GhOrder $order, string $tab): int
    {
        $at = match ($tab) {
            GhOrderBoardTab::DAILY_MOVEMENT => $order->pickup_starts_at
                ?? $order->scheduled_delivery_at
                ?? $order->picked_up_at
                ?? $order->delivered_at,
            GhOrderBoardTab::DELIVERY => $order->scheduled_delivery_at ?? $order->invoice_issued_at ?? $order->pickup_starts_at,
            GhOrderBoardTab::COMPLETE => $order->delivered_at ?? $order->scheduled_delivery_at ?? $order->pickup_starts_at,
            default => $order->pickup_starts_at,
        };

        return $at?->getTimestamp() ?? PHP_INT_MAX;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<GhOrder>
     */
    private function adminQueryForTab(string $tab, array $filters = []): Builder
    {
        $q = GhOrder::query()->where('status', '!=', GhOrderStatus::CANCELLED);

        $q = match ($tab) {
            GhOrderBoardTab::DAILY_MOVEMENT => $this->applyDailyMovementFilter($q)
                ->orderBy('pickup_starts_at')
                ->orderBy('id'),
            GhOrderBoardTab::LATER => $q->where('status', GhOrderStatus::LATER)->orderBy('pickup_starts_at'),
            GhOrderBoardTab::PICKUP => $q->where('status', GhOrderStatus::PICKUP)->orderBy('pickup_starts_at'),
            GhOrderBoardTab::WORKING => $q->where('status', GhOrderStatus::WORKING)->orderByDesc('picked_up_at'),
            GhOrderBoardTab::DELIVERY => $q->where('status', GhOrderStatus::DELIVERY)->orderByDesc('scheduled_delivery_at'),
            GhOrderBoardTab::COMPLETE => $q->where('status', GhOrderStatus::COMPLETED)->orderByDesc('delivered_at'),
            GhOrderBoardTab::ACTIONS => $q->where('status', GhOrderStatus::ACTION)->orderBy('pickup_starts_at'),
            default => $this->applyDailyMovementFilter($q)->orderBy('pickup_starts_at')->orderBy('id'),
        };

        $q = $this->applyOpsDriverFilter($q, $tab, $filters);

        return $this->applySharedFilters($q, $filters);
    }

    /**
     * GH-15B Daily Movement: today's Dubai Pickup date or today's Dubai Delivery date.
     *
     * @param  Builder<GhOrder>  $q
     * @return Builder<GhOrder>
     */
    private function applyDailyMovementFilter(Builder $q): Builder
    {
        return $this->dailyEligibility->applyToQuery($q);
    }

    /**
     * @param  Builder<GhOrder>  $q
     * @param  array<string, mixed>  $filters
     * @return Builder<GhOrder>
     */
    private function applyOpsDriverFilter(Builder $q, string $tab, array $filters): Builder
    {
        $driverId = (int) ($filters['ops_driver_id'] ?? 0);
        if ($driverId < 1) {
            return $q;
        }

        return match ($tab) {
            GhOrderBoardTab::LATER, GhOrderBoardTab::ACTIONS, GhOrderBoardTab::PICKUP => $q->where('pickup_driver_id', $driverId),
            GhOrderBoardTab::DELIVERY => $q->where('delivery_driver_id', $driverId),
            GhOrderBoardTab::DAILY_MOVEMENT => $q->where(function (Builder $inner) use ($driverId) {
                $inner->where(function (Builder $pickup) use ($driverId) {
                    $pickup->where('status', GhOrderStatus::PICKUP)->where('pickup_driver_id', $driverId);
                })->orWhere(function (Builder $delivery) use ($driverId) {
                    $delivery->where('status', GhOrderStatus::DELIVERY)->where('delivery_driver_id', $driverId);
                });
            }),
            default => $q->where(function (Builder $inner) use ($driverId) {
                $inner->where('pickup_driver_id', $driverId)
                    ->orWhere('delivery_driver_id', $driverId);
            }),
        };
    }

    /**
     * @param  Builder<GhOrder>  $q
     * @param  array<string, mixed>  $filters
     * @return Builder<GhOrder>
     */
    private function applySharedFilters(Builder $q, array $filters): Builder
    {
        $ref = trim((string) ($filters['reference'] ?? $filters['q'] ?? ''));
        if ($ref !== '') {
            $like = '%'.$ref.'%';
            $q->where(function (Builder $inner) use ($like) {
                $inner->where('reference', 'like', $like)
                    ->orWhereHas('customer', function ($c) use ($like) {
                        $c->where('name_ar', 'like', $like)
                            ->orWhere('name_en', 'like', $like)
                            ->orWhere('phone', 'like', $like);
                    });
            });
        }

        $zoneId = (int) ($filters['zone_id'] ?? 0);
        if ($zoneId > 0) {
            $q->where('zone_id', $zoneId);
        }

        $pickupDriverId = (int) ($filters['pickup_driver_id'] ?? 0);
        if ($pickupDriverId > 0) {
            $q->where('pickup_driver_id', $pickupDriverId);
        }

        $deliveryDriverId = (int) ($filters['delivery_driver_id'] ?? 0);
        if ($deliveryDriverId > 0) {
            $q->where('delivery_driver_id', $deliveryDriverId);
        }

        $status = (string) ($filters['status'] ?? '');
        if (in_array($status, GhOrderStatus::ALL, true)) {
            $q->where('status', $status);
        }

        $createdFrom = trim((string) ($filters['created_from'] ?? ''));
        if ($createdFrom !== '') {
            $q->where(
                'created_at',
                '>=',
                $this->eligibility->toUtcSql(Carbon::parse($createdFrom, $this->eligibility->timezone())->startOfDay())
            );
        }

        $createdTo = trim((string) ($filters['created_to'] ?? ''));
        if ($createdTo !== '') {
            $q->where(
                'created_at',
                '<=',
                $this->eligibility->toUtcSql(Carbon::parse($createdTo, $this->eligibility->timezone())->endOfDay())
            );
        }

        $pickupFrom = trim((string) ($filters['pickup_from'] ?? ''));
        if ($pickupFrom !== '') {
            $q->where(
                'pickup_starts_at',
                '>=',
                $this->eligibility->toUtcSql(Carbon::parse($pickupFrom, $this->eligibility->timezone())->startOfDay())
            );
        }

        $pickupTo = trim((string) ($filters['pickup_to'] ?? ''));
        if ($pickupTo !== '') {
            $q->where(
                'pickup_starts_at',
                '<=',
                $this->eligibility->toUtcSql(Carbon::parse($pickupTo, $this->eligibility->timezone())->endOfDay())
            );
        }

        return $q;
    }

    /** @return Builder<GhOrder> */
    private function driverDailyMovementQuery(User $driver): Builder
    {
        return $this->applyDailyMovementFilter(
            GhOrder::query()
                ->where('status', '!=', GhOrderStatus::CANCELLED)
                ->where(function (Builder $q) use ($driver) {
                    $q->where('pickup_driver_id', $driver->id)
                        ->orWhere('delivery_driver_id', $driver->id);
                })
        )
            ->orderBy('pickup_starts_at')
            ->orderBy('id');
    }

    /** @return Builder<GhOrder> */
    private function driverLaterQuery(User $driver): Builder
    {
        return GhOrder::query()
            ->where('pickup_driver_id', (int) $driver->id)
            ->where('status', GhOrderStatus::LATER)
            ->orderBy('pickup_starts_at');
    }

    /** @return Builder<GhOrder> */
    private function driverActionQuery(User $driver): Builder
    {
        return GhOrder::query()
            ->where('pickup_driver_id', (int) $driver->id)
            ->where('status', GhOrderStatus::ACTION)
            ->orderBy('pickup_starts_at');
    }

    /** @return Builder<GhOrder> */
    private function driverWorkingQuery(User $driver): Builder
    {
        $uid = (int) $driver->id;

        return GhOrder::query()
            ->where('status', GhOrderStatus::WORKING)
            ->where(function (Builder $q) use ($uid) {
                $q->where('pickup_driver_id', $uid)
                    ->orWhere('delivery_driver_id', $uid);
            })
            ->orderByDesc('picked_up_at');
    }

    /** @return Builder<GhOrder> */
    private function driverCompleteQuery(User $driver): Builder
    {
        $uid = (int) $driver->id;

        return GhOrder::query()
            ->where('status', GhOrderStatus::COMPLETED)
            ->where(function (Builder $q) use ($uid) {
                $q->where('pickup_driver_id', $uid)
                    ->orWhere('delivery_driver_id', $uid);
            })
            ->orderByDesc('delivered_at');
    }

    /**
     * @param  list<array<string, mixed>>  $groups
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private function splitPendingSequenceTasks(array $groups): array
    {
        $pending = [];
        $out = [];
        $dropKeys = [];
        foreach ($groups as $group) {
            $arranged = [];
            foreach ($group['orders'] as $card) {
                if (! empty($card['pending_arrangement'])) {
                    $card['sequence_group_key'] = $group['key'];
                    $pending[] = $card;
                    $dropKeys[$group['key']] = $group;
                } else {
                    $arranged[] = $card;
                }
            }
            $group['orders'] = $arranged;
            $group['count'] = count($arranged);
            if ($arranged !== []) {
                $out[] = $group;
            }
        }
        foreach ($dropKeys as $key => $group) {
            $exists = false;
            foreach ($out as $existing) {
                if (($existing['key'] ?? '') === $key) {
                    $exists = true;
                    break;
                }
            }
            if (! $exists) {
                $group['orders'] = [];
                $group['count'] = 0;
                $out[] = $group;
            }
        }

        return [$out, $pending];
    }

    /**
     * @return array<string, mixed>
     */
    public function boardForDriverGlobalSequencing(User $driver): array
    {
        $state = $this->globalSequence->effectiveDailyGlobal($driver, (int) $driver->id);
        $groups = [];
        foreach ($state['groups'] as $g) {
            $tasks = [];
            foreach ($g['tasks'] as $t) {
                /** @var GhOrder $order */
                $order = $t['order'];
                $card = $this->presentCard(
                    $order,
                    GhOrderBoardTab::DAILY_MOVEMENT,
                    'driver',
                    count($tasks) + 1,
                    $driver,
                );
                $card['task_key'] = $t['task_key'];
                $card['task_type'] = $t['task_type'];
                $card['driver_user_id'] = $t['driver_user_id'];
                $card['driver_name'] = $t['driver_name'];
                $card['assigned'] = $t['assigned'];
                $card['pending_arrangement'] = $this->acceptance->isPendingArrangement($order)
                    && $t['task_type'] === 'PICKUP';
                $tasks[] = $card;
            }
            $groups[] = [
                'key' => $g['group_key'],
                'name' => $g['name'],
                'count' => count($tasks),
                'orders' => $tasks,
                'group_drag_enabled' => false,
            ];
        }
        [$groups, $pendingTasks] = $this->splitPendingSequenceTasks($groups);

        return [
            'tab' => GhOrderBoardTab::DAILY_MOVEMENT,
            'tabs' => $this->tabMeta($driver),
            'groups' => [],
            'pending_tasks' => $pendingTasks,
            'total' => count($pendingTasks) + collect($groups)->sum('count'),
            'role' => 'driver',
            'sortable' => true,
            'sequencing_mode' => true,
            'global_mixed_sequence' => true,
            'can_open_sequencing' => true,
            'can_mutate_sequence' => true,
            'sequence_groups' => $groups,
            'filter_driver_user_id' => (int) $driver->id,
            'sequence_drivers' => collect(),
            'revision' => $state['revision'],
            'undo_available' => false,
            'apply_url' => route('gh.orders.sequence.apply'),
            'undo_url' => route('gh.orders.sequence.undo'),
            'list_type' => null,
            'driver_lanes' => [],
            'unassigned' => null,
            'pager' => null,
            'group_drag_enabled' => false,
            'filtered_group_drag_disabled_reason' => __('gh.board.sequence_filtered_group_drag_disabled'),
            'read_only' => false,
        ];
    }
}
