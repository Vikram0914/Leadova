<?php

namespace App\Services\Discovery;

use App\Jobs\RunDiscovery;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class DiscoveryManager
{
    public function integration(int $workspace): object
    {
        $row = DB::table('integration_accounts')->where('workspace_id', $workspace)->where('provider_key', GeoapifyProvider::KEY)->first();
        if ($row) return $row;
        $id = DB::table('integration_accounts')->insertGetId(['workspace_id' => $workspace, 'provider_key' => GeoapifyProvider::KEY, 'name' => 'Geoapify Places', 'purpose' => 'Chennai business discovery', 'status' => 'disabled', 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        return DB::table('integration_accounts')->find($id);
    }

    public function available(int $workspace): bool
    {
        return app(GeoapifyProvider::class)->configured($workspace) && $this->integration($workspace)->status === 'connected';
    }

    public function providerOffset(object $search, int $runId): int
    {
        $scope = DB::table('discovery_runs as prior')->join('discovery_searches as prior_search', 'prior_search.id', '=', 'prior.search_id')
            ->where('prior.workspace_id', $search->workspace_id)->where('prior.id', '<', $runId)
            ->whereIn('prior.status', ['complete', 'partial']);
        foreach (['country', 'state', 'city', 'area', 'pin', 'category', 'keywords', 'provider_key'] as $field) {
            $scope->where('prior_search.'.$field, $search->$field);
        }
        return (int) $scope->selectRaw('SUM(CASE WHEN prior.provider_count > 0 THEN prior.provider_count WHEN prior_search.result_limit * 2 < 20 THEN 20 WHEN prior_search.result_limit * 2 > 500 THEN 500 ELSE prior_search.result_limit * 2 END) AS scanned')->value('scanned');
    }

    public function queue(int $workspace, int $searchId, ?string $scheduledFor = null): ?int
    {
        $id = DB::transaction(function () use ($workspace, $searchId, $scheduledFor) {
            $search = DB::table('discovery_searches')->where('workspace_id', $workspace)->where('id', $searchId)->lockForUpdate()->first();
            if (! $search || ! $search->enabled) return null;
            if ($scheduledFor && DB::table('discovery_runs')->where('search_id', $searchId)->where('scheduled_for', $scheduledFor)->exists()) return null;
            $id = DB::table('discovery_runs')->insertGetId(['workspace_id' => $workspace, 'search_id' => $searchId, 'status' => 'queued', 'scheduled_for' => $scheduledFor, 'created_at' => now('UTC')]);
            if ($scheduledFor) DB::table('discovery_searches')->where('id', $searchId)->update(['last_run_at' => now('UTC'), 'next_run_at' => $this->nextRun($search->frequency, $scheduledFor), 'updated_at' => now('UTC')]);
            return $id;
        });
        if ($id) RunDiscovery::dispatch($id)->afterCommit();
        return $id;
    }

    public function nextRun(string $frequency, string $from): string
    {
        $date = CarbonImmutable::parse($from, 'UTC');
        return (match ($frequency) { 'daily' => $date->addDay(), 'weekly' => $date->addWeek(), default => $date->addMonthNoOverflow() })->format('Y-m-d H:i:s.u');
    }

    public function reserveBudget(int $workspace, int $integrationId, int $runId, int $credits): array
    {
        return DB::transaction(function () use ($workspace, $integrationId, $runId, $credits) {
            $workspaceRow = DB::table('workspaces')->where('id', $workspace)->lockForUpdate()->first();
            $integration = DB::table('integration_accounts')->where('id', $integrationId)->first();
            $limits = DB::table('provider_limits')->where('workspace_id', $workspace)->where('integration_id', $integrationId)->first();
            if (! $limits || ! $limits->monthly_request_cap || ! $limits->monthly_credit_cap) throw new DiscoveryProviderException('BUDGET_NOT_CONFIGURED', 'Configure monthly provider request and credit caps before searching.', false);
            if ((float) $integration->unit_cost <= 0 || (float) $workspaceRow->monthly_budget <= 0) throw new DiscoveryProviderException('BUDGET_NOT_CONFIGURED', 'Configure estimated cost per credit and a workspace monthly budget before searching.', false);
            $local = CarbonImmutable::now($workspaceRow->timezone);
            $dailyCount = DB::table('provider_request_logs')->where('workspace_id', $workspace)->where('integration_id', $integrationId)
                ->where('requested_at', '>=', $local->startOfDay()->utc())->count();
            if ((int) config('services.discovery_cost.provider_requests_per_day') < 1 || $dailyCount + 2 > (int) config('services.discovery_cost.provider_requests_per_day')) {
                throw new DiscoveryProviderException('PROVIDER_DAILY_CAP', 'The daily provider request cap has been reached.', false);
            }
            $since = $local->startOfMonth()->utc();
            $until = $local->addMonthNoOverflow()->startOfMonth()->utc();
            $usage = DB::table('provider_request_logs')->where('workspace_id', $workspace)->where('integration_id', $integrationId)->where('requested_at', '>=', $since)->where('requested_at', '<', $until)->selectRaw('COUNT(*) as requests, COALESCE(SUM(credits),0) as credits')->first();
            if ($usage->requests + 2 > $limits->monthly_request_cap || $usage->credits + $credits > $limits->monthly_credit_cap) throw new DiscoveryProviderException('BUDGET_EXHAUSTED', 'The configured monthly Geoapify cap has been reached.', false);
            $runSpent = (float) DB::table('provider_request_logs')->where('workspace_id', $workspace)->where('discovery_run_id', $runId)->sum('estimated_cost');
            if ((float) config('services.discovery_cost.discovery_spend_per_run') <= 0
                || $runSpent + $credits * (float) $integration->unit_cost > (float) config('services.discovery_cost.discovery_spend_per_run')) {
                throw new DiscoveryProviderException('RUN_COST_CAP', 'This run has reached its cumulative provider spend ceiling.', false);
            }
            $spent = DB::table('provider_request_logs')->where('workspace_id', $workspace)->where('requested_at', '>=', $since)->where('requested_at', '<', $until)->sum('estimated_cost');
            $reservedOther = DB::table('cost_reservations')->where('workspace_id', $workspace)->where('created_at', '>=', $since)->where('created_at', '<', $until)->sum('reserved_cost');
            if ((float) $spent + (float) $reservedOther + $credits * (float) $integration->unit_cost > (float) $workspaceRow->monthly_budget) throw new DiscoveryProviderException('WORKSPACE_BUDGET_EXHAUSTED', 'The workspace monthly budget would be exceeded.', false);
            $ids = [];
            foreach (['geocode' => 1, 'places' => $credits - 1] as $kind => $reserved) $ids[$kind] = DB::table('provider_request_logs')->insertGetId(['workspace_id' => $workspace, 'integration_id' => $integrationId, 'discovery_run_id' => $runId, 'request_kind' => $kind, 'credits' => $reserved, 'unit_cost' => $integration->unit_cost, 'estimated_cost' => $reserved * (float) $integration->unit_cost, 'billing_status' => 'reserved', 'requested_at' => now('UTC')]);
            return $ids;
        });
    }

    public function finalizeUsage(int $workspace, int $integrationId, int $runId, array $logIds, array $batch): void
    {
        $actualCredits = 1 + max(1, (int) ceil($batch['provider_count'] / 20));
        $unitCost = (float) DB::table('integration_accounts')->where('id', $integrationId)->value('unit_cost');
        DB::transaction(function () use ($workspace, $integrationId, $runId, $logIds, $batch, $actualCredits, $unitCost) {
            DB::table('provider_request_logs')->where('id', $logIds['places'])->update(['credits' => $actualCredits - 1, 'estimated_cost' => ($actualCredits - 1) * $unitCost]);
            DB::table('usage_records')->insert(['workspace_id' => $workspace, 'integration_id' => $integrationId, 'discovery_run_id' => $runId, 'requests' => 2, 'credits' => $actualCredits, 'unit_cost' => $actualCredits * $unitCost / 2, 'cost_basis' => 'estimated', 'recorded_at' => now('UTC')]);
        });
    }

    public function ingest(int $workspace, int $runId, array $item): ?int
    {
        if (app(CommercialProspectFilter::class)->rejectionReason($item)) return null;
        if (! app(Contactability::class)->validPhone((string) ($item['phone'] ?? ''))) return null;
        return DB::transaction(function () use ($workspace, $runId, $item) {
            if (empty($item['external_id']) || empty($item['name'])) return null;
            DB::table('workspaces')->where('id', $workspace)->lockForUpdate()->first(['id']);
            $license = 'OpenStreetMap ODbL 1.0; Geoapify Places';
            foreach (['name','industry','area','city','state','country','pin','website','phone','email'] as $field) {
                if (! empty($item[$field])) app(DiscoveryGovernance::class)->assertStorable(GeoapifyProvider::KEY, $field, $item['source_url'] ?? null, $license);
            }
            $fields = array_keys(array_filter(array_intersect_key($item, array_fill_keys(['name','industry','area','city','state','country','pin','website','phone','email'], true)), fn ($value) => filled($value)));
            $approval = app(DiscoveryGovernance::class)->operatorApproval($workspace, GeoapifyProvider::KEY, $item['source_url'], $license, $fields, $item['retrieved_at']);
            $fullAddress = filled($item['full_address'] ?? null) && in_array('full_address', json_decode($approval->allowed_fields, true) ?: [], true)
                ? $item['full_address'] : null;
            if ($fullAddress) app(DiscoveryGovernance::class)->assertStorable(GeoapifyProvider::KEY, 'full_address', $item['source_url'], $license);
            $alias = DB::table('business_aliases')->where('workspace_id', $workspace)->where('provider_key', GeoapifyProvider::KEY)->where('external_id', $item['external_id'])->first();
            if ($alias && DB::table('discovery_run_results')->where('run_id', $runId)->where('business_id', $alias->business_id)->exists()) return $alias->business_id;
            $needsMergeReview = false;
            $alreadyKnown = (bool) $alias;
            if ($alias) $businessId = $alias->business_id;
            else {
                $sameSourceBusiness = DB::table('business_sources as bs')->join('sources as s', 's.id', '=', 'bs.source_id')
                    ->where('bs.workspace_id', $workspace)->where('s.workspace_id', $workspace)
                    ->where('s.provider', GeoapifyProvider::KEY)->where('s.source_url', $item['source_url'])
                    ->orderBy('bs.business_id')->value('bs.business_id');
                if ($sameSourceBusiness) {
                    $businessId = (int) $sameSourceBusiness;
                    $alreadyKnown = true;
                    DB::table('business_aliases')->insert(['workspace_id' => $workspace, 'business_id' => $businessId, 'provider_key' => GeoapifyProvider::KEY, 'external_id' => $item['external_id'], 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
                } else {
                $norm = fn ($value) => mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $value)));
                $key = hash('sha256', $norm($item['name']).'|'.$norm($item['area']).'|'.$norm($item['city']));
                $match = DB::table('businesses')->where('workspace_id', $workspace)->where('canonical_key', $key)->first();
                $businessId = DB::table('businesses')->insertGetId(['workspace_id' => $workspace, 'name' => $item['name'], 'industry' => $item['industry'], 'area' => $item['area'], 'city' => $item['city'], 'state' => $item['state'], 'country' => $item['country'], 'pin' => $item['pin'], 'full_address' => $fullAddress, 'website' => $item['website'], 'canonical_key' => $match ? null : $key, 'website_condition' => $item['website'] ? 'listed' : 'unverified', 'last_discovered_at' => $item['retrieved_at'], 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
                DB::table('business_aliases')->insert(['workspace_id' => $workspace, 'business_id' => $businessId, 'provider_key' => GeoapifyProvider::KEY, 'external_id' => $item['external_id'], 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
                if ($match) {
                    $needsMergeReview = true;
                    DB::table('business_merge_reviews')->insert(['workspace_id' => $workspace, 'candidate_business_id' => $businessId, 'existing_business_id' => $match->id, 'status' => 'pending', 'match_evidence' => json_encode(['name' => $item['name'], 'area' => $item['area'], 'city' => $item['city']]), 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
                }
                }
            }
            $retentionDays = min((int) DB::table('workspaces')->where('id', $workspace)->value('retention_days'), (int) $approval->retention_days);
            $expires = CarbonImmutable::parse($item['retrieved_at'], 'UTC')->addDays(max(1, $retentionDays));
            if ($expires->isPast()) throw new \InvalidArgumentException('Provider result is beyond its approved retention period.');
            $sourceId = DB::table('sources')->insertGetId(['workspace_id' => $workspace, 'provider' => GeoapifyProvider::KEY, 'source_url' => $item['source_url'], 'external_reference' => $item['external_id'], 'website_listed' => $item['website_listed'] ?? null, 'retrieved_at' => $item['retrieved_at'], 'retention_expires_at' => $expires, 'license_reference' => $license, 'created_at' => now('UTC')]);
            DB::table('business_sources')->insertOrIgnore(['workspace_id' => $workspace, 'business_id' => $businessId, 'source_id' => $sourceId]);
            foreach (['name','industry','area','city','state','country','pin','website'] as $field) if (! empty($item[$field])) DB::table('business_field_observations')->insert(['workspace_id' => $workspace, 'business_id' => $businessId, 'source_id' => $sourceId, 'field_name' => $field, 'field_value' => $item[$field], 'retrieved_at' => $item['retrieved_at'], 'retention_expires_at' => $expires, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            if ($fullAddress) DB::table('business_field_observations')->insert(['workspace_id' => $workspace, 'business_id' => $businessId, 'source_id' => $sourceId, 'field_name' => 'full_address', 'field_value' => $fullAddress, 'retrieved_at' => $item['retrieved_at'], 'retention_expires_at' => $expires, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            foreach (['phone','email'] as $channel) if (! empty($item[$channel]) && ! DB::table('contacts')->where('workspace_id', $workspace)->where('business_id', $businessId)->where('channel', $channel)->where('value', $item[$channel])->exists()) DB::table('contacts')->insert(['workspace_id' => $workspace, 'business_id' => $businessId, 'source_id' => $sourceId, 'channel' => $channel, 'value' => $item[$channel], 'retrieved_at' => $item['retrieved_at'], 'retention_expires_at' => $expires, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            if (! $needsMergeReview && ! $alreadyKnown) DB::table('discovery_run_results')->insertOrIgnore(['workspace_id' => $workspace, 'run_id' => $runId, 'business_id' => $businessId, 'is_qualified' => false, 'discovered_at' => now('UTC')]);
            return $businessId;
        });
    }
}
