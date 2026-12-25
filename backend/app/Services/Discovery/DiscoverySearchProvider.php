<?php

namespace App\Services\Discovery;

interface DiscoverySearchProvider
{
    public function search(object $search, ?callable $record = null): array;
}
