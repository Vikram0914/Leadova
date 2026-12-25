<?php

namespace App\Http\Controllers;

use App\Jobs\EnrichBusiness;
use App\Services\Discovery\Contactability;
use App\Services\Discovery\DiscoveryGovernance;
use App\Services\Discovery\GeoapifyEnvKey;
use App\Services\Discovery\ProspectEnrichmentClient;
use App\Support\SalesApi as S;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class BusinessEnrichmentController extends Controller
{
    private const SOURCES = [
        'twilio' => ['url' => 'https://www.twilio.com/docs/lookup/v2-api/line-type-intelligence', 'field' => 'line_type'],
        'builtwith' => ['url' => 'https://api.builtwith.com/v27/api.json', 'field' => 'technology'],
        'hunter' => ['url' => 'https://api.hunter.io/v2/domain-search', 'field' => 'email'],
    ];

    public function index(Request $request, string $id): JsonResponse
    {
        $business = S::find($request, 'businesses', $id);
        $rows = DB::table('business_enrichments')->where('workspace_id', S::workspace($request))
            ->where('business_id', $business->id)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now('UTC')))
            ->orderByDesc('created_at')->limit(30)->get();
        return response()->json(['data' => $rows->map(fn ($row) => $this->item($row))]);
    }

    public function store(Request $request, string $id, string $provider, DiscoveryGovernance $governance): JsonResponse
    {
        abort_unless(isset(self::SOURCES[$provider]), 404);
        $business = S::find($request, 'businesses', $id);
        $workspace = S::workspace($request);
        $integration = DB::table('integration_accounts')->where('workspace_id', $workspace)->where('provider_key', $provider)->first();
        if (! $integration || $integration->status !== 'connected') return response()->json(['error' => ['code' => 'PROVIDER_DISABLED', 'message' => 'Enable this provider in Settings first.']], 409);
        if (! app(ProspectEnrichmentClient::class)->configured($provider, app(GeoapifyEnvKey::class))) {
            return response()->json(['error' => ['code' => 'PROVIDER_NOT_CONFIGURED', 'message' => 'The provider credentials are missing from backend/.env.']], 409);
        }
        $source = self::SOURCES[$provider];
        $host = parse_url($source['url'], PHP_URL_HOST);
        $approval = DB::table('source_storage_approvals')->where('workspace_id', $workspace)->where('provider_key', $provider)
            ->where('source_host', $host)->where('expires_at', '>', now('UTC'))->orderByDesc('approved_at')->first();
        try {
            if (! $approval) throw new \InvalidArgumentException('Source approval is missing or expired.');
            $governance->assertStorable($provider, $source['field'], $source['url'], $approval->license_reference);
            $governance->operatorApproval($workspace, $provider, $source['url'], $approval->license_reference, [$source['field']], now('UTC')->toDateTimeString());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['error' => ['code' => 'STORAGE_APPROVAL_REQUIRED', 'message' => $e->getMessage()]], 409);
        }
        if ($provider !== 'twilio' && ! $this->publicDomain($business->website)) return response()->json(['error' => ['code' => 'WEBSITE_REQUIRED', 'message' => 'This business needs a public website before domain enrichment.']], 409);
        if ($provider === 'twilio' && ! DB::table('contacts')->where('workspace_id', $workspace)->where('business_id', $business->id)
            ->where('channel', 'phone')->where(fn ($q) => $q->whereNull('retention_expires_at')->orWhere('retention_expires_at', '>', now('UTC')))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('sources as expired_source')
                ->whereColumn('expired_source.id', 'contacts.source_id')->where('expired_source.retention_expires_at', '<=', now('UTC')))
            ->get()->contains(fn ($contact) => app(Contactability::class)->validMobile($contact->value))) {
            return response()->json(['error' => ['code' => 'MOBILE_REQUIRED', 'message' => 'Add a plausible Indian mobile number before running Twilio Lookup.']], 409);
        }
        $now = now('UTC');
        $enrichmentId = DB::transaction(function () use ($workspace, $business, $provider, $source, $approval, $now): ?int {
            DB::table('businesses')->where('workspace_id', $workspace)->where('id', $business->id)->lockForUpdate()->first(['id']);
            $latest = DB::table('business_enrichments')->where('workspace_id', $workspace)->where('business_id', $business->id)
                ->where('provider_key', $provider)->orderByDesc('id')->first();
            if ($latest && (in_array($latest->status, ['queued', 'running'], true)
                || ($latest->status === 'complete' && $latest->expires_at && $latest->expires_at > $now->toDateTimeString()))) return null;
            return DB::table('business_enrichments')->insertGetId([
                'workspace_id' => $workspace, 'business_id' => $business->id, 'provider_key' => $provider,
                'status' => 'queued', 'source_url' => $source['url'], 'license_reference' => $approval->license_reference,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        });
        if ($enrichmentId === null) {
            return response()->json(['error' => ['code' => 'ENRICHMENT_ALREADY_CURRENT', 'message' => 'A current check already exists for this provider and business.']], 409);
        }
        EnrichBusiness::dispatch($enrichmentId)->afterCommit();
        return response()->json(['data' => ['id' => (string) $enrichmentId, 'status' => 'queued']], 202);
    }

    private function publicDomain(?string $url): bool
    {
        if (! $url || ! filter_var($url, FILTER_VALIDATE_URL)) return false;
        $parts = parse_url($url);
        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) return false;
        $host = strtolower((string) ($parts['host'] ?? ''));
        return ! filter_var($host, FILTER_VALIDATE_IP) && (bool) preg_match('/^(?=.{4,253}$)[a-z0-9.-]+\.[a-z]{2,}$/', $host);
    }

    private function item(object $row): array
    {
        return ['id' => (string) $row->id, 'provider_key' => $row->provider_key, 'status' => $row->status,
            'result' => $row->result ? json_decode($row->result, true) : null, 'error_code' => $row->error_code,
            'source_url' => $row->source_url, 'retrieved_at' => S::iso($row->retrieved_at),
            'expires_at' => S::iso($row->expires_at), 'created_at' => S::iso($row->created_at)];
    }
}
