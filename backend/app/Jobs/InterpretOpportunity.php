<?php

namespace App\Jobs;

use App\Services\Discovery\DiscoveryGovernance;
use App\Services\Discovery\EvidenceInterpretation;
use App\Services\Discovery\CostReservations;
use App\Services\Discovery\AiOutputException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;
use InvalidArgumentException;

final class InterpretOpportunity implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 45;

    public function __construct(public int $interpretationId) { $this->onQueue('ai-interpretation'); }

    public function handle(EvidenceInterpretation $interpreter, DiscoveryGovernance $governance): void
    {
        $task = DB::table('ai_interpretations')->where('id', $this->interpretationId)->first();
        if (! $task || $task->status !== 'queued') return;
        DB::table('ai_interpretations')->where('id', $task->id)->update(['status' => 'running']);
        try {
            $evidence = DB::table('opportunity_findings as of')
                ->join('findings as f', 'f.id', '=', 'of.finding_id')
                ->join('audits as a', 'a.id', '=', 'f.audit_id')
                ->join('evidence as e', 'e.finding_id', '=', 'f.id')
                ->join('sources as s', 's.id', '=', 'e.source_id')
                ->where('of.workspace_id', $task->workspace_id)->where('of.opportunity_id', $task->opportunity_id)
                ->where('a.business_id', $task->business_id)->where('f.review_state', '!=', 'rejected')
                ->whereIn('a.status', ['complete', 'partial'])
                ->whereIn('e.observation_state', ['observed', 'not-found-in-check'])
                ->where('e.fresh_until', '>', now('UTC'))->whereNotNull('s.source_url')
                ->where(fn ($q) => $q->whereNull('s.retention_expires_at')->orWhere('s.retention_expires_at', '>', now('UTC')))
                ->orderByDesc('e.observed_at')->orderByDesc('e.id')->limit(12)
                ->get(['e.id', 'f.title', 'e.summary', 'e.observation_state', 'e.confidence', 'e.observed_at', 's.source_url', 's.provider'])->all();
            if (! $evidence) throw new InvalidArgumentException('No current, sourced evidence is available.');
            $selected = $interpreter->select($evidence, (int) $task->workspace_id, $task->model);
            DB::transaction(function () use ($task, $evidence, $selected, $interpreter, $governance) {
                $reservation = DB::table('cost_reservations')->where('workspace_id', $task->workspace_id)
                    ->where('kind', 'ai')->where('subject_type', 'interpretation')->where('subject_id', $task->id)->first();
                if (! $reservation) throw new \RuntimeException('AI cost reservation is missing.');
                $tokens = $selected['input_tokens'] + $selected['output_tokens'];
                $prices = ['ai_input_price_per_1000' => (float) ($task->input_price_per_1000 ?? config('services.discovery_cost.ai_input_price_per_1000')),
                    'ai_output_price_per_1000' => (float) ($task->output_price_per_1000 ?? config('services.discovery_cost.ai_output_price_per_1000'))];
                if ($tokens > 0) app(CostReservations::class)->finish($reservation->id, $tokens,
                    ($selected['input_tokens'] * $prices['ai_input_price_per_1000'] + $selected['output_tokens'] * $prices['ai_output_price_per_1000']) / 1000);
                $governance->assertEvidence($task->workspace_id, $task->business_id, $selected['evidence_ids'], $task->opportunity_id);
                $byId = [];
                foreach ($evidence as $row) $byId[(string) $row->id] = $row;
                $refs = [];
                foreach ($selected['evidence_ids'] as $id) {
                    $row = $byId[$id];
                    $refs[] = ['id' => $id, 'source_url' => $row->source_url, 'source' => $row->provider,
                        'observed_at' => \Carbon\CarbonImmutable::parse($row->observed_at, 'UTC')->toIso8601String(),
                        'observation_state' => $row->observation_state, 'confidence' => $row->confidence];
                }
                $opportunity = DB::table('opportunities')->where('workspace_id', $task->workspace_id)->where('id', $task->opportunity_id)->first();
                $history = DB::table('opportunity_score_history as h')->join('score_rule_versions as v', 'v.id', '=', 'h.score_rule_version_id')
                    ->where('h.workspace_id', $task->workspace_id)->where('h.opportunity_id', $task->opportunity_id)
                    ->orderByDesc('h.id')->first(['h.score', 'v.version']);
                DB::table('ai_interpretations')->where('id', $task->id)->update([
                    'status' => 'complete', 'evidence_ids' => json_encode($selected['evidence_ids'], JSON_THROW_ON_ERROR),
                    'evidence_refs' => json_encode($refs, JSON_THROW_ON_ERROR),
                    'next_action' => $selected['next_action'], 'explanation' => $interpreter->explanation($selected['evidence_ids'], $evidence),
                    'score_snapshot' => $history?->score ?? $opportunity?->score,
                    'score_rule_version' => $history ? (string) $history->version : null,
                    'input_tokens' => $selected['input_tokens'], 'output_tokens' => $selected['output_tokens'],
                    'completed_at' => now('UTC'),
                ]);
            });
        } catch (AiOutputException $e) {
            $this->markFailed($task->id, 'INVALID_AI_OUTPUT');
        } catch (InvalidArgumentException $e) {
            $this->markFailed($task->id, 'EVIDENCE_INVALID');
        } catch (Throwable $e) {
            $this->markFailed($task->id, 'INTERPRETATION_FAILED');
            report($e);
        }
    }

    private function markFailed(int $id, string $code): void
    {
            DB::table('ai_interpretations')->where('id', $id)->update([
                'status' => 'failed', 'error_code' => $code, 'evidence_ids' => json_encode([]),
                'evidence_refs' => json_encode([]), 'explanation' => null, 'next_action' => null,
                'completed_at' => now('UTC'),
            ]);
    }

    public function failed(?Throwable $exception): void
    {
        DB::table('ai_interpretations')->where('id', $this->interpretationId)->whereIn('status', ['queued', 'running'])
            ->update(['status' => 'failed', 'error_code' => 'INTERPRETATION_JOB_FAILED', 'completed_at' => now('UTC')]);
    }
}
