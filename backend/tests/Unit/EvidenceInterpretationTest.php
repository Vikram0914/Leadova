<?php

namespace Tests\Unit;

use App\Services\Discovery\EvidenceInterpretation;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class EvidenceInterpretationTest extends TestCase
{
    public function test_it_accepts_only_selected_known_evidence_and_controlled_action(): void
    {
        $service = new EvidenceInterpretation();
        $this->assertSame(['evidence_ids' => ['12'], 'next_action' => 'review_website'],
            $service->validateSelection(['evidence_ids' => ['12'], 'next_action' => 'review_website'], ['12', '13']));
        foreach ([
            ['evidence_ids' => ['99'], 'next_action' => 'review_website'],
            ['evidence_ids' => ['12', '12'], 'next_action' => 'review_website'],
            ['evidence_ids' => ['12'], 'next_action' => 'send_email'],
            ['evidence_ids' => [], 'next_action' => 'review_website'],
            ['evidence_ids' => ['12'], 'next_action' => 'review_website', 'fabricated_claim' => 'Unsupported'],
        ] as $invalid) {
            try { $service->validateSelection($invalid, ['12', '13']); $this->fail('Invalid output was accepted.'); }
            catch (RuntimeException $e) { $this->assertNotEmpty($e->getMessage()); }
        }
    }

    public function test_model_text_cannot_become_the_explanation(): void
    {
        config(['services.gemini.key' => 'test-key', 'services.gemini.model' => 'test-model']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode([
                'evidence_ids' => ['12'], 'next_action' => 'review_website',
            ])]]]]],
            'usageMetadata' => ['promptTokenCount' => 40, 'candidatesTokenCount' => 9],
        ])]);
        $evidence = [(object) [
            'id' => 12, 'title' => 'Title missing', 'summary' => 'No title in the fetched homepage.',
            'observation_state' => 'not-found-in-check', 'confidence' => 'high',
        ]];
        $selected = (new EvidenceInterpretation())->select($evidence);
        $explanation = (new EvidenceInterpretation())->explanation($selected['evidence_ids'], $evidence);
        $this->assertSame('Title missing — No title in the fetched homepage. [evidence 12]', $explanation);
        $this->assertStringNotContainsString('million', $explanation);
        $this->assertSame(40, $selected['input_tokens']);
    }
}
