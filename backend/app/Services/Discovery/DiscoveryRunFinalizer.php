<?php

namespace App\Services\Discovery;

use App\Services\Automation\AutomationEngine;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;

final class DiscoveryRunFinalizer
{
    public function finishIfReady(int $runId): void
    {
        $outcome = DB::transaction(function () use ($runId): ?array {
            $run = DB::table('discovery_runs')->where('id', $runId)->lockForUpdate()->first();
            if (! $run || ! $run->provider_finished_at || $run->status !== 'running') return null;
            $candidates = DB::table('discovery_candidates')->where('run_id', $runId)->where('workspace_id', $run->workspace_id);
            if ((clone $candidates)->whereIn('status', ['staged', 'processing'])->exists()) return null;
            $count = DB::table('discovery_run_results')->where('run_id', $runId)->count();
            $failed = (clone $candidates)->where('status', 'failed')->count();
            $policyFailures = (clone $candidates)->where('status', 'failed')->where('error_code', 'SOURCE_POLICY_REJECTED')->count();
            $skipped = (clone $candidates)->where('status', 'skipped')->count();
            $qualified = DB::table('discovery_run_results')->where('run_id', $runId)->where('is_qualified', true)->count();
            $status = ($failed || $run->error_code) ? ($count ? 'partial' : 'failed') : 'complete';
            $message = trim(implode(' ', array_filter([
                $run->error_message,
                $skipped ? "$skipped candidate(s) had no supported opportunity or could not be safely assessed." : null,
                $failed ? "$failed candidate assessment(s) failed." : null,
                $policyFailures ? "$policyFailures were rejected by the source storage policy." : null,
            ])));
            DB::table('discovery_runs')->where('id', $runId)->update([
                'status' => $status, 'result_count' => $count, 'qualified_count' => $qualified,
                'error_code' => $policyFailures ? 'SOURCE_POLICY_REJECTED' : ($failed ? 'CANDIDATE_ASSESSMENT_FAILED' : $run->error_code),
                'error_message' => $message ?: null, 'completed_at' => now('UTC'), 'progress_at' => now('UTC'),
            ]);
            $search = DB::table('discovery_searches')->where('id', $run->search_id)->first(['name', 'created_by']);
            return [$run, $search, $status];
        });
        if (! $outcome) return;
        [$run, $search, $status] = $outcome;
        if ($search?->created_by) Notifier::send($run->workspace_id, $search->created_by, 'run_results', 'discovery_'.$status,
            'Discovery '.$status, $search->name.' finished with status '.$status.'.', '/discovery/history?run='.$runId, 'discovery-outcome:'.$runId);
        app(AutomationEngine::class)->emit($run->workspace_id, $status === 'failed' ? 'discovery_run_failed' : 'discovery_run_complete',
            (string) $runId, ['message' => ($search?->name ?? 'Discovery').' finished with status '.$status.'.', 'path' => '/discovery/history?run='.$runId]);
    }
}
