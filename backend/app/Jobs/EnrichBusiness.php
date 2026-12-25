<?php

namespace App\Jobs;

use App\Services\Discovery\Contactability;
use App\Services\Discovery\CostReservations;
use App\Services\Discovery\DiscoveryGovernance;
use App\Services\Discovery\DiscoveryProviderException;
use App\Services\Discovery\GeoapifyEnvKey;
use App\Services\Discovery\ProspectEnrichmentClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class EnrichBusiness implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 45;

    public function __construct(public int $enrichmentId) {}

    public function handle(ProspectEnrichmentClient $client, GeoapifyEnvKey $env, CostReservations $costs, DiscoveryGovernance $governance): void
    {
        $row = DB::table('business_enrichments')->where('id', $this->enrichmentId)->first();
        if (! $row || $row->status !== 'queued') return;
        $business = DB::table('businesses')->where('workspace_id', $row->workspace_id)->where('id', $row->business_id)->first();
        $integration = DB::table('integration_accounts')->where('workspace_id', $row->workspace_id)->where('provider_key', $row->provider_key)->first();
        $limit = $integration ? DB::table('provider_limits')->where('workspace_id', $row->workspace_id)->where('integration_id', $integration->id)->first() : null;
        $reservation = null;
        $sent = false;
        try {
            if (! $business || ! $integration || $integration->status !== 'connected' || ! $limit
                || ! $limit->daily_request_cap || ! $limit->monthly_request_cap || (float) $integration->unit_cost <= 0) {
                throw new DiscoveryProviderException('PROVIDER_UNAVAILABLE', 'Provider credentials or budget limits are missing.', false);
            }
            if (! $client->configured($row->provider_key, $env)) {
                throw new DiscoveryProviderException('PROVIDER_NOT_CONFIGURED', 'Provider credentials are missing.', false);
            }
            $field = match ($row->provider_key) { 'twilio' => 'line_type', 'builtwith' => 'technology', 'hunter' => 'email' };
            $governance->assertStorable($row->provider_key, $field, $row->source_url, $row->license_reference);
            $approval = $governance->operatorApproval($row->workspace_id, $row->provider_key, $row->source_url,
                $row->license_reference, [$field], now('UTC')->toDateTimeString());
            $contactId = null;
            if ($row->provider_key === 'twilio') {
                $contact = DB::table('contacts')->where('workspace_id', $row->workspace_id)->where('business_id', $row->business_id)
                    ->where('channel', 'phone')->where(fn ($q) => $q->whereNull('retention_expires_at')->orWhere('retention_expires_at', '>', now('UTC')))
                    ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('sources as expired_source')
                        ->whereColumn('expired_source.id', 'contacts.source_id')->where('expired_source.retention_expires_at', '<=', now('UTC')))
                    ->orderByDesc('id')->get()->first(fn ($entry) => app(Contactability::class)->validMobile($entry->value));
                if (! $contact) throw new DiscoveryProviderException('MOBILE_REQUIRED', 'No current Indian mobile number is available.', false);
                $value = $contact->value;
                $contactId = (int) $contact->id;
            } else {
                $parts = parse_url($business->website ?? '');
                $value = strtolower((string) ($parts['host'] ?? ''));
                if (! is_array($parts) || ! in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
                    || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
                    || filter_var($value, FILTER_VALIDATE_IP)
                    || ! preg_match('/^(?=.{4,253}$)[a-z0-9.-]+\.[a-z]{2,}$/', $value)) {
                    throw new DiscoveryProviderException('WEBSITE_REQUIRED', 'No public business website is available.', false);
                }
            }
            $reservation = $costs->reserve($row->workspace_id, 'provider:'.$row->provider_key, 'business_enrichment',
                $row->id, $row->business_id, 1, (float) $integration->unit_cost,
                (int) $limit->daily_request_cap, (int) $limit->monthly_request_cap, 3);
            DB::table('business_enrichments')->where('id', $row->id)->update(['status' => 'running', 'updated_at' => now('UTC')]);
            $sent = true;
            $result = $client->lookup($row->provider_key, $value, $env);
            $approval = $governance->operatorApproval($row->workspace_id, $row->provider_key, $row->source_url,
                $row->license_reference, [$field], now('UTC')->toDateTimeString());
            if ($row->provider_key === 'twilio') $result['contact_id'] = (string) $contactId;
            $now = now('UTC');
            $retention = min((int) DB::table('workspaces')->where('id', $row->workspace_id)->value('retention_days'), (int) $approval->retention_days);
            $expires = $now->copy()->addDays($retention);
            DB::transaction(function () use ($row, $result, $now, $expires): void {
                DB::table('business_enrichments')->where('id', $row->id)->update([
                    'status' => 'complete', 'result' => json_encode($result), 'retrieved_at' => $now,
                    'expires_at' => $expires, 'updated_at' => $now,
                ]);
                if ($row->provider_key === 'hunter') {
                    $sourceId = DB::table('sources')->insertGetId([
                        'workspace_id' => $row->workspace_id, 'provider' => 'hunter', 'source_url' => $row->source_url,
                        'retrieved_at' => $now, 'retention_expires_at' => $expires,
                        'license_reference' => $row->license_reference, 'created_at' => $now,
                    ]);
                    DB::table('business_sources')->insertOrIgnore(['workspace_id' => $row->workspace_id, 'business_id' => $row->business_id, 'source_id' => $sourceId]);
                    foreach ($result['emails'] as $email) {
                        if (DB::table('contacts')->where('workspace_id', $row->workspace_id)->where('business_id', $row->business_id)
                            ->where('channel', 'email')->where('value', $email['email'])->exists()) continue;
                        DB::table('contacts')->insert([
                            'workspace_id' => $row->workspace_id, 'business_id' => $row->business_id, 'source_id' => $sourceId,
                            'channel' => 'email', 'value' => $email['email'], 'verified' => false,
                            'retrieved_at' => $now, 'retention_expires_at' => $expires, 'correction_state' => 'unreviewed',
                            'created_at' => $now, 'updated_at' => $now,
                        ]);
                    }
                }
            });
            $costs->finish($reservation, 1, (float) $integration->unit_cost);
        } catch (Throwable $e) {
            if ($reservation !== null) {
                try {
                    if ($sent) $costs->finish($reservation, 1, (float) $integration->unit_cost);
                    else $costs->cancelUnstarted($reservation);
                } catch (Throwable $accountingError) {
                    Log::error('Business enrichment cost reconciliation failed', ['enrichment_id' => $row->id, 'exception_type' => $accountingError::class]);
                }
            }
            $code = $e instanceof DiscoveryProviderException ? $e->reason : ($e instanceof \InvalidArgumentException ? 'STORAGE_APPROVAL_REQUIRED' : 'ENRICHMENT_FAILED');
            DB::table('business_enrichments')->where('id', $row->id)->update(['status' => 'failed', 'error_code' => $code, 'updated_at' => now('UTC')]);
            Log::warning('Business enrichment failed', ['provider' => $row->provider_key, 'business_id' => $row->business_id, 'error_code' => $code]);
        }
    }
}
