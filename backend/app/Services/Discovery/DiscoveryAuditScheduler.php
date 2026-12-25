<?php

namespace App\Services\Discovery;

use App\Jobs\RunAudit;
use Illuminate\Support\Facades\DB;

final class DiscoveryAuditScheduler
{
    public function queueForBusiness(int $workspaceId, int $businessId, bool $retryFailed = false, bool $force = false): void
    {
        $business = DB::table('businesses')->where('workspace_id', $workspaceId)->where('id', $businessId)->first(['website']);
        if (! $business) return;

        // All discovered businesses get a report. Without a recorded website-field
        // check, the audit reports uncertainty instead of inventing an opportunity.
        foreach ($business->website ? ['website', 'seo', 'google-ads', 'meta-ads'] : ['website', 'google-ads', 'meta-ads'] as $service) {
            $auditId = DB::transaction(function () use ($workspaceId, $businessId, $service, $retryFailed, $force): ?int {
                DB::table('businesses')->where('workspace_id', $workspaceId)->where('id', $businessId)->lockForUpdate()->first(['id']);
                $latest = DB::table('audits')->where('workspace_id', $workspaceId)->where('business_id', $businessId)->where('service', $service)->orderByDesc('id')->first(['status']);
                if ($latest && (($force && in_array($latest->status, ['queued', 'running'], true)) || (! $force && (! $retryFailed || $latest->status !== 'failed')))) return null;
                return DB::table('audits')->insertGetId([
                    'workspace_id' => $workspaceId, 'business_id' => $businessId, 'service' => $service,
                    'status' => 'queued', 'created_at' => now('UTC'),
                ]);
            });
            if ($auditId) RunAudit::dispatch($auditId, false)->afterCommit();
        }
        app(ProspectEnrichmentScheduler::class)->queueForBusiness($workspaceId, $businessId);
    }
}
