<?php

namespace Tests\Unit;

use App\Services\Discovery\DiscoveryManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class DiscoveryProviderOffsetTest extends TestCase
{
    public function test_repeat_manual_and_scheduled_searches_advance_only_the_same_scope(): void
    {
        Schema::create('discovery_searches', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('workspace_id');
            foreach (['country', 'state', 'city', 'area', 'pin', 'category', 'keywords', 'provider_key'] as $field) $table->string($field)->nullable();
            $table->unsignedInteger('result_limit');
        });
        Schema::create('discovery_runs', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('workspace_id'); $table->unsignedBigInteger('search_id'); $table->string('status'); $table->unsignedInteger('provider_count')->default(0);
        });
        $scope = ['workspace_id' => 1, 'country' => 'India', 'state' => 'Tamil Nadu', 'city' => 'Chennai', 'area' => null, 'pin' => null, 'category' => 'Bakery', 'keywords' => null, 'provider_key' => 'geoapify'];
        $first = DB::table('discovery_searches')->insertGetId($scope + ['result_limit' => 20]);
        $second = DB::table('discovery_searches')->insertGetId($scope + ['result_limit' => 40]);
        $other = DB::table('discovery_searches')->insertGetId([...$scope, 'city' => 'Coimbatore', 'result_limit' => 100]);
        DB::table('discovery_runs')->insert([
            ['workspace_id' => 1, 'search_id' => $first, 'status' => 'complete', 'provider_count' => 160],
            ['workspace_id' => 1, 'search_id' => $second, 'status' => 'partial', 'provider_count' => 240],
            ['workspace_id' => 1, 'search_id' => $other, 'status' => 'complete', 'provider_count' => 200],
            ['workspace_id' => 1, 'search_id' => $first, 'status' => 'failed', 'provider_count' => 0],
        ]);
        $search = DB::table('discovery_searches')->find($second);
        $this->assertSame(400, app(DiscoveryManager::class)->providerOffset($search, 5));
    }
}
