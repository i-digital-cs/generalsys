<?php

namespace App\Support\GeneralHouse;

/**
 * Shared Google Maps deep-link builders for driver navigation.
 * Uses consumer Maps URLs only — no Google Maps Platform API key.
 */
final class GhMapsUrl
{
    public static function hasCoordinates(mixed $lat, mixed $lng): bool
    {
        if ($lat === null || $lng === null || $lat === '' || $lng === '') {
            return false;
        }
        if (! is_numeric($lat) || ! is_numeric($lng)) {
            return false;
        }
        $latF = (float) $lat;
        $lngF = (float) $lng;

        return $latF >= -90.0 && $latF <= 90.0 && $lngF >= -180.0 && $lngF <= 180.0;
    }

    public static function formatCoord(mixed $value): string
    {
        return number_format((float) $value, 7, '.', '');
    }

    /** Open exact coordinates in Google Maps search. */
    public static function searchUrl(mixed $lat, mixed $lng): ?string
    {
        if (! self::hasCoordinates($lat, $lng)) {
            return null;
        }

        $query = self::formatCoord($lat).','.self::formatCoord($lng);

        return 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($query);
    }

    /** Directions with saved coordinates as destination. */
    public static function directionsUrl(mixed $lat, mixed $lng): ?string
    {
        if (! self::hasCoordinates($lat, $lng)) {
            return null;
        }

        $dest = self::formatCoord($lat).','.self::formatCoord($lng);

        return 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($dest);
    }
}
