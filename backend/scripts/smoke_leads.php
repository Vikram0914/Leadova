<?php

use App\Services\Discovery\LeadQualification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;

DB::beginTransaction();
try {
    $now = now('UTC');
    $w = DB::table('workspaces')->insertGetId(['name' => 'Temporary qualification check', 'created_at' => $now, 'updated_at' => $now]);
    $extract = tempnam(sys_get_temp_dir(), 'leadova-overture-');
    file_put_contents($extract, "\x1e".json_encode(['type' => 'Feature', 'geometry' => ['type' => 'Point', 'coordinates' => [80.25, 13.02]], 'properties' => [
        'id' => 'smoke-place-1', 'names' => ['primary' => 'Temporary Overture Cafe'], 'basic_category' => 'cafe',
        'addresses' => [['locality' => 'Chennai', 'region' => 'IN-TN', 'country' => 'IN']],
        'sources' => [['provider' => 'meta', 'license' => 'CDLA-Permissive-2.0']],
        'websites' => ['https://example.test'], 'phones' => ['+914412345678'],
    ]], JSON_THROW_ON_ERROR)."\n");
    file_put_contents($extract, "\x1e".json_encode(['type' => 'Feature', 'geometry' => ['type' => 'Point', 'coordinates' => [80.25, 13.02]], 'properties' => [
        'id' => 'smoke-unlicensed', 'names' => ['primary' => 'Unlicensed Place'], 'basic_category' => 'cafe',
        'addresses' => [['locality' => 'Chennai', 'region' => 'IN-TN', 'country' => 'IN']],
        'sources' => [['provider' => 'unknown']],
    ]], JSON_THROW_ON_ERROR)."\n", FILE_APPEND);
    try {
        if (Artisan::call('leadova:import-overture', ['file' => $extract, '--workspace' => $w, '--release' => '2026-12-16.0', '--limit' => 10]) !== 0) throw new RuntimeException('Overture import failed.');
        if (! DB::table('business_aliases')->where('workspace_id', $w)->where('provider_key', 'overture')->where('external_id', 'smoke-place-1')->exists()) throw new RuntimeException('Overture candidate missing.');
        if (DB::table('business_aliases')->where('workspace_id', $w)->where('external_id', 'smoke-unlicensed')->exists()) throw new RuntimeException('Unlicensed candidate imported.');
        Artisan::call('leadova:import-overture', ['file' => $extract, '--workspace' => $w, '--release' => '2026-12-16.0', '--limit' => 10]);
        if (DB::table('business_aliases')->where('workspace_id', $w)->where('external_id', 'smoke-place-1')->count() !== 1) throw new RuntimeException('Import was not idempotent.');
    } finally { unlink($extract); }
    $b = DB::table('businesses')->insertGetId(['workspace_id' => $w, 'name' => 'Temporary Bakehouse', 'industry' => 'Bakery', 'area' => 'Adyar', 'city' => 'Chennai', 'created_at' => $now, 'updated_at' => $now]);
    $s = DB::table('sources')->insertGetId(['workspace_id' => $w, 'provider' => 'business-website', 'source_url' => 'https://example.test/contact', 'retrieved_at' => $now, 'created_at' => $now]);
    DB::table('contacts')->insert(['workspace_id' => $w, 'business_id' => $b, 'source_id' => $s, 'channel' => 'email', 'value' => 'sales@example.test', 'verified' => true, 'verified_at' => $now, 'verification_method' => 'website', 'retrieved_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
    $a = DB::table('audits')->insertGetId(['workspace_id' => $w, 'business_id' => $b, 'service' => 'website', 'status' => 'complete', 'created_at' => $now]);
    $f = DB::table('findings')->insertGetId(['workspace_id' => $w, 'audit_id' => $a, 'title' => 'HTTPS missing', 'severity' => 'high', 'finding_key' => 'https_missing', 'created_at' => $now]);
    DB::table('evidence')->insert(['workspace_id' => $w, 'finding_id' => $f, 'source_id' => $s, 'summary' => 'HTTP homepage', 'observation_state' => 'observed', 'confidence' => 'high', 'observed_at' => $now, 'fresh_until' => $now->copy()->addMonth(), 'created_at' => $now]);
    $o = DB::table('opportunities')->insertGetId(['workspace_id' => $w, 'business_id' => $b, 'service' => 'website', 'score' => 25, 'analyzed_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
    DB::table('opportunity_findings')->insert(['workspace_id' => $w, 'opportunity_id' => $o, 'finding_id' => $f]);
    $rules = app(LeadQualification::class);
    $eligible = $rules->assess($w, DB::table('opportunities')->find($o));
    if (! $eligible['eligible']) throw new RuntimeException('Expected eligible lead.');
    if ($eligible['contactability']['score'] !== 45) throw new RuntimeException('Contactability score is inconsistent.');
    $rules->queueForBusiness($w, $b);
    if (DB::table('lead_reviews')->where('opportunity_id', $o)->value('status') !== 'pending') throw new RuntimeException('Expected pending review.');
    $userId = DB::table('users')->insertGetId(['workspace_id' => $w, 'name' => 'Temporary Reviewer', 'email' => 'reviewer@example.test', 'password_hash' => 'test-only', 'role' => 'staff', 'joined_at' => $now->toDateString(), 'created_at' => $now, 'updated_at' => $now]);
    $intentRequest = \Illuminate\Http\Request::create('/api/v1/businesses/'.$b.'/intent-signals', 'POST', [
        'signal_type' => 'new-outlet', 'source_url' => 'https://example.test/news',
        'source_name' => 'Business website', 'license_reference' => 'Public business announcement',
        'observed_on' => $now->toDateString(), 'evidence_note' => 'A new outlet announcement was reviewed on the business website.', 'confidence' => 'medium',
    ]);
    $intentRequest->setUserResolver(fn () => (object) ['id' => $userId, 'workspace_id' => $w, 'role' => 'staff']);
    if (app(\App\Http\Controllers\IntentSignalController::class)->store($intentRequest, (string) $b)->getStatusCode() !== 201) throw new RuntimeException('Intent signal was not stored.');
    if (DB::table('business_intent_signals')->where('workspace_id', $w)->where('business_id', $b)->count() !== 1) throw new RuntimeException('Intent signal relationship is incorrect.');
    $funnelRequest = \Illuminate\Http\Request::create('/api/v1/lead-funnel', 'GET');
    $funnelRequest->setUserResolver(fn () => (object) ['id' => $userId, 'workspace_id' => $w, 'role' => 'staff']);
    $funnel = app(\App\Http\Controllers\LeadQualificationController::class)->funnel($funnelRequest)->getData(true)['data'];
    if (($funnel['by_source'][0]['provider'] ?? null) !== 'overture' || ($funnel['by_source'][0]['discovered'] ?? null) !== 1) throw new RuntimeException('Source funnel is inconsistent.');
    $request = \Illuminate\Http\Request::create('/api/v1/lead-reviews', 'PATCH', ['decision' => 'qualified', 'note' => 'Contact and website evidence checked.']);
    $request->setUserResolver(fn () => (object) ['id' => $userId, 'workspace_id' => $w, 'role' => 'staff']);
    $reviewId = DB::table('lead_reviews')->where('opportunity_id', $o)->value('id');
    app(\App\Http\Controllers\LeadQualificationController::class)->review($request, (string) $reviewId, $rules);
    if (DB::table('lead_reviews')->where('id', $reviewId)->value('status') !== 'qualified') throw new RuntimeException('Review decision did not persist.');
    $outcomeRequest = \Illuminate\Http\Request::create('/api/v1/activities', 'POST', ['business_id' => $b, 'opportunity_id' => $o, 'kind' => 'email', 'outcome' => 'replied', 'summary' => 'Customer replied to the proposal.']);
    $outcomeRequest->setUserResolver(fn () => (object) ['id' => $userId, 'workspace_id' => $w, 'role' => 'staff']);
    app(\App\Http\Controllers\ActivityController::class)->store($outcomeRequest);
    $funnel = app(\App\Http\Controllers\LeadQualificationController::class)->funnel($funnelRequest)->getData(true)['data'];
    if (($funnel['by_source'][0]['replied'] ?? null) !== 0) throw new RuntimeException('Unattributed business entered source funnel.');
    $draftRequest = \Illuminate\Http\Request::create('/api/v1/outreach-drafts', 'POST', ['opportunity_id' => $o, 'channel' => 'email', 'body' => 'A human reviewed this draft.']);
    $draftRequest->setUserResolver(fn () => (object) ['id' => $userId, 'workspace_id' => $w, 'role' => 'staff']);
    if (app(\App\Http\Controllers\OutreachController::class)->store($draftRequest)->getStatusCode() !== 201) throw new RuntimeException('Verified email draft was blocked.');
    DB::table('suppression_records')->insert(['workspace_id' => $w, 'business_id' => $b, 'channel' => 'email', 'normalized_value' => 'sales@example.test', 'reason' => 'test', 'suppressed_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
    $rules->refreshBusiness($w, $b);
    if (app(\App\Http\Controllers\OutreachController::class)->store($draftRequest)->getStatusCode() !== 409) throw new RuntimeException('Suppressed email entered outreach.');
    if (DB::table('lead_reviews')->where('opportunity_id', $o)->value('status') !== 'blocked') throw new RuntimeException('Expected blocked suppressed lead.');
    if (DB::table('opportunities')->where('id', $o)->value('status') !== 'new') throw new RuntimeException('Invalid qualified CRM stage was not cleared.');
    echo "Qualification smoke passed.\n";
} finally {
    DB::rollBack();
}
