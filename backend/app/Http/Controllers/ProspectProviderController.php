<?php

namespace App\Http\Controllers;

use App\Services\Discovery\GeoapifyEnvKey;
use App\Support\AdminAudit;
use App\Support\SalesApi as S;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class ProspectProviderController extends Controller
{
    private const DEFAULT_DAILY_REQUEST_CAP = 20;
    private const DEFAULT_MONTHLY_REQUEST_CAP = 200;

    private const PROVIDERS = [
        'twilio' => ['name' => 'Twilio Lookup', 'purpose' => 'Mobile line classification', 'keys' => ['TWILIO_ACCOUNT_SID', 'TWILIO_AUTH_TOKEN']],
        'builtwith' => ['name' => 'BuiltWith', 'purpose' => 'Website technology evidence', 'keys' => ['BUILTWITH_API_KEY']],
        'hunter' => ['name' => 'Hunter', 'purpose' => 'Business email enrichment', 'keys' => ['HUNTER_API_KEY']],
    ];

    public function index(Request $request, GeoapifyEnvKey $env): JsonResponse
    {
        $workspace = S::workspace($request);
        $rows = DB::table('integration_accounts as i')->leftJoin('provider_limits as l', function ($join) {
            $join->on('l.integration_id', '=', 'i.id')->on('l.workspace_id', '=', 'i.workspace_id');
        })->where('i.workspace_id', $workspace)->whereIn('i.provider_key', array_keys(self::PROVIDERS))
            ->select('i.*', 'l.daily_request_cap', 'l.monthly_request_cap')->get()->keyBy('provider_key');
        $result = [];
        foreach (self::PROVIDERS as $key => $definition) {
            $row = $rows->get($key);
            $configured = collect($definition['keys'])->every(fn (string $name) => filled($env->get($name)));
            $result[] = [
                'key' => $key, 'name' => $definition['name'], 'purpose' => $definition['purpose'],
                'configured' => $configured, 'enabled' => $configured && $row?->status === 'connected',
                'daily_request_cap' => $row?->daily_request_cap ?? self::DEFAULT_DAILY_REQUEST_CAP,
                'monthly_request_cap' => $row?->monthly_request_cap ?? self::DEFAULT_MONTHLY_REQUEST_CAP,
                'estimated_cost_per_request' => $row?->unit_cost,
            ];
        }
        $result[] = [
            'key' => 'overture', 'name' => 'Overture Maps Places', 'purpose' => 'Licensed India business import',
            'configured' => true, 'enabled' => false, 'message' => 'Import an India Places extract with the server command after approving each source and field.',
        ];
        $result[] = [
            'key' => 'foursquare', 'name' => 'Foursquare Places', 'purpose' => 'Additional place discovery',
            'configured' => false, 'enabled' => false, 'message' => 'Direct CRM import is blocked until a Foursquare agreement expressly permits storage and reuse.',
        ];
        return response()->json(['data' => $result]);
    }

    public function update(Request $request, string $provider, GeoapifyEnvKey $env): JsonResponse
    {
        abort_unless(isset(self::PROVIDERS[$provider]), 404);
        $definition = self::PROVIDERS[$provider];
        $rules = [
            'enabled' => 'required|boolean',
            'daily_request_cap' => 'required|integer|min:1|max:10000',
            'monthly_request_cap' => 'required|integer|min:1|max:100000',
            'estimated_cost_per_request' => 'required|numeric|gt:0|max:9999',
            'api_key' => ['sometimes', 'required', 'string', 'regex:/^[A-Za-z0-9._-]{10,256}$/'],
        ];
        if ($provider === 'twilio') {
            $rules['account_sid'] = ['sometimes', 'required', 'string', 'regex:/^AC[a-f0-9]{32}$/i'];
            $rules['auth_token'] = ['sometimes', 'required', 'string', 'regex:/^[a-f0-9]{32}$/i'];
            unset($rules['api_key']);
        }
        $v = $request->validate($rules);
        try {
            if ($provider === 'twilio') {
                if (isset($v['account_sid'])) $env->put($v['account_sid'], 'TWILIO_ACCOUNT_SID');
                if (isset($v['auth_token'])) $env->put($v['auth_token'], 'TWILIO_AUTH_TOKEN');
            } elseif (isset($v['api_key'])) $env->put($v['api_key'], $definition['keys'][0]);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => ['code' => 'ENV_WRITE_FAILED', 'message' => $e->getMessage()]], 503);
        }
        if ($v['enabled'] && ! collect($definition['keys'])->every(fn (string $name) => filled($env->get($name)))) {
            return response()->json(['error' => ['code' => 'PROVIDER_KEY_REQUIRED', 'message' => 'Save the provider credentials before enabling this integration.']], 422);
        }
        $workspace = S::workspace($request);
        DB::transaction(function () use ($request, $provider, $definition, $v, $workspace): void {
            DB::table('workspaces')->where('id', $workspace)->lockForUpdate()->first();
            $key = ['workspace_id' => $workspace, 'provider_key' => $provider];
            DB::table('integration_accounts')->updateOrInsert($key, [
                'name' => $definition['name'], 'purpose' => $definition['purpose'],
                'status' => $v['enabled'] ? 'connected' : 'disabled',
                'unit_cost' => $v['estimated_cost_per_request'], 'updated_at' => now('UTC'),
            ]);
            $integrationId = DB::table('integration_accounts')->where($key)->value('id');
            DB::table('provider_limits')->updateOrInsert(['workspace_id' => $workspace, 'integration_id' => $integrationId], [
                'daily_request_cap' => $v['daily_request_cap'], 'monthly_request_cap' => $v['monthly_request_cap'],
                'pause_when_exceeded' => true,
            ]);
            AdminAudit::record($request, 'integration.'.$provider.'_configured', 'integration_account', $integrationId, [
                'enabled' => $v['enabled'], 'daily_request_cap' => $v['daily_request_cap'],
                'monthly_request_cap' => $v['monthly_request_cap'], 'estimated_cost_per_request' => $v['estimated_cost_per_request'],
            ]);
        });
        return $this->index($request, $env);
    }
}
