<?php

namespace App\Services\Automation;

use App\Jobs\ExecuteAutomation;
use Illuminate\Support\Facades\DB;

final class AutomationEngine
{
    public const TRIGGERS = ['discovery_run_complete', 'discovery_run_failed', 'follow_up_overdue', 'opportunity_assigned'];
    public const ACTIONS = ['notify_admins'];

    public function emit(int $workspace, string $trigger, string $eventKey, array $payload): void
    {
        if (! in_array($trigger, self::TRIGGERS, true)) return;
        $rules = DB::table('automation_rules')->where('workspace_id', $workspace)->where('trigger_key', $trigger)->where('enabled', true)->get();
        foreach ($rules as $rule) {
            $config = json_decode($rule->configuration ?? '{}', true) ?: [];
            if (isset($config['service']) && ($payload['service'] ?? null) !== $config['service']) continue;
            $key = $trigger.':'.$eventKey;
            $inserted = DB::table('automation_executions')->insertOrIgnore(['workspace_id' => $workspace, 'rule_id' => $rule->id, 'event_key' => $key, 'event_payload' => json_encode($payload), 'status' => 'queued', 'created_at' => now('UTC')]);
            if (! $inserted) continue;
            $id = DB::table('automation_executions')->where('rule_id', $rule->id)->where('event_key', $key)->value('id');
            ExecuteAutomation::dispatch($id)->afterCommit();
        }
    }
}
