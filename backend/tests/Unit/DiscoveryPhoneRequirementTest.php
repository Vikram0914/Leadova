<?php

namespace Tests\Unit;

use App\Services\Discovery\DiscoveryManager;
use Tests\TestCase;

final class DiscoveryPhoneRequirementTest extends TestCase
{
    public function test_geoapify_result_without_valid_phone_is_not_ingested(): void
    {
        $manager = app(DiscoveryManager::class);
        $this->assertNull($manager->ingest(1, 1, ['name' => 'Prospect', 'phone' => null]));
        $this->assertNull($manager->ingest(1, 1, ['name' => 'Prospect', 'phone' => 'not a number']));
    }
}
