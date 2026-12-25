<?php

namespace Tests\Unit;

use App\Services\Discovery\GeminiSettings;
use App\Services\Discovery\GeoapifyProvider;
use App\Services\Intelligence\PageSpeedProvider;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class EnvironmentIntegrationKeysTest extends TestCase
{
    public function test_geoapify_and_pagespeed_read_only_server_configuration(): void
    {
        config(['services.geoapify.key' => 'env-geoapify', 'services.pagespeed.key' => 'env-pagespeed']);
        $this->assertSame('env-geoapify', app(GeoapifyProvider::class)->key(1));
        $this->assertSame('env-pagespeed', app(PageSpeedProvider::class)->key(1));
    }

    public function test_gemini_ignores_a_previously_saved_database_key(): void
    {
        config(['services.gemini.key' => 'env-gemini', 'services.gemini.model' => 'gemini-3.8-flash']);
        $query = Mockery::mock();
        DB::shouldReceive('table')->with('integration_accounts')->once()->andReturn($query);
        $query->shouldReceive('where')->twice()->andReturnSelf();
        $query->shouldReceive('first')->once()->andReturn((object) [
            'encrypted_api_key' => 'legacy-database-value', 'model_name' => 'gemini-3.8-flash',
            'daily_request_cap' => 20, 'input_price_per_1000' => 0.139,
            'output_price_per_1000' => 0.693, 'status' => 'connected',
        ]);

        $this->assertSame('env-gemini', app(GeminiSettings::class)->resolve(1)['key']);
    }
}
