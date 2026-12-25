<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use RuntimeException;
use Tests\TestCase;

class HealthEndpointTest extends TestCase
{
    public function test_readiness_reports_connected_dependencies(): void
    {
        DB::shouldReceive('select')->once()->with('SELECT 1')->andReturn([1]);
        Redis::shouldReceive('connection')->once()->andReturn(new class
        {
            public function ping(): string
            {
                return 'PONG';
            }
        });

        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.database', 'connected')
            ->assertJsonPath('data.redis', 'connected');
    }

    public function test_readiness_returns_503_when_database_is_unavailable(): void
    {
        DB::shouldReceive('select')->once()->andThrow(new RuntimeException('offline'));

        $this->getJson('/api/v1/health')
            ->assertStatus(503)
            ->assertJsonPath('error.code', 'SERVICE_UNAVAILABLE');
    }
}
