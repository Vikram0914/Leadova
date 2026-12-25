<?php

namespace App\Services\Discovery;

use App\Services\Intelligence\AuditAnalyzer;
use App\Services\Intelligence\OpportunityScorer;
use App\Services\Intelligence\SafeWebsiteFetcher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class DiscoveryOpportunityGate
{
    public function inspect(int $workspace, array $item, SafeWebsiteFetcher $fetcher, AuditAnalyzer $analyzer): array
    {
        if (! app(Contactability::class)->validPhone((string) ($item['phone'] ?? ''))) return [];
        if (empty($item['website'])) {
            if (($item['website_listed'] ?? null) !== false) return [];
            app(DiscoveryGovernance::class)->operatorApproval($workspace, GeoapifyProvider::KEY,
                (string) ($item['source_url'] ?? ''), 'OpenStreetMap ODbL 1.0; Geoapify Places', ['website'], $item['retrieved_at']);
            return [['service' => 'website', 'page' => null, 'observations' => [[
                'key' => 'website_not_listed', 'title' => 'Website not listed in the checked source',
                'severity' => 'high', 'state' => 'not-found-in-check', 'confidence' => 'medium',
                'summary' => 'The dated provider result did not contain a website field. A website may exist elsewhere.',
                'recommendation' => 'Confirm website presence with the business before offering website creation.',
            ]]]];
        }
        $parts = parse_url($item['website']);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) return [];
        $robots = $fetcher->fetchRobots($parts['scheme'].'://'.$parts['host'].'/robots.txt');
        if (! (new RobotsPolicy())->allows($robots['body'], $item['website'])) return [];
        $page = $fetcher->fetch($item['website']);
        $result = [];
        foreach (['website', 'seo'] as $service) {
            $observations = $analyzer->analyze($service, $page);
            if ($this->hasScorableEvidence($observations)) $result[] = compact('service', 'page', 'observations');
        }
        return $result;
    }

    public function hasScorableEvidence(array $observations): bool
    {
        foreach ($observations as $observation) {
            if (isset(OpportunityScorer::DEFAULT_WEIGHTS[$observation['key']])
                && ($observation['state'] ?? '') !== 'unable-to-verify') return true;
        }
        return false;
    }

    public function promote(int $workspace, int $runId, array $item, array $assessments, DiscoveryManager $manager, OpportunityScorer $scorer): int
    {
        if (! $assessments || ! app(Contactability::class)->validPhone((string) ($item['phone'] ?? ''))) {
            throw new RuntimeException('NO_SUPPORTED_OPPORTUNITY');
        }
        return DB::transaction(function () use ($workspace, $runId, $item, $assessments, $manager, $scorer): int {
            $businessId = $manager->ingest($workspace, $runId, $item);
            if (! $businessId || DB::table('business_merge_reviews')->where('workspace_id', $workspace)
                ->where('candidate_business_id', $businessId)->whereIn('status', ['pending', 'merged'])->exists()) {
                throw new RuntimeException('DUPLICATE_REVIEW_REQUIRED');
            }
            $now = now('UTC');
            $providerSource = DB::table('business_sources as bs')->join('sources as s', 's.id', '=', 'bs.source_id')
                ->where('bs.workspace_id', $workspace)->where('bs.business_id', $businessId)
                ->where('s.provider', GeoapifyProvider::KEY)->orderByDesc('s.id')->first(['s.id', 's.retention_expires_at']);
            if (! $providerSource) throw new RuntimeException('SOURCE_POLICY_REJECTED');
            $created = 0;
            foreach ($assessments as $assessment) {
                $service = $assessment['service'];
                $page = $assessment['page'];
                $sourceId = $page ? DB::table('sources')->insertGetId([
                    'workspace_id' => $workspace, 'provider' => 'business-website', 'source_url' => $page['url'],
                    'retrieved_at' => $page['retrieved_at'], 'retention_expires_at' => $now->copy()->addDays(max(1, (int) DB::table('workspaces')->where('id', $workspace)->value('retention_days'))),
                    'license_reference' => 'Public business website; robots checked', 'created_at' => $now,
                ]) : $providerSource->id;
                $auditId = DB::table('audits')->insertGetId([
                    'workspace_id' => $workspace, 'business_id' => $businessId, 'service' => $service,
                    'status' => 'complete', 'summary' => 'Pre-import check found a supported service gap.',
                    'audited_at' => $now, 'started_at' => $now, 'completed_at' => $now, 'created_at' => $now,
                ]);
                $opportunityId = DB::table('opportunities')->insertGetId([
                    'workspace_id' => $workspace, 'business_id' => $businessId, 'service' => $service,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                foreach ($assessment['observations'] as $observation) {
                    $findingId = DB::table('findings')->insertGetId([
                        'workspace_id' => $workspace, 'audit_id' => $auditId, 'finding_key' => $observation['key'],
                        'title' => $observation['title'], 'severity' => $observation['severity'],
                        'recommendation' => $observation['recommendation'], 'created_at' => $now,
                    ]);
                    DB::table('evidence')->insert([
                        'workspace_id' => $workspace, 'finding_id' => $findingId, 'source_id' => $sourceId,
                        'summary' => $observation['summary'], 'observation_state' => $observation['state'],
                        'confidence' => $observation['confidence'], 'observed_at' => $page ? CarbonImmutable::parse($page['retrieved_at'])->utc() : CarbonImmutable::parse($item['retrieved_at'])->utc(),
                        'fresh_until' => $page ? $now->copy()->addDays(7) : CarbonImmutable::parse($item['retrieved_at'])->utc()->addDays(30)->min(CarbonImmutable::parse($providerSource->retention_expires_at)->utc()),
                        'detail' => json_encode(['method' => $page ? 'pre-import-homepage-check' : 'geoapify-website-field-check']),
                        'created_at' => $now,
                    ]);
                    DB::table('opportunity_findings')->insert(['workspace_id' => $workspace, 'opportunity_id' => $opportunityId, 'finding_id' => $findingId]);
                }
                $score = $scorer->score($workspace, $opportunityId);
                if (! $score || $score['score'] < 1) throw new RuntimeException('NO_SUPPORTED_OPPORTUNITY');
                $created++;
            }
            if ($created < 1) throw new RuntimeException('NO_SUPPORTED_OPPORTUNITY');
            return $businessId;
        });
    }
}
