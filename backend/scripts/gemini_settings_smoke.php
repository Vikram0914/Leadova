<?php

use App\Http\Controllers\GeminiIntegrationController;
use App\Services\Discovery\EvidenceInterpretation;
use App\Services\Discovery\GeminiSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

DB::beginTransaction();
try {
    config(['services.gemini.key' => null, 'services.gemini.model' => null, 'services.gemini.daily_interpretation_limit' => 0]);
    $now = now('UTC');
    $workspace = DB::table('workspaces')->insertGetId(['name' => 'Temporary Gemini settings', 'monthly_budget' => 100, 'created_at' => $now, 'updated_at' => $now]);
    $admin = DB::table('users')->insertGetId(['workspace_id' => $workspace, 'name' => 'Gemini Admin', 'email' => 'gemini-settings@example.test', 'password_hash' => 'test-only', 'role' => 'admin', 'joined_at' => $now->toDateString(), 'created_at' => $now, 'updated_at' => $now]);
    $request = Request::create('/api/v1/integrations/gemini', 'PATCH', ['enabled' => true, 'api_key' => 'offline-workspace-key', 'model' => 'test-model', 'daily_request_cap' => 3, 'input_price_per_1000' => 0.01, 'output_price_per_1000' => 0.02]);
    $request->setUserResolver(fn () => (object) ['id' => $admin, 'workspace_id' => $workspace, 'role' => 'admin']);
    $controller = app(GeminiIntegrationController::class);
    $response = json_decode($controller->update($request, app(GeminiSettings::class))->getContent(), true);
    if (! $response['data']['available'] || isset($response['data']['key']) || isset($response['data']['api_key'])) throw new RuntimeException('Gemini status leaked a key or was unavailable.');
    $row = DB::table('integration_accounts')->where('workspace_id', $workspace)->where('provider_key', 'gemini')->first();
    if (! $row->encrypted_api_key || str_contains($row->encrypted_api_key, 'offline-workspace-key')) throw new RuntimeException('Gemini key was not encrypted.');
    $fake = ['candidates' => [['content' => ['parts' => [['text' => json_encode(['evidence_ids' => ['12'], 'next_action' => 'review_website'])]]]]], 'usageMetadata' => ['promptTokenCount' => 50, 'candidatesTokenCount' => 10]];
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response($fake, 200)]);
    $evidence = [(object) ['id' => 12, 'title' => 'Title missing', 'summary' => 'Homepage has no title.', 'observation_state' => 'not-found-in-check', 'confidence' => 'high']];
    $selected = app(EvidenceInterpretation::class)->select($evidence, $workspace);
    if ($selected['evidence_ids'] !== ['12']) throw new RuntimeException('Workspace Gemini interpretation failed.');
    Http::assertSent(fn ($outgoing) => $outgoing->hasHeader('x-goog-api-key', 'offline-workspace-key') && str_contains($outgoing->url(), '/test-model:generateContent'));
    $request = Request::create('/api/v1/integrations/gemini', 'PATCH', ['enabled' => false, 'model' => 'test-model', 'daily_request_cap' => 3, 'input_price_per_1000' => 0.01, 'output_price_per_1000' => 0.02]);
    $request->setUserResolver(fn () => (object) ['id' => $admin, 'workspace_id' => $workspace, 'role' => 'admin']);
    $controller->update($request, app(GeminiSettings::class));
    if (app(GeminiSettings::class)->resolve($workspace)['enabled']) throw new RuntimeException('Disabled Gemini setting was ignored.');
    echo "Gemini settings smoke passed: encrypted key, no secret response, workspace model usage, disable control.\n";
} finally {
    DB::rollBack();
}
