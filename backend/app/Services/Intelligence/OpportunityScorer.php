<?php

namespace App\Services\Intelligence;

use App\Support\SalesApi as S;
use Illuminate\Support\Facades\DB;

final class OpportunityScorer
{
    public const DEFAULT_WEIGHTS = [
        'website_not_listed' => 75, 'https_missing' => 12, 'viewport_missing' => 5,
        'title_missing' => 12, 'description_missing' => 5, 'h1_missing' => 5,
        'noindex_observed' => 25,
    ];

    private const LEGACY_WEIGHTS = [
        'https_missing' => 25, 'viewport_missing' => 20, 'title_missing' => 25,
        'description_missing' => 15, 'h1_missing' => 15, 'noindex_observed' => 35,
    ];

    public function activeRule(int $workspace): object
    {
        $rule = DB::table('score_rule_versions')->where('workspace_id', $workspace)->where('active', true)->orderByDesc('version')->first();
        if ($rule && json_decode($rule->weights, true) !== self::LEGACY_WEIGHTS) return $rule;
        if ($rule) return DB::transaction(function () use ($workspace) {
            DB::table('workspaces')->where('id', $workspace)->lockForUpdate()->first(['id']);
            $current = DB::table('score_rule_versions')->where('workspace_id', $workspace)->where('active', true)->orderByDesc('version')->first();
            if (! $current || json_decode($current->weights, true) !== self::LEGACY_WEIGHTS) return $current;
            DB::table('score_rule_versions')->where('id', $current->id)->update(['active' => false, 'updated_at' => now('UTC')]);
            $version = 1 + (int) DB::table('score_rule_versions')->where('workspace_id', $workspace)->max('version');
            $id = DB::table('score_rule_versions')->insertGetId(['workspace_id' => $workspace, 'version' => $version, 'weights' => json_encode(self::DEFAULT_WEIGHTS), 'active' => true, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            return DB::table('score_rule_versions')->find($id);
        });
        $id = DB::table('score_rule_versions')->insertGetId(['workspace_id' => $workspace, 'version' => 1, 'weights' => json_encode(self::DEFAULT_WEIGHTS), 'active' => true, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        return DB::table('score_rule_versions')->find($id);
    }

    public function score(int $workspace, int $opportunityId): ?array
    {
        $rule = $this->activeRule($workspace);
        $weights = json_decode($rule->weights, true);
        $opportunity = DB::table('opportunities')->where('workspace_id', $workspace)->where('id', $opportunityId)->first();
        if (! $opportunity) return null;
        $currentWebsite = DB::table('businesses')->where('workspace_id', $workspace)->where('id', $opportunity->business_id)->value('website');
        $latestAuditId = DB::table('audits')->where('workspace_id', $workspace)->where('business_id', $opportunity->business_id)->where('service', $opportunity->service)->whereIn('status', ['complete','partial'])->orderByDesc('audited_at')->orderByDesc('id')->value('id');
        if (! $latestAuditId) return null;
        $rows = DB::table('opportunity_findings as of')->join('findings as f', 'f.id', '=', 'of.finding_id')
            ->join('evidence as e', 'e.finding_id', '=', 'f.id')
            ->leftJoin('sources as s', 's.id', '=', 'e.source_id')
            ->where('of.workspace_id', $workspace)->where('of.opportunity_id', $opportunityId)
            ->where('f.audit_id', $latestAuditId)
            ->where('f.review_state', '!=', 'rejected')
            ->where(function ($q) { $q->whereNull('s.retention_expires_at')->orWhere('s.retention_expires_at', '>', now('UTC')); })
            ->orderBy('e.id')->get(['f.id as finding_id','f.finding_key','f.review_state','e.id as evidence_id','e.observation_state','e.confidence','e.observed_at','e.fresh_until']);
        $factors = [];
        foreach ($rows as $row) {
            if ($row->finding_key === 'website_not_listed' && filled($currentWebsite)) continue;
            $weight = (int) ($weights[$row->finding_key] ?? 0);
            if (! $weight || $row->observation_state === 'unable-to-verify') continue;
            $confidence = match ($row->confidence) { 'high' => 1.0, 'medium' => 0.75, default => 0.5 };
            $freshness = $row->fresh_until && $row->fresh_until < now('UTC')->toDateTimeString() ? 0.5 : 1.0;
            $points = (int) round($weight * $confidence * $freshness);
            $factors[] = ['key' => $row->finding_key, 'finding_id' => (string) $row->finding_id, 'evidence_id' => (string) $row->evidence_id, 'weight' => $weight, 'confidence_multiplier' => $confidence, 'freshness_multiplier' => $freshness, 'points' => $points];
        }
        if (! $factors) {
            DB::table('opportunities')->where('id', $opportunityId)->update(['score' => 0, 'confidence' => 'low', 'analyzed_at' => null, 'updated_at' => now('UTC')]);
            DB::table('opportunity_score_factors')->where('opportunity_id', $opportunityId)->delete();
            return null;
        }
        $score = min(100, array_sum(array_column($factors, 'points')));
        $confidence = count(array_filter($factors, fn ($factor) => $factor['confidence_multiplier'] < 1 || $factor['freshness_multiplier'] < 1)) ? 'medium' : 'high';
        DB::transaction(function () use ($workspace, $opportunityId, $rule, $score, $confidence, $factors) {
            DB::table('opportunities')->where('workspace_id', $workspace)->where('id', $opportunityId)->update(['score' => $score, 'confidence' => $confidence, 'analyzed_at' => now('UTC'), 'updated_at' => now('UTC')]);
            DB::table('opportunity_score_factors')->where('opportunity_id', $opportunityId)->delete();
            foreach ($factors as $factor) DB::table('opportunity_score_factors')->insert(['workspace_id' => $workspace, 'opportunity_id' => $opportunityId, 'factor_key' => $factor['key'].'_'.$factor['evidence_id'], 'points' => $factor['points'], 'explanation' => $factor['key'].' from evidence '.$factor['evidence_id']]);
            DB::table('opportunity_score_history')->insert(['workspace_id' => $workspace, 'opportunity_id' => $opportunityId, 'score_rule_version_id' => $rule->id, 'score' => $score, 'confidence' => $confidence, 'factors' => json_encode($factors), 'calculated_at' => now('UTC')]);
        });
        return ['score' => $score, 'confidence' => $confidence, 'rule_version' => $rule->version, 'factors' => $factors];
    }
}
