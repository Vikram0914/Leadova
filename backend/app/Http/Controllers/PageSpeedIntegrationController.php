<?php

namespace App\Http\Controllers;

use App\Services\Intelligence\PageSpeedProvider;
use App\Services\Discovery\GeoapifyEnvKey;
use App\Support\AdminAudit;
use App\Support\SalesApi as S;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PageSpeedIntegrationController extends Controller
{
    public function show(Request $request, PageSpeedProvider $provider): JsonResponse
    {
        $workspace = S::workspace($request);
        $row = DB::table('integration_accounts')->where('workspace_id', $workspace)->where('provider_key', 'pagespeed')->first();
        return response()->json(['data' => [
            'configured' => $provider->configured($workspace),
            'enabled' => $row?->status === 'connected',
            'available' => $provider->enabled($workspace),
            'last_checked_at' => S::iso($row?->last_checked_at),
        ]]);
    }

    public function update(Request $request, PageSpeedProvider $provider): JsonResponse
    {
        $data = $request->validate([
            'enabled' => 'required|boolean',
            'api_key' => ['sometimes', 'required', 'string', 'regex:/^[A-Za-z0-9_-]{10,256}$/'],
        ]);
        if (isset($data['api_key'])) {
            try { app(GeoapifyEnvKey::class)->put($data['api_key'], 'PAGESPEED_API_KEY'); }
            catch (\RuntimeException $exception) { return response()->json(['error' => ['code' => 'ENV_WRITE_FAILED', 'message' => $exception->getMessage()]], 503); }
        }
        unset($data['api_key']);
        $workspace = S::workspace($request);
        DB::transaction(function () use ($request, $workspace, $data): void {
            $row = DB::table('integration_accounts')->where('workspace_id', $workspace)->where('provider_key', 'pagespeed')->lockForUpdate()->first();
            $changes = ['status' => $data['enabled'] ? 'connected' : 'disabled', 'updated_at' => now('UTC')];
            if ($row) {
                DB::table('integration_accounts')->where('id', $row->id)->update($changes);
                $id = $row->id;
            } else {
                $id = DB::table('integration_accounts')->insertGetId($changes + [
                    'workspace_id' => $workspace, 'provider_key' => 'pagespeed', 'name' => 'Google PageSpeed Insights',
                    'purpose' => 'Website and SEO audit', 'created_at' => now('UTC'),
                ]);
            }
            AdminAudit::record($request, 'integration.pagespeed_configured', 'integration_account', $id, [
                'enabled' => $data['enabled'],
            ]);
        });
        return $this->show($request, $provider);
    }
}
