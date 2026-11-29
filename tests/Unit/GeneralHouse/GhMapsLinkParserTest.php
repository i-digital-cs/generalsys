<?php

namespace Tests\Unit\GeneralHouse;

use App\Services\GeneralHouse\Customers\GhMapsLinkParser;
use App\Services\GeneralHouse\Customers\GhMapsShortLinkResolver;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class GhMapsLinkParserTest extends TestCase
{
    private GhMapsLinkParser $parser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parser = new GhMapsLinkParser;
    }

    public function test_parses_at_coordinate_urls(): void
    {
        $coords = $this->parser->parse('https://www.google.com/maps/@25.2048000,55.2708000,17z');
        $this->assertSame('25.2048000', $coords['lat']);
        $this->assertSame('55.2708000', $coords['lng']);
    }

    public function test_parses_search_query_coordinates(): void
    {
        $coords = $this->parser->parse('https://www.google.com/maps/search/?api=1&query=25.2048,55.2708');
        $this->assertNotNull($coords);
        $this->assertEqualsWithDelta(25.2048, (float) $coords['lat'], 0.0001);
        $this->assertEqualsWithDelta(55.2708, (float) $coords['lng'], 0.0001);
    }

    public function test_parses_bang_3d_4d_data(): void
    {
        $url = 'https://www.google.com/maps/place/Dubai/@25.2,55.2,17z/data=!3d25.2048000!4d55.2708000';
        $coords = $this->parser->parse($url);
        $this->assertSame('25.2048000', $coords['lat']);
        $this->assertSame('55.2708000', $coords['lng']);
    }

    public function test_rejects_place_name_only_query(): void
    {
        $this->assertNull($this->parser->parse('https://www.google.com/maps/search/?api=1&query=656516'));
        $this->assertNull($this->parser->parse('https://www.google.com/maps/search/?api=1&query=Dubai+Marina'));
    }

    public function test_rejects_non_google_hosts(): void
    {
        $this->assertNull($this->parser->parse('https://example.com/maps?q=25.2,55.2'));
    }

    public function test_short_link_resolver_follows_redirect_and_extracts_coords(): void
    {
        Http::fake([
            'maps.app.goo.gl/*' => Http::response('', 302, [
                'Location' => 'https://www.google.com/maps/search/?api=1&query=25.2048000,55.2708000',
            ]),
        ]);

        $resolver = new GhMapsShortLinkResolver($this->parser);
        $result = $resolver->resolve('https://maps.app.goo.gl/abc123');

        $this->assertSame('25.2048000', $result['lat']);
        $this->assertSame('55.2708000', $result['lng']);
    }

    public function test_short_link_resolver_blocks_non_allowlisted_redirect_host(): void
    {
        Http::fake([
            'maps.app.goo.gl/*' => Http::response('', 302, [
                'Location' => 'http://127.0.0.1/secret',
            ]),
        ]);

        $resolver = new GhMapsShortLinkResolver($this->parser);
        $this->expectException(ValidationException::class);
        $resolver->resolve('https://maps.app.goo.gl/evil');
    }

    public function test_short_link_resolver_rejects_private_ip_literal(): void
    {
        $resolver = new GhMapsShortLinkResolver($this->parser);
        $this->expectException(ValidationException::class);
        $resolver->resolve('http://127.0.0.1/maps');
    }
}
