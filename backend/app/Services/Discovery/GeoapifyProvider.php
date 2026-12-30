<?php

namespace App\Services\Discovery;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class GeoapifyProvider implements DiscoverySearchProvider
{
    public const KEY = 'geoapify';
    public const CATEGORIES = [
        'All businesses' => 'commercial,catering,service,healthcare,education,accommodation,sport,office,entertainment,rental,childcare',
        'Bakery' => 'commercial.food_and_drink.bakery', 'Cafe' => 'catering.cafe',
        'Restaurant' => 'catering.restaurant,catering.fast_food,catering.food_court', 'Hotel' => 'accommodation.hotel,accommodation.guest_house,accommodation.motel',
        'Retail' => 'commercial', 'Supermarket' => 'commercial.supermarket',
        'Pharmacy' => 'healthcare.pharmacy', 'Clinic' => 'healthcare.clinic',
        'Dentist' => 'healthcare.dentist', 'Salon' => 'service.beauty',
        'Gym' => 'sport.fitness', 'School' => 'education.school',
        'Real Estate' => 'office.estate_agent', 'Auto Repair' => 'service.vehicle',
    ];

    public function configured(?int $workspace = null): bool { return filled($this->key($workspace)); }

    public static function endpoint(string $path): string
    {
        $base = app()->environment('testing') ? config('services.geoapify.test_base_url') : null;
        return rtrim($base ?: 'https://api.geoapify.com', '/').$path;
    }

    public function key(?int $workspace = null): ?string
    {
        return app()->environment('testing')
            ? (config('services.geoapify.key') ?: null)
            : (app(GeoapifyEnvKey::class)->get() ?: config('services.geoapify.key') ?: null);
    }

    public function search(object $search, ?callable $record = null): array
    {
        $key = $this->key(isset($search->workspace_id) ? (int) $search->workspace_id : null);
        if (! $key) throw new DiscoveryProviderException('PROVIDER_NOT_CONFIGURED', 'Geoapify API key is not configured.', false);
        $query = implode(', ', array_unique(array_filter([$search->pin ?: $search->area ?: $search->city, $search->city, $search->state, 'India'])));
        $started = microtime(true);
        $geo = Http::timeout(15)->get(self::endpoint('/v1/geocode/search'), ['text' => $query, 'format' => 'json', 'filter' => 'countrycode:in', 'limit' => 5, 'apiKey' => $key]);
        if ($record) $record('geocode', $geo, (int) round((microtime(true) - $started) * 1000));
        $this->assertResponse($geo);
        $place = $this->matchingPlace((array) $geo->json('results'), $search);
        if (! $place) {
            throw new DiscoveryProviderException('LOCATION_NOT_FOUND', 'The requested Indian location could not be resolved.', false);
        }
        $limit = self::scanLimit((int) $search->result_limit);
        $started = microtime(true);
        $places = Http::timeout(25)->get(self::endpoint('/v2/places'), ['categories' => self::CATEGORIES[$search->category], 'filter' => 'place:'.$place['place_id'], 'limit' => $limit, 'offset' => max(0, (int) ($search->provider_offset ?? 0)), 'apiKey' => $key]);
        if ($record) $record('places', $places, (int) round((microtime(true) - $started) * 1000));
        $this->assertResponse($places);
        $features = $places->json('features');
        if (! is_array($features)) throw new DiscoveryProviderException('INVALID_RESPONSE', 'Geoapify returned an invalid response.', true);
        $seenIds = [];
        if (isset($search->workspace_id)) {
            $ids = array_values(array_unique(array_filter(array_map(fn ($feature) => $feature['properties']['place_id'] ?? null, $features), 'is_string')));
            if ($ids) $seenIds = DB::table('business_aliases')->where('workspace_id', $search->workspace_id)->where('provider_key', self::KEY)->whereIn('external_id', $ids)->pluck('external_id')->flip()->all();
        }
        $items = [];
        $batchIds = [];
        $withoutPhone = 0;
        $alreadyKnown = 0;
        $prospects = app(CommercialProspectFilter::class);
        $contacts = app(Contactability::class);
        foreach ($features as $feature) {
            $p = $feature['properties'] ?? [];
            if (empty($p['place_id']) || empty($p['name'])) continue;
            if (isset($seenIds[$p['place_id']])) { $alreadyKnown++; continue; }
            if (isset($batchIds[$p['place_id']])) continue;
            $batchIds[$p['place_id']] = true;
            if ($prospects->rejectionReason($p)) continue;
            if ($search->pin && ($p['postcode'] ?? '') !== $search->pin) continue;
            if ($search->keywords && ! str_contains(mb_strtolower(($p['name'] ?? '').' '.($p['formatted'] ?? '')), mb_strtolower($search->keywords))) continue;
            $phone = $this->usablePhone((array) ($p['contact'] ?? []), $contacts);
            if (! $phone) { $withoutPhone++; continue; }
            $items[] = [
                'external_id' => (string) $p['place_id'], 'name' => (string) $p['name'],
                'industry' => $search->category === 'All businesses' ? $this->industryFromCategories($p['categories'] ?? []) : $search->category, 'area' => $p['suburb'] ?? $p['district'] ?? $search->area ?? $search->city,
                'city' => $p['city'] ?? $search->city, 'state' => $p['state'] ?? $search->state, 'country' => $p['country'] ?? 'India',
                'pin' => $p['postcode'] ?? null, 'website' => $this->publicWebsite($p['website'] ?? null),
                'full_address' => $this->fullAddress($p),
                'website_listed' => filled($p['website'] ?? null),
                'phone' => $phone, 'email' => $p['contact']['email'] ?? null,
                'source_url' => $this->osmSourceUrl($p),
                'retrieved_at' => now('UTC')->format('Y-m-d H:i:s.u'),
            ];
            if (count($items) >= $search->result_limit) break;
        }
        return ['items' => $items, 'request_count' => 2, 'provider_count' => count($features), 'without_phone_count' => $withoutPhone, 'already_known_count' => $alreadyKnown, 'estimated_credits' => 1 + max(1, (int) ceil($limit / 20))];
    }

