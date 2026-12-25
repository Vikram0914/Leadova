<?php

namespace App\Services\Discovery;

final class CommercialProspectFilter
{
    /** A conservative filter for clearly public bodies, not a conversion prediction. */
    public function rejectionReason(array $place): ?string
    {
        $name = mb_strtolower(trim((string) ($place['name'] ?? '')));
        $name = preg_replace('/[.,]+/u', ' ', $name);
        $categories = array_map('strtolower', array_filter((array) ($place['categories'] ?? []), 'is_string'));
        $raw = (array) ($place['datasource']['raw'] ?? $place['provider_raw'] ?? []);
        foreach (['operator:type', 'operator_type', 'ownership'] as $field) {
            if (in_array(mb_strtolower(trim((string) ($raw[$field] ?? ''))), ['government', 'public', 'state', 'municipal'], true)) {
                return 'public_operator';
            }
        }
        if (filled($raw['government'] ?? null) || in_array(mb_strtolower((string) ($raw['office'] ?? '')), ['government', 'administrative'], true)
            || in_array(mb_strtolower((string) ($raw['amenity'] ?? '')), ['police', 'courthouse', 'fire_station', 'townhall'], true)) {
            return 'public_facility';
        }
        foreach ($categories as $category) {
            if (preg_match('/(^|\.)(government|public_authority|police|courthouse|fire_station|townhall)(\.|$)/', $category)) return 'public_category';
        }
        if (preg_match('/^(?:government|govt)\b(?!\s+(?:approved|recognised|recognized|registered|licensed)\b)|\bgovernment\s+(?:general|medical|hospital|school|college|office|polytechnic|higher|primary|district|arts)\b|\b(?:municipal corporation|city corporation|collectorate|secretariat|district court|high court|police station|public health centre|primary health centre)\b/u', $name)) {
            return 'public_institution_name';
        }
        if (preg_match('/\b(?:indian institute of technology|iit[ -]?madras|madras institute of technology|university of madras|anna university|tamil nadu open university|all india institute of medical sciences|aiims|esic hospital|railway hospital)\b/u', $name)) {
            return 'public_institution_name';
        }
        $healthcare = count(array_filter($categories, fn (string $category) => str_starts_with($category, 'healthcare'))) > 0;
        if (preg_match('/^g\.?h\.?\s+chennai\b/u', $name)
            || ($healthcare && preg_match('/^g\.?h\.?\s+(?:general hospital|government hospital)\b/u', $name))) {
            return 'public_hospital_name';
        }
        return null;
    }
}
