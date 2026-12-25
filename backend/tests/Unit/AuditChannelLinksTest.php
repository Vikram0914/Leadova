<?php

namespace Tests\Unit;

use App\Services\Intelligence\AuditAnalyzer;
use PHPUnit\Framework\TestCase;

class AuditChannelLinksTest extends TestCase
{
    public function test_observed_link_does_not_claim_campaign_activity(): void
    {
        $finding = (new AuditAnalyzer())->analyzeChannelLinks([['url' => 'https://example.com/contact', 'retrieved_at' => '2026-12-24 00:00:00', 'html' => '<a href="https://www.instagram.com/example">Instagram</a>']])[0];
        $this->assertSame('online_channel_link_observed', $finding['key']);
        $this->assertSame('observed', $finding['state']);
        $this->assertStringContainsString('does not verify campaign activity', $finding['summary']);
    }

    public function test_absence_is_limited_to_checked_pages(): void
    {
        $finding = (new AuditAnalyzer())->analyzeChannelLinks([['url' => 'https://example.com', 'retrieved_at' => '2026-12-24 00:00:00', 'html' => '<a href="/contact">Contact</a>']])[0];
        $this->assertSame('online_channel_link_not_found', $finding['key']);
        $this->assertSame('not-found-in-check', $finding['state']);
        $this->assertSame('low', $finding['confidence']);
        $this->assertStringContainsString('does not establish', $finding['summary']);
    }
}