    public static function scanLimit(int $requested): int
    {
        return min(500, max(100, $requested * 10));
    }

    private function matchingPlace(array $results, object $search): ?array
    {
        $same = fn ($a, $b) => mb_strtolower(trim((string) $a)) === mb_strtolower(trim((string) $b));
        foreach ($results as $place) {
            if (! is_array($place) || empty($place['place_id']) || strtolower((string) ($place['country_code'] ?? '')) !== 'in'
                || ! $same($place['state'] ?? '', $search->state) || ! $same($place['city'] ?? '', $search->city)) continue;
            if (! empty($search->pin) && ! $same($place['postcode'] ?? '', $search->pin)) continue;
            if (! empty($search->area) && ! collect(['suburb', 'district', 'name'])->contains(fn ($field) => $same($place[$field] ?? '', $search->area))) continue;
            return $place;
        }
        return null;
    }

    private function usablePhone(array $contact, Contactability $validator): ?string
    {
        foreach (array_merge([$contact['phone'] ?? null], (array) ($contact['phone_other'] ?? [])) as $value) {
            if (is_string($value) && $validator->validPhone($value)) return $value;
        }
        return null;
    }

    private function publicWebsite(mixed $value): ?string
    {
        if (! is_string($value)) return null;
        $url = trim($value);
        if (strlen($url) > 2048 || ! filter_var($url, FILTER_VALIDATE_URL)) return null;
        $parts = parse_url($url);
        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) return null;
        $host = strtolower(rtrim($parts['host'], '.'));
        if (filter_var($host, FILTER_VALIDATE_IP) || ! preg_match('/^(?=.{4,253}$)[a-z0-9.-]+\.[a-z]{2,}$/', $host)
            || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) return null;
        return $url;
    }

    public function fullAddress(array $properties): ?string
    {
        $street = trim((string) ($properties['street'] ?? ''));
        $number = trim((string) ($properties['housenumber'] ?? ''));
        $line1 = trim((string) ($properties['address_line1'] ?? ''));
        // A zone or locality is not a street address. Keep it in the area field.
        if ($street === '' && $number === '' && ! preg_match('/\b(?:road|street|lane|avenue|salai|cross|highway)\b/iu', $line1)) return null;
        $formatted = trim((string) ($properties['formatted'] ?? ''));
        $addressSignal = $street !== '' ? $street : $line1;
        $signalIsInFormatted = $addressSignal !== '' && str_contains(mb_strtolower($formatted), mb_strtolower($addressSignal));
        $address = $formatted !== '' && $signalIsInFormatted ? $formatted : implode(', ', array_filter([$street !== '' ? trim($number.' '.$street) : $line1, $properties['city'] ?? null, $properties['state'] ?? null, $properties['postcode'] ?? null, $properties['country'] ?? null]));
        return $address !== '' ? mb_substr(preg_replace('/\s+/u', ' ', $address), 0, 2048) : null;
    }

    private function osmSourceUrl(array $properties): ?string
    {
        $raw = $properties['datasource']['raw'] ?? [];
        $type = $raw['osm_type'] ?? $properties['osm_type'] ?? null;
        $id = $raw['osm_id'] ?? $properties['osm_id'] ?? null;
        $type = ['n' => 'node', 'w' => 'way', 'r' => 'relation', 'node' => 'node', 'way' => 'way', 'relation' => 'relation'][(string) $type] ?? null;
        $id = (string) $id;
        if ($type === null || ! preg_match('/^[1-9][0-9]*$/', $id)) return null;
        return 'https://www.openstreetmap.org/'.$type.'/'.$id;
    }

    private function industryFromCategories(array $categories): string
    {
        $labels = [
            'commercial' => 'Retail', 'catering' => 'Food & drink', 'service' => 'Services',
            'healthcare' => 'Healthcare', 'education' => 'Education', 'accommodation' => 'Hospitality',
            'sport' => 'Fitness & sport', 'office' => 'Professional services',
            'entertainment' => 'Entertainment', 'rental' => 'Rental services', 'childcare' => 'Childcare',
        ];
        foreach ($categories as $category) {
            $root = explode('.', (string) $category, 2)[0];
            if (isset($labels[$root])) return $labels[$root];
        }
        return 'Business';
    }

    private function assertResponse($response): void
    {
        if ($response->successful()) return;
        $status = $response->status();
        $code = $status === 429 ? 'PROVIDER_QUOTA' : ($status === 401 || $status === 403 ? 'PROVIDER_AUTH' : 'PROVIDER_ERROR');
        throw new DiscoveryProviderException($code, "Geoapify request failed with HTTP $status.", $status === 429 || $status >= 500);
    }
}
