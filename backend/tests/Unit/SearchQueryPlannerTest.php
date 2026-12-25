<?php

namespace Tests\Unit;

use App\Services\Discovery\GeminiQueryGenerator;
use App\Services\Discovery\SearchProviderRegistry;
use App\Services\Discovery\SearchQueryPlanner;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

final class SearchQueryPlannerTest extends TestCase
{
    public function test_queries_are_bounded_location_specific_and_deduplicated(): void
    {
        $queries = (new SearchQueryPlanner())->normalize([
            'Dentist in Anna Nagar Chennai', 'dentist in anna nagar chennai',
            'Dentist Chennai', 'site:example.com dentist Anna Nagar Chennai',
            'Dental clinic Anna Nagar Chennai',
        ], 'Dentist', 'Anna Nagar', 'Chennai');
        $this->assertSame(['Dentist in Anna Nagar Chennai', 'Dental clinic Anna Nagar Chennai'], $queries);
    }

    public function test_gemini_json_is_validated_and_usage_is_returned(): void
    {
        config(['services.gemini.key' => 'test-only', 'services.gemini.model' => 'configured-model']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode(['queries' => ['Dentist in Anna Nagar Chennai', 'Dentist in Anna Nagar Chennai', 'Dentist websites Anna Nagar Chennai']])]]]]],
            'usageMetadata' => ['promptTokenCount' => 40, 'candidatesTokenCount' => 20],
        ])]);
        $result = app(GeminiQueryGenerator::class)->generate('Dentist', 'Anna Nagar', 'Chennai', 'seo', app(SearchQueryPlanner::class));
        $this->assertCount(2, $result['queries']);
        $this->assertSame(40, $result['input_tokens']);
        $this->assertSame(20, $result['output_tokens']);
        Http::assertSentCount(1);
    }

    public function test_unapproved_search_provider_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(SearchProviderRegistry::class)->get('google-grounding');
    }
}
