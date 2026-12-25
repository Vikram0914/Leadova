<?php

namespace App\Console\Commands;

use App\Services\Discovery\LeadQualification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class RefreshMobileLeads extends Command
{
    protected $signature = 'leadova:refresh-mobile-leads {--workspace= : Workspace ID}';
    protected $description = 'Reassess existing qualified leads under the verified-mobile requirement';

    public function handle(LeadQualification $qualification): int
    {
        $workspace = (int) $this->option('workspace');
        if ($workspace < 1 || ! DB::table('workspaces')->where('id', $workspace)->exists()) {
            $this->error('Provide an existing --workspace ID.');
            return self::FAILURE;
        }
        $count = 0;
        DB::table('businesses')->where('workspace_id', $workspace)
            ->whereIn('id', DB::table('lead_reviews')->where('workspace_id', $workspace)->where('status', 'qualified')->select('business_id'))
            ->select('id')->chunkById(100, function ($businesses) use ($qualification, $workspace, &$count): void {
                foreach ($businesses as $business) {
                    $qualification->refreshBusiness($workspace, $business->id);
                    $count++;
                }
            });
        $this->info("Reassessed {$count} businesses with previously qualified leads.");
        return self::SUCCESS;
    }
}
