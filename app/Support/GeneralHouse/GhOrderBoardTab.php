<?php

namespace App\Support\GeneralHouse;

/**
 * UI board tabs for GH order management (V2 cards).
 *
 * These are presentation filters — not new persisted order statuses.
 * Mapping to {@see GhOrderStatus} is owned by GhOrderBoardService.
 *
 * GH-15A order: Later → Action → Daily Movement → Pickup →
 * In Progress → Delivery → Completed. Obsolete Attention bookmarks redirect to Pickup.
 */
final class GhOrderBoardTab
{
    public const LATER = 'later';

    public const ACTIONS = 'actions';

    /** Replaces legacy "all" — today's operational orders (Asia/Dubai). */
    public const DAILY_MOVEMENT = 'daily';

    public const PICKUP = 'pickup';

    public const WORKING = 'working';

    public const DELIVERY = 'delivery';

    public const COMPLETE = 'complete';

    /**
     * Legacy URL key for Daily Movement. Accepted by {@see normalize()} only.
     *
     * @deprecated Use {@see DAILY_MOVEMENT}
     */
    public const ALL_ORDERS = 'all';

    /** @var list<string> */
    public const ALL = [
        self::LATER,
        self::ACTIONS,
        self::DAILY_MOVEMENT,
        self::PICKUP,
        self::WORKING,
        self::DELIVERY,
        self::COMPLETE,
    ];

    /**
     * GH-15F: driver workspace tabs. Later, Working, Attention, and Movement History stay hidden.
     *
     * @var list<string>
     */
    public const DRIVER_VISIBLE = [
        self::ACTIONS,
        self::DAILY_MOVEMENT,
        self::PICKUP,
        self::DELIVERY,
        self::COMPLETE,
    ];

    public static function isHiddenDriverTab(?string $tab): bool
    {
        $tab = strtolower(trim((string) $tab));

        return in_array($tab, [self::LATER, self::WORKING], true);
    }

    public static function isValid(string $tab): bool
    {
        return in_array($tab, self::ALL, true);
    }

    public static function isObsoleteAttention(?string $tab): bool
    {
        return strtolower(trim((string) $tab)) === 'attention';
    }

    public static function normalize(?string $tab): string
    {
        $tab = strtolower(trim((string) $tab));

        // GH-04: legacy ?tab=all bookmarks resolve to Daily Movement.
        if ($tab === self::ALL_ORDERS) {
            return self::DAILY_MOVEMENT;
        }

        // GH-15A: obsolete Attention bookmarks resolve to Pickup.
        if ($tab === 'attention') {
            return self::PICKUP;
        }

        return self::isValid($tab) ? $tab : self::DAILY_MOVEMENT;
    }
}
