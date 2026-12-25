<?php

namespace App\Services\Discovery;

use InvalidArgumentException;

final class SearchProviderRegistry
{
    public function get(string $key): DiscoverySearchProvider
    {
        return match ($key) {
            GeoapifyProvider::KEY => app(GeoapifyProvider::class),
            default => throw new InvalidArgumentException('This search provider is not approved for durable discovery.'),
        };
    }
}
