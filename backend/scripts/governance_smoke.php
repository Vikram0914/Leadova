<?php

use App\Http\Controllers\BusinessImportController;
use App\Http\Controllers\DiscoveryGovernanceController;
use App\Services\Discovery\DiscoveryGovernance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

DB::beginTransaction();
try {
    $now = now('UTC');
    $workspace = DB::table('workspaces')->insertGetId(['name' => 'Temporary governance test', 'created_at' => $now, 'updated_at' => $now]);
    $user = DB::table('users')->insertGetId(['workspace_id' => $workspace, 'name' => 'Temporary Admin', 'email' => 'governance@example.test', 'password_hash' => 'test-only', 'role' => 'admin', 'joined_at' => $now->toDateString(), 'created_at' => $now, 'updated_at' => $now]);
    $identity = fn () => (object) ['id' => $user, 'workspace_id' => $workspace, 'role' => 'admin'];
    $payload = ['provider' => 'operator-licensed', 'external_id' => 'governance-1', 'source_url' => 'https://registry.example.test/record/1', 'retrieved_at' => $now->toIso8601String(), 'license_reference' => 'Approved local test license', 'name' => 'Temporary Business', 'industry' => 'Bakery', 'area' => 'Adyar', 'city' => 'Chennai'];
    $import = Request::create('/api/v1/business-imports', 'POST', $payload);
    $import->setUserResolver($identity);
    if (app(BusinessImportController::class)->store($import)->getStatusCode() !== 409) throw new RuntimeException('Unapproved source was accepted.');
    $approval = Request::create('/api/v1/discovery/storage-approvals', 'POST', ['provider_key' => 'operator-licensed', 'source_host' => 'registry.example.test', 'license_reference' => 'Approved local test license', 'terms_url' => 'https://registry.example.test/terms', 'allowed_fields' => ['name','industry','area','city'], 'retention_days' => 30, 'review_note' => 'Reviewed terms permit these four fields for a short local test.', 'expires_at' => $now->copy()->addMonth()->toIso8601String()]);
    $approval->setUserResolver($identity);
    if (app(DiscoveryGovernanceController::class)->approveSource($approval)->getStatusCode() !== 201) throw new RuntimeException('Storage approval failed.');
    if (app(BusinessImportController::class)->store($import)->getStatusCode() !== 201) throw new RuntimeException('Approved source was rejected.');
    if (! DB::table('sources')->where('workspace_id', $workspace)->whereNotNull('retention_expires_at')->exists()) throw new RuntimeException('Retention expiry was not stored.');
    if (app(DiscoveryGovernanceController::class)->start()->getStatusCode() !== 409 || app(DiscoveryGovernance::class)->aiReady()['automated_ai_discovery_enabled']) throw new RuntimeException('AI discovery gate opened early.');
    echo "Governance smoke passed.\n";
} finally {
    DB::rollBack();
}
