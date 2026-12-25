<?php

namespace App\Services\Discovery;

use Illuminate\Support\Facades\DB;

final class GeminiSettings
{
    public function resolve(?int $workspace = null): array
    {
        $row = $workspace === null ? null : DB::table('integration_accounts')
            ->where('workspace_id', $workspace)->where('provider_key', 'gemini')->first();
        $key = (string) (app()->environment('testing') ? config('services.gemini.key') : (app(GeoapifyEnvKey::class)->get('GEMINI_API_KEY') ?: config('services.gemini.key')));
        $model = (string) ($row?->model_name ?: config('services.gemini.model'));
        $daily = (int) ($row?->daily_request_cap ?: (config('services.gemini.daily_interpretation_limit') ?: 20));
        $inputPrice = (float) ($row?->input_price_per_1000 ?? config('services.discovery_cost.ai_input_price_per_1000'));
        $outputPrice = (float) ($row?->output_price_per_1000 ?? config('services.discovery_cost.ai_output_price_per_1000'));
        $enabled = $row ? $row->status === 'connected' : true;
        return [
            'key' => $key, 'model' => $model, 'daily_request_cap' => $daily,
            'input_price_per_1000' => $inputPrice, 'output_price_per_1000' => $outputPrice,
            'enabled' => $enabled, 'configured' => filled($key) && preg_match('/^[a-zA-Z0-9._-]{3,100}$/', $model) === 1,
        ];
    }
}
