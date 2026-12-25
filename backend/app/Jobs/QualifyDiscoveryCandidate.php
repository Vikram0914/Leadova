<?php

namespace App\Jobs;

use App\Services\Discovery\DiscoveryAuditScheduler;
use App\Services\Discovery\DiscoveryCandidateStager;
use App\Services\Discovery\DiscoveryManager;
use App\Services\Discovery\DiscoveryOpportunityGate;
use App\Services\Discovery\DiscoveryRunFinalizer;
use App\Services\Intelligence\AuditAnalyzer;
use App\Services\Intelligence\OpportunityScorer;
use App\Services\Intelligence\SafeWebsiteFetcher;
use App\Services\Intelligence\WebsiteFetchException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use InvalidArgumentException;
use Throwable;

final class QualifyDiscoveryCandidate implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;
    public int $timeout = 80;

    public function __construct(public int $candidateId) { $this->onQueue('audits'); }
    public function backoff(): array { return [15, 60]; }

    public function handle(DiscoveryOpportunityGate $gate, SafeWebsiteFetcher $fetcher, AuditAnalyzer $analyzer,
        DiscoveryManager $manager, OpportunityScorer $scorer, DiscoveryCandidateStager $stager, DiscoveryRunFinalizer $finalizer): void
    {
        Cache::lock('leadova:candidate:'.$this->candidateId, 85)->block(5, function () use ($gate, $fetcher, $analyzer, $manager, $scorer, $stager, $finalizer): void {
            $candidate = DB::table('discovery_candidates')->where('id', $this->candidateId)->first();
            if (! $candidate || ! in_array($candidate->status, ['staged', 'processing'], true)) return;
            $run = DB::table('discovery_runs')->where('id', $candidate->run_id)->first();
            if (! $run || ! in_array($run->status, ['running', 'queued'], true) || $candidate->retention_expires_at <= now('UTC')->toDateTimeString()) {
                $stager->skip($candidate->id, 'CANDIDATE_EXPIRED');
                DB::table('discovery_runs')->where('id', $candidate->run_id)->increment('processed_count', 1, ['progress_at' => now('UTC')]);
                $finalizer->finishIfReady($candidate->run_id);
                return;
            }
            DB::table('discovery_candidates')->where('id', $candidate->id)->update(['status' => 'processing', 'updated_at' => now('UTC')]);
            try {
                $item = json_decode($candidate->provider_payload ?? '', true, 512, JSON_THROW_ON_ERROR);
                if (! is_array($item) || $item['external_id'] !== $candidate->external_id) throw new RuntimeException('INVALID_CANDIDATE');
                $assessments = $gate->inspect($candidate->workspace_id, $item, $fetcher, $analyzer);
                if (! $assessments) {
                    $stager->skip($candidate->id, 'NO_SUPPORTED_OPPORTUNITY');
                } else {
                    $businessId = DB::transaction(function () use ($gate, $candidate, $item, $assessments, $manager, $scorer, $stager): int {
                        $id = $gate->promote($candidate->workspace_id, $candidate->run_id, $item, $assessments, $manager, $scorer);
                        $stager->finish($candidate->id, $id);
                        return $id;
                    });
                    try { app(DiscoveryAuditScheduler::class)->queueForBusiness($candidate->workspace_id, $businessId); }
                    catch (Throwable $e) { Log::warning('Supplemental audit could not be queued', ['candidate_id' => $candidate->id, 'exception_type' => $e::class]); }
                }
            } catch (WebsiteFetchException $e) {
                $stager->skip($candidate->id, 'WEBSITE_'.$e->reason);
            } catch (InvalidArgumentException $e) {
                $stager->fail($candidate->id, 'SOURCE_POLICY_REJECTED');
            } catch (RuntimeException $e) {
                if (in_array($e->getMessage(), ['NO_SUPPORTED_OPPORTUNITY', 'DUPLICATE_REVIEW_REQUIRED', 'INVALID_CANDIDATE'], true)) {
                    $stager->skip($candidate->id, $e->getMessage());
                } elseif ($e->getMessage() === 'SOURCE_POLICY_REJECTED') {
                    $stager->fail($candidate->id, 'SOURCE_POLICY_REJECTED');
                } else throw $e;
            }
            DB::table('discovery_runs')->where('id', $candidate->run_id)->increment('processed_count', 1, ['progress_at' => now('UTC')]);
            $finalizer->finishIfReady($candidate->run_id);
        });
    }

    public function failed(?Throwable $exception): void
    {
        $candidate = DB::table('discovery_candidates')->where('id', $this->candidateId)->first();
        if (! $candidate || ! in_array($candidate->status, ['staged', 'processing'], true)) return;
        DB::table('discovery_candidates')->where('id', $candidate->id)->update([
            'status' => 'failed', 'error_code' => 'ASSESSMENT_FAILED', 'provider_payload' => null, 'updated_at' => now('UTC'),
        ]);
        DB::table('discovery_runs')->where('id', $candidate->run_id)->increment('processed_count', 1, ['progress_at' => now('UTC')]);
        app(DiscoveryRunFinalizer::class)->finishIfReady($candidate->run_id);
    }
}
