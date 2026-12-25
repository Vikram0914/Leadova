<?php

namespace Tests\Unit;

use App\Services\Intelligence\AuditAnalyzer;
use App\Services\Intelligence\SafeWebsiteFetcher;
use App\Services\Intelligence\WebsiteFetchException;
use App\Services\Discovery\BrowserPageCollector;
use Tests\TestCase;

class IntelligenceAnalysisTest extends TestCase
{
    public function test_seo_findings_are_grounded_in_fetched_html(): void
    {
        $findings = app(AuditAnalyzer::class)->analyze('seo', [
            'url' => 'https://example.com',
            'html' => '<html><head><title>Example</title></head><body><h1>Hello</h1></body></html>',
        ]);

        $this->assertContains('description_missing', array_column($findings, 'key'));
        $this->assertSame('not-found-in-check', $findings[0]['state']);
    }

    public function test_seo_checks_canonical_images_structured_data_and_internal_links(): void
    {
        $findings = app(AuditAnalyzer::class)->analyze('seo', [
            'url' => 'https://example.com/',
            'html' => '<html><head><title>Example</title><meta name="description" content="Hello"><link rel="canonical" href="https://example.com/"><script type="application/ld+json">{}</script></head><body><h1>Hello</h1><img src="/logo.png"><a href="/contact">Contact</a></body></html>',
        ]);
        $keys = array_column($findings, 'key');
        $this->assertContains('image_alt_not_found', $keys);
        $this->assertContains('structured_data_observed', $keys);
        $this->assertNotContains('canonical_not_found', $keys);
        $this->assertNotContains('internal_links_not_found', $keys);
    }

    public function test_browser_observations_are_limited_to_observed_contact_signals(): void
    {
        $findings = app(AuditAnalyzer::class)->analyzeBrowserPages('website', [[
            'url' => 'https://example.com/contact', 'contact_forms' => 1,
            'retrieved_at' => '2026-12-20 10:00:00',
        ]]);
        $this->assertSame(['contact_page_observed', 'contact_form_observed'], array_column($findings, 'key'));
        $this->assertSame('observed', $findings[1]['state']);
        $this->assertSame('medium', $findings[1]['confidence']);
    }

    public function test_unconfigured_ad_signal_is_unable_to_verify(): void
    {
        $finding = app(AuditAnalyzer::class)->analyze('google-ads', null)[0];
        $this->assertSame('unable-to-verify', $finding['state']);
        $this->assertSame('low', $finding['confidence']);
    }

    public function test_ad_assessment_records_observed_inquiry_and_channel_without_claiming_ad_need(): void
    {
        $page = ['url' => 'https://example.com/', 'html' => '<html><body><a href="tel:+919876543210">Call</a><a href="https://www.instagram.com/example">Instagram</a><h1>Book now</h1></body></html>'];
        $meta = app(AuditAnalyzer::class)->analyze('meta-ads', $page);
        $google = app(AuditAnalyzer::class)->analyze('google-ads', $page);
        $this->assertSame(['advertising_unverified', 'marketing_inquiry_path_observed', 'meta_channel_link_observed'], array_column($meta, 'key'));
        $this->assertSame(['advertising_unverified', 'marketing_inquiry_path_observed', 'marketing_call_to_action_observed'], array_column($google, 'key'));
        $this->assertSame('unable-to-verify', $meta[0]['state']);
        $this->assertStringContainsString('does not prove', $meta[2]['summary']);
    }

    public function test_secondary_page_links_prioritize_contact_and_stay_on_the_same_host(): void
    {
        $links = app(BrowserPageCollector::class)->links('https://example.com/', '<a href="/about">About</a><a href="./services">Services</a><a href="contact">Contact</a><a href="https://other.example/contact">Other</a>');
        $this->assertSame(['https://example.com/contact', 'https://example.com/services', 'https://example.com/about'], $links);
    }

    public function test_website_fetcher_blocks_local_and_metadata_targets(): void
    {
        $fetcher = app(SafeWebsiteFetcher::class);
        foreach (['127.0.0.1','10.1.1.1','169.254.169.254','100.64.0.1','198.18.0.1','192.0.0.1','192.88.99.1','::1','fc00::1','2001:db8::1','2002:c0a8:0101::1'] as $ip) {
            $this->assertFalse($fetcher->allowedIp($ip), $ip);
        }
        $this->assertTrue($fetcher->allowedIp('8.8.8.8'));
        $this->assertTrue($fetcher->allPublicAddresses(['8.8.8.8', '1.1.1.1']));
        foreach (['127.0.0.1', '10.0.0.1', '192.168.1.1', '169.254.169.254', '::1', 'fc00::1'] as $unsafe) {
            $this->assertFalse($fetcher->allPublicAddresses(['8.8.8.8', $unsafe]), 'Mixed DNS answer must fail: '.$unsafe);
        }
        try {
            $fetcher->fetch('http://localhost/admin');
            $this->fail('Localhost must be rejected.');
        } catch (WebsiteFetchException $e) {
            $this->assertSame('UNSAFE_HOST', $e->reason);
        }
    }

    public function test_redirect_status_is_rejected_before_any_follow_up_request(): void
    {
        $fetcher = app(SafeWebsiteFetcher::class);
        foreach ([301, 302, 303, 307, 308] as $status) {
            try { $fetcher->rejectRedirect($status); $this->fail('Redirect was accepted: '.$status); }
            catch (WebsiteFetchException $e) { $this->assertSame('REDIRECT_NOT_FOLLOWED', $e->reason); }
        }
    }
}
