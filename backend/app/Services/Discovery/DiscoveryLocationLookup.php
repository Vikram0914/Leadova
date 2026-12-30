<?php

namespace App\Services\Discovery;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class DiscoveryLocationLookup
{
    public function areas(string $query, string $state, string $city, ?int $workspaceId = null): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 2 || mb_strlen($query) > 80 || $state === '' || $city === '') return [];
        $key = app(GeoapifyProvider::class)->key($workspaceId);
        if (! $key) throw new RuntimeException('Configure Geoapify in Settings to use area suggestions.');
        $cacheKey = 'discovery:india:areas:'.hash('sha256', mb_strtolower(implode('|', [$query, $state, $city])));
        return Cache::remember($cacheKey, now()->addHour(), function () use ($query, $state, $city, $key) {
            $response = Http::timeout(10)->get(GeoapifyProvider::endpoint('/v1/geocode/autocomplete'), [
                'text' => implode(', ', [$query, $city, $state, 'India']), 'filter' => 'countrycode:in', 'format' => 'json', 'limit' => 10, 'apiKey' => $key,
            ]);
            if (! $response->successful()) throw new RuntimeException('Area service returned HTTP '.$response->status().'. Try again shortly.');
            $areas = [];
            foreach ($response->json('results') ?? [] as $place) {
                if (mb_strtolower((string) ($place['country_code'] ?? '')) !== 'in'
                    || mb_strtolower((string) ($place['state'] ?? '')) !== mb_strtolower($state)
                    || mb_strtolower((string) ($place['city'] ?? '')) !== mb_strtolower($city)) continue;
                $name = trim((string) ($place['suburb'] ?? $place['district'] ?? $place['name'] ?? ''));
                if ($name === '' || mb_strtolower($name) === mb_strtolower($city)) continue;
                $pin = trim((string) ($place['postcode'] ?? ''));
                $areas[mb_strtolower($name)] = ['main' => $name, 'sub' => $city.($pin !== '' ? ' · '.$pin : ''),
                    'fill' => ['pin' => preg_match('/^[1-9][0-9]{5}$/', $pin) ? $pin : '']];
            }
            return array_values($areas);
        });
    }

    public function cities(string $query, ?string $state, ?int $workspaceId = null): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 2 || mb_strlen($query) > 80) return [];
        $key = app(GeoapifyProvider::class)->key($workspaceId);
        if (! $key) throw new RuntimeException('Configure Geoapify in Settings to use city suggestions.');
        $cacheKey = 'discovery:india:cities:'.hash('sha256', mb_strtolower($query.'|'.$state));
        return Cache::remember($cacheKey, now()->addHour(), function () use ($query, $state, $key) {
            $text = implode(', ', array_filter([$query, $state, 'India']));
            $response = Http::timeout(10)->get(GeoapifyProvider::endpoint('/v1/geocode/autocomplete'), [
                'text' => $text, 'type' => 'city', 'filter' => 'countrycode:in', 'format' => 'json', 'limit' => 10, 'apiKey' => $key,
            ]);
            if (! $response->successful()) throw new RuntimeException('City service returned HTTP '.$response->status().'. Try again shortly.');
            $cities = [];
            foreach ($response->json('results') ?? [] as $place) {
                if (mb_strtolower((string) ($place['country_code'] ?? '')) !== 'in') continue;
                $city = trim((string) ($place['city'] ?? ''));
                $placeState = trim((string) ($place['state'] ?? ''));
                if ($city === '' || $placeState === '' || ($state && mb_strtolower($placeState) !== mb_strtolower($state))) continue;
                $cities[mb_strtolower($city.'|'.$placeState)] = ['main' => $city, 'sub' => $placeState.', India', 'fill' => ['state' => $placeState]];
            }
            return array_values($cities);
        });
    }

    public function pins(string $query, ?string $state, ?string $city, ?int $workspaceId = null): array
    {
        if (! preg_match('/^[0-9]{2,6}$/', $query)) return [];
        $key = app(GeoapifyProvider::class)->key($workspaceId);
        if (! $key) throw new RuntimeException('Configure Geoapify in Settings to use PIN suggestions.');
        $cacheKey = 'discovery:india:pins:'.hash('sha256', mb_strtolower(implode('|', [$query, $state, $city])));
        return Cache::remember($cacheKey, now()->addHour(), function () use ($query, $state, $city, $key) {
            $text = implode(', ', array_filter([$query, $city, $state, 'India']));
            $response = Http::timeout(10)->get(GeoapifyProvider::endpoint('/v1/geocode/autocomplete'), [
                'text' => $text, 'type' => 'postcode', 'filter' => 'countrycode:in', 'format' => 'json', 'limit' => 10, 'apiKey' => $key,
            ]);
            if (! $response->successful()) throw new RuntimeException('PIN service returned HTTP '.$response->status().'. Try again shortly.');
            $pins = [];
            foreach ($response->json('results') ?? [] as $place) {
                if (mb_strtolower((string) ($place['country_code'] ?? '')) !== 'in') continue;
                $pin = trim((string) ($place['postcode'] ?? ''));
                if (! preg_match('/^[1-9][0-9]{5}$/', $pin) || ! str_starts_with($pin, $query)) continue;
                $placeState = trim((string) ($place['state'] ?? ''));
                $placeCity = trim((string) ($place['city'] ?? ''));
                if ($state && mb_strtolower($placeState) !== mb_strtolower($state)) continue;
                if ($city && mb_strtolower($placeCity) !== mb_strtolower($city)) continue;
                $area = trim((string) ($place['suburb'] ?? $place['district'] ?? ''));
                $pins[$pin] = ['main' => $pin, 'sub' => implode(', ', array_filter([$area, $placeCity, $placeState])),
                    'fill' => ['area' => $area, 'city' => $placeCity, 'state' => $placeState]];
            }
            return array_values($pins);
        });
    }

    public function suggestions(string $type, string $query, ?string $state, ?string $city, ?int $workspaceId = null): array
    {
        $query = trim($query);
        if (! in_array($type, ['state', 'city', 'area'], true) || mb_strlen($query) < 2 || mb_strlen($query) > 80) return [];
        $state = trim((string) $state);
        $city = trim((string) $city);
        if ($type !== 'state' && $state === '') return [];
        if ($type === 'area' && $city === '') return [];

        $key = app(GeoapifyProvider::class)->key($workspaceId);
        if (! $key) throw new RuntimeException('Configure Geoapify in Settings to use location suggestions.');

        $cacheKey = 'discovery:india:location:'.hash('sha256', mb_strtolower(implode('|', [$type, $query, $state, $city])));
        return Cache::remember($cacheKey, now()->addHour(), function () use ($type, $query, $state, $city, $key) {
            $text = implode(', ', array_filter([$query, $type === 'area' ? $city : null, $type !== 'state' ? $state : null, 'India']));
            $params = ['text' => $text, 'filter' => 'countrycode:in', 'format' => 'json', 'limit' => 10, 'apiKey' => $key];
            if ($type !== 'area') $params['type'] = $type;
            $response = Http::timeout(10)->get(GeoapifyProvider::endpoint('/v1/geocode/autocomplete'), $params);
            if (! $response->successful()) throw new RuntimeException('Location service returned HTTP '.$response->status().'. Try again shortly.');

            $names = [];
            foreach ($response->json('results') ?? [] as $place) {
                if (mb_strtolower((string) ($place['country_code'] ?? '')) !== 'in') continue;
                if ($type !== 'state' && mb_strtolower((string) ($place['state'] ?? '')) !== mb_strtolower($state)) continue;
                if ($type === 'area' && mb_strtolower((string) ($place['city'] ?? '')) !== mb_strtolower($city)) continue;
                $name = trim((string) match ($type) {
                    'state' => $place['state'] ?? '',
                    'city' => $place['city'] ?? '',
                    default => $place['suburb'] ?? $place['district'] ?? $place['name'] ?? '',
                });
                if ($name !== '' && ($type !== 'area' || mb_strtolower($name) !== mb_strtolower($city))) $names[mb_strtolower($name)] = $name;
            }
            return array_values($names);
        });
    }

    public function matches(string $type, string $value, ?string $state, ?string $city, ?int $workspaceId = null): bool
    {
        foreach ($this->suggestions($type, $value, $state, $city, $workspaceId) as $suggestion) {
            if (mb_strtolower(trim($suggestion)) === mb_strtolower(trim($value))) return true;
        }
        return false;
    }
}
