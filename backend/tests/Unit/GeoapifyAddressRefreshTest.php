<?php

namespace Tests\Unit;

use App\Services\Discovery\GeoapifyAddressRefresh;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class GeoapifyAddressRefreshTest extends TestCase
{
    public function test_existing_business_gets_sourced_address_with_one_bounded_provider_request(): void
    {
        config(['services.geoapify.key' => 'test-key', 'services.discovery_cost.provider_requests_per_day' => 100]);
        Schema::create('workspaces', function (Blueprint $t): void { $t->id(); $t->string('timezone'); $t->decimal('monthly_budget'); $t->unsignedInteger('retention_days'); });
        Schema::create('businesses', function (Blueprint $t): void { $t->id(); $t->unsignedBigInteger('workspace_id'); $t->string('full_address')->nullable(); $t->dateTime('updated_at')->nullable(); });
        Schema::create('sources', function (Blueprint $t): void { $t->id(); $t->unsignedBigInteger('workspace_id'); $t->string('provider'); $t->string('source_url'); $t->string('external_reference'); $t->string('license_reference'); $t->dateTime('retrieved_at'); $t->dateTime('retention_expires_at'); $t->dateTime('created_at')->nullable(); });
        Schema::create('business_sources', function (Blueprint $t): void { $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('business_id'); $t->unsignedBigInteger('source_id'); });
        Schema::create('source_storage_approvals', function (Blueprint $t): void { $t->id(); $t->unsignedBigInteger('workspace_id'); $t->string('provider_key'); $t->string('source_host'); $t->string('license_reference'); $t->string('terms_url'); $t->text('allowed_fields'); $t->unsignedInteger('retention_days'); $t->dateTime('expires_at'); });
        Schema::create('integration_accounts', function (Blueprint $t): void { $t->id(); $t->unsignedBigInteger('workspace_id'); $t->string('provider_key'); $t->string('status'); $t->decimal('unit_cost'); });
        Schema::create('provider_limits', function (Blueprint $t): void { $t->id(); $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('integration_id'); $t->unsignedInteger('monthly_request_cap'); $t->unsignedInteger('monthly_credit_cap'); });
        Schema::create('provider_request_logs', function (Blueprint $t): void { $t->id(); $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('integration_id'); $t->string('request_kind'); $t->unsignedInteger('credits'); $t->decimal('unit_cost'); $t->decimal('estimated_cost'); $t->string('billing_status'); $t->dateTime('requested_at'); $t->unsignedInteger('http_status')->nullable(); $t->unsignedInteger('latency_ms')->nullable(); $t->string('provider_request_id')->nullable(); });
        Schema::create('cost_reservations', function (Blueprint $t): void { $t->id(); $t->unsignedBigInteger('workspace_id'); $t->dateTime('created_at'); $t->decimal('reserved_cost'); });
        Schema::create('usage_records', function (Blueprint $t): void { $t->id(); $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('integration_id'); $t->unsignedInteger('requests'); $t->unsignedInteger('credits'); $t->decimal('unit_cost'); $t->string('cost_basis'); $t->dateTime('recorded_at'); });
        Schema::create('business_field_observations', function (Blueprint $t): void { $t->id(); $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('business_id'); $t->unsignedBigInteger('source_id'); $t->string('field_name'); $t->text('field_value'); $t->dateTime('retrieved_at'); $t->dateTime('retention_expires_at'); $t->dateTime('created_at'); $t->dateTime('updated_at'); });
        DB::table('workspaces')->insert(['id' => 1, 'timezone' => 'Asia/Kolkata', 'monthly_budget' => 100, 'retention_days' => 90]);
        DB::table('businesses')->insert(['id' => 2, 'workspace_id' => 1]);
        $license = 'OpenStreetMap ODbL 1.0; Geoapify Places';
        DB::table('sources')->insert(['id' => 3, 'workspace_id' => 1, 'provider' => 'geoapify', 'source_url' => 'https://www.openstreetmap.org/node/123', 'external_reference' => 'place-123', 'license_reference' => $license, 'retrieved_at' => now('UTC'), 'retention_expires_at' => now('UTC')->addMonths(2)]);
        DB::table('business_sources')->insert(['workspace_id' => 1, 'business_id' => 2, 'source_id' => 3]);
        DB::table('source_storage_approvals')->insert(['workspace_id' => 1, 'provider_key' => 'geoapify', 'source_host' => 'www.openstreetmap.org', 'license_reference' => $license, 'terms_url' => 'https://www.geoapify.com/terms-and-conditions/', 'allowed_fields' => json_encode(['full_address']), 'retention_days' => 60, 'expires_at' => now('UTC')->addMonth()]);
        DB::table('integration_accounts')->insert(['id' => 4, 'workspace_id' => 1, 'provider_key' => 'geoapify', 'status' => 'connected', 'unit_cost' => 0.01]);
        DB::table('provider_limits')->insert(['workspace_id' => 1, 'integration_id' => 4, 'monthly_request_cap' => 100, 'monthly_credit_cap' => 100]);
        Http::fake(['api.geoapify.com/v2/place-details*' => Http::response(['features' => [['properties' => ['place_id' => 'place-123', 'street' => 'Sardar Patel Road', 'housenumber' => '12', 'formatted' => '12 Sardar Patel Road, Adyar, Chennai, Tamil Nadu 600020, India']]]])]);

        $this->assertSame('updated', app(GeoapifyAddressRefresh::class)->refresh(1, 2));
        $this->assertSame('12 Sardar Patel Road, Adyar, Chennai, Tamil Nadu 600020, India', DB::table('businesses')->where('id', 2)->value('full_address'));
        $this->assertSame(2, DB::table('sources')->count());
        $this->assertSame(1, DB::table('provider_request_logs')->count());
        $this->assertSame(1, DB::table('usage_records')->count());
        Http::assertSentCount(1);
    }
}
