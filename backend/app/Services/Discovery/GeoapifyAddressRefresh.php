<?php

namespace App\Services\Discovery;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

final class GeoapifyAddressRefresh
{
    public function refresh(int $workspace, int $businessId): string
    {
        $business = DB::table('businesses')->where('workspace_id', $workspace)->where('id', $businessId)->first(['id', 'full_address']);
        if (! $business || filled($business->full_address)) return 'skipped';
        $source = DB::table('business_sources as bs')->join('sources as s', 's.id', '=', 'bs.source_id')
            ->where('bs.workspace_id', $workspace)->where('bs.business_id', $businessId)
            ->where('s.provider', 'geoapify')->whereNotNull('s.external_reference')
            ->where('s.retention_expires_at', '>', now('UTC'))->orderByDesc('s.retrieved_at')
            ->first(['s.source_url', 's.external_reference', 's.license_reference']);
        if (! $source) return 'unavailable';
        try {
            $approval = app(DiscoveryGovernance::class)->operatorApproval($workspace, 'geoapify', $source->source_url, $source->license_reference, ['full_address'], now('UTC')->toDateTimeString());
        } catch (\InvalidArgumentException) {
            throw new DiscoveryProviderException('SOURCE_POLICY', 'Approve full_address for the Geoapify source before refreshing addresses.', false);
        }
        $provider = app(GeoapifyProvider::class);
        $key = $provider->key($workspace);
        if (! $key) throw new DiscoveryProviderException('PROVIDER_NOT_CONFIGURED', 'Geoapify API key is not configured.', false);
        $logId = DB::transaction(function () use ($workspace): int {
            $owner = DB::table('workspaces')->where('id', $workspace)->lockForUpdate()->first();
            $integration = DB::table('integration_accounts')->where('workspace_id', $workspace)->where('provider_key', 'geoapify')->first();
            $limits = $integration ? DB::table('provider_limits')->where('workspace_id', $workspace)->where('integration_id', $integration->id)->first() : null;
            if (! $owner || ! $integration || $integration->status !== 'connected' || ! $limits || ! $limits->monthly_request_cap || ! $limits->monthly_credit_cap || (float) $integration->unit_cost <= 0 || (float) $owner->monthly_budget <= 0) {
                throw new DiscoveryProviderException('BUDGET_NOT_CONFIGURED', 'Configure Geoapify limits, cost, and workspace budget before refreshing addresses.', false);
            }
            $local = CarbonImmutable::now($owner->timezone ?: 'UTC');
            $month = $local->startOfMonth()->utc();
            $nextMonth = $local->addMonthNoOverflow()->startOfMonth()->utc();
            $usage = DB::table('provider_request_logs')->where('workspace_id', $workspace)->where('integration_id', $integration->id)
                ->where('requested_at', '>=', $month)->where('requested_at', '<', $nextMonth)
                ->selectRaw('COUNT(*) as requests, COALESCE(SUM(credits),0) as credits')->first();
            $daily = DB::table('provider_request_logs')->where('workspace_id', $workspace)->where('integration_id', $integration->id)
                ->where('requested_at', '>=', $local->startOfDay()->utc())->count();
            $spent = (float) DB::table('provider_request_logs')->where('workspace_id', $workspace)
                ->where('requested_at', '>=', $month)->where('requested_at', '<', $nextMonth)->sum('estimated_cost');
            $otherReserved = (float) DB::table('cost_reservations')->where('workspace_id', $workspace)
                ->where('created_at', '>=', $month)->where('created_at', '<', $nextMonth)->sum('reserved_cost');
            if ($daily + 1 > (int) config('services.discovery_cost.provider_requests_per_day')
                || $usage->requests + 1 > $limits->monthly_request_cap || $usage->credits + 1 > $limits->monthly_credit_cap
                || $spent + $otherReserved + (float) $integration->unit_cost > (float) $owner->monthly_budget) {
                throw new DiscoveryProviderException('BUDGET_EXHAUSTED', 'Address refresh would exceed a provider or workspace cap.', false);
            }
            return DB::table('provider_request_logs')->insertGetId([
                'workspace_id' => $workspace, 'integration_id' => $integration->id, 'request_kind' => 'place-details',
                'credits' => 1, 'unit_cost' => $integration->unit_cost, 'estimated_cost' => $integration->unit_cost,
                'billing_status' => 'reserved', 'requested_at' => now('UTC'),
            ]);
        });
        $started = microtime(true);
        try {
            $response = Http::timeout(15)->get('https://api.geoapify.com/v2/place-details', [
                'id' => $source->external_reference, 'features' => 'details', 'apiKey' => $key,
            ]);
            DB::table('provider_request_logs')->where('id', $logId)->update([
                'http_status' => $response->status(), 'latency_ms' => (int) round((microtime(true) - $started) * 1000),
                'provider_request_id' => $response->header('x-request-id'), 'billing_status' => $response->successful() ? 'completed' : 'failed',
            ]);
            if (! $response->successful()) throw new DiscoveryProviderException('PROVIDER_ERROR', 'Geoapify Place Details returned HTTP '.$response->status().'.', false);
            $log = DB::table('provider_request_logs')->where('id', $logId)->first(['integration_id', 'unit_cost']);
            DB::table('usage_records')->insert(['workspace_id' => $workspace, 'integration_id' => $log->integration_id,
                'requests' => 1, 'credits' => 1, 'unit_cost' => $log->unit_cost, 'cost_basis' => 'estimated', 'recorded_at' => now('UTC')]);
            $details = $response->json('features.0.properties');
            if (! is_array($details) || (isset($details['place_id']) && $details['place_id'] !== $source->external_reference)) return 'unavailable';
            $address = $provider->fullAddress($details);
            if (! $address) return 'unavailable';
            app(DiscoveryGovernance::class)->assertStorable('geoapify', 'full_address', $source->source_url, $source->license_reference);
            DB::transaction(function () use ($workspace, $businessId, $source, $approval, $address): void {
                $current = DB::table('businesses')->where('workspace_id', $workspace)->where('id', $businessId)->lockForUpdate()->first(['full_address']);
                if (! $current || filled($current->full_address)) return;
                $now = now('UTC');
                $workspaceDays = (int) DB::table('workspaces')->where('id', $workspace)->value('retention_days');
                $expires = $now->copy()->addDays(max(1, min($workspaceDays, (int) $approval->retention_days)));
                $sourceId = DB::table('sources')->insertGetId([
                    'workspace_id' => $workspace, 'provider' => 'geoapify', 'source_url' => $source->source_url,
                    'external_reference' => $source->external_reference, 'retrieved_at' => $now,
                    'retention_expires_at' => $expires, 'license_reference' => $source->license_reference, 'created_at' => $now,
                ]);
                DB::table('business_sources')->insertOrIgnore(['workspace_id' => $workspace, 'business_id' => $businessId, 'source_id' => $sourceId]);
                DB::table('business_field_observations')->insert([
                    'workspace_id' => $workspace, 'business_id' => $businessId, 'source_id' => $sourceId,
                    'field_name' => 'full_address', 'field_value' => $address, 'retrieved_at' => $now,
                    'retention_expires_at' => $expires, 'created_at' => $now, 'updated_at' => $now,
                ]);
                DB::table('businesses')->where('workspace_id', $workspace)->where('id', $businessId)->update(['full_address' => $address, 'updated_at' => $now]);
            });
            return 'updated';
        } catch (\Throwable $e) {
            DB::table('provider_request_logs')->where('id', $logId)->where('billing_status', 'reserved')->update([
                'billing_status' => 'failed', 'latency_ms' => (int) round((microtime(true) - $started) * 1000),
            ]);
            throw $e;
        }
    }
}
