<?php

namespace App\Services\Discovery;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class DiscoveryGovernance
{
    /** Fields allowed to become durable canonical data from each reviewed source. */
    private const FIELDS = [
        'geoapify' => ['name', 'industry', 'area', 'city', 'state', 'country', 'pin', 'full_address', 'website', 'phone', 'email'],
        'overture' => ['name', 'industry', 'area', 'city', 'state', 'country', 'pin', 'full_address', 'website', 'phone', 'email'],
        'business-website' => ['email', 'phone', 'website-form', 'social'],
        'twilio' => ['line_type'],
        'builtwith' => ['technology'],
        'hunter' => ['email'],
    ];

    public function allowedFieldsFor(string $provider): array
    {
        return self::FIELDS[$provider] ?? match ($provider) {
            'operator-licensed' => ['name', 'industry', 'area', 'city', 'state', 'country', 'pin', 'full_address', 'website', 'phone', 'email', 'website-form', 'social'],
            default => [],
        };
    }

    public function assertStorable(string $provider, string $field, ?string $sourceUrl, ?string $licenseReference): void
    {
        if (! in_array($field, self::FIELDS[$provider] ?? [], true) || ! $sourceUrl || ! filter_var($sourceUrl, FILTER_VALIDATE_URL)
            || ! in_array(strtolower((string) parse_url($sourceUrl, PHP_URL_SCHEME)), ['http', 'https'], true) || ! $licenseReference) {
            throw new InvalidArgumentException('The source and field need a reviewed storage policy and provenance before persistence.');
        }
    }

    public function operatorApproval(int $workspace, string $provider, string $sourceUrl, string $licenseReference, array $fields, string $retrievedAt): object
    {
        if (! in_array($provider, ['geoapify', 'overture', 'business-website', 'operator-licensed', 'twilio', 'builtwith', 'hunter'], true)) throw new InvalidArgumentException('Provider storage is not reviewed.');
        $host = strtolower((string) parse_url($sourceUrl, PHP_URL_HOST));
        if (! $host) throw new InvalidArgumentException('A source host is required.');
        $approval = DB::table('source_storage_approvals')->where('workspace_id', $workspace)
            ->where('provider_key', $provider)->where('source_host', $host)->where('license_reference', $licenseReference)
            ->whereNotNull('terms_url')
            ->where('expires_at', '>', now('UTC'))->first();
        if (! $approval || array_diff($fields, $this->allowedFieldsFor($provider))
            || array_diff($fields, json_decode($approval->allowed_fields, true) ?: [])) {
            throw new InvalidArgumentException('This source and its fields do not have an active storage approval.');
        }
        if (strtotime($retrievedAt) > time()) throw new InvalidArgumentException('Source retrieval time cannot be in the future.');
        return $approval;
    }

    public function hasActiveApproval(int $workspace, string $provider, string $host, string $licenseReference, array $fields): bool
    {
        try {
            $this->operatorApproval($workspace, $provider, 'https://'.$host.'/', $licenseReference, $fields, now('UTC')->toDateTimeString());
            return true;
        } catch (InvalidArgumentException) { return false; }
    }

    public function assertEvidence(int $workspace, int $businessId, array $evidenceIds, ?int $opportunityId = null): void
    {
        if (! $evidenceIds || count($evidenceIds) !== count(array_unique($evidenceIds))) throw new InvalidArgumentException('Evidence references are required and must be unique.');
        $query = DB::table('evidence as e')->join('findings as f', 'f.id', '=', 'e.finding_id')->join('audits as a', 'a.id', '=', 'f.audit_id')
            ->join('sources as s', 's.id', '=', 'e.source_id')
            ->where('e.workspace_id', $workspace)->where('a.business_id', $businessId)
            ->whereIn('a.status', ['complete', 'partial'])->where('f.review_state', '!=', 'rejected')
            ->whereIn('e.id', $evidenceIds)->whereNotNull('s.source_url')->whereNotNull('e.observed_at')
            ->whereIn('e.observation_state', ['observed', 'not-found-in-check'])
            ->where(function ($q) { $q->whereNull('s.retention_expires_at')->orWhere('s.retention_expires_at', '>', now('UTC')); })
            ->where(function ($q) { $q->whereNull('e.fresh_until')->orWhere('e.fresh_until', '>', now('UTC')); });
        if ($opportunityId !== null) $query->join('opportunity_findings as of', 'of.finding_id', '=', 'f.id')
            ->where('of.workspace_id', $workspace)->where('of.opportunity_id', $opportunityId);
        $count = $query->distinct()->count('e.id');
        if ($count !== count($evidenceIds)) throw new InvalidArgumentException('The claim references missing, stale, uncertain, or unrelated evidence.');
    }

    public function aiReady(): array
    {
        return [
            'provider_storage' => false,
            'browser_isolation' => false,
            'evidence_integrity' => false,
            'cost_limits' => false,
            'automated_ai_discovery_enabled' => false,
            'pending' => [
                'provider_storage' => 'Automated expiry and canonical-field correction are not complete.',
                'browser_isolation' => 'The offline Playwright worker exists; deployment-level isolation review and AI pipeline integration remain pending.',
                'evidence_integrity' => 'Manual interpretations validate current evidence references; automated pipeline and adversarial review remain pending.',
                'cost_limits' => 'Manual interpretation, browser inspection, and Geoapify caps are enforced. Automated AI discovery is still disabled; its orchestration, concurrent-worker verification, and provider timeout pilot are pending.',
            ],
        ];
    }
}
