<?php

use App\Http\Controllers\BusinessController;
use App\Services\Discovery\SourceRetention;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

DB::beginTransaction();
try {
    $now = now('UTC');
    $old = $now->copy()->subDays(40);
    $expired = $now->copy()->subDay();
    $workspace = DB::table('workspaces')->insertGetId(['name' => 'Temporary retention smoke', 'retention_days' => 30, 'created_at' => $now, 'updated_at' => $now]);
    $user = DB::table('users')->insertGetId(['workspace_id' => $workspace, 'name' => 'Temporary Admin', 'email' => 'retention-admin@example.test', 'password_hash' => 'test-only', 'role' => 'admin', 'joined_at' => $now->toDateString(), 'created_at' => $now, 'updated_at' => $now]);
    $business = DB::table('businesses')->insertGetId(['workspace_id' => $workspace, 'name' => 'Old Provider Bakery', 'industry' => 'Bakery', 'area' => 'Adyar', 'city' => 'Chennai', 'website' => 'https://old.example.test', 'created_at' => $now, 'updated_at' => $now]);
    $source = DB::table('sources')->insertGetId(['workspace_id' => $workspace, 'provider' => 'geoapify', 'source_url' => 'https://www.openstreetmap.org/node/999', 'external_reference' => 'osm-retention-999', 'retrieved_at' => $old, 'retention_expires_at' => $expired, 'license_reference' => 'OpenStreetMap ODbL 1.0; Geoapify Places', 'created_at' => $old]);
    DB::table('business_sources')->insert(['workspace_id' => $workspace, 'business_id' => $business, 'source_id' => $source]);
    DB::table('business_aliases')->insert(['workspace_id' => $workspace, 'business_id' => $business, 'provider_key' => 'geoapify', 'external_id' => 'osm-retention-999', 'created_at' => $old, 'updated_at' => $old]);
    foreach (['name' => 'Old Provider Bakery', 'website' => 'https://old.example.test'] as $field => $value) DB::table('business_field_observations')->insert(['workspace_id' => $workspace, 'business_id' => $business, 'source_id' => $source, 'field_name' => $field, 'field_value' => $value, 'retrieved_at' => $old, 'retention_expires_at' => $expired, 'created_at' => $old, 'updated_at' => $old]);
    DB::table('contacts')->insert(['workspace_id' => $workspace, 'business_id' => $business, 'source_id' => $source, 'channel' => 'phone', 'value' => '+919876543210', 'verified' => true, 'verified_at' => $old, 'verification_method' => 'website', 'retention_expires_at' => $expired, 'created_at' => $old, 'updated_at' => $old]);
    DB::table('contacts')->insert(['workspace_id' => $workspace, 'business_id' => $business, 'source_id' => $source, 'channel' => 'email', 'value' => 'owner@example.test', 'verified' => true, 'verified_at' => $now, 'verification_method' => 'email-response', 'retention_expires_at' => $expired, 'created_at' => $old, 'updated_at' => $old]);
    $opportunity = DB::table('opportunities')->insertGetId(['workspace_id' => $workspace, 'business_id' => $business, 'service' => 'seo', 'score' => 25, 'created_at' => $old, 'updated_at' => $old]);
    $audit = DB::table('audits')->insertGetId(['workspace_id' => $workspace, 'business_id' => $business, 'service' => 'seo', 'status' => 'complete', 'summary' => 'Old source result', 'audited_at' => $old, 'created_at' => $old]);
    $finding = DB::table('findings')->insertGetId(['workspace_id' => $workspace, 'audit_id' => $audit, 'finding_key' => 'title_missing', 'title' => 'Title missing', 'severity' => 'high', 'created_at' => $old]);
    DB::table('evidence')->insert(['workspace_id' => $workspace, 'finding_id' => $finding, 'source_id' => $source, 'summary' => 'Old source content', 'observation_state' => 'not-found-in-check', 'confidence' => 'high', 'observed_at' => $old, 'fresh_until' => $now->copy()->addDay(), 'created_at' => $old]);
    DB::table('opportunity_findings')->insert(['workspace_id' => $workspace, 'opportunity_id' => $opportunity, 'finding_id' => $finding]);
    DB::table('activities')->insert(['workspace_id' => $workspace, 'business_id' => $business, 'opportunity_id' => $opportunity, 'user_id' => $user, 'kind' => 'note', 'summary' => 'Call completed', 'created_at' => $now]);
    DB::table('outreach_drafts')->insert(['workspace_id' => $workspace, 'business_id' => $business, 'opportunity_id' => $opportunity, 'created_by' => $user, 'channel' => 'email', 'body' => 'Old provider data in draft', 'approval_status' => 'approved', 'created_at' => $old, 'updated_at' => $old]);
    $request = Request::create('/api/v1/businesses/'.$business, 'PATCH', ['name' => 'Old Provider Bakery', 'industry' => 'Bakery', 'area' => 'Adyar', 'city' => 'Chennai', 'website' => 'https://corrected.example.test']);
    $request->setUserResolver(fn () => (object) ['id' => $user, 'workspace_id' => $workspace, 'role' => 'admin']);
    app(BusinessController::class)->update($request, (string) $business);
    $result = app(SourceRetention::class)->run($workspace);
    $row = DB::table('businesses')->where('id', $business)->first();
    if ($result['sources'] !== 1 || $row->name !== 'Source record expired #'.$business || $row->website !== 'https://corrected.example.test' || $row->data_state !== 'expired') throw new RuntimeException('Expired canonical fields or manual correction were mishandled.');
    if (DB::table('contacts')->where('business_id', $business)->count() !== 1 || DB::table('contacts')->where('business_id', $business)->value('source_id') !== null) throw new RuntimeException('Independent contact verification was not preserved.');
    if (DB::table('sources')->where('id', $source)->exists() || DB::table('business_aliases')->where('business_id', $business)->exists()) throw new RuntimeException('Expired source or alias remains.');
    if (DB::table('evidence')->where('finding_id', $finding)->value('observation_state') !== 'unable-to-verify') throw new RuntimeException('Expired evidence remains usable.');
    if (DB::table('opportunities')->where('id', $opportunity)->value('score') != 0 || ! DB::table('activities')->where('opportunity_id', $opportunity)->where('summary', 'Call completed')->exists()) throw new RuntimeException('Score or unrelated sales history was mishandled.');
    if (DB::table('outreach_drafts')->where('business_id', $business)->value('body') !== 'Source data expired; draft removed.') throw new RuntimeException('Derived outreach draft was not cleared.');
    echo "Source retention smoke passed: canonical data, contacts, evidence, drafts, and sales history.\n";
} finally { DB::rollBack(); }
