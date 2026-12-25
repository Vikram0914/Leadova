<?php

namespace App\Http\Controllers;

use App\Services\Discovery\GeminiSettings;
use App\Services\Discovery\GeoapifyEnvKey;
use App\Support\AdminAudit;
use App\Support\SalesApi as S;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class GeminiIntegrationController extends Controller
{
    public function show(Request $request, GeminiSettings $settings): JsonResponse
    {
        $data = $settings->resolve(S::workspace($request));
        return response()->json(['data' => [
            'configured' => $data['configured'], 'key_configured' => filled($data['key']), 'enabled' => $data['enabled'],
            'available' => $data['enabled'] && $data['configured'] && $data['daily_request_cap'] > 0
                && $data['input_price_per_1000'] > 0 && $data['output_price_per_1000'] > 0,
            'model' => $data['model'], 'daily_request_cap' => $data['daily_request_cap'],
            'input_price_per_1000' => $data['input_price_per_1000'],
            'output_price_per_1000' => $data['output_price_per_1000'],
        ]]);
    }

    public function update(Request $request, GeminiSettings $settings): JsonResponse
    {
        $data = $request->validate([
            'enabled' => 'required|boolean', 'api_key' => ['sometimes', 'required', 'string', 'regex:/^[A-Za-z0-9._-]{10,256}$/'],
            'model' => ['required', 'string', 'regex:/^[a-zA-Z0-9._-]{3,100}$/'],
            'daily_request_cap' => 'required|integer|min:1|max:10000',
            'input_price_per_1000' => 'required|numeric|gt:0|max:9999',
            'output_price_per_1000' => 'required|numeric|gt:0|max:9999',
        ]);
        if (isset($data['api_key'])) {
            try { app(GeoapifyEnvKey::class)->put($data['api_key'], 'GEMINI_API_KEY'); }
            catch (\RuntimeException $exception) { return response()->json(['error' => ['code' => 'ENV_WRITE_FAILED', 'message' => $exception->getMessage()]], 503); }
        }
        unset($data['api_key']);
        $workspace = S::workspace($request);
        if ($data['enabled'] && ! filled($settings->resolve($workspace)['key'])) {
            return response()->json(['error' => ['code' => 'AI_KEY_REQUIRED', 'message' => 'Set GEMINI_API_KEY in backend/.env before enabling interpretations.']], 422);
        }
        DB::transaction(function () use ($request, $workspace, $data): void {
            DB::table('workspaces')->where('id', $workspace)->lockForUpdate()->first();
            $row = DB::table('integration_accounts')->where('workspace_id', $workspace)->where('provider_key', 'gemini')->first();
            $changes = [
                'status' => $data['enabled'] ? 'connected' : 'disabled', 'model_name' => $data['model'],
                'daily_request_cap' => $data['daily_request_cap'],
                'input_price_per_1000' => $data['input_price_per_1000'],
                'output_price_per_1000' => $data['output_price_per_1000'],
                'updated_at' => now('UTC'),
            ];
            $id = $row ? $row->id : DB::table('integration_accounts')->insertGetId($changes + [
                'workspace_id' => $workspace, 'provider_key' => 'gemini', 'name' => 'Google Gemini',
                'purpose' => 'Advisory evidence interpretation', 'created_at' => now('UTC'),
            ]);
            if ($row) DB::table('integration_accounts')->where('id', $id)->update($changes);
            AdminAudit::record($request, 'integration.gemini_configured', 'integration_account', $id, [
                'enabled' => $data['enabled'],
                'model' => $data['model'], 'daily_request_cap' => $data['daily_request_cap'],
                'input_price_per_1000' => $data['input_price_per_1000'],
                'output_price_per_1000' => $data['output_price_per_1000'],
            ]);
        });
        return $this->show($request, $settings);
    }
}
