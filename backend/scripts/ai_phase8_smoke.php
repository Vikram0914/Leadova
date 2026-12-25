<?php

use App\Http\Controllers\DiscoveryGovernanceController;
use App\Http\Controllers\OpportunityInterpretationController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

Queue::fake();
config(['services.gemini.key' => 'offline-test-key', 'services.gemini.model' => 'test-model', 'services.gemini.daily_interpretation_limit' => 1]);
config(['services.discovery_cost.ai_input_price_per_1000' => 0.01, 'services.discovery_cost.ai_output_price_per_1000' => 0.02]);
DB::beginTransaction();
try {
    $now = now('UTC');
    $workspace = DB::table('workspaces')->insertGetId(['name' => 'Temporary AI phase 8', 'monthly_budget' => 100, 'created_at' => $now, 'updated_at' => $now]);
    $otherWorkspace = DB::table('workspaces')->insertGetId(['name' => 'Other temporary workspace', 'created_at' => $now, 'updated_at' => $now]);
    $admin = DB::table('users')->insertGetId(['workspace_id' => $workspace, 'name' => 'Temporary Admin', 'email' => 'phase8-admin@example.test', 'password_hash' => 'test-only', 'role' => 'admin', 'joined_at' => $now->toDateString(), 'created_at' => $now, 'updated_at' => $now]);
    $otherAdmin = DB::table('users')->insertGetId(['workspace_id' => $otherWorkspace, 'name' => 'Other Admin', 'email' => 'phase8-other@example.test', 'password_hash' => 'test-only', 'role' => 'admin', 'joined_at' => $now->toDateString(), 'created_at' => $now, 'updated_at' => $now]);
    $business = DB::table('businesses')->insertGetId(['workspace_id' => $workspace, 'name' => 'Temporary Bakery', 'industry' => 'Bakery', 'area' => 'Adyar', 'city' => 'Chennai', 'created_at' => $now, 'updated_at' => $now]);
    $opportunity = DB::table('opportunities')->insertGetId(['workspace_id' => $workspace, 'business_id' => $business, 'service' => 'seo', 'score' => 23, 'created_at' => $now, 'updated_at' => $now]);
    $secondOpportunity = DB::table('opportunities')->insertGetId(['workspace_id' => $workspace, 'business_id' => $business, 'service' => 'website', 'score' => 11, 'created_at' => $now, 'updated_at' => $now]);
    $requestFor = function (int $userId, int $workspaceId): Request {
        $request = Request::create('/api/v1/opportunities', 'POST');
        $request->setUserResolver(fn () => (object) ['id' => $userId, 'workspace_id' => $workspaceId, 'role' => 'admin']);
        return $request;
    };
    $controller = app(OpportunityInterpretationController::class);
    $request = $requestFor($admin, $workspace);
    if ($controller->store($request, (string) $opportunity)->getStatusCode() !== 202) throw new RuntimeException('First interpretation was not queued.');
    if ($controller->store($request, (string) $opportunity)->getStatusCode() !== 409) throw new RuntimeException('Concurrent interpretation was accepted.');
    if ($controller->store($request, (string) $secondOpportunity)->getStatusCode() !== 409) throw new RuntimeException('Daily limit was bypassed.');
    if (DB::table('opportunities')->where('id', $opportunity)->value('score') != 23) throw new RuntimeException('AI request changed the deterministic score.');
    try {
        $controller->index($requestFor($otherAdmin, $otherWorkspace), (string) $opportunity);
        throw new RuntimeException('Other workspace could read the interpretation.');
    } catch (NotFoundHttpException) { /* Expected workspace boundary. */ }
    if (app(DiscoveryGovernanceController::class)->start()->getStatusCode() !== 409) throw new RuntimeException('Automated AI discovery gate opened.');
    echo "AI Phase 8 smoke passed: caps, duplicate protection, workspace scope, score, and discovery gate.\n";
} finally {
    DB::rollBack();
}
