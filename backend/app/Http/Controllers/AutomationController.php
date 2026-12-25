<?php

namespace App\Http\Controllers;

use App\Jobs\ExecuteAutomation;
use App\Services\Automation\AutomationEngine;
use App\Support\AdminAudit;
use App\Support\SalesApi as S;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AutomationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $v = $request->validate(['page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1|max:100']);
        return response()->json(S::page(DB::table('automation_rules')->where('workspace_id', S::workspace($request))->orderByDesc('id')->paginate($v['per_page'] ?? 20), fn ($r) => $this->item($r)));
    }

    public function show(Request $request, string $id): JsonResponse { return response()->json(['data' => $this->item(S::find($request, 'automation_rules', $id))]); }

    public function store(Request $request): JsonResponse
    {
        $v = $this->validated($request);
        $id = DB::transaction(function () use ($request, $v) {
            $id = DB::table('automation_rules')->insertGetId(['workspace_id' => S::workspace($request), 'name' => $v['name'], 'trigger_key' => $v['trigger_key'], 'action_key' => $v['action_key'], 'configuration' => json_encode($v['configuration'] ?? []), 'enabled' => $v['enabled'] ?? true, 'created_by' => $request->user()->id, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            AdminAudit::record($request, 'automation.created', 'automation_rule', $id, ['trigger' => $v['trigger_key']]);
            return $id;
        });
        return $this->show($request, (string) $id)->setStatusCode(201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $rule = S::find($request, 'automation_rules', $id);
        $v = $this->validated($request);
        DB::transaction(function () use ($request, $rule, $v) {
            DB::table('automation_rules')->where('id', $rule->id)->update(['name' => $v['name'], 'trigger_key' => $v['trigger_key'], 'action_key' => $v['action_key'], 'configuration' => json_encode($v['configuration'] ?? []), 'enabled' => $v['enabled'] ?? $rule->enabled, 'updated_at' => now('UTC')]);
            AdminAudit::record($request, 'automation.updated', 'automation_rule', $rule->id, ['fields' => array_keys($v)]);
        });
        return $this->show($request, $id);
    }

    public function enabled(Request $request, string $id): JsonResponse
    {
        $rule = S::find($request, 'automation_rules', $id);
        $v = $request->validate(['enabled' => 'required|boolean']);
        DB::transaction(function () use ($request, $rule, $v) {
            DB::table('automation_rules')->where('id', $rule->id)->update(['enabled' => $v['enabled'], 'updated_at' => now('UTC')]);
            AdminAudit::record($request, $v['enabled'] ? 'automation.enabled' : 'automation.paused', 'automation_rule', $rule->id);
        });
        return $this->show($request, $id);
    }

    public function executions(Request $request): JsonResponse
    {
        $v = $request->validate(['rule_id' => 'nullable|integer', 'status' => ['nullable', Rule::in(['queued','running','success','error'])], 'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1|max:100']);
        $q = DB::table('automation_executions')->where('workspace_id', S::workspace($request));
        foreach (['rule_id','status'] as $key) if (isset($v[$key])) $q->where($key, $v[$key]);
        return response()->json(S::page($q->orderByDesc('created_at')->orderByDesc('id')->paginate($v['per_page'] ?? 20), fn ($r) => ['id' => (string) $r->id, 'rule_id' => (string) $r->rule_id, 'status' => $r->status, 'attempts' => $r->attempts, 'result_detail' => $r->result_detail, 'error_message' => $r->error_message, 'created_at' => S::iso($r->created_at), 'completed_at' => S::iso($r->completed_at)]));
    }

    public function retry(Request $request, string $id): JsonResponse
    {
        $execution = S::find($request, 'automation_executions', $id);
        if ($execution->status !== 'error') return response()->json(['error' => ['code' => 'CONFLICT', 'message' => 'Only failed executions can be retried.']], 409);
        $rule = S::find($request, 'automation_rules', $execution->rule_id);
        if (! $rule->enabled) return response()->json(['error' => ['code' => 'RULE_PAUSED', 'message' => 'Enable the rule before retrying.']], 409);
        DB::transaction(function () use ($request, $execution) {
            DB::table('automation_executions')->where('id', $execution->id)->update(['status' => 'queued', 'error_message' => null, 'next_attempt_at' => null, 'completed_at' => null]);
            AdminAudit::record($request, 'automation.retry', 'automation_execution', $execution->id);
        });
        ExecuteAutomation::dispatch($execution->id);
        return response()->json(['data' => ['id' => (string) $execution->id, 'status' => 'queued']], 202);
    }

    private function validated(Request $request): array
    {
        return $request->validate(['name' => 'required|string|min:2|max:160', 'trigger_key' => ['required', Rule::in(AutomationEngine::TRIGGERS)], 'action_key' => ['required', Rule::in(AutomationEngine::ACTIONS)], 'configuration' => 'nullable|array', 'configuration.service' => ['nullable', Rule::in(S::SERVICES)], 'enabled' => 'sometimes|boolean']);
    }

    private function item(object $r): array { return ['id' => (string) $r->id, 'name' => $r->name, 'trigger_key' => $r->trigger_key, 'action_key' => $r->action_key, 'configuration' => json_decode($r->configuration ?? '{}', true), 'enabled' => (bool) $r->enabled, 'created_at' => S::iso($r->created_at), 'updated_at' => S::iso($r->updated_at)]; }
}
