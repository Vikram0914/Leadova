<?php

namespace App\Console\Commands;

use App\Services\Discovery\DiscoveryAuditScheduler;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class QueueDiscoveryAudits extends Command
{
    protected $signature = 'leadova:queue-discovery-audits {--workspace= : Workspace ID} {--limit=100 : Maximum businesses to inspect} {--after-id=0 : Continue after this business ID} {--retry-failed : Queue a new attempt for services whose latest audit failed}';
    protected $description = 'Queue website, SEO, and evidence-limited marketing assessments for discovered businesses';

    public function handle(DiscoveryAuditScheduler $scheduler): int
    {
        $workspace = (int) $this->option('workspace');
        $limit = (int) $this->option('limit');
        $after = (int) $this->option('after-id');
        if ($workspace < 1 || $limit < 1 || $limit > 500 || $after < 0 || ! DB::table('workspaces')->where('id', $workspace)->exists()) {
            $this->error('Provide an existing --workspace ID, --limit from 1 to 500, and nonnegative --after-id.');
            return self::FAILURE;
        }
        $ids = DB::table('discovery_run_results as r')
            ->join('businesses as b', 'b.id', '=', 'r.business_id')
            ->where('r.workspace_id', $workspace)->where('b.workspace_id', $workspace)
            ->where('b.id', '>', $after)
            ->distinct()->orderBy('b.id')->limit($limit)->pluck('b.id');
        $before = DB::table('audits')->where('workspace_id', $workspace)->count();
        foreach ($ids as $id) $scheduler->queueForBusiness($workspace, (int) $id, (bool) $this->option('retry-failed'));
        $created = DB::table('audits')->where('workspace_id', $workspace)->count() - $before;
        $last = $ids->last() ?? $after;
        $this->info("Inspected {$ids->count()} discovered businesses; queued {$created} initial audits. Continue with --after-id={$last} if more remain.");
        return self::SUCCESS;
    }
}
