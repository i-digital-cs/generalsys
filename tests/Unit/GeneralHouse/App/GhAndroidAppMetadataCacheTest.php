<?php

namespace Tests\Unit\GeneralHouse\App;

use App\Services\GeneralHouse\App\GhAndroidAppService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class GhAndroidAppMetadataCacheTest extends TestCase
{
    public function test_is_available_uses_short_lived_cache_and_download_bypasses_it(): void
    {
        $service = app(GhAndroidAppService::class);
        $service->forgetMetadataCache();

        Cache::flush();

        $first = $service->isAvailable();
        $this->assertTrue($first);

        $key = 'gh.android_app.metadata.v1.'.$service->configuredChannel();
        $this->assertTrue(Cache::has($key));

        // Corrupt cache entry — sidebar path would see this until TTL/forget.
        Cache::put($key, array_merge($service->metadata(useCache: false), ['available' => false]), 45);
        $this->assertFalse($service->isAvailable());

        // Download always recomputes and still succeeds when artifact is valid.
        $payload = $service->downloadPayload();
        $this->assertNotEmpty($payload['path']);
        $this->assertSame('application/vnd.android.package-archive', $payload['mime']);
    }

    public function test_forget_metadata_cache_clears_channel_key(): void
    {
        $service = app(GhAndroidAppService::class);
        $service->isAvailable();
        $key = 'gh.android_app.metadata.v1.'.$service->configuredChannel();
        $this->assertTrue(Cache::has($key));

        $service->forgetMetadataCache();
        $this->assertFalse(Cache::has($key));
    }
}
