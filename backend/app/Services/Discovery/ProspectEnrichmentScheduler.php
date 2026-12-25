<?php

namespace App\Services\Discovery;

use App\Jobs\EnrichBusiness;
use Illuminate\Support\Facades\DB;

final class ProspectEnrichmentScheduler
{
    private const FIELDS = [
        'twilio' => ['url' => 'https://www.twilio.com/docs/lookup/v2-api/line-type-intelligence', 'field' => 'line_type'],
        'builtwith' => ['url' => 'https://api.builtwith.com/v27/api.json', 'field' => 'technology'],
        'hunter' => ['url' => 'https://api.hunter.io/v2/domain-search', 'field' => 'email'],
    ];

    public function queueForBusiness(int $workspace, int $businessId): void
    {
        $business = DB::table('businesses')->where('workspace_id', $workspace)->where('id', $businessId)->first();
        if (! $business || $business->data_state === 'expired') return;
        if ((float) DB::table('workspaces')->where('id', $workspace)->value('monthly_budget') <= 0) return;
        foreach (self::FIELDS as $provider => $source) {
            $integration = DB::table('integration_accounts')->where('workspace_id', $workspace)->where('provider_key', $provider)->first();
            if (! $integration || $integration->status !== 'connected' || (float) $integration->unit_cost <= 0
                || ! app(ProspectEnrichmentClient::class)->configured($provider, app(GeoapifyEnvKey::class))) continue;
            $limits = DB::table('provider_limits')->where('workspace_id', $workspace)->where('integration_id', $integration->id)->first();
            if (! $limits || ! $limits->daily_request_cap || ! $limits->monthly_request_cap) continue;
            if ($provider !== 'twilio' && (! $business->website || ! filter_var($business->website, FILTER_VALIDATE_URL)
                || ! in_array(strtolower((string) parse_url($business->website, PHP_URL_SCHEME)), ['http', 'https'], true)
                || filter_var(parse_url($business->website, PHP_URL_HOST), FILTER_VALIDATE_IP))) continue;
            if ($provider === 'twilio' && ! DB::table('contacts')->where('workspace_id', $workspace)->where('business_id', $businessId)
                ->where('channel', 'phone')->where(fn ($q) => $q->whereNull('retention_expires_at')->orWhere('retention_expires_at', '>', now('UTC')))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('sources as expired_source')
                    ->whereColumn('expired_source.id', 'contacts.source_id')->where('expired_source.retention_expires_at', '<=', now('UTC')))
                ->get()->contains(fn ($contact) => app(Contactability::class)->validMobile($contact->value))) continue;
            $approval = DB::table('source_storage_approvals')->where('workspace_id', $workspace)->where('provider_key', $provider)
                ->where('source_host', parse_url($source['url'], PHP_URL_HOST))->where('expires_at', '>', now('UTC'))->orderByDesc('approved_at')->first();
            if (! $approval || ! app(DiscoveryGovernance::class)->hasActiveApproval($workspace, $provider,
                parse_url($source['url'], PHP_URL_HOST), $approval->license_reference, [$source['field']])) continue;
            $id = DB::transaction(function () use ($workspace, $businessId, $provider, $source, $approval): ?int {
                DB::table('businesses')->where('workspace_id', $workspace)->where('id', $businessId)->lockForUpdate()->first(['id']);
                $existing = DB::table('business_enrichments')->where('workspace_id', $workspace)->where('business_id', $businessId)
                    ->where('provider_key', $provider)->orderByDesc('id')->first();
                if ($existing && (in_array($existing->status, ['queued', 'running'], true)
                    || ($existing->status === 'complete' && $existing->expires_at > now('UTC')->toDateTimeString()))) return null;
                $now = now('UTC');
                return DB::table('business_enrichments')->insertGetId([
                    'workspace_id' => $workspace, 'business_id' => $businessId, 'provider_key' => $provider,
                    'status' => 'queued', 'source_url' => $source['url'], 'license_reference' => $approval->license_reference,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            });
            if ($id) EnrichBusiness::dispatch($id)->afterCommit();
        }
    }
}
