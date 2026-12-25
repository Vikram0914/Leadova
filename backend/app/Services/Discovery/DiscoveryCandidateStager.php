<?php

namespace App\Services\Discovery;

use Illuminate\Support\Facades\DB;

final class DiscoveryCandidateStager
{
    public function stage(int $workspace, int $runId, string $provider, array $item): int
    {
        if ($provider !== GeoapifyProvider::KEY || empty($item['external_id']) || empty($item['name'])) {
            throw new \InvalidArgumentException('The candidate source is not approved or lacks a stable identity.');
        }
        app(DiscoveryGovernance::class)->assertStorable($provider, 'name', $item['source_url'] ?? null, 'OpenStreetMap ODbL 1.0; Geoapify Places');
        $fields = array_keys(array_filter(array_intersect_key($item, array_fill_keys(['name','industry','area','city','state','country','pin','website','phone','email'], true)), fn ($value) => filled($value)));
        $approval = app(DiscoveryGovernance::class)->operatorApproval($workspace, $provider, $item['source_url'], 'OpenStreetMap ODbL 1.0; Geoapify Places', $fields, $item['retrieved_at']);
        if (! in_array('full_address', json_decode($approval->allowed_fields, true) ?: [], true)) $item['full_address'] = null;
        $retentionDays = min((int) DB::table('workspaces')->where('id', $workspace)->value('retention_days'), (int) $approval->retention_days);
        $expires = \Carbon\CarbonImmutable::parse($item['retrieved_at'], 'UTC')->addDays(max(1, $retentionDays));
        if ($expires->isPast()) throw new \InvalidArgumentException('Provider result is beyond its approved retention period.');
        $key = ['workspace_id' => $workspace, 'run_id' => $runId, 'provider_key' => $provider, 'external_id' => $item['external_id']];
        DB::table('discovery_candidates')->updateOrInsert($key, [
            'name' => $item['name'], 'area' => $item['area'] ?? null, 'city' => $item['city'] ?? null,
            'source_url' => $item['source_url'], 'status' => 'staged', 'error_code' => null,
            'provider_payload' => json_encode($item, JSON_THROW_ON_ERROR),
            'retrieved_at' => $item['retrieved_at'], 'retention_expires_at' => $expires,
            'updated_at' => now('UTC'), 'created_at' => now('UTC'),
        ]);
        return (int) DB::table('discovery_candidates')->where($key)->value('id');
    }

    public function finish(int $candidateId, ?int $businessId, ?string $errorCode = null): void
    {
        DB::table('discovery_candidates')->where('id', $candidateId)->update([
            'business_id' => $businessId, 'status' => $errorCode ? 'failed' : 'imported',
            'error_code' => $errorCode, 'provider_payload' => null, 'updated_at' => now('UTC'),
        ]);
    }

    public function skip(int $candidateId, string $reason): void
    {
        DB::table('discovery_candidates')->where('id', $candidateId)->update([
            'business_id' => null, 'status' => 'skipped', 'error_code' => $reason,
            'provider_payload' => null, 'updated_at' => now('UTC'),
        ]);
    }

    public function fail(int $candidateId, string $reason): void
    {
        DB::table('discovery_candidates')->where('id', $candidateId)->update([
            'business_id' => null, 'status' => 'failed', 'error_code' => $reason,
            'provider_payload' => null, 'updated_at' => now('UTC'),
        ]);
    }
}
