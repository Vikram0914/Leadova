<?php

namespace App\Services\Intelligence;

use App\Services\Discovery\GeoapifyEnvKey;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

final class PageSpeedProvider
{
    public function configured(int $workspaceId): bool
    {
        return $this->key($workspaceId) !== null;
    }

    public function key(int $workspaceId): ?string
    {
        return app()->environment('testing')
            ? (config('services.pagespeed.key') ?: null)
            : (app(GeoapifyEnvKey::class)->get('PAGESPEED_API_KEY') ?: config('services.pagespeed.key') ?: null);
    }

    public function enabled(int $workspaceId): bool
    {
        return $this->configured($workspaceId) && DB::table('integration_accounts')->where('workspace_id', $workspaceId)->where('provider_key', 'pagespeed')->where('status', 'connected')->exists();
    }

    public function check(int $workspaceId, string $url, string $category): array
    {
        $response = Http::timeout(50)->get('https://pagespeedonline.googleapis.com/pagespeedonline/v5/runPagespeed', [
            'url' => $url, 'strategy' => 'mobile', 'category' => $category, 'key' => $this->key($workspaceId),
        ]);
        if (! $response->successful()) throw new \RuntimeException('PageSpeed returned HTTP '.$response->status().'.');
        $score = $response->json('lighthouseResult.categories.'.$category.'.score');
        if (! is_numeric($score)) throw new \RuntimeException('PageSpeed did not return a category score.');
        return [
            'score' => (int) round((float) $score * 100),
            'observed_at' => $response->json('analysisUTCTimestamp') ?: now('UTC')->toIso8601String(),
            'final_url' => $response->json('id') ?: $url,
        ];
    }
}
