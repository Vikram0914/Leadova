<?php

namespace App\Services\Discovery;

use App\Services\Intelligence\OpportunityScorer;
use Illuminate\Support\Facades\DB;

final class LeadQualification
{
    public const VERSION = 'lead-v2-mobile';

    public function assess(int $workspace, object $opportunity): array
    {
        $business = DB::table('businesses')->where('workspace_id', $workspace)->where('id', $opportunity->business_id)->first();
        $duplicate = DB::table('business_merge_reviews')->where('workspace_id', $workspace)->where('candidate_business_id', $opportunity->business_id)->whereIn('status', ['pending','merged'])->exists();
        $contactability = app(Contactability::class);
        $contacts = $contactability->verifiedContacts($workspace, $opportunity->business_id, 'phone');
        $contact = count($contacts) ? $contacts[0] : null;
        $finding = DB::table('opportunity_findings as of')
            ->join('findings as f', 'f.id', '=', 'of.finding_id')
            ->join('evidence as e', 'e.finding_id', '=', 'f.id')
            ->join('audits as a', 'a.id', '=', 'f.audit_id')
            ->join('sources as s', 's.id', '=', 'e.source_id')
            ->where('of.workspace_id', $workspace)->where('of.opportunity_id', $opportunity->id)
            ->whereIn('f.finding_key', array_keys(OpportunityScorer::DEFAULT_WEIGHTS))
            ->when(filled($business?->website), fn ($q) => $q->where('f.finding_key', '!=', 'website_not_listed'))
            ->where('f.review_state', '!=', 'rejected')
            ->whereIn('e.observation_state', ['observed','not-found-in-check'])
            ->whereIn('e.confidence', ['high','medium'])
            ->where('e.fresh_until', '>', now('UTC'))
            ->where(function ($q) { $q->whereNull('s.retention_expires_at')->orWhere('s.retention_expires_at', '>', now('UTC')); })
            ->whereIn('a.status', ['complete','partial'])
            ->orderByDesc('e.observed_at')->first(['f.id']);
        $criteria = [
            'identified_business' => $business && $business->name && $business->city && $business->state && $business->country === 'India',
            'no_duplicate_review' => ! $duplicate,
            'verified_mobile' => (bool) $contact,
            'evidence_backed_gap' => (bool) $finding && $opportunity->analyzed_at !== null && $opportunity->score > 0 && $opportunity->review_state !== 'rejected',
            'not_suppressed' => ! DB::table('suppression_records')->where('workspace_id', $workspace)->where('business_id', $opportunity->business_id)->exists(),
        ];
        return ['eligible' => ! in_array(false, $criteria, true), 'criteria' => $criteria, 'contact_id' => $contact?->id, 'contactability' => $contactability->score($workspace, $opportunity->business_id), 'finding_id' => $finding?->id, 'rule_version' => self::VERSION];
    }

    public function syncRunCounts(int $workspace, int $businessId): void
    {
        $qualified = DB::table('lead_reviews')->where('workspace_id', $workspace)->where('business_id', $businessId)->where('status', 'qualified')->exists();
        $runs = DB::table('discovery_run_results')->where('workspace_id', $workspace)->where('business_id', $businessId)->pluck('run_id');
        DB::table('discovery_run_results')->where('workspace_id', $workspace)->where('business_id', $businessId)->update(['is_qualified' => $qualified]);
        foreach ($runs as $runId) {
            $count = DB::table('discovery_run_results')->where('workspace_id', $workspace)->where('run_id', $runId)->where('is_qualified', true)->count();
            DB::table('discovery_runs')->where('workspace_id', $workspace)->where('id', $runId)->update(['qualified_count' => $count]);
        }
    }

    public function refreshBusiness(int $workspace, int $businessId): void
    {
        $reviews = DB::table('lead_reviews')->where('workspace_id', $workspace)->where('business_id', $businessId)->where('status', 'qualified')->get();
        foreach ($reviews as $review) {
            $opportunity = DB::table('opportunities')->where('workspace_id', $workspace)->where('id', $review->opportunity_id)->first();
            if (! $opportunity) continue;
            $result = $this->assess($workspace, $opportunity);
            DB::table('lead_reviews')->where('id', $review->id)->update([
                'status' => $result['eligible'] ? 'qualified' : 'blocked',
                'contact_id' => $result['contact_id'], 'finding_id' => $result['finding_id'],
                'criteria' => json_encode($result['criteria']), 'rule_version' => self::VERSION, 'updated_at' => now('UTC'),
            ]);
            if (! $result['eligible'] && $opportunity->status === 'qualified') {
                DB::table('opportunities')->where('id', $opportunity->id)->update(['status' => 'new', 'updated_at' => now('UTC')]);
                DB::table('activities')->insert([
                    'workspace_id' => $workspace, 'business_id' => $businessId, 'opportunity_id' => $opportunity->id,
                    'user_id' => null, 'kind' => 'system', 'summary' => 'Qualification no longer meets current criteria',
                    'metadata' => json_encode(['rule_version' => self::VERSION]), 'created_at' => now('UTC'),
                ]);
            }
        }
        $this->syncRunCounts($workspace, $businessId);
    }

    public function queueForBusiness(int $workspace, int $businessId): void
    {
        foreach (DB::table('opportunities')->where('workspace_id', $workspace)->where('business_id', $businessId)->get() as $opportunity) {
            $existing = DB::table('lead_reviews')->where('workspace_id', $workspace)->where('opportunity_id', $opportunity->id)->first();
            if ($existing && in_array($existing->status, ['qualified','rejected'], true)) continue;
            $result = $this->assess($workspace, $opportunity);
            if (! $result['eligible'] && ! $existing) continue;
            $values = [
                'status' => $result['eligible'] ? 'pending' : 'blocked',
                'contact_id' => $result['contact_id'], 'finding_id' => $result['finding_id'],
                'criteria' => json_encode($result['criteria']), 'rule_version' => self::VERSION,
                'updated_at' => now('UTC'),
            ];
            if ($existing) DB::table('lead_reviews')->where('id', $existing->id)->update($values);
            else DB::table('lead_reviews')->insert($values + [
                'workspace_id' => $workspace, 'business_id' => $businessId, 'opportunity_id' => $opportunity->id,
                'created_at' => now('UTC'),
            ]);
        }
    }
}
