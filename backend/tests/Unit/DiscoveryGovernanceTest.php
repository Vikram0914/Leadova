<?php

namespace Tests\Unit;

use App\Services\Discovery\DiscoveryGovernance;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class DiscoveryGovernanceTest extends TestCase
{
    public function test_known_field_requires_source_and_license(): void
    {
        $governance = new DiscoveryGovernance();
        $governance->assertStorable('geoapify', 'name', 'https://www.openstreetmap.org/node/123', 'OSM ODbL');
        $this->expectException(InvalidArgumentException::class);
        $governance->assertStorable('geoapify', 'name', null, 'OSM ODbL');
    }

    public function test_unreviewed_provider_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new DiscoveryGovernance())->assertStorable('google-grounding', 'name', 'https://example.test', 'unknown');
    }

    public function test_automated_ai_discovery_is_fail_closed(): void
    {
        $this->assertFalse((new DiscoveryGovernance())->aiReady()['automated_ai_discovery_enabled']);
    }

    public function test_provider_approval_fields_are_limited_to_supported_data(): void
    {
        $governance = new DiscoveryGovernance();
        $this->assertSame(['line_type'], $governance->allowedFieldsFor('twilio'));
        $this->assertSame(['technology'], $governance->allowedFieldsFor('builtwith'));
        $this->assertSame(['email'], $governance->allowedFieldsFor('hunter'));
        $this->assertSame([], $governance->allowedFieldsFor('foursquare'));
    }
}
