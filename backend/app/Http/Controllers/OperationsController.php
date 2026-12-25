<?php

namespace App\Http\Controllers;

use App\Services\Discovery\DiscoveryManager;
use App\Support\AdminAudit;
use App\Support\SalesApi as S;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OperationsController extends Controller
{
    public function usage(Request $request, DiscoveryManager $manager): JsonResponse
    {
        $v = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $w = S::workspace($request);
        $workspace = DB::table('workspaces')->find($w);
        $local = isset($v['month']) ? CarbonImmutable::parse($v['month'].'-01', $workspace->timezone) : CarbonImmutable::now($workspace->timezone);
        $from = $local->startOfMonth()->utc();
        $to = $local->addMonthNoOverflow()->startOfMonth()->utc();
        $logs = DB::table('provider_request_logs as p')->join('integration_accounts as i', 'i.id', '=', 'p.integration_id')
            ->where('p.workspace_id', $w)->where('p.requested_at', '>=', $from)->where('p.requested_at', '<', $to)
            ->select('p.*','i.name as provider_name')->orderByDesc('p.requested_at')->orderByDesc('p.id')->get();
        $rows = DB::table('usage_records')->where('workspace_id', $w)->where('recorded_at', '>=', $from)->where('recorded_at', '<', $to)->get();
        $reservations = DB::table('cost_reservations')->where('workspace_id', $w)->where('created_at', '>=', $from)->where('created_at', '<', $to)->get();
        $estimated = round((float) $logs->sum('estimated_cost') + (float) $reservations->sum('reserved_cost'), 4);
        $providerKeys = DB::table('provider_request_logs as p')->join('integration_accounts as i', 'i.id', '=', 'p.integration_id')
            ->where('p.workspace_id', $w)->where('p.requested_at', '>=', $from)->where('p.requested_at', '<', $to)->distinct()->pluck('i.provider_key')->all();
        foreach ($reservations as $reservation) {
            if ($reservation->kind === 'ai') $providerKeys[] = 'gemini';
            if (str_starts_with($reservation->kind, 'provider:')) $providerKeys[] = substr($reservation->kind, 9);
        }
        $providerKeys = array_values(array_unique($providerKeys));
        $invoices = DB::table('provider_invoices')->where('workspace_id', $w)->where('period_start', $local->startOfMonth()->toDateString())->get();
        $invoicedKeys = $invoices->pluck('provider_key')->unique()->all();
        $completePeriod = $local->startOfMonth()->lessThan(CarbonImmutable::now($workspace->timezone)->startOfMonth());
        $actual = $completePeriod && $providerKeys && ! array_diff($providerKeys, $invoicedKeys)
            ? round((float) $invoices->whereIn('provider_key', $providerKeys)->sum('amount_inr'), 4) : null;
        $budget = (float) $workspace->monthly_budget;
        $qualifiedCount = DB::table('lead_reviews')->where('workspace_id', $w)->where('status', 'qualified')->where('reviewed_at', '>=', $from)->where('reviewed_at', '<', $to)->count();
        return response()->json(['data' => [
            'window' => ['timezone' => $workspace->timezone, 'from' => $from->toIso8601String(), 'to_exclusive' => $to->toIso8601String()],
            'budget' => $budget, 'estimated_spend' => $estimated, 'actual_spend' => $actual,
            'actual_spend_unavailable_reason' => $actual !== null ? null : 'Actual spend requires a completed month and an operator-recorded invoice for every used provider.',
            'ai_reserved_tokens' => $reservations->where('kind', 'ai')->sum('reserved_units'),
            'ai_recorded_tokens' => $reservations->where('kind', 'ai')->sum('actual_units'),
            'browser_reserved_pages' => $reservations->where('kind', 'browser')->sum('reserved_units'),
            'browser_inspected_pages' => $reservations->where('kind', 'browser')->sum('actual_units'),
            'ai_estimated_spend' => round((float) $reservations->where('kind', 'ai')->sum('reserved_cost'), 4),
            'remaining_estimate' => max(0, round($budget - $estimated, 4)),
            'warning' => $budget > 0 && $estimated / $budget >= 0.8,
            'paused_by_budget' => $budget <= 0 || $estimated >= $budget,
            'http_requests' => $logs->where('billing_status', '!=', 'reserved')->count(),
            'reserved_requests' => $logs->where('billing_status', 'reserved')->count(),
            'reserved_credits' => $logs->where('billing_status', 'reserved')->sum('credits'),
            'recorded_credits' => $rows->sum('credits'),
            'cost_per_discovery' => $rows->whereNotNull('discovery_run_id')->count() ? round($rows->sum('total_cost') / $rows->whereNotNull('discovery_run_id')->count(), 4) : null,
            'qualified_opportunities' => $qualifiedCount,
            'estimated_cost_per_qualified_opportunity' => $qualifiedCount ? round($estimated / $qualifiedCount, 4) : null,
            'actual_cost_per_qualified_opportunity' => $actual !== null && $qualifiedCount ? round($actual / $qualifiedCount, 4) : null,
            'invoice_providers' => $invoicedKeys,
            'provider_breakdown' => $logs->groupBy('provider_name')->map(fn ($group, $name) => ['provider' => $name, 'requests' => $group->count(), 'credits' => $group->sum('credits'), 'estimated_cost' => round((float) $group->sum('estimated_cost'), 4)])->values(),
        ]]);
    }

    public function recordInvoice(Request $request): JsonResponse
    {
        $v = $request->validate([
            'provider_key' => ['required', Rule::in(['geoapify', 'gemini', 'twilio', 'builtwith', 'hunter'])],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'invoice_reference' => 'required|string|max:160',
            'source_currency' => ['required', Rule::in(['INR', 'USD', 'EUR'])],
            'source_amount' => 'required|numeric|gt:0|max:9999999999',
            'conversion_to_inr' => 'required|numeric|gt:0|max:9999999999',
            'source_note' => 'required|string|min:10|max:500',
        ]);
        $period = CarbonImmutable::parse($v['period_start']);
        if ($period->day !== 1 || $period->greaterThanOrEqualTo(CarbonImmutable::now()->startOfMonth())) {
            return response()->json(['error' => ['code' => 'INVOICE_PERIOD_INVALID', 'message' => 'Use the first day of a completed billing month.']], 422);
        }
        $amount = round((float) $v['source_amount'] * (float) $v['conversion_to_inr'], 4);
        if ($amount <= 0 || $amount > 9999999999) return response()->json(['error' => ['code' => 'INVOICE_AMOUNT_INVALID', 'message' => 'Converted amount is outside the supported range.']], 422);
        if ($v['source_currency'] === 'INR' && (float) $v['conversion_to_inr'] !== 1.0) return response()->json(['error' => ['code' => 'INVOICE_RATE_INVALID', 'message' => 'INR invoices must use a conversion rate of 1.']], 422);
        $id = DB::transaction(function () use ($request, $v, $amount) {
            DB::table('workspaces')->where('id', S::workspace($request))->lockForUpdate()->first();
            if (DB::table('provider_invoices')->where('workspace_id', S::workspace($request))->where('provider_key', $v['provider_key'])
                ->where('period_start', $v['period_start'])->where('invoice_reference', $v['invoice_reference'])->exists()) return null;
            $id = DB::table('provider_invoices')->insertGetId([
                'workspace_id' => S::workspace($request), 'recorded_by' => $request->user()->id,
                'provider_key' => $v['provider_key'], 'period_start' => $v['period_start'],
                'invoice_reference' => $v['invoice_reference'], 'source_currency' => $v['source_currency'],
                'source_amount' => $v['source_amount'], 'conversion_to_inr' => $v['conversion_to_inr'],
                'amount_inr' => $amount, 'source_note' => $v['source_note'], 'created_at' => now('UTC'),
            ]);
            AdminAudit::record($request, 'usage.invoice_recorded', 'provider_invoice', $id, ['provider' => $v['provider_key'], 'period' => $v['period_start'], 'reference' => $v['invoice_reference'], 'amount_inr' => $amount]);
            return $id;
        });
        if ($id === null) return response()->json(['error' => ['code' => 'INVOICE_ALREADY_RECORDED', 'message' => 'This invoice reference was already recorded for the provider and month.']], 409);
        return response()->json(['data' => ['id' => (string) $id, 'amount_inr' => $amount]], 201);
    }

    public function requestLogs(Request $request): JsonResponse
    {
        $v = $request->validate(['page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1|max:100']);
        $page = DB::table('provider_request_logs')->where('workspace_id', S::workspace($request))->orderByDesc('requested_at')->orderByDesc('id')->paginate($v['per_page'] ?? 20);
        return response()->json(S::page($page, fn ($r) => ['id' => (string) $r->id, 'integration_id' => (string) $r->integration_id, 'discovery_run_id' => S::id($r->discovery_run_id), 'request_kind' => $r->request_kind, 'provider_request_id' => $r->provider_request_id, 'http_status' => $r->http_status, 'latency_ms' => $r->latency_ms, 'credits' => $r->credits, 'unit_cost' => $r->unit_cost, 'estimated_cost' => $r->estimated_cost, 'billing_status' => $r->billing_status, 'requested_at' => S::iso($r->requested_at)]));
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $v = $request->validate(['actor_user_id' => 'nullable|integer', 'action' => 'nullable|string|max:120', 'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1|max:100']);
        $q = DB::table('audit_logs')->where('workspace_id', S::workspace($request));
        foreach (['actor_user_id','action'] as $key) if (isset($v[$key])) $q->where($key, $v[$key]);
        return response()->json(S::page($q->orderByDesc('created_at')->orderByDesc('id')->paginate($v['per_page'] ?? 20), fn ($r) => ['id' => (string) $r->id, 'actor_user_id' => S::id($r->actor_user_id), 'action' => $r->action, 'entity_type' => $r->entity_type, 'entity_id' => S::id($r->entity_id), 'detail' => json_decode($r->detail ?? '{}', true), 'result' => $r->result, 'created_at' => S::iso($r->created_at)]));
    }

    public function integrationStatus(Request $request, DiscoveryManager $manager): JsonResponse
    {
        $w = S::workspace($request);
        $integration = $manager->integration($w);
        $last = DB::table('provider_request_logs')->where('workspace_id', $w)->where('integration_id', $integration->id)->orderByDesc('requested_at')->first();
        $configured = app(\App\Services\Discovery\GeoapifyProvider::class)->configured($w);
        return response()->json(['data' => ['key' => 'geoapify', 'configured' => $configured, 'enabled' => $integration->status === 'connected', 'available' => $manager->available($w), 'last_http_status' => $last?->http_status, 'last_checked_at' => S::iso($last?->requested_at ?? $integration->last_checked_at), 'message' => ! $configured ? 'API key missing.' : ($integration->status !== 'connected' ? 'Integration paused.' : 'Configured; live access is verified on the next search.')]]);
    }
}
