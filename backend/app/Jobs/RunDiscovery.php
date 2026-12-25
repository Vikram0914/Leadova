<?php

namespace App\Jobs;

use App\Services\Discovery\DiscoveryManager;
use App\Services\Discovery\DiscoveryProviderException;
use App\Services\Discovery\SearchProviderRegistry;
use App\Services\Discovery\DiscoveryCandidateStager;
use App\Services\Discovery\Contactability;
use App\Services\Discovery\GeoapifyProvider;
use App\Services\Discovery\DiscoveryRunFinalizer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use App\Support\Notifier;
use App\Services\Automation\AutomationEngine;
use Throwable;
use InvalidArgumentException;

class RunDiscovery implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 90;

    public function __construct(public int $runId) {}
    public function backoff(): array { return [30, 120, 300]; }

    public function handle(DiscoveryManager $manager, SearchProviderRegistry $providers, DiscoveryCandidateStager $stager): void
    {
        $run = DB::table('discovery_runs')->where('id', $this->runId)->first();
        if (! $run || in_array($run->status, ['complete','partial','failed','budget_blocked'])) return;
        $search = DB::table('discovery_searches')->where('id', $run->search_id)->first();
        if (! $search) return;
        $attemptId = DB::table('job_attempts')->insertGetId(['workspace_id' => $run->workspace_id, 'job_type' => 'discovery', 'subject_type' => 'discovery_run', 'subject_id' => $run->id, 'attempt' => $this->attempts(), 'status' => 'started', 'started_at' => now('UTC')]);
        DB::table('discovery_runs')->where('id', $run->id)->update(['status' => 'running', 'started_at' => $run->started_at ?? now('UTC'), 'progress_at' => now('UTC')]);
        try {
            $provider = $providers->get($search->provider_key);
            $integration = $manager->integration($run->workspace_id);
            if (! $manager->available($run->workspace_id)) throw new DiscoveryProviderException('PROVIDER_NOT_CONFIGURED', 'Geoapify is not configured or enabled.', false);
            if (! app(\App\Services\Discovery\DiscoveryGovernance::class)->hasActiveApproval($run->workspace_id, 'geoapify', 'www.openstreetmap.org', 'OpenStreetMap ODbL 1.0; Geoapify Places', ['name','industry','area','city','state','country'])) {
                throw new DiscoveryProviderException('STORAGE_APPROVAL_REQUIRED', 'Geoapify source fields and terms need current admin approval.', false);
            }
            $limit = GeoapifyProvider::scanLimit((int) $search->result_limit);
            $search->provider_offset = $manager->providerOffset($search, $run->id);
            $businessCap = (int) config('services.discovery_cost.discovery_businesses_per_run');
            $spendCap = (float) config('services.discovery_cost.discovery_spend_per_run');
            if ($businessCap < 1 || $limit > $businessCap || $spendCap <= 0
                || (1 + (int) ceil($limit / 20)) * (float) $integration->unit_cost > $spendCap) {
                throw new DiscoveryProviderException('RUN_COST_CAP', 'This search exceeds the configured per-run business or spend ceiling.', false);
            }
            $logIds = $manager->reserveBudget($run->workspace_id, $integration->id, $run->id, 1 + (int) ceil($limit / 20));
            $batch = Cache::lock('leadova:geoapify:requests', 45)->block(30, function () use ($provider, $search, $logIds) {
                try { return $provider->search($search, function (string $kind, $response, int $latency) use ($logIds) {
                    DB::table('provider_request_logs')->where('id', $logIds[$kind])->update(['provider_request_id' => $response->header('x-request-id'), 'http_status' => $response->status(), 'latency_ms' => $latency, 'billing_status' => $response->successful() ? 'completed' : 'failed']);
                }); }
                finally { usleep(500000); }
            });
            $manager->finalizeUsage($run->workspace_id, $integration->id, $run->id, $logIds, $batch);
            DB::table('discovery_runs')->where('id', $run->id)->update(['provider_count' => $batch['provider_count'], 'progress_at' => now('UTC')]);
            $errors = 0;
            $staged = 0;
            $policyErrors = 0;
            $missingProvenance = 0;
            $phoneSkipped = 0;
            foreach (array_slice($batch['items'], 0, $businessCap) as $item) {
                if (! app(Contactability::class)->validPhone((string) ($item['phone'] ?? ''))) {
                    $phoneSkipped++;
                    DB::table('discovery_runs')->where('id', $run->id)->increment('processed_count', 1, ['progress_at' => now('UTC')]);
                    continue;
                }
                if (DB::table('business_aliases')->where('workspace_id', $run->workspace_id)
                    ->where('provider_key', $search->provider_key)->where('external_id', $item['external_id'])->exists()) {
                    DB::table('discovery_runs')->where('id', $run->id)->increment('processed_count', 1, ['progress_at' => now('UTC')]);
                    continue;
                }
                $candidateId = null;
                try {
                    $candidateId = $stager->stage($run->workspace_id, $run->id, $search->provider_key, $item);
                    QualifyDiscoveryCandidate::dispatch($candidateId)->afterCommit();
                    $staged++;
                }
                catch (InvalidArgumentException $e) {
                    if ($candidateId) DB::table('discovery_candidates')->where('id', $candidateId)->delete();
                    if (empty($item['source_url'])) $missingProvenance++;
                    Log::warning('Discovery candidate rejected by source policy', ['run_id' => $run->id, 'reason' => $e->getMessage()]);
                    $errors++; $policyErrors++;
                }
                catch (Throwable $e) {
                    if ($candidateId) $stager->finish($candidateId, null, 'STAGING_FAILED');
                    Log::warning('Discovery staging failed', ['exception_type' => $e::class, 'run_id' => $run->id]); $errors++;
                }
                if (! $candidateId) DB::table('discovery_runs')->where('id', $run->id)->increment('processed_count', 1, ['progress_at' => now('UTC')]);
            }
            $truncated = count($batch['items']) > $businessCap;
            $errorCode = $policyErrors ? 'SOURCE_POLICY_REJECTED' : ($truncated ? 'RUN_BUSINESS_CAP' : ($errors ? 'STAGING_PARTIAL' : null));
            $errorMessage = $policyErrors ? "$policyErrors result(s) were rejected by the source storage policy; $missingProvenance lacked an approved OpenStreetMap source URL; $errors total staging error(s)." : ($truncated ? 'Provider returned more businesses than the per-run ceiling; excess results were skipped.' : ($errors ? "$errors result(s) could not be staged." : null));
            if ($phoneSkipped) $errorMessage = trim(($errorMessage ? $errorMessage.' ' : '')."$phoneSkipped provider result(s) had no valid phone number and were excluded.");
            if ($staged === 0 && ! $errorMessage) $errorMessage = $batch['provider_count'] === 0
                ? 'No matching places were returned for this location and category.'
                : 'No new businesses with a valid phone number were available in this provider batch. '.($batch['without_phone_count'] ?? 0).' lacked a valid phone; '.($batch['already_known_count'] ?? 0).' were already known.';
            DB::table('discovery_runs')->where('id', $run->id)->update(['status' => 'running', 'error_code' => $errorCode,
                'error_message' => $errorMessage, 'provider_finished_at' => now('UTC'), 'progress_at' => now('UTC')]);
            DB::table('job_attempts')->where('id', $attemptId)->update(['status' => 'success', 'finished_at' => now('UTC')]);
            app(DiscoveryRunFinalizer::class)->finishIfReady($run->id);
        } catch (InvalidArgumentException $e) {
            DB::table('job_attempts')->where('id', $attemptId)->update(['status' => 'failed', 'error_message' => 'Search provider is not approved.', 'finished_at' => now('UTC')]);
            $this->markFailed($run->id, 'PROVIDER_NOT_APPROVED', 'The selected provider is not approved for durable discovery.');
        } catch (DiscoveryProviderException $e) {
            DB::table('job_attempts')->where('id', $attemptId)->update(['status' => 'failed', 'error_message' => $e->getMessage(), 'finished_at' => now('UTC')]);
            if ($e->retryable && $this->attempts() < $this->tries) {
                DB::table('discovery_runs')->where('id', $run->id)->update(['status' => 'queued', 'error_code' => $e->reason, 'error_message' => $e->getMessage(), 'progress_at' => now('UTC')]);
                throw $e;
            }
            if (in_array($e->reason, ['BUDGET_NOT_CONFIGURED','BUDGET_EXHAUSTED','PROVIDER_DAILY_CAP','RUN_COST_CAP','WORKSPACE_BUDGET_EXHAUSTED'], true)) {
                $this->markBudgetBlocked($run->id, $e->reason, $e->getMessage());
            } else $this->markFailed($run->id, $e->reason, $e->getMessage());
        } catch (Throwable $e) {
            DB::table('job_attempts')->where('id', $attemptId)->update(['status' => 'failed', 'error_message' => 'Unexpected discovery error.', 'finished_at' => now('UTC')]);
            Log::warning('Discovery provider failed', ['exception_type' => $e::class, 'run_id' => $run->id]);
            if ($this->attempts() < $this->tries) throw $e;
            $this->markFailed($run->id, 'INTERNAL_ERROR', 'Discovery failed after retries.');
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->markFailed($this->runId, 'JOB_FAILED', 'Discovery failed after retries.');
    }

    private function markFailed(int $id, string $code, string $message): void
    {
        DB::table('discovery_runs')->where('id', $id)->update(['status' => 'failed', 'error_code' => $code, 'error_message' => $message, 'completed_at' => now('UTC'), 'progress_at' => now('UTC')]);
        $this->notifyOutcome($id, 'failed');
    }

    private function markBudgetBlocked(int $id, string $code, string $message): void
    {
        DB::table('discovery_runs')->where('id', $id)->update(['status' => 'budget_blocked', 'error_code' => $code,
            'error_message' => $message, 'completed_at' => now('UTC'), 'progress_at' => now('UTC')]);
        $this->notifyOutcome($id, 'budget_blocked');
    }

    private function notifyOutcome(int $id, string $status): void
    {
        $run = DB::table('discovery_runs')->where('id', $id)->first();
        $search = $run ? DB::table('discovery_searches')->where('id', $run->search_id)->first() : null;
        if (! $run || ! $search) return;
        $path = '/discovery/history?run='.$id;
        if ($search->created_by) Notifier::send($run->workspace_id, $search->created_by, 'run_results', 'discovery_'.$status, 'Discovery '.$status, $search->name.' finished with status '.$status.'.', $path, 'discovery-outcome:'.$id);
        app(AutomationEngine::class)->emit($run->workspace_id, in_array($status, ['failed', 'budget_blocked'], true) ? 'discovery_run_failed' : 'discovery_run_complete', (string) $id, ['message' => $search->name.' finished with status '.$status.'.', 'path' => $path]);
    }
}
