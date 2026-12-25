<?php

namespace App\Console\Commands;

use App\Services\Discovery\LeadQualification;
use App\Services\Intelligence\OpportunityScorer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class RefreshNeedScores extends Command
{
    protected $signature = 'leadova:refresh-need-scores {--workspace= : Workspace ID} {--limit=500 : Maximum opportunities} {--after-id=0 : Continue after this opportunity ID}';
    protected $description = 'Recalculate evidence-backed opportunity priorities under the active scoring rule';

    public function handle(OpportunityScorer $scorer, LeadQualification $qualification): int
    {
        $workspace = (int) $this->option('workspace');
        $limit = (int) $this->option('limit');
        $after = (int) $this->option('after-id');
        if ($workspace < 1 || $limit < 1 || $limit > 1000 || $after < 0 || ! DB::table('workspaces')->where('id', $workspace)->exists()) {
            $this->error('Provide an existing --workspace, --limit from 1 to 1000, and nonnegative --after-id.');
            return self::FAILURE;
        }
        $scorer->activeRule($workspace);
        $rows = DB::table('opportunities')->where('workspace_id', $workspace)->where('id', '>', $after)
            ->orderBy('id')->limit($limit)->get(['id', 'business_id']);
        $businesses = [];
        foreach ($rows as $row) {
            $scorer->score($workspace, (int) $row->id);
            $businesses[$row->business_id] = true;
        }
        foreach (array_keys($businesses) as $businessId) {
            $qualification->refreshBusiness($workspace, (int) $businessId);
            $qualification->queueForBusiness($workspace, (int) $businessId);
        }
        $last = $rows->last()?->id ?? $after;
        $this->info("Recalculated {$rows->count()} opportunities. Continue with --after-id={$last} if more remain.");
        return self::SUCCESS;
    }
}
