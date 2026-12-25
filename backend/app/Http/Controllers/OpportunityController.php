<?php

namespace App\Http\Controllers;

use App\Services\Discovery\Contactability;
use App\Support\SalesApi as S;
use App\Support\Notifier;
use App\Services\Automation\AutomationEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OpportunityController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $v = $request->validate(['search' => 'nullable|string|max:100', 'status' => ['nullable', Rule::in(S::STAGES)], 'group' => ['nullable', Rule::in(['in_progress'])], 'service' => ['nullable', Rule::in(S::SERVICES)], 'confidence' => ['nullable', Rule::in(['high','medium','low'])], 'area' => 'nullable|string|max:120', 'owner_id' => 'nullable|integer', 'business_id' => 'nullable|integer', 'sort' => ['nullable', Rule::in(['ads_first','score','created_at','updated_at','status'])], 'direction' => ['nullable', Rule::in(['asc','desc'])], 'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1|max:100']);
        $q = DB::table('opportunities as o')->join('businesses as b', 'b.id', '=', 'o.business_id')->leftJoin('users as owner', 'owner.id', '=', 'o.owner_id')->where('o.workspace_id', S::workspace($request))->select('o.*', 'b.name as business_name', 'b.city', 'b.area', 'owner.name as owner_name');
        $base = clone $q;
        $summary = ['total' => (clone $base)->count(), 'converted' => (clone $base)->where('o.status', 'converted')->count(), 'lost' => (clone $base)->where('o.status', 'lost')->count()];
        $summary['in_progress'] = $summary['total'] - $summary['converted'] - $summary['lost'];
        $filters = [
            'areas' => (clone $base)->select('b.area')->whereNotNull('b.area')->distinct()->orderBy('b.area')->pluck('b.area'),
            'owners' => (clone $base)->select('o.owner_id', 'owner.name as owner_name')->whereNotNull('o.owner_id')->distinct()->orderBy('owner.name')->get()->map(fn ($r) => ['id' => (string) $r->owner_id, 'name' => $r->owner_name]),
        ];
        if ($s = trim($v['search'] ?? '')) $q->where(fn ($q) => $q->where('b.name', 'like', "%$s%")->orWhere('b.area', 'like', "%$s%")->orWhere('o.service', 'like', "%$s%"));
        foreach (['status','service','confidence','owner_id','business_id'] as $key) if (isset($v[$key])) $q->where('o.'.$key, $v[$key]);
        if (($v['group'] ?? null) === 'in_progress') $q->whereNotIn('o.status', ['converted','lost']);
        if (isset($v['area'])) $q->where('b.area', $v['area']);
        if (($v['sort'] ?? null) === 'ads_first') {
            $q->orderByRaw("CASE o.service WHEN 'meta-ads' THEN 0 WHEN 'google-ads' THEN 1 ELSE 2 END")
                ->orderByDesc('o.score')->orderByDesc('o.id');
        } else {
            $q->orderBy('o.'.($v['sort'] ?? 'created_at'), $v['direction'] ?? 'desc')->orderByDesc('o.id');
        }
        $page = $q->paginate($v['per_page'] ?? 20);
        return response()->json([...S::page($page, fn ($r) => $this->item($r)), 'summary' => $summary, 'filters' => $filters]);
    }

    public function store(Request $request): JsonResponse
    {
        $v = $request->validate(['business_id' => 'required|integer', 'service' => ['required', Rule::in(S::SERVICES)], 'owner_id' => 'nullable|integer']);
        $b = S::find($request, 'businesses', $v['business_id']);
        S::owner($request, $v['owner_id'] ?? null);
        if (DB::table('opportunities')->where('business_id', $b->id)->where('service', $v['service'])->exists()) return response()->json(['error' => ['code' => 'DUPLICATE_OPPORTUNITY', 'message' => 'This business already has an opportunity for that service.']], 409);
        $id = DB::transaction(function () use ($request, $v, $b) {
            $id = DB::table('opportunities')->insertGetId(['workspace_id' => S::workspace($request), 'business_id' => $b->id, 'service' => $v['service'], 'owner_id' => $v['owner_id'] ?? null, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            S::activity($request, $b->id, $id, 'system', 'Opportunity created', ['service' => $v['service']]);
            return $id;
        });
        return $this->show($request, (string) $id)->setStatusCode(201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $r = S::find($request, 'opportunities', $id);
        $b = S::find($request, 'businesses', $r->business_id);
        $w = S::workspace($request);
        $contacts = DB::table('contacts')->where('workspace_id', $w)->where('business_id', $b->id)
            ->where(fn ($q) => $q->whereNull('retention_expires_at')->orWhere('retention_expires_at', '>', now('UTC')))
            ->orderBy('id')->get(['id','channel','value','verified']);
        $findings = DB::table('opportunity_findings as of')->join('findings as f', 'f.id', '=', 'of.finding_id')->where('of.workspace_id', $w)->where('of.opportunity_id', $r->id)->orderByDesc('f.id')->get(['f.id','f.title','f.severity','f.review_state','f.audit_id']);
        $history = DB::table('opportunity_score_history as h')->join('score_rule_versions as v', 'v.id', '=', 'h.score_rule_version_id')->where('h.workspace_id', $w)->where('h.opportunity_id', $r->id)->orderByDesc('h.id')->limit(10)->get(['h.id','h.score','h.confidence','h.factors','h.calculated_at','v.version']);
        $ownerName = $r->owner_id ? DB::table('users')->where('workspace_id', $w)->where('id', $r->owner_id)->value('name') : null;
        return response()->json(['data' => [...$this->item($r), 'owner_name' => $ownerName, 'business_name' => $b->name, 'city' => $b->city, 'area' => $b->area, 'website' => $b->website, 'contacts' => $contacts, 'findings' => $findings, 'score_history' => $history->map(fn ($h) => ['id' => (string) $h->id, 'score' => $h->score, 'confidence' => $h->confidence, 'rule_version' => $h->version, 'factors' => json_decode($h->factors, true), 'calculated_at' => S::iso($h->calculated_at)]), 'review_state' => $r->review_state, 'review_note' => $r->review_note]]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $r = S::find($request, 'opportunities', $id);
        $v = $request->validate(['status' => ['sometimes', Rule::in(S::STAGES)], 'owner_id' => 'nullable|integer']);
        if (($v['status'] ?? null) === 'qualified' && ! DB::table('lead_reviews')->where('workspace_id', S::workspace($request))->where('opportunity_id', $r->id)->where('status', 'qualified')->exists()) {
            return response()->json(['error' => ['code' => 'QUALIFICATION_REQUIRED', 'message' => 'Verify a contact, assess the opportunity, and approve it in Lead Qualification before selecting Qualified.']], 409);
        }
        if (array_key_exists('owner_id', $v)) S::owner($request, $v['owner_id']);
        DB::transaction(function () use ($request, $r, $v) {
            DB::table('opportunities')->where('id', $r->id)->update([...$v, 'updated_at' => now('UTC')]);
            if (isset($v['status']) && $v['status'] !== $r->status) S::activity($request, $r->business_id, $r->id, 'stage', 'Opportunity moved to '.$v['status'], ['from' => $r->status, 'to' => $v['status']]);
            if (array_key_exists('owner_id', $v) && $v['owner_id'] != $r->owner_id) {
                S::activity($request, $r->business_id, $r->id, 'assignment', 'Opportunity owner changed', ['from' => $r->owner_id, 'to' => $v['owner_id']]);
                if ($v['owner_id']) {
                    $key = 'opportunity-assigned:'.$r->id.':'.$v['owner_id'].':'.now('UTC')->format('YmdHis.u');
                    Notifier::send(S::workspace($request), $v['owner_id'], 'assignments', 'opportunity_assigned', 'Opportunity assigned', 'A service opportunity was assigned to you.', '/opportunities/'.$r->id, $key);
                    app(AutomationEngine::class)->emit(S::workspace($request), 'opportunity_assigned', $key, ['service' => $r->service, 'message' => 'Opportunity '.$r->id.' was assigned.', 'path' => '/opportunities/'.$r->id]);
                }
            }
        });
        return $this->show($request, $id);
    }

    private function item(object $r): array { return ['id' => (string) $r->id, 'business_id' => (string) $r->business_id, 'business_name' => $r->business_name ?? null, 'area' => $r->area ?? null, 'city' => $r->city ?? null, 'service' => $r->service, 'score' => $r->analyzed_at ? $r->score : null, 'contactability' => app(Contactability::class)->score($r->workspace_id, $r->business_id), 'confidence' => $r->analyzed_at ? $r->confidence : null, 'status' => $r->status, 'owner_id' => S::id($r->owner_id), 'owner_name' => $r->owner_name ?? null, 'analyzed_at' => S::iso($r->analyzed_at), 'created_at' => S::iso($r->created_at), 'updated_at' => S::iso($r->updated_at)]; }
}
