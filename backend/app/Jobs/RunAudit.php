<?php

namespace App\Jobs;

use App\Services\Intelligence\AuditAnalyzer;
use App\Services\Intelligence\AuditEngine;
use App\Services\Intelligence\OpportunityScorer;
use App\Services\Intelligence\SafeWebsiteFetcher;
use App\Services\Intelligence\PageSpeedProvider;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class RunAudit implements ShouldQueue
{
    use Queueable;
    public int $tries = 2;
    public int $timeout = 90;
    public function __construct(public int $auditId, public bool $includePageSpeed = true) { $this->onQueue('audits'); }
    public function backoff(): array { return [30, 120]; }

    public function handle(AuditEngine $engine, SafeWebsiteFetcher $fetcher, AuditAnalyzer $analyzer, OpportunityScorer $scorer, PageSpeedProvider $pageSpeed): void
    {
        $audit = DB::table('audits')->where('id', $this->auditId)->first();
        if (! $audit || in_array($audit->status, ['complete','partial','failed'])) return;
        try { $engine->run($this->auditId, $fetcher, $analyzer, $scorer, $pageSpeed, $this->includePageSpeed); }
        catch (Throwable $e) { report($e); if ($this->attempts() >= $this->tries) $this->failed($e); else throw $e; }
    }

    public function failed(?Throwable $exception): void
    {
        DB::table('audits')->where('id', $this->auditId)->update(['status' => 'failed', 'error_code' => 'AUDIT_JOB_FAILED', 'error_message' => 'Audit failed after retries.', 'completed_at' => now('UTC')]);
    }
}
