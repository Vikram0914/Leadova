<?php

namespace App\Services\Discovery;

use App\Services\Intelligence\OpportunityScorer;
use Illuminate\Support\Facades\DB;

final class SourceRetention
{
    public function run(?int $workspaceId = null): array
    {
        $counts = ['sources' => 0, 'contacts' => 0, 'fields' => 0, 'candidates' => 0, 'browser_inspections' => 0, 'enrichments' => 0];
        $workspaces = DB::table('workspaces')->orderBy('id');
        if ($workspaceId !== null) $workspaces->where('id', $workspaceId);
        foreach ($workspaces->get(['id', 'retention_days']) as $workspace) {
            $w = (int) $workspace->id;
            $counts['candidates'] += DB::table('discovery_candidates')->where('workspace_id', $w)->where('retention_expires_at', '<=', now('UTC'))->delete();
            $counts['enrichments'] += DB::table('business_enrichments')->where('workspace_id', $w)->where('expires_at', '<=', now('UTC'))->delete();
            $counts['browser_inspections'] += DB::table('browser_inspections')->where('workspace_id', $w)
                ->whereIn('status', ['complete', 'partial', 'failed'])->where('created_at', '<=', now('UTC')->subDays(max(1, (int) $workspace->retention_days)))->delete();
            while ($source = DB::table('sources')->where('workspace_id', $w)->where('retention_expires_at', '<=', now('UTC'))->orderBy('id')->first()) {
                $result = $this->expireSource($source);
                foreach ($result as $key => $count) $counts[$key] += $count;
            }
            $orphanFields = DB::table('business_field_observations')->where('workspace_id', $w)->whereNull('source_id')
                ->where('retention_expires_at', '<=', now('UTC'))->pluck('id');
            if ($orphanFields->isNotEmpty()) $counts['fields'] += DB::table('business_field_observations')->whereIn('id', $orphanFields)->delete();
            $counts['contacts'] += DB::table('contacts')->where('workspace_id', $w)->whereNull('source_id')
                ->where('retention_expires_at', '<=', now('UTC'))->delete();
        }
        return $counts;
    }

