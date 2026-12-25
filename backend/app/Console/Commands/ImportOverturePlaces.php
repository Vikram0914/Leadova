<?php

namespace App\Console\Commands;

use App\Services\Discovery\DiscoveryGovernance;
use App\Services\Discovery\CommercialProspectFilter;
use App\Services\Discovery\Contactability;
use App\Services\Discovery\DiscoveryAuditScheduler;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ImportOverturePlaces extends Command
{
    protected $signature = 'leadova:import-overture {file : Overture Places GeoJSONSeq file} {--workspace= : Existing workspace ID} {--release= : Overture release identifier} {--limit=5000 : Maximum records to inspect}';
    protected $description = 'Import licensed Overture Places candidates from an India extract with provenance and duplicate review';

    public function handle(): int
    {
        $file = (string) $this->argument('file');
        $workspace = (int) $this->option('workspace');
        if (! $workspace && DB::table('workspaces')->count() === 1) $workspace = (int) DB::table('workspaces')->value('id');
        $release = trim((string) $this->option('release'));
        $limit = (int) $this->option('limit');
        if (! is_file($file) || ! is_readable($file) || ! $workspace || ! DB::table('workspaces')->where('id', $workspace)->exists()
            || ! preg_match('/^\d{4}-\d{2}-\d{2}\.\d+$/', $release) || $limit < 1 || $limit > 100000) {
            $this->error('Provide a readable GeoJSONSeq file, existing workspace, release, and limit from 1 to 100000.');
            return self::FAILURE;
        }
        $counts = ['seen' => 0, 'created' => 0, 'existing' => 0, 'review' => 0, 'skipped' => 0];
        $handle = fopen($file, 'rb');
        try {
            while (! feof($handle) && $counts['seen'] < $limit) {
                $line = trim((string) fgets($handle));
                if ($line === '') continue;
                $counts['seen']++;
                $feature = json_decode(ltrim($line, "\x1e"), true);
                if (! is_array($feature)) { $counts['skipped']++; continue; }
                try { $result = $this->import($workspace, $release, $feature); }
                catch (\InvalidArgumentException $e) { $this->error($e->getMessage()); return self::FAILURE; }
                $counts[$result]++;
            }
        } finally { fclose($handle); }
        $this->info(json_encode($counts));
        return self::SUCCESS;
    }

    private function import(int $workspace, string $release, array $feature): string
    {
        $p = $feature['properties'] ?? [];
        $id = trim((string) ($p['id'] ?? $feature['id'] ?? ''));
        $name = trim((string) ($p['names']['primary'] ?? ''));
        $category = trim((string) ($p['basic_category'] ?? ''));
        if (app(CommercialProspectFilter::class)->rejectionReason(['name' => $name, 'categories' => [$category]])) return 'skipped';
        $address = $p['addresses'][0] ?? [];
        $locality = trim((string) ($address['locality'] ?? ''));
        $region = trim((string) ($address['region'] ?? ''));
        $country = strtoupper(trim((string) ($address['country'] ?? '')));
        $freeformAddress = trim((string) ($address['freeform'] ?? ''));
        $postcode = trim((string) ($address['postcode'] ?? ''));
        $coordinates = $feature['geometry']['coordinates'] ?? [];
        $longitude = (float) ($coordinates[0] ?? 0);
        $latitude = (float) ($coordinates[1] ?? 0);
        $sourceItems = $p['sources'] ?? [];
        $sourceLicenses = array_map(fn ($s) => $s['license'] ?? null, $sourceItems);
        $licenses = array_values(array_unique(array_filter($sourceLicenses)));
        $allowed = ['CDLA-Permissive-2.0', 'CC0-1.0', 'Apache-2.0'];
        if ($id === '' || $name === '' || $category === '' || mb_strlen($id) > 255 || mb_strlen($name) > 200
            || mb_strlen($category) > 120 || mb_strlen($locality) > 120 || mb_strlen($region) > 120
            || $longitude < 68.0 || $longitude > 98.0 || $latitude < 6.0 || $latitude > 38.0
            || $locality === '' || $region === '' || $country !== 'IN'
            || ! $licenses || count(array_filter($sourceLicenses)) !== count($sourceItems) || array_diff($licenses, $allowed)
            || ($p['operating_status'] ?? '') === 'permanently_closed') return 'skipped';
        $alias = DB::table('business_aliases')->where('workspace_id', $workspace)->where('provider_key', 'overture')->where('external_id', $id)->first();
        if ($alias) return 'existing';
        $website = $this->firstValue($p['websites'] ?? [], 'url');
        $websiteParts = $website ? parse_url($website) : false;
        if (! filter_var($website, FILTER_VALIDATE_URL) || ! is_array($websiteParts)
            || ! in_array(strtolower((string) ($websiteParts['scheme'] ?? '')), ['http', 'https'], true)
            || empty($websiteParts['host']) || isset($websiteParts['user']) || isset($websiteParts['pass'])
            || isset($websiteParts['port']) || filter_var($websiteParts['host'], FILTER_VALIDATE_IP)
            || ! preg_match('/^(?=.{4,253}$)[a-z0-9.-]+\.[a-z]{2,}$/i', $websiteParts['host'])
            || str_ends_with(strtolower($websiteParts['host']), '.local')
            || str_ends_with(strtolower($websiteParts['host']), '.internal')) $website = null;
        $phone = $this->firstValue($p['phones'] ?? [], 'value');
        if (! app(Contactability::class)->validPhone((string) $phone)) return 'skipped';
        $email = $this->firstValue($p['emails'] ?? [], 'value');
        $websiteHost = strtolower(preg_replace('/^www\./', '', (string) parse_url($website ?? '', PHP_URL_HOST)));
        $emailDomain = strtolower((string) substr(strrchr($email ?? '', '@') ?: '', 1));
        if (! $websiteHost || $emailDomain !== $websiteHost) $email = null;
        $license = 'Overture Places '.$release.'; '.implode(', ', $licenses);
        $fullAddress = $freeformAddress !== '' && preg_match('/\b(?:road|street|lane|avenue|salai|cross|highway)\b/iu', $freeformAddress) ? mb_substr($freeformAddress, 0, 2048) : null;
        $pin = preg_match('/^[1-9][0-9]{5}$/', $postcode) ? $postcode : null;
        $values = ['name' => $name, 'industry' => $category, 'area' => $locality, 'city' => $locality, 'state' => $region ?: null, 'country' => 'India', 'pin' => $pin, 'full_address' => $fullAddress, 'website' => $website, 'phone' => $phone, 'email' => $email];
        foreach ($values as $field => $value) if ($value) app(DiscoveryGovernance::class)->assertStorable('overture', $field, 'https://docs.overturemaps.org/guides/places/', $license);
        $approval = app(DiscoveryGovernance::class)->operatorApproval($workspace, 'overture', 'https://docs.overturemaps.org/guides/places/', $license,
            array_keys(array_filter($values, fn ($value) => filled($value))), now('UTC')->toDateTimeString());
        $area = $locality;
        $norm = fn (string $s) => mb_strtolower(trim(preg_replace('/\s+/', ' ', $s)));
        $canonical = hash('sha256', $norm($name).'|'.$norm($area).'|'.$norm($locality));
        $result = DB::transaction(function () use ($workspace, $release, $id, $name, $category, $area, $locality, $region, $pin, $fullAddress, $website, $phone, $email, $license, $approval, $canonical) {
            $match = DB::table('businesses')->where('workspace_id', $workspace)->where('canonical_key', $canonical)->first();
            if (! $match && $website) $match = DB::table('businesses')->where('workspace_id', $workspace)->where('website', $website)->first();
            $now = now('UTC');
            $expires = $now->copy()->addDays(min((int) DB::table('workspaces')->where('id', $workspace)->value('retention_days'), (int) $approval->retention_days));
            $sourceId = DB::table('sources')->insertGetId([
                'workspace_id' => $workspace, 'provider' => 'overture', 'source_url' => 'https://docs.overturemaps.org/guides/places/',
                'external_reference' => $id, 'retrieved_at' => $now,
                'retention_expires_at' => $expires,
                'license_reference' => $license, 'created_at' => $now,
            ]);
            $businessId = DB::table('businesses')->insertGetId([
                'workspace_id' => $workspace, 'name' => $name, 'industry' => str_replace('_', ' ', $category),
                'area' => $area, 'city' => $locality, 'state' => $region ?: null, 'country' => 'India', 'pin' => $pin, 'full_address' => $fullAddress,
                'website' => $website,
                'website_condition' => $website ? 'listed' : 'unverified',
                'canonical_key' => $match ? null : $canonical, 'last_discovered_at' => $now,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('business_aliases')->insert(['workspace_id' => $workspace, 'business_id' => $businessId, 'provider_key' => 'overture', 'external_id' => $id, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('business_sources')->insert(['workspace_id' => $workspace, 'business_id' => $businessId, 'source_id' => $sourceId]);
            foreach (['name' => $name, 'industry' => str_replace('_', ' ', $category), 'area' => $area, 'city' => $locality, 'state' => $region ?: null, 'country' => 'India', 'pin' => $pin, 'full_address' => $fullAddress, 'website' => $website] as $field => $value) {
                if ($value) DB::table('business_field_observations')->insert(['workspace_id' => $workspace, 'business_id' => $businessId, 'source_id' => $sourceId, 'field_name' => $field, 'field_value' => $value, 'retrieved_at' => $now, 'retention_expires_at' => $expires, 'created_at' => $now, 'updated_at' => $now]);
            }
            foreach (['phone' => $phone, 'email' => $email] as $channel => $value) {
                if ($value && ($channel !== 'email' || filter_var($value, FILTER_VALIDATE_EMAIL))) DB::table('contacts')->insert([
                    'workspace_id' => $workspace, 'business_id' => $businessId, 'source_id' => $sourceId,
                    'channel' => $channel, 'value' => $value, 'verified' => false,
                    'retrieved_at' => $now, 'retention_expires_at' => $expires, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            if ($match) DB::table('business_merge_reviews')->insert([
                'workspace_id' => $workspace, 'candidate_business_id' => $businessId, 'existing_business_id' => $match->id,
                'status' => 'pending', 'match_evidence' => json_encode(['name' => $name, 'area' => $area, 'city' => $locality]),
                'created_at' => $now, 'updated_at' => $now,
            ]);
            return $match ? 'review' : 'created';
        });
        if ($result === 'created') {
            $businessId = DB::table('business_aliases')->where('workspace_id', $workspace)->where('provider_key', 'overture')->where('external_id', $id)->value('business_id');
            if ($businessId) {
                try { app(DiscoveryAuditScheduler::class)->queueForBusiness($workspace, (int) $businessId); }
                catch (\Throwable $e) { $this->warn('Business '.$businessId.' imported, but analysis could not be queued.'); }
            }
        }
        return $result;
    }

    private function firstValue(array $values, string $key): ?string
    {
        foreach ($values as $value) {
            $candidate = trim((string) (is_array($value) ? ($value[$key] ?? $value['value'] ?? '') : $value));
            if ($candidate !== '') return mb_substr($candidate, 0, 2048);
        }
        return null;
    }
}
