<?php

namespace App\Support\GeneralHouse;

/** GH-09 V2 operational task type within the mixed global sequence. */
final class GhOpsTaskType
{
    public const PICKUP = 'PICKUP';

    public const DELIVERY = 'DELIVERY';

    public const ALL = [self::PICKUP, self::DELIVERY];

    public static function isValid(?string $type): bool
    {
        return in_array((string) $type, self::ALL, true);
    }

    /** Stable identity key for DOM / payloads: "{orderId}:{TASK_TYPE}". */
    public static function key(int $orderId, string $taskType): string
    {
        return $orderId.':'.$taskType;
    }

    /**
     * @return array{order_id: int, task_type: string}|null
     */
    public static function parseKey(string $key): ?array
    {
        if (! preg_match('/^(\d+):(PICKUP|DELIVERY)$/', $key, $m)) {
            return null;
        }

        return ['order_id' => (int) $m[1], 'task_type' => $m[2]];
    }
}
