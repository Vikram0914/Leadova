<?php

namespace App\Services\Discovery;

use InvalidArgumentException;

final class SearchQueryPlanner
{
    public function fallback(string $category, string $area, string $city): array
    {
        return $this->normalize([
            "$category in $area $city",
            "$category businesses in $area $city",
            "$category official websites $area $city",
        ], $category, $area, $city);
    }

    public function normalize(array $queries, string $category, string $area, string $city): array
    {
        $category = trim($category);
        $area = trim($area);
        $city = trim($city);
        if ($category === '' || $city === '' || mb_strlen($category) > 120 || mb_strlen($area) > 120 || mb_strlen($city) > 120) {
            throw new InvalidArgumentException('A bounded category and city are required.');
        }
        $found = [];
        foreach ($queries as $query) {
            if (! is_string($query)) continue;
            $query = trim(preg_replace('/\s+/u', ' ', $query));
            if (mb_strlen($query) < 8 || mb_strlen($query) > 160 || preg_match('~https?://|\b(site:|filetype:|inurl:)~i', $query)) continue;
            if (! str_contains(mb_strtolower($query), mb_strtolower($city))) continue;
            if ($area !== '' && ! str_contains(mb_strtolower($query), mb_strtolower($area))) continue;
            $key = mb_strtolower($query);
            if (! isset($found[$key])) $found[$key] = $query;
            if (count($found) >= 5) break;
        }
        return array_values($found);
    }
}
