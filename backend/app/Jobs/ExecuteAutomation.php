<?php

namespace App\Jobs;

use App\Support\Notifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class ExecuteAutomation implements ShouldQueue
{
    use Queueable;
    public int $tries = 3;
    public function __construct(public int $executionId) {}
    public function backoff(): array { return [30, 120, 300]; }

    public function handle(): void
    {
        $execution = DB::table('automation_executions')->where('id', $this->executionId)->first();
        if (! $execution || $execution->status === 'success') return;
        $rule = DB::table('automation_rules')->where('id', $execution->rule_id)->first();
        if (! $rule || ! $rule->enabled) {
            DB::table('automation_executions')->where('id', $this->executionId)->update(['status' => 'error', 'error_message' => 'Rule was paused or removed.', 'completed_at' => now('UTC')]);
            return;
        }
        DB::table('automation_executions')->where('id', $this->executionId)->update(['status' => 'running', 'attempts' => $this->attempts(), 'started_at' => now('UTC')]);
        try {
            $payload = json_decode($execution->event_payload ?? '{}', true) ?: [];
            if ($rule->action_key !== 'notify_admins') throw new \RuntimeException('Unsupported automation action.');
            Notifier::admins($execution->workspace_id, 'automation', $rule->name, $payload['message'] ?? $rule->name, $payload['path'] ?? '/automation', 'automation:'.$execution->id);
            DB::table('automation_executions')->where('id', $this->executionId)->update(['status' => 'success', 'result_detail' => 'Admin notification queued.', 'error_message' => null, 'completed_at' => now('UTC')]);
        } catch (Throwable $e) {
            DB::table('automation_executions')->where('id', $this->executionId)->update(['status' => 'error', 'error_message' => 'Automation action failed.', 'next_attempt_at' => now('UTC')->addSeconds($this->backoff()[min($this->attempts() - 1, 2)]), 'completed_at' => now('UTC')]);
            report($e);
            if ($this->attempts() < $this->tries) throw $e;
        }
    }
}
