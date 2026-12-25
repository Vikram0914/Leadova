<?php

namespace App\Services\Intelligence;

use Carbon\CarbonImmutable;
use App\Services\Discovery\RobotsPolicy;
use App\Services\Discovery\BrowserPageCollector;
use App\Services\Discovery\DiscoveryGovernance;
use Illuminate\Support\Facades\DB;
use Throwable;

final class AuditEngine
{
    public function run(int $auditId, SafeWebsiteFetcher $fetcher, AuditAnalyzer $analyzer, OpportunityScorer $scorer, PageSpeedProvider $pageSpeed, bool $includePageSpeed = true): void
    {
        $audit = DB::table('audits')->where('id', $auditId)->first();
        if (! $audit || ! in_array($audit->status, ['queued','running'])) return;
        $business = DB::table('businesses')->where('id', $audit->business_id)->first();
        if (! $business) return;
        DB::table('audits')->where('id', $auditId)->update(['status' => 'running', 'started_at' => $audit->started_at ?? now('UTC')]);
        try {
            $page = null;
            $listingSource = null;
            $extraPages = [];
            $pageFailures = [];
            if (in_array($audit->service, ['website','seo','google-ads','meta-ads'], true)) {
                if (! $business->website) {
                    if ($audit->service === 'seo') throw new WebsiteFetchException('NO_WEBSITE', 'No website URL is recorded for this business.');
                    if ($audit->service === 'website') {
                        $listingSource = DB::table('business_sources as bs')->join('sources as s', 's.id', '=', 'bs.source_id')
                        ->where('bs.workspace_id', $audit->workspace_id)->where('bs.business_id', $business->id)
                        ->where('s.provider', 'geoapify')->where('s.website_listed', false)
                        ->where('s.retention_expires_at', '>', now('UTC'))->orderByDesc('s.retrieved_at')
                        ->first(['s.id', 's.source_url', 's.license_reference', 's.retrieved_at', 's.retention_expires_at']);
                        if ($listingSource) {
                            try {
                                app(DiscoveryGovernance::class)->operatorApproval($audit->workspace_id, 'geoapify', $listingSource->source_url, $listingSource->license_reference, ['website'], $listingSource->retrieved_at);
                            } catch (\InvalidArgumentException) {
                                throw new WebsiteFetchException('SOURCE_POLICY', 'The source approval for this website listing check is missing or expired.');
                            }
                        }
                    }
                } else {
                    $parts = parse_url($business->website);
                    if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) throw new WebsiteFetchException('UNSAFE_URL', 'Business website URL is invalid.');
                    $robots = $fetcher->fetchRobots($parts['scheme'].'://'.$parts['host'].'/robots.txt');
                    if (! (new RobotsPolicy())->allows($robots['body'], $business->website)) throw new WebsiteFetchException('ROBOTS_DENIED', 'The website disallows this check.');
                    $page = $fetcher->fetch($business->website);
                    foreach (array_slice(app(BrowserPageCollector::class)->links($page['url'], $page['html']), 0, in_array($audit->service, ['google-ads','meta-ads'], true) ? 0 : 3) as $url) {
                        if (! (new RobotsPolicy())->allows($robots['body'], $url)) { $pageFailures[] = 'ROBOTS_DENIED'; continue; }
                        usleep(1_000_000);
                        try { $extraPages[] = $fetcher->fetch($url); }
                        catch (WebsiteFetchException $e) { $pageFailures[] = $e->reason; }
                    }
                }
            }
            $observations = $analyzer->analyze($audit->service, $page);
            if ($listingSource) $observations[] = [
                'key' => 'website_not_listed', 'title' => 'Website not listed in the checked source',
                'severity' => 'high', 'recommendation' => 'Confirm whether the business has a website before offering website creation.',
                'state' => 'not-found-in-check', 'confidence' => 'medium',
                'summary' => 'The dated Geoapify Places result for this business had no website field. A website may exist elsewhere.',
                'source_id' => $listingSource->id, 'retrieved_at' => $listingSource->retrieved_at,
                'fresh_until' => CarbonImmutable::parse($listingSource->retrieved_at, 'UTC')->addDays(30)->min(CarbonImmutable::parse($listingSource->retention_expires_at, 'UTC')),
            ];
            if ($audit->service === 'website' && ! $page && ! $listingSource) $observations[] = [
                'key' => 'website_presence_unverified', 'title' => 'Website presence could not be verified',
                'severity' => 'info', 'recommendation' => 'Check a current approved source or confirm the website with the business.',
                'state' => 'unable-to-verify', 'confidence' => 'low',
                'summary' => 'No website URL is recorded and the available source does not preserve a current website-field observation.',
            ];
            foreach ($extraPages as $extraPage) {
                foreach ($analyzer->analyze($audit->service, $extraPage) as $observation) {
                    $observation['key'] = 'subpage_'.$observation['key'].'_'.substr(hash('sha256', $extraPage['url']), 0, 12);
                    $observation['title'] = mb_substr($observation['title'].' · '.(parse_url($extraPage['url'], PHP_URL_PATH) ?: '/'), 0, 255);
                    $observation['source_url'] = $extraPage['url'];
                    $observation['retrieved_at'] = $extraPage['retrieved_at'];
                    $observations[] = $observation;
                }
            }
            if ($audit->service === 'website' && $page) {
                $observations = array_merge($observations, $analyzer->analyzeChannelLinks(array_merge([$page], $extraPages)));
            }
            if ($audit->service === 'website') {
                $inspection = DB::table('browser_inspections')->where('workspace_id', $audit->workspace_id)
                    ->where('business_id', $business->id)->where('status', 'complete')
                    ->where('completed_at', '>=', now('UTC')->subDays(7))->orderByDesc('id')->first();
                if ($inspection) {
                    $browserPages = DB::table('browser_page_observations')->where('inspection_id', $inspection->id)
                        ->orderBy('id')->get(['url', 'contact_forms', 'retrieved_at'])
                        ->map(fn ($row) => (array) $row)->all();
                    $observations = array_merge($observations, $analyzer->analyzeBrowserPages($audit->service, $browserPages));
                }
            }
            $partial = in_array($audit->service, ['google-ads','meta-ads','business-profile'], true) || ($audit->service === 'website' && ! $page && ! $listingSource) || $pageFailures !== [];
            $pageSpeedError = null;
            $pageSpeedResult = null;
            if ($includePageSpeed && $page && in_array($audit->service, ['website','seo'], true) && $pageSpeed->enabled($audit->workspace_id)) {
                try {
                    $category = $audit->service === 'seo' ? 'seo' : 'performance';
                    $pageSpeedResult = $pageSpeed->check($audit->workspace_id, $page['url'], $category);
                    $observations[] = [
                        'key' => 'pagespeed_'.$category.'_score', 'title' => 'Mobile '.ucfirst($category).' score: '.$pageSpeedResult['score'].'/100',
                        'severity' => 'info', 'recommendation' => 'Review the dated PageSpeed report before prioritizing improvements.',
                        'state' => 'observed', 'confidence' => 'medium',
                        'summary' => 'Google PageSpeed Insights reported '.$pageSpeedResult['score'].'/100 for its mobile '.$category.' check.',
                        'provider' => 'pagespeed',
                    ];
                } catch (Throwable $e) {
                    $pageSpeedError = 'PageSpeed check was unavailable: '.$e->getMessage();
                    $partial = true;
                    $observations[] = [
                        'key' => 'pagespeed_unverified', 'title' => 'PageSpeed check unavailable', 'severity' => 'info',
                        'recommendation' => 'Retry the check when PageSpeed is available.',
                        'state' => 'unable-to-verify', 'confidence' => 'low', 'summary' => $pageSpeedError,
                        'provider' => 'pagespeed',
                    ];
                }
            }
            DB::transaction(function () use ($audit, $business, $page, $listingSource, $observations, $partial, $scorer, $pageSpeedResult, $pageSpeedError, $pageFailures, $extraPages) {
                $now = now('UTC');
                $retentionDays = max(1, (int) DB::table('workspaces')->where('id', $audit->workspace_id)->value('retention_days'));
                $expires = $now->copy()->addDays($retentionDays);
                $sourceId = $page ? DB::table('sources')->insertGetId(['workspace_id' => $audit->workspace_id, 'provider' => 'business-website', 'source_url' => $page['url'], 'retrieved_at' => $page['retrieved_at'], 'retention_expires_at' => $expires, 'license_reference' => 'Public business website; robots checked', 'created_at' => $now]) : null;
                $browserSourceIds = [];
                $pageSpeedSourceId = $pageSpeedResult ? DB::table('sources')->insertGetId(['workspace_id' => $audit->workspace_id, 'provider' => 'google-pagespeed-insights', 'source_url' => $pageSpeedResult['final_url'], 'retrieved_at' => $now, 'retention_expires_at' => $expires, 'created_at' => $now]) : null;
                $findingIds = [];
                foreach ($observations as $observation) {
                    $observationSourceId = $observation['source_id'] ?? $sourceId;
                    if (! isset($observation['source_id']) && isset($observation['source_url'], $observation['retrieved_at'])) {
                        $sourceKey = $observation['source_url'].'|'.$observation['retrieved_at'];
                        $observationSourceId = $browserSourceIds[$sourceKey] ??= DB::table('sources')->insertGetId([
                            'workspace_id' => $audit->workspace_id, 'provider' => 'business-website',
                            'source_url' => $observation['source_url'], 'retrieved_at' => $observation['retrieved_at'], 'retention_expires_at' => $expires, 'license_reference' => 'Public business website; robots checked', 'created_at' => $now,
                        ]);
                    }
                    $findingId = DB::table('findings')->insertGetId(['workspace_id' => $audit->workspace_id, 'audit_id' => $audit->id, 'finding_key' => $observation['key'], 'title' => $observation['title'], 'severity' => $observation['severity'], 'recommendation' => $observation['recommendation'], 'created_at' => $now]);
                    DB::table('evidence')->insert(['workspace_id' => $audit->workspace_id, 'finding_id' => $findingId, 'source_id' => ($observation['provider'] ?? null) === 'pagespeed' ? $pageSpeedSourceId : $observationSourceId, 'summary' => $observation['summary'], 'observation_state' => $observation['state'], 'confidence' => $observation['confidence'], 'observed_at' => ($observation['provider'] ?? null) === 'pagespeed' && $pageSpeedResult ? CarbonImmutable::parse($pageSpeedResult['observed_at'])->utc() : (isset($observation['retrieved_at']) ? CarbonImmutable::parse($observation['retrieved_at'])->utc() : $now), 'fresh_until' => $observation['fresh_until'] ?? (($observation['provider'] ?? null) === 'pagespeed' ? $now->copy()->addDays(30) : (isset($observation['retrieved_at']) ? CarbonImmutable::parse($observation['retrieved_at'])->utc()->addDays(7) : ($page ? $now->copy()->addDays(90) : null))), 'detail' => json_encode(['method' => isset($observation['source_id']) ? 'geoapify-website-field-check' : (($observation['provider'] ?? null) === 'pagespeed' ? 'google-pagespeed-mobile' : (isset($observation['source_url']) ? 'offline-browser-inspection' : ($page ? 'homepage-html-check' : 'integration-availability-check')))]), 'created_at' => $now]);
                    $findingIds[] = $findingId;
                }
                $pageError = $pageFailures ? count($pageFailures).' secondary page(s) could not be checked: '.implode(', ', array_unique($pageFailures)).'.' : null;
                $summary = $listingSource ? 'Checked the dated provider website listing; a website was not listed in this source.'
                    : (! $page && $audit->service === 'website' ? 'Website presence could not be verified from a current source.'
                    : (! $page ? 'Advertising suitability and activity could not be assessed without a recorded website or approved ad data.'
                    : ($pageSpeedError ?: ('Checked '.(1 + count($extraPages)).' page(s) with '.count($findingIds).' finding(s).'))));
                DB::table('audits')->where('id', $audit->id)->update(['status' => $partial ? 'partial' : 'complete', 'summary' => $summary, 'audited_at' => $now, 'completed_at' => $now, 'error_code' => $pageError ? 'SECONDARY_PAGE_UNAVAILABLE' : ($partial ? 'SOURCE_UNAVAILABLE' : null), 'error_message' => $pageSpeedError ?: ($pageError ?: ($partial ? (! $page && $audit->service === 'website' ? 'No current website-field observation is available.' : 'No approved advertising activity source is configured; confirm goals with the business.') : null))]);
                $scorable = collect($observations)->contains(fn ($o) => array_key_exists($o['key'], OpportunityScorer::DEFAULT_WEIGHTS));
                if ($scorable) {
                    $opportunity = DB::table('opportunities')->where('business_id', $business->id)->where('service', $audit->service)->first();
                    $opportunityId = $opportunity?->id ?? DB::table('opportunities')->insertGetId(['workspace_id' => $audit->workspace_id, 'business_id' => $business->id, 'service' => $audit->service, 'created_at' => $now, 'updated_at' => $now]);
                    foreach ($findingIds as $id) DB::table('opportunity_findings')->insertOrIgnore(['workspace_id' => $audit->workspace_id, 'opportunity_id' => $opportunityId, 'finding_id' => $id]);
                    $scorer->score($audit->workspace_id, $opportunityId);
                }
            });
            app(\App\Services\Discovery\LeadQualification::class)->queueForBusiness($audit->workspace_id, $business->id);
        } catch (WebsiteFetchException $e) {
            DB::table('audits')->where('id', $auditId)->update(['status' => 'failed', 'error_code' => $e->reason, 'error_message' => $e->getMessage(), 'completed_at' => now('UTC')]);
        }
    }
}
