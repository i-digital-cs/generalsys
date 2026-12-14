<?php

namespace App\Services\GeneralHouse\Orders;

use App\Support\GeneralHouse\GhOrderStatus;
use Illuminate\Support\Carbon;

/**
 * GH-15: LATER → ACTION at 08:00 Asia/Dubai on the scheduled pickup date.
 *
 * Catch-up: any Later whose pickup-date 08:00 has passed is eligible.
 * Never promotes Action → Pickup. Does not change config('app.timezone').
 */
class GhPickupEligibilityService
{
    public const ACTION_HOUR = 8;

    public function timezone(): string
    {
        return (string) config('general_house.timezone', 'Asia/Dubai');
    }

    public function displayTimezone(?string $orderTimezone): string
    {
        $stored = trim((string) $orderTimezone);
        if ($stored !== '') {
            return $stored;
        }

        return $this->timezone();
    }

    public function now(): Carbon
    {
        return Carbon::now();
    }

    public function toUtcSql(Carbon $instant): string
    {
        return $instant->copy()->utc()->format('Y-m-d H:i:s');
    }

    /** Instant when Later becomes Action-eligible (08:00 Dubai on pickup calendar date). */
    public function eligibleFrom(Carbon $pickupStartsAt): Carbon
    {
        return $pickupStartsAt->copy()
            ->timezone($this->timezone())
            ->startOfDay()
            ->setTime(self::ACTION_HOUR, 0)
            ->utc();
    }

    public function isEligibleForPickup(Carbon $pickupStartsAt, ?Carbon $now = null): bool
    {
        return $this->isEligibleForAction($pickupStartsAt, $now);
    }

    public function isEligibleForAction(Carbon $pickupStartsAt, ?Carbon $now = null): bool
    {
        $now ??= $this->now();

        return $now->greaterThanOrEqualTo($this->eligibleFrom($pickupStartsAt));
    }

    /**
     * UTC SQL bound for Later rows that are Action-eligible now.
     * Before 08:00 Dubai: only pickup dates strictly before today.
     * At/after 08:00 Dubai: pickup dates through today (start of tomorrow).
     */
    public function eligibleCutoffUtcSql(?Carbon $now = null): string
    {
        $now ??= $this->now();
        $local = $now->copy()->timezone($this->timezone());
        $todayStart = $local->copy()->startOfDay();
        if ($local->hour < self::ACTION_HOUR) {
            return $this->toUtcSql($todayStart);
        }

        return $this->toUtcSql($todayStart->copy()->addDay());
    }

    /**
     * @return array{0: string, 1: string} [startUtcSql, endUtcSql]
     */
    public function businessDayUtcBounds(?Carbon $now = null): array
    {
        $now ??= $this->now();
        $day = $now->copy()->timezone($this->timezone())->startOfDay();

        return [
            $this->toUtcSql($day),
            $this->toUtcSql($day->copy()->endOfDay()),
        ];
    }

    public function initialStatus(Carbon $pickupStartsAt, ?Carbon $now = null): string
    {
        return $this->isEligibleForAction($pickupStartsAt, $now)
            ? GhOrderStatus::ACTION
            : GhOrderStatus::LATER;
    }
}
