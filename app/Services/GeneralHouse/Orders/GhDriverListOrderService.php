<?php

namespace App\Services\GeneralHouse\Orders;

use App\Models\User;

/**
 * GH-03 facade — delegates to GH-09 route sequence SSOT.
 * Drivers never call this; managers define sequence.
 */
class GhDriverListOrderService
{
    public function __construct(
        private readonly GhDriverRouteSequenceService $sequences,
    ) {}

    /**
     * @param  list<int|string>  $orderIds
     * @param  list<int|string>|null  $previousOrderIds
     */
    public function reorder(User $driver, string $listType, array $orderIds, ?array $previousOrderIds = null): void
    {
        $actor = auth()->user();
        if (! $actor instanceof User) {
            throw new \RuntimeException('Authenticated manager required for reorder.');
        }

        $this->sequences->applyLinearCompat($actor, $driver, $listType, $orderIds, $previousOrderIds);
    }
}