    private function expireSource(object $source): array
    {
        $w = (int) $source->workspace_id;
        $affected = DB::transaction(function () use ($source, $w) {
            $observations = DB::table('business_field_observations')->where('workspace_id', $w)->where('source_id', $source->id)->get();
            $sourceObservationIds = $observations->pluck('id')->all();
            $businessIds = $observations->pluck('business_id')->merge(DB::table('contacts')->where('workspace_id', $w)->where('source_id', $source->id)->pluck('business_id'))
                ->merge(DB::table('business_sources')->where('workspace_id', $w)->where('source_id', $source->id)->pluck('business_id'))->unique()->values()->all();
            $evidenceIds = DB::table('evidence')->where('workspace_id', $w)->where('source_id', $source->id)->pluck('id')->all();
            $findingIds = $evidenceIds ? DB::table('evidence')->whereIn('id', $evidenceIds)->pluck('finding_id')->unique()->all() : [];
            $opportunityIds = $findingIds ? DB::table('opportunity_findings')->where('workspace_id', $w)->whereIn('finding_id', $findingIds)->pluck('opportunity_id')->unique()->all() : [];
            if ($evidenceIds) {
                DB::table('evidence')->whereIn('id', $evidenceIds)->update([
                    'source_id' => null, 'summary' => 'Source content expired and was removed.',
                    'observation_state' => 'unable-to-verify', 'confidence' => 'low',
                    'fresh_until' => now('UTC')->subSecond(), 'detail' => json_encode(['source_expired' => true]),
                ]);
                $singleSourceFindings = DB::table('findings as f')->whereIn('f.id', $findingIds)
                    ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('evidence as e')->whereColumn('e.finding_id', 'f.id')->whereNotIn('e.id', $evidenceIds))
                    ->pluck('f.id')->all();
                if ($singleSourceFindings) DB::table('findings')->whereIn('id', $singleSourceFindings)->update(['title' => 'Source evidence expired', 'recommendation' => null]);
                $auditIds = DB::table('findings')->whereIn('id', $findingIds)->pluck('audit_id')->unique()->all();
                if ($auditIds) DB::table('audits')->whereIn('id', $auditIds)->update(['summary' => 'Source evidence expired; rerun required.']);
            }
            $independent = DB::table('contacts')->where('workspace_id', $w)->where('source_id', $source->id)
                ->where('verified', true)->whereIn('verification_method', ['phone-call', 'email-response'])->get(['id']);
            if ($independent->isNotEmpty()) DB::table('contacts')->whereIn('id', $independent->pluck('id'))->update([
                'source_id' => null, 'retrieved_at' => now('UTC'), 'retention_expires_at' => null,
                'correction_state' => 'confirmed', 'updated_at' => now('UTC'),
            ]);
            $contactCount = DB::table('contacts')->where('workspace_id', $w)->where('source_id', $source->id)->delete();
            $fieldCount = DB::table('business_field_observations')->where('workspace_id', $w)->where('source_id', $source->id)->delete();
            if ($businessIds) {
                DB::table('ai_interpretations')->where('workspace_id', $w)->whereIn('business_id', $businessIds)
                    ->where('status', 'complete')->update(['status' => 'expired', 'explanation' => null,
                        'evidence_ids' => json_encode([]), 'evidence_refs' => json_encode([]), 'next_action' => null]);
            }
            foreach ($observations->groupBy('business_id') as $businessId => $fields) $this->reconcileBusiness($w, (int) $businessId, $fields->groupBy('field_name'), $sourceObservationIds);
            $sourceBusinessIds = DB::table('business_sources')->where('workspace_id', $w)->where('source_id', $source->id)->pluck('business_id')->all();
            DB::table('business_sources')->where('workspace_id', $w)->where('source_id', $source->id)->delete();
            DB::table('sources')->where('id', $source->id)->delete();
            foreach ($sourceBusinessIds as $businessId) {
                $remaining = DB::table('business_sources')->where('workspace_id', $w)->where('business_id', $businessId)->exists();
                $manual = DB::table('business_field_observations')->where('workspace_id', $w)->where('business_id', $businessId)->whereNull('source_id')->exists();
                if ($remaining || $manual) continue;
                DB::table('businesses')->where('workspace_id', $w)->where('id', $businessId)->update([
                    'name' => 'Source record expired #'.$businessId, 'industry' => 'Unknown', 'area' => 'Unknown',
                    'city' => 'Unknown', 'state' => 'Unknown', 'country' => 'Unknown', 'pin' => null,
                    'website' => null, 'full_address' => null, 'website_condition' => 'unverified', 'canonical_key' => null,
                    'data_state' => 'expired', 'updated_at' => now('UTC'),
                ]);
                DB::table('outreach_drafts')->where('workspace_id', $w)->where('business_id', $businessId)
                    ->update(['subject' => null, 'body' => 'Source data expired; draft removed.', 'approval_status' => 'rejected', 'approved_by' => null, 'approved_at' => null, 'updated_at' => now('UTC')]);
            }
            if ($source->external_reference && in_array($source->provider, ['geoapify', 'overture', 'operator-licensed'], true)) {
                $stillCurrent = DB::table('sources')->where('workspace_id', $w)->where('provider', $source->provider)
                    ->where('external_reference', $source->external_reference)->where('retention_expires_at', '>', now('UTC'))->exists();
                if (! $stillCurrent) DB::table('business_aliases')->where('workspace_id', $w)->where('provider_key', $source->provider)
                    ->where('external_id', $source->external_reference)->delete();
            }
            if ($businessIds) DB::table('business_merge_reviews')->where('workspace_id', $w)
                ->where(fn ($q) => $q->whereIn('candidate_business_id', $businessIds)->orWhereIn('existing_business_id', $businessIds))
                ->update(['match_evidence' => json_encode(['source_expired' => true])]);
            return ['business_ids' => $businessIds, 'opportunity_ids' => $opportunityIds,
                'counts' => ['sources' => 1, 'contacts' => $contactCount, 'fields' => $fieldCount, 'candidates' => 0, 'browser_inspections' => 0, 'enrichments' => 0]];
        });
        foreach ($affected['opportunity_ids'] as $opportunityId) app(OpportunityScorer::class)->score($w, (int) $opportunityId);
        foreach ($affected['business_ids'] as $businessId) {
            app(LeadQualification::class)->refreshBusiness($w, (int) $businessId);
            app(LeadQualification::class)->queueForBusiness($w, (int) $businessId);
        }
        return $affected['counts'];
    }

    private function reconcileBusiness(int $workspace, int $businessId, $fields, array $expiredObservationIds): void
    {
        $business = DB::table('businesses')->where('workspace_id', $workspace)->where('id', $businessId)->lockForUpdate()->first();
        if (! $business) return;
        $changes = [];
        foreach ($fields as $field => $expired) {
            if (! in_array($field, ['name','industry','area','city','state','country','pin','website','full_address'], true)) continue;
            $latestExpired = $expired->sortByDesc('id')->first();
            $active = DB::table('business_field_observations')->where('workspace_id', $workspace)->where('business_id', $businessId)
                ->where('field_name', $field)->where(fn ($q) => $q->whereNull('retention_expires_at')->orWhere('retention_expires_at', '>', now('UTC')))
                ->whereNotIn('id', $expiredObservationIds)
                ->orderByDesc('retrieved_at')->orderByDesc('id')->first();
            if ($active) { $changes[$field] = $active->field_value; continue; }
            if (($business->$field ?? null) !== $latestExpired->field_value) continue;
            $changes[$field] = match ($field) {
                'name' => 'Source record expired #'.$businessId,
                'industry', 'area', 'city', 'state', 'country' => 'Unknown',
                default => null,
            };
        }
        if (! $changes) return;
        $changes['canonical_key'] = null;
        if (array_key_exists('website', $changes)) $changes['website_condition'] = 'unverified';
        if (($changes['name'] ?? '') === 'Source record expired #'.$businessId) {
            $changes['data_state'] = 'expired';
            DB::table('outreach_drafts')->where('workspace_id', $workspace)->where('business_id', $businessId)
                ->update(['subject' => null, 'body' => 'Source data expired; draft removed.', 'approval_status' => 'rejected', 'approved_by' => null, 'approved_at' => null, 'updated_at' => now('UTC')]);
        }
        $changes['updated_at'] = now('UTC');
        DB::table('businesses')->where('id', $businessId)->update($changes);
    }
}
