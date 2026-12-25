<?php

namespace Tests\Unit;

use App\Services\Discovery\GeoapifyEnvKey;
use App\Services\Discovery\DiscoveryProviderException;
use App\Services\Discovery\ProspectEnrichmentClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProspectEnrichmentClientTest extends TestCase
{
    private string $envFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->envFile = tempnam(sys_get_temp_dir(), 'leadova-provider-');
        file_put_contents($this->envFile, "TWILIO_ACCOUNT_SID=AC00000000000000000000000000000000\nTWILIO_AUTH_TOKEN=0123456789abcdef0123456789abcdef\nBUILTWITH_API_KEY=test-builtwith-key\nHUNTER_API_KEY=test-hunter-key\n");
    }

    protected function tearDown(): void
    {
        @unlink($this->envFile);
        parent::tearDown();
    }

    public function test_twilio_mobile_classification_does_not_claim_contact_ownership(): void
    {
        Http::fake(['lookups.twilio.com/*' => Http::response(['valid' => true, 'line_type_intelligence' => ['type' => 'mobile']])]);
        $result = app(ProspectEnrichmentClient::class)->lookup('twilio', '+919876543210', new GeoapifyEnvKey($this->envFile));
        $this->assertSame(['valid' => true, 'line_type' => 'mobile', 'mobile' => true], $result);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'Fields=line_type_intelligence'));
    }

    public function test_builtwith_retains_only_normalized_technology_signals(): void
    {
        Http::fake(['api.builtwith.com/*' => Http::response(['Results' => [['Result' => ['Paths' => [[
            'Technologies' => [['Name' => 'WordPress', 'Tag' => 'cms', 'confidence' => 0.9, 'LastDetected' => 20261201]],
        ]]]]]])]);
        $result = app(ProspectEnrichmentClient::class)->lookup('builtwith', 'example.com', new GeoapifyEnvKey($this->envFile));
        $this->assertSame('WordPress', $result['technologies'][0]['name']);
        $this->assertSame(0.9, $result['technologies'][0]['confidence']);
        $this->assertCount(1, $result['technologies']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'NOPII=yes'));
    }

    public function test_hunter_rejects_personal_inferred_and_unprovenanced_emails(): void
    {
        Http::fake(['api.hunter.io/*' => Http::response(['data' => ['emails' => [
            ['value' => 'info@example.com', 'type' => 'generic', 'provenance' => 'found', 'sources' => [['uri' => 'https://example.com/contact']]],
            ['value' => 'owner@example.com', 'type' => 'personal', 'provenance' => 'found', 'sources' => [['uri' => 'https://example.com/team']]],
            ['value' => 'sales@example.com', 'type' => 'generic', 'provenance' => 'inferred', 'sources' => [['uri' => 'https://example.com/contact']]],
            ['value' => 'help@example.com', 'type' => 'generic', 'provenance' => 'found', 'sources' => []],
        ]]])]);
        $result = app(ProspectEnrichmentClient::class)->lookup('hunter', 'www.example.com', new GeoapifyEnvKey($this->envFile));
        $this->assertSame(['info@example.com'], array_column($result['emails'], 'email'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'domain=example.com'));
    }

    public function test_incomplete_provider_response_is_rejected_instead_of_becoming_empty_evidence(): void
    {
        Http::fake(['api.builtwith.com/*' => Http::response(['unexpected' => true])]);
        $this->expectException(DiscoveryProviderException::class);
        $this->expectExceptionMessage('incomplete domain lookup');
        app(ProspectEnrichmentClient::class)->lookup('builtwith', 'example.com', new GeoapifyEnvKey($this->envFile));
    }
}
