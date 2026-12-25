<?php

namespace Tests\Unit;

use App\Services\Intelligence\PageSpeedProvider;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PageSpeedProviderTest extends TestCase
{
    public function test_it_extracts_only_a_dated_mobile_category_score(): void
    {
        config(['services.pagespeed.key' => 'test-key']);
        Http::fake(['pagespeedonline.googleapis.com/*' => Http::response([
            'id' => 'https://example.test/',
            'analysisUTCTimestamp' => '2026-12-20T10:00:00Z',
            'lighthouseResult' => ['categories' => ['seo' => ['score' => 0.87]]],
        ])]);

        $result = app(PageSpeedProvider::class)->check(1, 'https://example.test/', 'seo');

        $this->assertSame(87, $result['score']);
        $this->assertSame('2026-12-20T10:00:00Z', $result['observed_at']);
        $this->assertCount(3, $result);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'strategy=mobile') && str_contains($request->url(), 'category=seo'));
    }
}
