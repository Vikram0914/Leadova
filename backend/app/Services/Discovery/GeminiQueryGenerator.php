<?php

namespace App\Services\Discovery;

use App\Support\SalesApi;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

final class GeminiQueryGenerator
{
    public function configured(?int $workspace = null): bool
    {
        $settings = app(GeminiSettings::class)->resolve($workspace);
        return $settings['enabled'] && $settings['configured'];
    }

    public function generate(string $category, string $area, string $city, string $service, SearchQueryPlanner $planner, ?int $workspace = null): array
    {
        if (! array_key_exists($category, GeoapifyProvider::CATEGORIES) || $city === '' || mb_strlen($city) > 120
            || ! in_array($service, ['any', ...SalesApi::SERVICES], true)
            || mb_strlen($area) > 120 || ($area !== '' && ! preg_match('/^[\pL\pN .,-]+$/u', $area))) {
            throw new InvalidArgumentException('Query generation requires approved category, location, and service values.');
        }
        if (! $this->configured($workspace)) throw new RuntimeException('Gemini query generation is not configured.');
        $settings = app(GeminiSettings::class)->resolve($workspace);
        $model = $settings['model'];
        if (! preg_match('/^[a-zA-Z0-9._-]{3,100}$/', $model)) throw new RuntimeException('Gemini model configuration is invalid.');
        $prompt = 'Create up to five distinct, focused business discovery search queries. Use only the given category and location. Do not invent businesses, contact details, or websites. Return query strings only. Category: '.mb_substr($category, 0, 120).'; Area: '.mb_substr($area, 0, 120).'; City: '.mb_substr($city, 0, 120).'; Service focus: '.mb_substr($service, 0, 60).'.';
        $response = Http::timeout(20)->withHeaders(['x-goog-api-key' => $settings['key']])
            ->post('https://generativelanguage.googleapis.com/v1beta/models/'.$model.':generateContent', [
                'contents' => [['parts' => [['text' => $prompt]]]],
                'generationConfig' => [
                    'responseMimeType' => 'application/json',
                    'maxOutputTokens' => 350,
                    'responseSchema' => [
                        'type' => 'OBJECT', 'properties' => ['queries' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']]], 'required' => ['queries'],
                    ],
                ],
            ]);
        if (! $response->successful()) throw new RuntimeException('Gemini query generation failed with HTTP '.$response->status().'.');
        $raw = $response->json('candidates.0.content.parts.0.text');
        $parsed = is_string($raw) ? json_decode($raw, true) : null;
        if (! is_array($parsed) || ! isset($parsed['queries']) || ! is_array($parsed['queries'])) throw new RuntimeException('Gemini returned invalid query JSON.');
        $queries = $planner->normalize($parsed['queries'], $category, $area, $city);
        if (! $queries) throw new RuntimeException('Gemini returned no usable location-specific queries.');
        return ['queries' => $queries, 'model' => $model,
            'input_tokens' => (int) ($response->json('usageMetadata.promptTokenCount') ?? 0),
            'output_tokens' => (int) ($response->json('usageMetadata.candidatesTokenCount') ?? 0)];
    }
}
