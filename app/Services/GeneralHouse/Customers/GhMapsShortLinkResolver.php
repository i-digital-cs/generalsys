<?php

namespace App\Services\GeneralHouse\Customers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * Resolve Google Maps short links via controlled redirects (SSRF-safe).
 */
final class GhMapsShortLinkResolver
{
    public function __construct(
        private readonly GhMapsLinkParser $parser,
    ) {}

    /**
     * @return array{lat: string, lng: string, resolved_url: string}
     */
    public function resolve(string $url): array
    {
        $url = trim($url);
        if ($url === '') {
            throw ValidationException::withMessages([
                'maps_url' => [__('gh.errors.maps_link_invalid')],
            ]);
        }
        if (! preg_match('#^https?://#i', $url)) {
            $url = 'https://'.$url;
        }

        $parts = parse_url($url);
        if ($parts === false || empty($parts['host'])) {
            throw ValidationException::withMessages([
                'maps_url' => [__('gh.errors.maps_link_invalid')],
            ]);
        }

        $host = strtolower((string) $parts['host']);
        if (! $this->parser->isAllowedMapsHost($host)) {
            throw ValidationException::withMessages([
                'maps_url' => [__('gh.errors.maps_link_host_denied')],
            ]);
        }

        // Direct URL may already contain coordinates.
        $direct = $this->parser->parse($url);
        if ($direct !== null) {
            return $direct + ['resolved_url' => $url];
        }

        if (! $this->parser->isShortLinkHost($host) && ! $this->looksLikeShortPath($parts)) {
            throw ValidationException::withMessages([
                'maps_url' => [__('gh.errors.maps_link_no_coords')],
            ]);
        }

        $this->assertPublicHttpUrl($url);

        $timeout = max(1, (int) config('general_house.maps.short_link_timeout_seconds', 5));
        $maxRedirects = max(1, (int) config('general_house.maps.short_link_max_redirects', 5));
        $current = $url;
        $final = $url;

        try {
            for ($i = 0; $i < $maxRedirects; $i++) {
                $this->assertPublicHttpUrl($current);
                $response = Http::timeout($timeout)
                    ->withOptions([
                        'allow_redirects' => false,
                        'http_errors' => false,
                        'connect_timeout' => $timeout,
                    ])
                    ->withHeaders([
                        'User-Agent' => 'GeneralSys-GH-MapsResolver/1.0',
                        'Accept' => 'text/html,application/xhtml+xml',
                    ])
                    ->get($current);

                $status = $response->status();
                if (in_array($status, [301, 302, 303, 307, 308], true)) {
                    $location = (string) $response->header('Location');
                    if ($location === '') {
                        break;
                    }
                    $next = $this->absolutize($current, $location);
                    $nextParts = parse_url($next);
                    if ($nextParts === false || empty($nextParts['host'])) {
                        break;
                    }
                    $nextHost = strtolower((string) $nextParts['host']);
                    if (! $this->parser->isAllowedMapsHost($nextHost)) {
                        throw ValidationException::withMessages([
                            'maps_url' => [__('gh.errors.maps_link_host_denied')],
                        ]);
                    }
                    $this->assertPublicHttpUrl($next);
                    $current = $next;
                    $final = $next;

                    continue;
                }

                $final = $current;
                break;
            }
        } catch (ConnectionException) {
            throw ValidationException::withMessages([
                'maps_url' => [__('gh.errors.maps_link_resolve_failed')],
            ]);
        }

        $coords = $this->parser->parse($final);
        if ($coords === null) {
            throw ValidationException::withMessages([
                'maps_url' => [__('gh.errors.maps_link_no_coords')],
            ]);
        }

        return $coords + ['resolved_url' => $final];
    }

    /** @param  array<string, mixed>  $parts */
    private function looksLikeShortPath(array $parts): bool
    {
        $path = trim((string) ($parts['path'] ?? ''), '/');

        return $path !== '' && ! str_contains($path, '/');
    }

    private function absolutize(string $base, string $location): string
    {
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }
        $baseParts = parse_url($base);
        $scheme = $baseParts['scheme'] ?? 'https';
        $host = $baseParts['host'] ?? '';
        if (str_starts_with($location, '//')) {
            return $scheme.':'.$location;
        }
        if (str_starts_with($location, '/')) {
            return $scheme.'://'.$host.$location;
        }

        return $scheme.'://'.$host.'/'.ltrim($location, '/');
    }

    private function assertPublicHttpUrl(string $url): void
    {
        $parts = parse_url($url);
        if ($parts === false) {
            throw ValidationException::withMessages([
                'maps_url' => [__('gh.errors.maps_link_invalid')],
            ]);
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw ValidationException::withMessages([
                'maps_url' => [__('gh.errors.maps_link_invalid')],
            ]);
        }
        $host = (string) ($parts['host'] ?? '');
        if ($host === '' || ! $this->parser->isAllowedMapsHost($host)) {
            throw ValidationException::withMessages([
                'maps_url' => [__('gh.errors.maps_link_host_denied')],
            ]);
        }
        if (isset($parts['port']) && ! in_array((int) $parts['port'], [80, 443], true)) {
            throw ValidationException::withMessages([
                'maps_url' => [__('gh.errors.maps_link_host_denied')],
            ]);
        }
        if ($this->isBlockedHost($host)) {
            throw ValidationException::withMessages([
                'maps_url' => [__('gh.errors.maps_link_host_denied')],
            ]);
        }
    }

    private function isBlockedHost(string $host): bool
    {
        $host = strtolower($host);
        if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true)) {
            return true;
        }
        // Literal IPs: allow only public addresses.
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }

        // Allowlisted Google Maps hostnames are treated as safe (no DNS SSRF probe).
        // Non-allowlisted hosts are already rejected by isAllowedMapsHost.
        return ! $this->parser->isAllowedMapsHost($host);
    }
}
