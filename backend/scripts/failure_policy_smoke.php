<?php

use App\Jobs\RunDiscovery;
use App\Jobs\RunBrowserInspection;
use App\Services\Discovery\DiscoveryCandidateStager;
use App\Services\Discovery\DiscoveryManager;
use App\Services\Discovery\SearchProviderRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

DB::beginTransaction();
try {
    $now = now('UTC');
    config(['services.geoapify.key' => 'offline-failure-test', 'services.discovery_cost.discovery_spend_per_run' => 25]);
    $workspace = DB::table('workspaces')->insertGetId(['name' => 'Temporary failure policy', 'monthly_budget' => 100, 'created_at' => $now, 'updated_at' => $now]);
    $admin = DB::table('users')->insertGetId(['workspace_id' => $workspace, 'name' => 'Failure Admin', 'email' => 'failure@example.test', 'password_hash' => 'test-only', 'role' => 'admin', 'joined_at' => $now->toDateString(), 'created_at' => $now, 'updated_at' => $now]);
    $integration = DB::table('integration_accounts')->insertGetId(['workspace_id' => $workspace, 'provider_key' => 'geoapify', 'name' => 'Geoapify', 'purpose' => 'Discovery', 'status' => 'connected', 'unit_cost' => 0.01, 'created_at' => $now, 'updated_at' => $now]);
    DB::table('provider_limits')->insert(['workspace_id' => $workspace, 'integration_id' => $integration, 'monthly_request_cap' => 100, 'monthly_credit_cap' => 100, 'pause_when_exceeded' => true]);
    $search = DB::table('discovery_searches')->insertGetId(['workspace_id' => $workspace, 'created_by' => $admin, 'name' => 'Failure check', 'search_type' => 'manual', 'country' => 'India', 'state' => 'Tamil Nadu', 'city' => 'Chennai', 'category' => 'Bakery', 'service' => 'seo', 'provider_key' => 'geoapify', 'result_limit' => 20, 'created_at' => $now, 'updated_at' => $now]);
    $run = fn () => DB::table('discovery_runs')->insertGetId(['workspace_id' => $workspace, 'search_id' => $search, 'status' => 'queued', 'created_at' => $now]);
    $execute = fn (int $id) => (new RunDiscovery($id))->handle(app(DiscoveryManager::class), app(SearchProviderRegistry::class), app(DiscoveryCandidateStager::class));
    $unapproved = $run();
    $execute($unapproved);
    $row = DB::table('discovery_runs')->find($unapproved);
    if ($row->status !== 'failed' || $row->error_code !== 'STORAGE_APPROVAL_REQUIRED' || DB::table('provider_request_logs')->where('discovery_run_id', $unapproved)->exists()) throw new RuntimeException('Unapproved source reached provider work.');
    $unknownSearch = DB::table('discovery_searches')->insertGetId(['workspace_id' => $workspace, 'created_by' => $admin, 'name' => 'Unknown provider', 'search_type' => 'manual', 'country' => 'India', 'state' => 'Tamil Nadu', 'city' => 'Chennai', 'category' => 'Bakery', 'service' => 'seo', 'provider_key' => 'unknown', 'result_limit' => 20, 'created_at' => $now, 'updated_at' => $now]);
    $unknownRun = DB::table('discovery_runs')->insertGetId(['workspace_id' => $workspace, 'search_id' => $unknownSearch, 'status' => 'queued', 'created_at' => $now]);
    $execute($unknownRun);
    if (DB::table('discovery_runs')->where('id', $unknownRun)->value('error_code') !== 'PROVIDER_NOT_APPROVED') throw new RuntimeException('Unknown provider was not rejected.');
    DB::table('source_storage_approvals')->insert(['workspace_id' => $workspace, 'provider_key' => 'geoapify', 'source_host' => 'www.openstreetmap.org', 'license_reference' => 'OpenStreetMap ODbL 1.0; Geoapify Places', 'terms_url' => 'https://example.test/terms', 'allowed_fields' => json_encode(['name','industry','area','city','state','country']), 'retention_days' => 30, 'review_note' => 'Smoke approval of limited fields only', 'approved_by' => $admin, 'approved_at' => $now, 'expires_at' => $now->copy()->addDay()]);
    config(['services.discovery_cost.discovery_spend_per_run' => 0.001]);
    $blocked = $run();
    $execute($blocked);
    $row = DB::table('discovery_runs')->find($blocked);
    if ($row->status !== 'budget_blocked' || $row->error_code !== 'RUN_COST_CAP' || DB::table('provider_request_logs')->where('discovery_run_id', $blocked)->exists()) throw new RuntimeException('Budget-blocked run dispatched provider work.');
    config(['services.discovery_cost.discovery_spend_per_run' => 25]);
    Http::fake([
        'api.geoapify.com/v1/geocode/search*' => Http::response(['results' => [['place_id' => 'test-place', 'country_code' => 'in']]], 200),
        'api.geoapify.com/v2/places*' => Http::response(['features' => [['properties' => ['place_id' => 'test-business', 'name' => 'Unlicensed Bakery', 'osm_type' => 'n', 'osm_id' => 999, 'website' => 'https://unapproved.example.test']]]], 200),
    ]);
    $rejected = $run();
    $execute($rejected);
    $row = DB::table('discovery_runs')->find($rejected);
    if ($row->status !== 'failed' || $row->error_code !== 'SOURCE_POLICY_REJECTED' || DB::table('businesses')->where('workspace_id', $workspace)->exists() || DB::table('discovery_candidates')->where('run_id', $rejected)->exists()) throw new RuntimeException('Unapproved field reached canonical storage.');
    config(['services.browser.image' => 'offline-test-image', 'services.browser.seccomp_profile' => base_path('../browser-worker/seccomp_profile.json')]);
    $unsafeBusiness = DB::table('businesses')->insertGetId(['workspace_id' => $workspace, 'name' => 'Unsafe target', 'industry' => 'Bakery', 'area' => 'Adyar', 'city' => 'Chennai', 'website' => 'http://127.0.0.1/', 'created_at' => $now, 'updated_at' => $now]);
    $inspection = DB::table('browser_inspections')->insertGetId(['workspace_id' => $workspace, 'business_id' => $unsafeBusiness, 'requested_by' => $admin, 'status' => 'queued', 'page_limit' => 1, 'created_at' => $now]);
    (new RunBrowserInspection($inspection))->handle(app(\App\Services\Discovery\BrowserPageCollector::class), app(\App\Services\Intelligence\SafeWebsiteFetcher::class), app(\App\Services\Discovery\OfflineBrowserRunner::class));
    $browser = DB::table('browser_inspections')->find($inspection);
    if ($browser->status !== 'failed' || $browser->error_code !== 'UNSAFE_HOST' || DB::table('browser_page_observations')->where('inspection_id', $inspection)->exists()) throw new RuntimeException('Unsafe browser target was processed.');
    echo "Failure policy smoke passed: source preflight, budget block, rejected candidate, unsafe browser target, no fabricated business.\n";
} finally {
    DB::rollBack();
}
