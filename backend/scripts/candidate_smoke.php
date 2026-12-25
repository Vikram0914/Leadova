<?php

use App\Services\Discovery\DiscoveryCandidateStager;
use App\Services\Discovery\DiscoveryManager;
use Illuminate\Support\Facades\DB;

DB::beginTransaction();
try {
    $now = now('UTC');
    $workspace = DB::table('workspaces')->insertGetId(['name' => 'Temporary candidate test', 'created_at' => $now, 'updated_at' => $now]);
    $admin = DB::table('users')->insertGetId(['workspace_id' => $workspace, 'name' => 'Temporary Admin', 'email' => 'candidate-admin@example.test', 'password_hash' => 'test-only', 'role' => 'admin', 'joined_at' => $now->toDateString(), 'created_at' => $now, 'updated_at' => $now]);
    DB::table('source_storage_approvals')->insert(['workspace_id' => $workspace, 'provider_key' => 'geoapify', 'source_host' => 'www.openstreetmap.org', 'license_reference' => 'OpenStreetMap ODbL 1.0; Geoapify Places', 'terms_url' => 'https://www.geoapify.com/terms-and-conditions/', 'allowed_fields' => json_encode(['name','industry','area','city','state','country','pin','website','phone','email']), 'retention_days' => 30, 'review_note' => 'Local smoke approval for OSM sourced Geoapify place fields.', 'approved_by' => $admin, 'approved_at' => $now, 'expires_at' => $now->copy()->addMonth()]);
    $search = DB::table('discovery_searches')->insertGetId(['workspace_id' => $workspace, 'name' => 'Temporary search', 'search_type' => 'manual', 'country' => 'India', 'state' => 'Tamil Nadu', 'city' => 'Chennai', 'category' => 'Dentist', 'service' => 'seo', 'provider_key' => 'geoapify', 'result_limit' => 10, 'created_at' => $now, 'updated_at' => $now]);
    $run = DB::table('discovery_runs')->insertGetId(['workspace_id' => $workspace, 'search_id' => $search, 'status' => 'running', 'created_at' => $now]);
    $item = ['external_id' => 'osm-candidate-test', 'name' => 'Temporary Dental Clinic', 'industry' => 'Dentist', 'area' => 'Adyar', 'city' => 'Chennai', 'state' => 'Tamil Nadu', 'country' => 'India', 'pin' => '600020', 'website' => 'https://example.test', 'phone' => null, 'email' => null, 'source_url' => 'https://www.openstreetmap.org/node/123', 'retrieved_at' => $now->format('Y-m-d H:i:s.u')];
    $stager = app(DiscoveryCandidateStager::class);
    $candidate = $stager->stage($workspace, $run, 'geoapify', $item);
    $business = app(DiscoveryManager::class)->ingest($workspace, $run, $item);
    $stager->finish($candidate, $business);
    if (DB::table('discovery_candidates')->where('id', $candidate)->value('business_id') != $business) throw new RuntimeException('Candidate did not link to canonical business.');
    if (DB::table('businesses')->where('workspace_id', $workspace)->count() !== 1) throw new RuntimeException('Candidate created a duplicate business.');
    if (! DB::table('business_field_observations')->where('workspace_id', $workspace)->whereNotNull('retention_expires_at')->exists()) throw new RuntimeException('Field retention was not recorded.');
    echo "Candidate smoke passed.\n";
} finally {
    DB::rollBack();
}
