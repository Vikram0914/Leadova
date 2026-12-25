<?php

namespace App\Http\Controllers;

use App\Jobs\InterpretOpportunity;
use App\Services\Discovery\CostReservations;
use App\Services\Discovery\DiscoveryProviderException;
use App\Services\Discovery\GeminiSettings;
use App\Support\SalesApi as S;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\CarbonImmutable;

final class OpportunityInterpretationController extends Controller
{
    public function store(Request $request, string $id): JsonResponse
    {
        $opportunity = S::find($request, 'opportunities', $id);
        $workspace = S::workspace($request);
        $gemini = app(GeminiSettings::class)->resolve($workspace);
        $model = $gemini['model'];
        if (! $gemini['enabled'] || ! $gemini['configured']) {
            return response()->json(['error' => ['code' => 'AI_UNAVAILABLE', 'message' => 'Configure a Gemini key and model before requesting an interpretation.']], 409);
        }
        if ($gemini['daily_request_cap'] < 1) {
            return response()->json(['error' => ['code' => 'AI_LIMIT_UNCONFIGURED', 'message' => 'An administrator must set an interpretation daily limit.']], 409);
        }
        try {
        $result = DB::transaction(function () use ($request, $opportunity, $workspace, $model, $gemini) {
            DB::table('workspaces')->where('id', $workspace)->lockForUpdate()->first();
            $active = DB::table('ai_interpretations')->where('workspace_id', $workspace)
                ->where('opportunity_id', $opportunity->id)->whereIn('status', ['queued', 'running'])->exists();
            if ($active) return ['error' => 'INTERPRETATION_IN_PROGRESS'];
            $timezone = DB::table('workspaces')->where('id', $workspace)->value('timezone') ?: 'UTC';
            $dayStart = CarbonImmutable::now($timezone)->startOfDay()->utc();
            $monthStart = CarbonImmutable::now($timezone)->startOfMonth()->utc();
            $daily = DB::table('ai_interpretations')->where('workspace_id', $workspace)
                ->where('created_at', '>=', $dayStart)->count();
            if ($daily >= $gemini['daily_request_cap']) return ['error' => 'AI_DAILY_LIMIT'];
            $prices = config('services.discovery_cost');
            $prices['ai_input_price_per_1000'] = $gemini['input_price_per_1000'];
            $prices['ai_output_price_per_1000'] = $gemini['output_price_per_1000'];
            if ($prices['ai_input_price_per_1000'] <= 0 || $prices['ai_output_price_per_1000'] <= 0) return ['error' => 'AI_PRICE_UNCONFIGURED'];
            $attempts = DB::table('cost_reservations')->where('workspace_id', $workspace)->where('kind', 'ai')
                ->where('business_id', $opportunity->business_id)->where('created_at', '>=', $monthStart)->count();
            if ($attempts >= $prices['ai_attempts_per_business_month']) return ['error' => 'AI_BUSINESS_ATTEMPT_CAP'];
            $id = DB::table('ai_interpretations')->insertGetId([
                'workspace_id' => $workspace, 'business_id' => $opportunity->business_id,
                'opportunity_id' => $opportunity->id, 'requested_by' => $request->user()->id,
                'status' => 'queued', 'model' => $model, 'schema_version' => 'selection-v1',
                'input_price_per_1000' => $prices['ai_input_price_per_1000'],
                'output_price_per_1000' => $prices['ai_output_price_per_1000'], 'created_at' => now('UTC'),
            ]);
            $tokens = $prices['ai_tokens_per_request'];
            app(CostReservations::class)->reserve($workspace, 'ai', 'interpretation', $id, $opportunity->business_id,
                $tokens, $tokens * max($prices['ai_input_price_per_1000'], $prices['ai_output_price_per_1000']) / 1000,
                $prices['ai_tokens_per_day'], $prices['ai_tokens_per_month'], $prices['ai_tokens_per_business_month']);
            InterpretOpportunity::dispatch($id)->afterCommit();
            return ['id' => (string) $id, 'status' => 'queued'];
        });
        } catch (DiscoveryProviderException $e) {
            return response()->json(['error' => ['code' => $e->reason, 'message' => $e->getMessage()]], 409);
        }
        if (isset($result['error'])) return response()->json(['error' => ['code' => $result['error'], 'message' => 'An interpretation is already running or the daily limit was reached.']], 409);
        return response()->json(['data' => $result], 202);
    }

    public function index(Request $request, string $id): JsonResponse
    {
        $opportunity = S::find($request, 'opportunities', $id);
        $rows = DB::table('ai_interpretations')->where('workspace_id', S::workspace($request))
            ->where('opportunity_id', $opportunity->id)->orderByDesc('id')->limit(20)->get();
        return response()->json(['data' => $rows->map(fn ($row) => $this->item($row))]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $row = S::find($request, 'ai_interpretations', $id);
        return response()->json(['data' => $this->item($row)]);
    }

    private function item(object $row): array
    {
        $row = app(\App\Services\Discovery\InterpretationIntegrity::class)->current($row);
        return [
            'id' => (string) $row->id, 'opportunity_id' => (string) $row->opportunity_id,
            'status' => $row->status, 'model' => $row->model,
            'evidence_ids' => json_decode($row->evidence_ids ?? '[]', true),
            'evidence_refs' => json_decode($row->evidence_refs ?? '[]', true),
            'next_action' => $row->next_action, 'explanation' => $row->explanation,
            'score_snapshot' => $row->score_snapshot, 'score_rule_version' => $row->score_rule_version,
            'input_tokens' => $row->input_tokens, 'output_tokens' => $row->output_tokens,
            'error_code' => $row->error_code, 'created_at' => S::iso($row->created_at),
            'completed_at' => S::iso($row->completed_at),
        ];
    }
}
