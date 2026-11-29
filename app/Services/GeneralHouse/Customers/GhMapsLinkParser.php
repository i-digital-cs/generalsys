<?php

namespace App\Services\GeneralHouse\Customers;

/**
 * Extract lat/lng from Google Maps URLs when coordinates are explicitly present.
 * Does not geocode place names or ambiguous queries.
 */
final class GhMapsLinkParser
{
    /**
     * @return array{lat: string, lng: string}|null
     */
    public function parse(string $url): ?array
    {
        $url = trim($url);
        if ($url === '') {
            return null;
        }

        if (! preg_match('#^https?://#i', $url)) {
            $url = 'https://'.$url;
        }

        $parts = parse_url($url);
        if ($parts === false || empty($parts['host'])) {
            return null;
        }

        $host = strtolower((string) $parts['host']);
        if (! $this->isAllowedMapsHost($host)) {
            return null;
        }

        $path = (string) ($parts['path'] ?? '');
        $query = [];
        if (! empty($parts['query'])) {
            parse_str((string) $parts['query'], $query);
        }
        $fragment = (string) ($parts['fragment'] ?? '');

        // Prefer precise !3dLAT!4dLNG when present (more accurate than viewport @lat,lng).
        if (preg_match('/!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/', $url, $m)) {
            return $this->pair($m[1], $m[2]);
        }

        // /@lat,lng,zoom
        if (preg_match('/@(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/', $path.$fragment, $m)) {
            return $this->pair($m[1], $m[2]);
        }

        // query=lat,lng or q=lat,lng or destination=lat,lng
        foreach (['query', 'q', 'destination', 'll'] as $key) {
            if (! isset($query[$key]) || ! is_string($query[$key])) {
                continue;
            }
            $coords = $this->parseCoordPair((string) $query[$key]);
            if ($coords !== null) {
                return $coords;
            }
        }

        // center=lat,lng
        if (isset($query['center']) && is_string($query['center'])) {
            $coords = $this->parseCoordPair((string) $query['center']);
            if ($coords !== null) {
                return $coords;
            }
        }

        return null;
    }

    public function isShortLinkHost(string $host): bool
    {
        $host = strtolower($host);

        return in_array($host, [
            'maps.app.goo.gl',
            'goo.gl',
            'g.co',
        ], true);
    }

    public function isAllowedMapsHost(string $host): bool
    {
        $host = strtolower($host);
        if ($this->isShortLinkHost($host)) {
            return true;
        }

        return $host === 'www.google.com'
            || $host === 'google.com'
            || $host === 'maps.google.com'
            || $host === 'www.maps.google.com'
            || str_ends_with($host, '.google.com');
    }

    /**
     * @return array{lat: string, lng: string}|null
     */
    private function parseCoordPair(string $raw): ?array
    {
        $raw = trim(urldecode($raw));
        if (! preg_match('/^(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)$/', $raw, $m)) {
            return null;
        }

        return $this->pair($m[1], $m[2]);
    }

    /**
     * @return array{lat: string, lng: string}|null
     */
    private function pair(string $lat, string $lng): ?array
    {
        if (! is_numeric($lat) || ! is_numeric($lng)) {
            return null;
        }
        $latF = (float) $lat;
        $lngF = (float) $lng;
        if ($latF < -90.0 || $latF > 90.0 || $lngF < -180.0 || $lngF > 180.0) {
            return null;
        }

        return [
            'lat' => number_format($latF, 7, '.', ''),
            'lng' => number_format($lngF, 7, '.', ''),
        ];
    }
}
