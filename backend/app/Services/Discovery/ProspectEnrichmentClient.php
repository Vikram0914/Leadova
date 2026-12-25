<?php

namespace App\Services\Discovery;

use Illuminate\Support\Facades\Http;

final class ProspectEnrichmentClient
{
    public function configured(string $provider, GeoapifyEnvKey $env): bool
    {
        $names = match ($provider) {
            'twilio' => ['TWILIO_ACCOUNT_SID', 'TWILIO_AUTH_TOKEN'],
            'builtwith' => ['BUILTWITH_API_KEY'],
            'hunter' => ['HUNTER_API_KEY'],
            default => [],
        };
        return $names !== [] && collect($names)->every(fn (string $name) => filled($env->get($name)));
    }

    public function lookup(string $provider, string $value, GeoapifyEnvKey $env): array
    {
        return match ($provider) {
            'twilio' => $this->twilio($value, $env),
            'builtwith' => $this->builtwith($value, $env),
            'hunter' => $this->hunter($value, $env),
            default => throw new DiscoveryProviderException('PROVIDER_UNAVAILABLE', 'This provider is not available for enrichment.', false),
        };
    }

    private function twilio(string $phone, GeoapifyEnvKey $env): array
    {
        $sid = $env->get('TWILIO_ACCOUNT_SID');
        $token = $env->get('TWILIO_AUTH_TOKEN');
        if (! $sid || ! $token) throw new DiscoveryProviderException('PROVIDER_NOT_CONFIGURED', 'Twilio Lookup credentials are missing.', false);
        $normalized = preg_replace('/[^0-9+]/', '', $phone);
        if (! preg_match('/^\+?[1-9][0-9]{7,14}$/', $normalized)) throw new DiscoveryProviderException('INVALID_PHONE', 'The phone number cannot be checked.', false);
        if ($normalized[0] !== '+') $normalized = '+'.(str_starts_with($normalized, '91') && strlen($normalized) === 12 ? $normalized : '91'.$normalized);
        $response = Http::withBasicAuth($sid, $token)->acceptJson()->timeout(15)
            ->get('https://lookups.twilio.com/v2/PhoneNumbers/'.rawurlencode($normalized), ['Fields' => 'line_type_intelligence']);
        if (! $response->successful()) throw new DiscoveryProviderException('PROVIDER_REQUEST_FAILED', 'Twilio Lookup did not complete the line check.', true);
        if (! is_bool($response->json('valid')) || ! is_array($response->json('line_type_intelligence'))) {
            throw new DiscoveryProviderException('INVALID_PROVIDER_RESPONSE', 'Twilio Lookup returned an incomplete line check.', false);
        }
        $type = $response->json('line_type_intelligence.type');
        return ['valid' => $response->json('valid') === true, 'line_type' => is_string($type) ? $type : 'unknown',
            'mobile' => $response->json('valid') === true && $type === 'mobile'];
    }

    private function builtwith(string $domain, GeoapifyEnvKey $env): array
    {
        $key = $env->get('BUILTWITH_API_KEY');
        if (! $key) throw new DiscoveryProviderException('PROVIDER_NOT_CONFIGURED', 'BuiltWith API key is missing.', false);
        $response = Http::withHeaders(['Authorization' => 'API '.$key])->acceptJson()->timeout(20)
            ->get('https://api.builtwith.com/v27/api.json', ['LOOKUP' => $domain, 'NOPII' => 'yes', 'LIVEONLY' => 'yes']);
        if (! $response->successful()) throw new DiscoveryProviderException('PROVIDER_REQUEST_FAILED', 'BuiltWith did not complete the domain lookup.', true);
        if ($response->json('Errors')) throw new DiscoveryProviderException('PROVIDER_RESPONSE_ERROR', 'BuiltWith returned a lookup error.', false);
        if (! is_array($response->json('Results'))) throw new DiscoveryProviderException('INVALID_PROVIDER_RESPONSE', 'BuiltWith returned an incomplete domain lookup.', false);
        $technologies = [];
        foreach ($response->json('Results', []) as $entry) {
            foreach (data_get($entry, 'Result.Paths', []) as $path) {
                foreach (($path['Technologies'] ?? []) as $technology) {
                    $name = trim((string) ($technology['Name'] ?? ''));
                    if ($name === '') continue;
                    $technologies[$name] = [
                        'name' => mb_substr($name, 0, 160),
                        'tag' => mb_substr((string) ($technology['Tag'] ?? ''), 0, 80),
                        'confidence' => is_numeric($technology['confidence'] ?? null) ? (float) $technology['confidence'] : null,
                        'last_detected' => $technology['LastDetected'] ?? null,
                    ];
                    if (count($technologies) >= 80) break 3;
                }
            }
        }
        return ['domain' => $domain, 'technologies' => array_values($technologies), 'observation' => 'Technology signals only; absence does not prove a service gap.'];
    }

    private function hunter(string $domain, GeoapifyEnvKey $env): array
    {
        $key = $env->get('HUNTER_API_KEY');
        if (! $key) throw new DiscoveryProviderException('PROVIDER_NOT_CONFIGURED', 'Hunter API key is missing.', false);
        $domain = preg_replace('/^www\./i', '', $domain);
        $response = Http::withHeaders(['X-API-KEY' => $key])->acceptJson()->timeout(20)
            ->get('https://api.hunter.io/v2/domain-search', ['domain' => $domain, 'type' => 'generic', 'limit' => 10]);
        if (! $response->successful()) throw new DiscoveryProviderException('PROVIDER_REQUEST_FAILED', 'Hunter did not complete the domain search.', true);
        if (! is_array($response->json('data.emails'))) throw new DiscoveryProviderException('INVALID_PROVIDER_RESPONSE', 'Hunter returned an incomplete domain search.', false);
        $emails = [];
        foreach ($response->json('data.emails', []) as $record) {
            $email = mb_strtolower(trim((string) ($record['value'] ?? '')));
            if (($record['type'] ?? '') !== 'generic' || ($record['provenance'] ?? '') !== 'found'
                || ! filter_var($email, FILTER_VALIDATE_EMAIL) || ! str_ends_with($email, '@'.$domain)) continue;
            $source = collect($record['sources'] ?? [])->first(fn ($item) => filter_var($item['uri'] ?? null, FILTER_VALIDATE_URL));
            if (! $source) continue;
            $emails[$email] = ['email' => $email, 'source_url' => $source['uri'],
                'last_seen_on' => $source['last_seen_on'] ?? null, 'confidence' => $record['confidence'] ?? null];
        }
        return ['domain' => $domain, 'emails' => array_values($emails), 'observation' => 'Found business emails require separate delivery or reply verification.'];
    }
}
