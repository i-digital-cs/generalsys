<?php

namespace App\Services\GeneralHouse\Orders;

use App\Models\GeneralHouse\GhOrder;
use App\Support\GeneralHouse\GhOrderStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * GH-15B Daily Movement eligibility: status plus the matching Dubai scheduled date.
 *
 * Pickup uses pickup_starts_at only. Delivery uses scheduled_delivery_at only.
 * Created, acceptance, actual pickup, and actual delivery timestamps are ignored.
 */
class GhDailyMovementEligibility
{
    public function __construct(
        private readonly GhPickupEligibilityService $eligibility,
    ) {}

    public function isEligible(GhOrder $order, ?Carbon $now = null): bool
    {
        $status = (string) $order->status;
        if ($status === GhOrderStatus::PICKUP) {
            return $this->scheduledDateEqualsToday($order->pickup_starts_at, $now);
        }
        if ($status === GhOrderStatus::DELIVERY) {
            return $this->scheduledDateEqualsToday($order->scheduled_delivery_at, $now);
        }

        return false;
    }

    /**
     * @param  Builder<GhOrder>  $query
     * @return Builder<GhOrder>
     */
    public function applyToQuery(Builder $query, ?Carbon $now = null): Builder
    {
        [$startUtc, $endUtc] = $this->eligibility->businessDayUtcBounds($now);

        return $query->where(function (Builder $outer) use ($startUtc, $endUtc) {
            $outer->where(function (Builder $pickup) use ($startUtc, $endUtc) {
                $pickup->where('status', GhOrderStatus::PICKUP)
                    ->whereNotNull('pickup_starts_at')
                    ->whereBetween('pickup_starts_at', [$startUtc, $endUtc]);
            })->orWhere(function (Builder $delivery) use ($startUtc, $endUtc) {
                $delivery->where('status', GhOrderStatus::DELIVERY)
                    ->whereNotNull('scheduled_delivery_at')
                    ->whereBetween('scheduled_delivery_at', [$startUtc, $endUtc]);
            });
        });
    }

    private function scheduledDateEqualsToday(mixed $scheduledAt, ?Carbon $now): bool
    {
        if ($scheduledAt === null || $scheduledAt === '') {
            return false;
        }

        $scheduled = $scheduledAt instanceof CarbonInterface
            ? $scheduledAt->copy()
            : Carbon::parse((string) $scheduledAt);
        $today = ($now ?? $this->eligibility->now())
            ->copy()
            ->timezone($this->eligibility->timezone())
            ->toDateString();

        return $scheduled->timezone($this->eligibility->timezone())->toDateString() === $today;
    }
}
