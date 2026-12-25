<?php

use App\Services\Discovery\CostReservations;
use App\Services\Discovery\DiscoveryProviderException;
use App\Services\Discovery\DiscoveryManager;
use App\Http\Controllers\OperationsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

DB::beginTransaction();
try {
    $now = now('UTC');
    $workspace = DB::table('workspaces')->insertGetId(['name' => 'Temporary cost test', 'monthly_budget' => 1, 'created_at' => $now, 'updated_at' => $now]);
    $business = DB::table('businesses')->insertGetId(['workspace_id' => $workspace, 'name' => 'Cost Bakery', 'industry' => 'Bakery', 'area' => 'Adyar', 'city' => 'Chennai', 'created_at' => $now, 'updated_at' => $now]);
    $costs = app(CostReservations::class);
    $first = $costs->reserve($workspace, 'ai', 'interpretation', 1001, $business, 100, 0.4, 200, 500, 150);
    if ($costs->reserve($workspace, 'ai', 'interpretation', 1001, $business, 100, 0.4, 200, 500, 150) !== $first) throw new RuntimeException('Retry reserved twice.');
    $reject = function (callable $call): void {
        try { $call(); throw new RuntimeException('Cap was bypassed.'); }
        catch (DiscoveryProviderException) { /* Expected. */ }
    };
    $reject(fn () => $costs->reserve($workspace, 'ai', 'interpretation', 1002, $business, 60, 0.1, 200, 500, 150));
    $other = DB::table('businesses')->insertGetId(['workspace_id' => $workspace, 'name' => 'Other Bakery', 'industry' => 'Bakery', 'area' => 'T Nagar', 'city' => 'Chennai', 'created_at' => $now, 'updated_at' => $now]);
    $reject(fn () => $costs->reserve($workspace, 'ai', 'interpretation', 1003, $other, 101, 0.1, 200, 500, 150));
    $reject(fn () => $costs->reserve($workspace, 'browser', 'inspection', 2001, $other, 2, 0.7, 10, 20, 10));
    $costs->finish($first, 40, 0.2);
    if ($costs->reserve($workspace, 'ai', 'interpretation', 1001, $business, 100, 0.4, 200, 500, 150) !== $first) throw new RuntimeException('Completed retry reserved twice.');
    $browser = $costs->reserve($workspace, 'browser', 'inspection', 2002, $other, 2, 0, 10, 20, 10);
    $costs->cancelUnstarted($browser);
    if ((int) DB::table('cost_reservations')->where('id', $browser)->value('reserved_units') !== 0) throw new RuntimeException('Unstarted cancellation retained pages.');
    $timedOut = $costs->reserve($workspace, 'ai', 'interpretation', 1004, $other, 100, 0.5, 200, 500, 150);
    if (DB::table('cost_reservations')->where('id', $timedOut)->value('status') !== 'reserved') throw new RuntimeException('Unknown timeout usage was released.');
    $integration = DB::table('integration_accounts')->insertGetId(['workspace_id' => $workspace, 'provider_key' => 'geoapify', 'name' => 'Geoapify', 'purpose' => 'Discovery', 'status' => 'connected', 'unit_cost' => 0.05, 'created_at' => $now, 'updated_at' => $now]);
    DB::table('provider_limits')->insert(['workspace_id' => $workspace, 'integration_id' => $integration, 'monthly_request_cap' => 10, 'monthly_credit_cap' => 10, 'pause_when_exceeded' => true]);
    config(['services.discovery_cost.provider_requests_per_day' => 4, 'services.discovery_cost.discovery_spend_per_run' => 0.15]);
    app(DiscoveryManager::class)->reserveBudget($workspace, $integration, 3001, 2);
    $reject(fn () => app(DiscoveryManager::class)->reserveBudget($workspace, $integration, 3001, 2));
    config(['services.discovery_cost.provider_requests_per_day' => 2, 'services.discovery_cost.discovery_spend_per_run' => 25]);
    $reject(fn () => app(DiscoveryManager::class)->reserveBudget($workspace, $integration, 3002, 2));
    if (DB::table('provider_request_logs')->where('workspace_id', $workspace)->count() !== 2) throw new RuntimeException('Provider daily cap allowed another reservation.');
    $user = DB::table('users')->insertGetId(['workspace_id' => $workspace, 'name' => 'Cost Admin', 'email' => 'cost-admin@example.test', 'password_hash' => 'test-only', 'role' => 'admin', 'joined_at' => $now->toDateString(), 'created_at' => $now, 'updated_at' => $now]);
    $previous = $now->copy()->subMonthNoOverflow()->startOfMonth();
    DB::table('provider_request_logs')->insert(['workspace_id' => $workspace, 'integration_id' => $integration, 'request_kind' => 'places', 'credits' => 1, 'estimated_cost' => 0.05, 'billing_status' => 'completed', 'requested_at' => $previous]);
    $request = Request::create('/api/v1/usage/invoices', 'POST', ['provider_key' => 'geoapify', 'period_start' => $previous->toDateString(), 'invoice_reference' => 'TEST-INVOICE-1', 'source_currency' => 'INR', 'source_amount' => 0.07, 'conversion_to_inr' => 1, 'source_note' => 'Test provider invoice']);
    $request->setUserResolver(fn () => (object) ['id' => $user, 'workspace_id' => $workspace, 'role' => 'admin']);
    if (app(OperationsController::class)->recordInvoice($request)->getStatusCode() !== 201) throw new RuntimeException('Invoice recording failed.');
    if (app(OperationsController::class)->recordInvoice($request)->getStatusCode() !== 409) throw new RuntimeException('Duplicate invoice was accepted.');
    $usageRequest = Request::create('/api/v1/usage', 'GET', ['month' => $previous->format('Y-m')]);
    $usageRequest->setUserResolver(fn () => (object) ['id' => $user, 'workspace_id' => $workspace, 'role' => 'admin']);
    $usage = json_decode(app(OperationsController::class)->usage($usageRequest, app(DiscoveryManager::class))->getContent(), true);
    if ($usage['data']['actual_spend'] != 0.07) throw new RuntimeException('Invoice amount was not reconciled.');
    echo "Cost smoke passed: retry idempotency, business/day/budget caps, provider daily cap, settlement, cancellation, conservative timeout reservation, invoice reconciliation.\n";
} finally {
    DB::rollBack();
}
