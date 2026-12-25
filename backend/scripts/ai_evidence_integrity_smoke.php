<?php

use App\Services\Discovery\DiscoveryGovernance;
use App\Services\Discovery\InterpretationIntegrity;
use App\Services\Discovery\EvidenceInterpretation;
use App\Jobs\InterpretOpportunity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

DB::beginTransaction();
try {
    $now = now('UTC');
    $workspace = DB::table('workspaces')->insertGetId(['name' => 'Temporary evidence integrity', 'created_at' => $now, 'updated_at' => $now]);
    $user = DB::table('users')->insertGetId(['workspace_id' => $workspace, 'name' => 'Integrity Admin', 'email' => 'integrity@example.test', 'password_hash' => 'test-only', 'role' => 'admin', 'joined_at' => $now->toDateString(), 'created_at' => $now, 'updated_at' => $now]);
    $business = DB::table('businesses')->insertGetId(['workspace_id' => $workspace, 'name' => 'Integrity Bakery', 'industry' => 'Bakery', 'area' => 'Adyar', 'city' => 'Chennai', 'created_at' => $now, 'updated_at' => $now]);
    $opportunity = DB::table('opportunities')->insertGetId(['workspace_id' => $workspace, 'business_id' => $business, 'service' => 'seo', 'score' => 42, 'created_at' => $now, 'updated_at' => $now]);
    $other = DB::table('opportunities')->insertGetId(['workspace_id' => $workspace, 'business_id' => $business, 'service' => 'website', 'score' => 17, 'created_at' => $now, 'updated_at' => $now]);
    $source = DB::table('sources')->insertGetId(['workspace_id' => $workspace, 'provider' => 'business-website', 'source_url' => 'https://example.test/', 'retrieved_at' => $now, 'retention_expires_at' => $now->copy()->addDay(), 'created_at' => $now]);
    $audit = DB::table('audits')->insertGetId(['workspace_id' => $workspace, 'business_id' => $business, 'service' => 'seo', 'status' => 'complete', 'summary' => 'Observed page', 'audited_at' => $now, 'created_at' => $now]);
    $finding = DB::table('findings')->insertGetId(['workspace_id' => $workspace, 'audit_id' => $audit, 'finding_key' => 'missing_title', 'title' => 'Title missing', 'severity' => 'high', 'review_state' => 'unreviewed', 'created_at' => $now]);
    $evidence = DB::table('evidence')->insertGetId(['workspace_id' => $workspace, 'finding_id' => $finding, 'source_id' => $source, 'summary' => 'Title absent', 'observation_state' => 'not-found-in-check', 'confidence' => 'high', 'observed_at' => $now, 'fresh_until' => $now->copy()->addDay(), 'created_at' => $now]);
    DB::table('opportunity_findings')->insert(['workspace_id' => $workspace, 'opportunity_id' => $opportunity, 'finding_id' => $finding]);
    $governance = app(DiscoveryGovernance::class);
    $governance->assertEvidence($workspace, $business, [(string) $evidence], $opportunity);
    try { $governance->assertEvidence($workspace, $business, [(string) $evidence], $other); throw new RuntimeException('Unrelated evidence was accepted.'); }
    catch (InvalidArgumentException) { /* Expected. */ }
    $refs = [['id' => (string) $evidence, 'source_url' => 'https://example.test/', 'source' => 'business-website', 'observed_at' => $now->toIso8601String(), 'observation_state' => 'not-found-in-check', 'confidence' => 'high']];
    $interpretation = DB::table('ai_interpretations')->insertGetId(['workspace_id' => $workspace, 'business_id' => $business, 'opportunity_id' => $opportunity, 'requested_by' => $user, 'status' => 'complete', 'model' => 'test-model', 'schema_version' => 'selection-v1', 'evidence_ids' => json_encode([(string) $evidence]), 'evidence_refs' => json_encode($refs), 'next_action' => 'review_website', 'explanation' => 'Title missing [evidence '.$evidence.']', 'score_snapshot' => 42, 'created_at' => $now]);
    $integrity = app(InterpretationIntegrity::class);
    if ($integrity->current(DB::table('ai_interpretations')->find($interpretation))->status !== 'complete') throw new RuntimeException('Valid interpretation was rejected.');
    config(['services.gemini.key' => 'offline-test-key', 'services.gemini.model' => 'test-model']);
    $badOutput = json_encode(['evidence_ids' => [(string) $evidence], 'next_action' => 'review_website', 'fabricated_claim' => 'Unverified spend']);
    $fakeResponse = ['candidates' => [['content' => ['parts' => [['text' => $badOutput]]]]], 'usageMetadata' => ['promptTokenCount' => 50, 'candidatesTokenCount' => 10]];
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response($fakeResponse, 200)]);
    $bad = DB::table('ai_interpretations')->insertGetId(['workspace_id' => $workspace, 'business_id' => $business, 'opportunity_id' => $opportunity, 'requested_by' => $user, 'status' => 'queued', 'model' => 'test-model', 'schema_version' => 'selection-v1', 'created_at' => $now]);
    (new InterpretOpportunity($bad))->handle(app(EvidenceInterpretation::class), $governance);
    $badResult = DB::table('ai_interpretations')->find($bad);
    if ($badResult->status !== 'failed' || $badResult->error_code !== 'INVALID_AI_OUTPUT' || $badResult->explanation !== null) throw new RuntimeException('Unsupported AI output was displayed.');
    DB::table('findings')->where('id', $finding)->update(['review_state' => 'rejected']);
    $stale = DB::table('ai_interpretations')->insertGetId(['workspace_id' => $workspace, 'business_id' => $business, 'opportunity_id' => $opportunity, 'requested_by' => $user, 'status' => 'queued', 'model' => 'test-model', 'schema_version' => 'selection-v1', 'created_at' => $now]);
    (new InterpretOpportunity($stale))->handle(app(EvidenceInterpretation::class), $governance);
    if (DB::table('ai_interpretations')->where('id', $stale)->value('error_code') !== 'EVIDENCE_INVALID') throw new RuntimeException('Rejected evidence did not fail interpretation.');
    $integrity->invalidateForFinding($workspace, $finding);
    $invalidated = DB::table('ai_interpretations')->find($interpretation);
    if ($invalidated->status !== 'invalidated' || $invalidated->explanation !== null || json_decode($invalidated->evidence_refs, true) !== []) throw new RuntimeException('Rejected evidence remained visible.');
    if ((int) DB::table('opportunities')->where('id', $opportunity)->value('score') !== 42) throw new RuntimeException('AI interpretation changed the score.');
    echo "AI evidence integrity smoke passed: opportunity scope, citations, unsupported output, rejected evidence, authoritative score.\n";
} finally {
    DB::rollBack();
}
