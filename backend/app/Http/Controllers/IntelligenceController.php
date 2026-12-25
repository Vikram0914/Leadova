<?php

namespace App\Http\Controllers;

use App\Jobs\RunAudit;
use App\Services\Intelligence\OpportunityScorer;
use App\Support\SalesApi as S;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class IntelligenceController extends Controller
{
    public function audit(Request $request, string $businessId): JsonResponse
    {
        $business = S::find($request, 'businesses', $businessId);
        $v = $request->validate(['service' => ['required', Rule::in(S::SERVICES)]]);
        if (DB::table('audits')->where('workspace_id', S::workspace($request))->where('business_id', $business->id)->where('service', $v['service'])->whereIn('status', ['queued','running'])->exists()) {
            return response()->json(['error' => ['code' => 'AUDIT_IN_PROGRESS', 'message' => 'An audit for this service is already running.']], 409);
        }
        $id = DB::table('audits')->insertGetId(['workspace_id' => S::workspace($request), 'business_id' => $business->id, 'service' => $v['service'], 'status' => 'queued', 'created_at' => now('UTC')]);
        RunAudit::dispatch($id)->afterCommit();
        return response()->json(['data' => ['id' => (string) $id, 'business_id' => (string) $business->id, 'service' => $v['service'], 'status' => 'queued']], 202);
    }

    public function rerun(Request $request, string $id): JsonResponse
    {
        $audit = S::find($request, 'audits', $id);
        $request->merge(['service' => $audit->service]);
        return $this->audit($request, (string) $audit->business_id);
    }

    public function reviewFinding(Request $request, string $id, OpportunityScorer $scorer): JsonResponse
    {
        $finding = S::find($request, 'findings', $id);
        $v = $request->validate(['review_state' => ['required', Rule::in(['confirmed','rejected'])], 'note' => 'nullable|string|max:5000']);
        DB::transaction(function () use ($request, $finding, $v, $scorer) {
            DB::table('findings')->where('id', $finding->id)->update(['review_state' => $v['review_state'], 'reviewed_by' => $request->user()->id, 'reviewed_at' => now('UTC'), 'review_note' => $v['note'] ?? null]);
            if ($v['review_state'] === 'rejected') app(\App\Services\Discovery\InterpretationIntegrity::class)->invalidateForFinding(S::workspace($request), $finding->id);
            $audit = S::find($request, 'audits', $finding->audit_id);
            S::activity($request, $audit->business_id, null, 'system', 'Finding '.$v['review_state'], ['finding_id' => $finding->id, 'note' => $v['note'] ?? null]);
            foreach (DB::table('opportunity_findings')->where('finding_id', $finding->id)->pluck('opportunity_id') as $opportunityId) $scorer->score(S::workspace($request), $opportunityId);
            app(\App\Services\Discovery\LeadQualification::class)->refreshBusiness(S::workspace($request), $audit->business_id);
            app(\App\Services\Discovery\LeadQualification::class)->queueForBusiness(S::workspace($request), $audit->business_id);
        });
        return response()->json(['data' => ['id' => (string) $finding->id, 'review_state' => $v['review_state']]]);
    }

    public function reviewOpportunity(Request $request, string $id): JsonResponse
    {
        $opportunity = S::find($request, 'opportunities', $id);
        $v = $request->validate(['review_state' => ['required', Rule::in(['confirmed','rejected'])], 'note' => 'nullable|string|max:5000']);
        DB::transaction(function () use ($request, $opportunity, $v) {
            DB::table('opportunities')->where('id', $opportunity->id)->update(['review_state' => $v['review_state'], 'reviewed_by' => $request->user()->id, 'reviewed_at' => now('UTC'), 'review_note' => $v['note'] ?? null, 'updated_at' => now('UTC')]);
            if ($v['review_state'] === 'rejected') app(\App\Services\Discovery\InterpretationIntegrity::class)->invalidateForOpportunity(S::workspace($request), $opportunity->id);
            S::activity($request, $opportunity->business_id, $opportunity->id, 'system', 'Opportunity '.$v['review_state'], ['note' => $v['note'] ?? null]);
        });
        return response()->json(['data' => ['id' => (string) $opportunity->id, 'review_state' => $v['review_state']]]);
    }

    public function rescore(Request $request, string $id, OpportunityScorer $scorer): JsonResponse
    {
        $opportunity = S::find($request, 'opportunities', $id);
        return response()->json(['data' => $scorer->score(S::workspace($request), $opportunity->id)]);
    }

    public function rules(Request $request, OpportunityScorer $scorer): JsonResponse
    {
        $scorer->activeRule(S::workspace($request));
        $rows = DB::table('score_rule_versions')->where('workspace_id', S::workspace($request))->orderByDesc('version')->get();
        return response()->json(['data' => $rows->map(fn ($r) => ['id' => (string) $r->id, 'version' => $r->version, 'active' => (bool) $r->active, 'weights' => json_decode($r->weights, true)])]);
    }

    public function createRule(Request $request, OpportunityScorer $scorer): JsonResponse
    {
        $v = $request->validate(['weights' => 'required|array', 'weights.*' => 'required|integer|min:0|max:100']);
        $allowed = array_keys(OpportunityScorer::DEFAULT_WEIGHTS);
        foreach (array_keys($v['weights']) as $key) if (! in_array($key, $allowed, true)) return response()->json(['error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Unknown scoring factor: '.$key]], 422);
        $scorer->activeRule(S::workspace($request));
        $id = DB::transaction(function () use ($request, $v) {
            $w = S::workspace($request);
            $next = DB::table('score_rule_versions')->where('workspace_id', $w)->max('version') + 1;
            DB::table('score_rule_versions')->where('workspace_id', $w)->update(['active' => false]);
            return DB::table('score_rule_versions')->insertGetId(['workspace_id' => $w, 'version' => $next, 'weights' => json_encode($v['weights']), 'active' => true, 'created_by' => $request->user()->id, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        });
        return response()->json(['data' => ['id' => (string) $id]], 201);
    }
}
