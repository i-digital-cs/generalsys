<?php

namespace App\Services\Gross;

use App\Models\Gross\GrossItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class LowStockAlertService
{
    /** Sidebar badge only — short TTL; not used for inventory math. */
    public const COUNT_CACHE_TTL_SECONDS = 45;

    private const COUNT_CACHE_KEY = 'gross.low_stock.count.v1';

    public function count(bool $useCache = true): int
    {
        if (! $useCache) {
            return $this->baseQuery()->count();
        }

        return (int) Cache::remember(
            self::COUNT_CACHE_KEY,
            self::COUNT_CACHE_TTL_SECONDS,
            fn (): int => $this->baseQuery()->count()
        );
    }

    public function forgetCountCache(): void
    {
        Cache::forget(self::COUNT_CACHE_KEY);
    }

    /**
     * Active items at or below reorder level (on hand), newest codes last.
     *
     * @return Collection<int, GrossItem>
     */
    public function items(int $limit = 10): Collection
    {
        return $this->baseQuery()
            ->with(['balance', 'images'])
            ->orderBy('code')
            ->limit(max(1, min($limit, 50)))
            ->get();
    }

    /**
     * @return Builder<GrossItem>
     */
    private function baseQuery(): Builder
    {
        return GrossItem::query()
            ->where('status', GrossItem::STATUS_ACTIVE)
            ->where(function (Builder $inner): void {
                $inner->whereDoesntHave('balance')
                    ->orWhereHas('balance', function (Builder $balance): void {
                        $balance->whereRaw(
                            'qty_on_hand_pieces <= (select reorder_level from gross_items where id = gross_stock_balances.item_id)'
                        );
                    });
            });
    }
}
