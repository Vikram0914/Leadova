<?php

namespace App\Jobs;

use App\Services\Discovery\BrowserPageCollector;
use App\Services\Discovery\CostReservations;
use App\Services\Discovery\OfflineBrowserRunner;
use App\Services\Intelligence\SafeWebsiteFetcher;
use App\Services\Intelligence\WebsiteFetchException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class RunBrowserInspection implements ShouldQueue
{
    use Queueable;
    public int $tries = 2;
    public int $timeout = 90;
    public function __construct(public int $inspectionId) { $this->onQueue('browser'); }
    public function backoff(): array { return [30, 120]; }

    public function handle(BrowserPageCollector $collector, SafeWebsiteFetcher $fetcher, OfflineBrowserRunner $runner): void
    {
        $inspection = DB::table('browser_inspections')->where('id', $this->inspectionId)->first();
        if (! $inspection || in_array($inspection->status, ['complete', 'partial', 'failed'], true)) return;
        $business = DB::table('businesses')->where('workspace_id', $inspection->workspace_id)->where('id', $inspection->business_id)->first();
        if (! $business || ! $business->website) { $this->markFailed('NO_WEBSITE', 'No public business website is recorded.'); return; }
        if (! $runner->configured()) { $this->markFailed('BROWSER_UNAVAILABLE', 'The isolated browser is unavailable; inspection did not start.'); return; }
        DB::table('browser_inspections')->where('id', $inspection->id)->update(['status' => 'running', 'started_at' => $inspection->started_at ?? now('UTC')]);
        try {
            $collectionFailures = [];
            $pages = $collector->collect($business->website, $inspection->page_limit, $fetcher, $collectionFailures);
            $result = $runner->inspect($pages);
            DB::transaction(function () use ($inspection, $pages, $result, $collectionFailures) {
                $reservation = DB::table('cost_reservations')->where('workspace_id', $inspection->workspace_id)->where('kind', 'browser')
                    ->where('subject_type', 'inspection')->where('subject_id', $inspection->id)->first();
                if (! $reservation) throw new \RuntimeException('Browser cost reservation is missing.');
                app(CostReservations::class)->finish($reservation->id, count($pages), 0);
                DB::table('browser_page_observations')->where('inspection_id', $inspection->id)->delete();
                foreach ($result['pages'] as $index => $page) {
                    DB::table('browser_page_observations')->insert([
                        'inspection_id' => $inspection->id, 'url' => $page['url'],
                        'title' => mb_substr((string) ($page['title'] ?? ''), 0, 300),
                        'description' => mb_substr((string) ($page['description'] ?? ''), 0, 500),
                        'headings' => json_encode($page['headings'] ?? [], JSON_THROW_ON_ERROR),
                        'visible_text' => mb_substr((string) $page['text'], 0, 12000),
                        'links' => json_encode(array_slice($page['links'] ?? [], 0, 100), JSON_THROW_ON_ERROR),
                        'contact_forms' => min(65535, max(0, (int) ($page['contact_forms'] ?? 0))),
                        'viewport' => mb_substr((string) ($page['viewport'] ?? ''), 0, 300),
                        'retrieved_at' => $pages[$index]['retrieved_at'], 'created_at' => now('UTC'),
                    ]);
                }
                DB::table('browser_inspections')->where('id', $inspection->id)->update([
                    'status' => $collectionFailures ? 'partial' : 'complete', 'pages_inspected' => count($pages),
                    'blocked_requests' => min(65535, max(0, (int) ($result['blocked_requests'] ?? 0))),
                    'error_code' => $collectionFailures ? 'SECONDARY_PAGE_UNAVAILABLE' : null,
                    'error_message' => $collectionFailures ? count($collectionFailures).' secondary page(s) were skipped: '.implode(', ', array_unique($collectionFailures)) : null,
                    'completed_at' => now('UTC'),
                ]);
            });
        } catch (WebsiteFetchException $e) {
            $this->markFailed($e->reason, $e->getMessage());
        } catch (Throwable $e) {
            Log::warning('Browser inspection failed', ['inspection_id' => $inspection->id, 'exception_type' => $e::class]);
            if ($this->attempts() >= $this->tries) $this->markFailed('BROWSER_FAILED', 'Isolated browser inspection failed.');
            else throw $e;
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->markFailed('BROWSER_JOB_FAILED', 'Browser inspection failed after retries.');
    }

    private function markFailed(string $code, string $message): void
    {
        DB::table('browser_inspections')->where('id', $this->inspectionId)->update(['status' => 'failed', 'error_code' => mb_substr($code, 0, 80), 'error_message' => mb_substr($message, 0, 500), 'completed_at' => now('UTC')]);
    }
}
