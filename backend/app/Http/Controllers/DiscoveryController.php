<?php

namespace App\Http\Controllers;

use App\Services\Discovery\DiscoveryManager;
use App\Services\Discovery\GeoapifyProvider;
use App\Services\Discovery\GeoapifyEnvKey;
use App\Services\Discovery\DiscoveryLocationLookup;
use App\Services\Discovery\SearchQueryPlanner;
use App\Support\SalesApi as S;
use App\Support\AdminAudit;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DiscoveryController extends Controller
{
    public function locationSuggestions(Request $request, DiscoveryLocationLookup $locations): JsonResponse
    {
        $v = $request->validate(['type' => ['required', Rule::in(['state', 'city', 'area'])], 'q' => 'required|string|min:2|max:80', 'state' => 'nullable|string|max:120', 'city' => 'nullable|string|max:120']);
        try {
            return response()->json(['data' => $locations->suggestions($v['type'], $v['q'], $v['state'] ?? null, $v['city'] ?? null, S::workspace($request))]);
        } catch (\RuntimeException $exception) {
            return response()->json(['error' => ['code' => 'LOCATION_LOOKUP_UNAVAILABLE', 'message' => $exception->getMessage()]], 503);
        }
    }

    public function pinSuggestions(Request $request, DiscoveryLocationLookup $locations): JsonResponse
    {
        $v = $request->validate(['q' => 'required|regex:/^[0-9]{2,6}$/', 'state' => 'nullable|string|max:120', 'city' => 'nullable|string|max:120']);
        try {
            return response()->json(['data' => $locations->pins($v['q'], $v['state'] ?? null, $v['city'] ?? null, S::workspace($request))]);
        } catch (\RuntimeException $exception) {
            return response()->json(['error' => ['code' => 'LOCATION_LOOKUP_UNAVAILABLE', 'message' => $exception->getMessage()]], 503);
        }
    }

    public function citySuggestions(Request $request, DiscoveryLocationLookup $locations): JsonResponse
    {
        $v = $request->validate(['q' => 'required|string|min:2|max:80', 'state' => 'nullable|string|max:120']);
        try {
            return response()->json(['data' => $locations->cities($v['q'], $v['state'] ?? null, S::workspace($request))]);
        } catch (\RuntimeException $exception) {
            return response()->json(['error' => ['code' => 'LOCATION_LOOKUP_UNAVAILABLE', 'message' => $exception->getMessage()]], 503);
        }
    }

    public function areaSuggestions(Request $request, DiscoveryLocationLookup $locations): JsonResponse
    {
        $v = $request->validate(['q' => 'required|string|min:2|max:80', 'state' => 'required|string|max:120', 'city' => 'required|string|max:120']);
        try {
            return response()->json(['data' => $locations->areas($v['q'], $v['state'], $v['city'], S::workspace($request))]);
        } catch (\RuntimeException $exception) {
            return response()->json(['error' => ['code' => 'LOCATION_LOOKUP_UNAVAILABLE', 'message' => $exception->getMessage()]], 503);
        }
    }

    public function providers(Request $request, DiscoveryManager $manager): JsonResponse
    {
        $w = S::workspace($request);
        $integration = $manager->integration($w);
        $limits = DB::table('provider_limits')->where('integration_id', $integration->id)->first();
        $approved = app(\App\Services\Discovery\DiscoveryGovernance::class)->hasActiveApproval($w, 'geoapify', 'www.openstreetmap.org', 'OpenStreetMap ODbL 1.0; Geoapify Places', ['name','industry','area','city','state','country']);
        return response()->json(['data' => [['key' => 'geoapify', 'name' => 'Geoapify Places', 'available' => $manager->available($w) && $approved, 'configured' => app(GeoapifyProvider::class)->configured($w), 'storage_approved' => $approved, 'status' => $integration->status, 'last_checked_at' => S::iso($integration->last_checked_at), 'monthly_request_cap' => $limits->monthly_request_cap ?? 1000, 'monthly_credit_cap' => $limits->monthly_credit_cap ?? 3000, 'estimated_cost_per_credit' => (string) $integration->unit_cost, 'attribution' => '© OpenStreetMap contributors · Geoapify']]]);
    }

    public function configure(Request $request, DiscoveryManager $manager): JsonResponse
    {
        $v = $request->validate(['enabled' => 'required|boolean', 'monthly_request_cap' => 'required|integer|min:1|max:100000', 'monthly_credit_cap' => 'required|integer|min:1|max:1000000', 'estimated_cost_per_credit' => 'required|numeric|gt:0|max:9999', 'api_key' => ['sometimes', 'required', 'string', 'regex:/^[A-Za-z0-9_-]{10,256}$/']]);
        if (isset($v['api_key'])) {
            try { app(GeoapifyEnvKey::class)->put($v['api_key']); }
            catch (\RuntimeException $exception) { return response()->json(['error' => ['code' => 'ENV_WRITE_FAILED', 'message' => $exception->getMessage()]], 503); }
        }
        unset($v['api_key']);
        $integration = $manager->integration(S::workspace($request));
        DB::transaction(function () use ($request, $v, $integration) {
            $updates = ['status' => $v['enabled'] ? 'connected' : 'disabled', 'unit_cost' => $v['estimated_cost_per_credit'], 'last_checked_at' => now('UTC'), 'updated_at' => now('UTC')];
            DB::table('integration_accounts')->where('id', $integration->id)->update($updates);
            DB::table('provider_limits')->updateOrInsert(['workspace_id' => S::workspace($request), 'integration_id' => $integration->id], ['monthly_request_cap' => $v['monthly_request_cap'], 'monthly_credit_cap' => $v['monthly_credit_cap'], 'pause_when_exceeded' => true]);
            AdminAudit::record($request, 'integration.geoapify_configured', 'integration_account', $integration->id, ['enabled' => $v['enabled'], 'monthly_request_cap' => $v['monthly_request_cap'], 'monthly_credit_cap' => $v['monthly_credit_cap'], 'estimated_cost_per_credit' => $v['estimated_cost_per_credit']]);
        });
        return $this->providers($request, $manager);
    }

    public function manual(Request $request, DiscoveryManager $manager): JsonResponse
    {
        $v = $this->validateSearch($request, false);
        if (! $manager->available(S::workspace($request))) return response()->json(['error' => ['code' => 'PROVIDER_UNAVAILABLE', 'message' => 'Configure a Geoapify API key and enable its integration before running discovery.']], 409);
        if (! app(\App\Services\Discovery\DiscoveryGovernance::class)->hasActiveApproval(S::workspace($request), 'geoapify', 'www.openstreetmap.org', 'OpenStreetMap ODbL 1.0; Geoapify Places', ['name','industry','area','city','state','country'])) {
            return response()->json(['error' => ['code' => 'STORAGE_APPROVAL_REQUIRED', 'message' => 'An admin must approve Geoapify/OSM fields and current terms before discovery.']], 409);
        }
        $id = DB::table('discovery_searches')->insertGetId([...$v, 'workspace_id' => S::workspace($request), 'created_by' => $request->user()->id, 'search_type' => 'manual', 'provider_key' => 'geoapify', 'result_limit' => $v['result_limit'], 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        $runId = $manager->queue(S::workspace($request), $id);
        return response()->json(['data' => ['search_id' => (string) $id, 'run_id' => (string) $runId, 'status' => 'queued']], 202);
    }

    public function schedules(Request $request): JsonResponse
    {
        $v = $request->validate(['page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1|max:100', 'state' => ['nullable', Rule::in(['enabled','paused'])], 'sort' => ['nullable', Rule::in(['next','name','last'])]]);
        $base = DB::table('discovery_searches')->where('workspace_id', S::workspace($request))->where('search_type', 'scheduled');
        $summary = ['total' => (clone $base)->count(), 'enabled' => (clone $base)->where('enabled', true)->count()];
        $summary['paused'] = $summary['total'] - $summary['enabled'];
        $q = clone $base;
        if (isset($v['state'])) $q->where('enabled', $v['state'] === 'enabled');
        if (($v['sort'] ?? 'next') === 'name') $q->orderBy('name');
        elseif (($v['sort'] ?? 'next') === 'last') $q->orderByDesc('last_run_at');
        else $q->orderByRaw('next_run_at IS NULL')->orderBy('next_run_at');
        $page = $q->orderBy('id')->paginate($v['per_page'] ?? 20);
        return response()->json([...S::page($page, fn ($r) => $this->searchItem($r)), 'summary' => $summary]);
    }

    public function runScheduleNow(Request $request, string $id, DiscoveryManager $manager): JsonResponse
    {
        $row = S::find($request, 'discovery_searches', $id);
        abort_unless($row->search_type === 'scheduled', 404);
        if (! $row->enabled) return response()->json(['error' => ['code' => 'SCHEDULE_PAUSED', 'message' => 'Resume this schedule before running it.']], 409);
        if (! $manager->available(S::workspace($request))) return response()->json(['error' => ['code' => 'PROVIDER_UNAVAILABLE', 'message' => 'Configure and enable Geoapify before running discovery.']], 409);
        if (! app(\App\Services\Discovery\DiscoveryGovernance::class)->hasActiveApproval(S::workspace($request), 'geoapify', 'www.openstreetmap.org', 'OpenStreetMap ODbL 1.0; Geoapify Places', ['name','industry','area','city','state','country'])) {
            return response()->json(['error' => ['code' => 'STORAGE_APPROVAL_REQUIRED', 'message' => 'An admin must approve Geoapify/OSM storage terms before discovery.']], 409);
        }
        if (DB::table('discovery_runs')->where('workspace_id', S::workspace($request))->where('search_id', $row->id)->whereIn('status', ['queued','running'])->exists()) {
            return response()->json(['error' => ['code' => 'RUN_ALREADY_ACTIVE', 'message' => 'This schedule already has an active run.']], 409);
        }
        $runId = $manager->queue(S::workspace($request), (int) $row->id);
        return response()->json(['data' => ['run_id' => (string) $runId, 'status' => 'queued']], 202);
    }

    public function deleteSchedule(Request $request, string $id): JsonResponse
    {
        $row = S::find($request, 'discovery_searches', $id);
        abort_unless($row->search_type === 'scheduled', 404);
        if (DB::table('discovery_runs')->where('workspace_id', S::workspace($request))->where('search_id', $row->id)->exists()) {
            return response()->json(['error' => ['code' => 'SCHEDULE_HAS_HISTORY', 'message' => 'Schedules with run history cannot be deleted. Pause this schedule to keep the history.']], 409);
        }
        DB::table('discovery_searches')->where('workspace_id', S::workspace($request))->where('id', $row->id)->delete();
        return response()->json(['data' => ['deleted' => true]]);
    }

    public function createSchedule(Request $request): JsonResponse
    {
        $v = $this->validateSearch($request, true);
        $frequency = $v['frequency'];
        $next = isset($v['next_run_at']) ? CarbonImmutable::parse($v['next_run_at'])->utc() : now('UTC')->addMinute();
        unset($v['next_run_at']);
        $id = DB::table('discovery_searches')->insertGetId([...$v, 'workspace_id' => S::workspace($request), 'created_by' => $request->user()->id, 'search_type' => 'scheduled', 'provider_key' => 'geoapify', 'frequency' => $frequency, 'next_run_at' => $next, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        return $this->schedule($request, (string) $id)->setStatusCode(201);
    }

    public function schedule(Request $request, string $id): JsonResponse
    {
        $row = S::find($request, 'discovery_searches', $id);
        abort_unless($row->search_type === 'scheduled', 404);
        return response()->json(['data' => $this->searchItem($row)]);
    }

    public function updateSchedule(Request $request, string $id): JsonResponse
    {
        $row = S::find($request, 'discovery_searches', $id);
        abort_unless($row->search_type === 'scheduled', 404);
        $v = $this->validateSearch($request, true);
        if (isset($v['next_run_at'])) $v['next_run_at'] = CarbonImmutable::parse($v['next_run_at'])->utc()->format('Y-m-d H:i:s.u');
        DB::table('discovery_searches')->where('id', $row->id)->update([...$v, 'updated_at' => now('UTC')]);
        return $this->schedule($request, $id);
    }

    public function toggleSchedule(Request $request, string $id): JsonResponse
    {
        $row = S::find($request, 'discovery_searches', $id);
        abort_unless($row->search_type === 'scheduled', 404);
        $v = $request->validate(['enabled' => 'required|boolean']);
        DB::table('discovery_searches')->where('id', $row->id)->update(['enabled' => $v['enabled'], 'next_run_at' => $v['enabled'] && ! $row->next_run_at ? now('UTC')->addMinute() : $row->next_run_at, 'updated_at' => now('UTC')]);
        return $this->schedule($request, $id);
    }

    public function runs(Request $request): JsonResponse
    {
        $v = $request->validate(['search_id' => 'nullable|integer', 'status' => ['nullable', Rule::in(['queued','running','partial','complete','failed','budget_blocked'])], 'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1|max:100']);
        $q = DB::table('discovery_runs as r')->join('discovery_searches as s', 's.id', '=', 'r.search_id')->where('r.workspace_id', S::workspace($request))->select('r.*', 's.name as search_name', 's.provider_key');
        if (isset($v['search_id'])) $q->where('r.search_id', $v['search_id']);
        if (isset($v['status'])) $q->where('r.status', $v['status']);
        return response()->json(S::page($q->orderByDesc('r.created_at')->orderByDesc('r.id')->paginate($v['per_page'] ?? 20), fn ($r) => $this->runItem($r)));
    }

    public function run(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => $this->runItem(S::find($request, 'discovery_runs', $id))]);
    }

    public function results(Request $request, string $id): JsonResponse
    {
        S::find($request, 'discovery_runs', $id);
        $v = $request->validate(['page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1|max:100']);
        $q = DB::table('discovery_run_results as rr')->join('businesses as b', 'b.id', '=', 'rr.business_id')->where('rr.workspace_id', S::workspace($request))->where('rr.run_id', $id)->select('rr.*','b.name','b.industry','b.area','b.city','b.website');
        return response()->json(S::page($q->orderBy('rr.business_id')->paginate($v['per_page'] ?? 20), fn ($r) => ['business_id' => (string) $r->business_id, 'name' => $r->name, 'industry' => $r->industry, 'area' => $r->area, 'city' => $r->city, 'website' => $r->website, 'is_qualified' => (bool) $r->is_qualified, 'attribution' => '© OpenStreetMap contributors · Geoapify']));
    }

    public function candidates(Request $request, string $id): JsonResponse
    {
        S::find($request, 'discovery_runs', $id);
        $v = $request->validate(['page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1|max:100']);
        $page = DB::table('discovery_candidates')->where('workspace_id', S::workspace($request))->where('run_id', $id)
            ->orderBy('id')->paginate($v['per_page'] ?? 20);
        return response()->json(S::page($page, fn ($r) => ['id' => (string) $r->id, 'business_id' => S::id($r->business_id), 'provider_key' => $r->provider_key, 'name' => $r->name, 'area' => $r->area, 'city' => $r->city, 'source_url' => $r->source_url, 'status' => $r->status, 'error_code' => $r->error_code, 'retrieved_at' => S::iso($r->retrieved_at)]));
    }

    public function queryPreview(Request $request, SearchQueryPlanner $planner): JsonResponse
    {
        $v = $request->validate(['category' => ['required', Rule::in(array_keys(GeoapifyProvider::CATEGORIES))], 'area' => 'nullable|string|max:120', 'city' => 'required|string|max:120']);
        return response()->json(['data' => ['queries' => $planner->fallback($v['category'], $v['area'] ?? '', $v['city']), 'generator' => 'deterministic-template', 'executed' => false, 'message' => 'These are search suggestions. The current Geoapify adapter uses structured location and category filters, not text queries.']]);
    }

    private function validateSearch(Request $request, bool $scheduled): array
    {
        $rules = ['name' => 'required|string|min:2|max:160', 'country' => ['required', Rule::in(['India'])], 'state' => 'required|string|max:120', 'city' => 'required|string|max:120', 'area' => 'nullable|string|max:120', 'pin' => 'nullable|regex:/^[1-9][0-9]{5}$/', 'category' => ['required', Rule::in(array_keys(GeoapifyProvider::CATEGORIES))], 'keywords' => 'nullable|string|max:100', 'service' => ['required', Rule::in(['any', ...S::SERVICES])], 'provider_key' => ['nullable', Rule::in(['geoapify'])], 'result_limit' => 'required|integer|min:1|max:200'];
        if ($scheduled) $rules += ['frequency' => ['required', Rule::in(['daily','weekly','monthly'])], 'next_run_at' => 'nullable|date', 'enabled' => 'sometimes|boolean'];
        $v = $request->validate($rules);
        $locations = app(DiscoveryLocationLookup::class);
        foreach (['state', 'city', 'area'] as $type) {
            if (! filled($v[$type] ?? null)) continue;
            try {
                $valid = $locations->matches($type, $v[$type], $v['state'], $v['city'], S::workspace($request));
            } catch (\RuntimeException $exception) {
                throw \Illuminate\Validation\ValidationException::withMessages([$type => $exception->getMessage()]);
            }
            if (! $valid) throw \Illuminate\Validation\ValidationException::withMessages([$type => 'Select a valid Indian '.($type === 'area' ? 'area' : $type).' from the suggestions.']);
        }
        unset($v['provider_key']);
        return $v;
    }

    private function searchItem(object $r): array { return ['id' => (string) $r->id, 'name' => $r->name, 'country' => $r->country, 'state' => $r->state, 'city' => $r->city, 'area' => $r->area, 'pin' => $r->pin, 'category' => $r->category, 'keywords' => $r->keywords, 'service' => $r->service, 'provider_key' => $r->provider_key, 'result_limit' => $r->result_limit, 'frequency' => $r->frequency, 'enabled' => (bool) $r->enabled, 'next_run_at' => S::iso($r->next_run_at), 'last_run_at' => S::iso($r->last_run_at)]; }
    private function runItem(object $r): array { return ['id' => (string) $r->id, 'search_id' => (string) $r->search_id, 'search_name' => $r->search_name ?? null, 'status' => $r->status, 'result_count' => $r->result_count, 'qualified_count' => $r->qualified_count, 'processed_count' => $r->processed_count, 'provider_count' => $r->provider_count, 'error_code' => $r->error_code, 'error_message' => $r->error_message, 'scheduled_for' => S::iso($r->scheduled_for), 'started_at' => S::iso($r->started_at), 'completed_at' => S::iso($r->completed_at), 'created_at' => S::iso($r->created_at)]; }
}
