<?php

namespace App\Http\Controllers;

use App\Support\SalesApi as S;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AuditReadController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $v = $request->validate(['business_id' => 'nullable|integer', 'service' => ['nullable', Rule::in(S::SERVICES)], 'status' => ['nullable', Rule::in(['queued','running','complete','partial','failed'])], 'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1|max:100']);
        $q = DB::table('audits as a')->join('businesses as b', 'b.id', '=', 'a.business_id')->where('a.workspace_id', S::workspace($request))->select('a.*', 'b.name as business_name');
        foreach (['business_id','service','status'] as $key) if (isset($v[$key])) $q->where('a.'.$key, $v[$key]);
        return response()->json(S::page($q->orderByDesc('a.created_at')->orderByDesc('a.id')->paginate($v['per_page'] ?? 20), fn ($r) => ['id' => (string) $r->id, 'business_id' => (string) $r->business_id, 'business_name' => $r->business_name, 'service' => $r->service, 'status' => $r->status, 'summary' => $r->summary, 'error_code' => $r->error_code, 'audited_at' => S::iso($r->audited_at), 'created_at' => S::iso($r->created_at)]));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $r = S::find($request, 'audits', $id);
        $business = S::find($request, 'businesses', $r->business_id);
        $findings = DB::table('findings')->where('workspace_id', S::workspace($request))->where('audit_id', $r->id)->orderBy('id')->get()->map(function ($finding) use ($request) {
            $evidence = DB::table('evidence as e')->leftJoin('sources as s', 's.id', '=', 'e.source_id')->where('e.workspace_id', S::workspace($request))->where('e.finding_id', $finding->id)
                ->where(fn ($q) => $q->whereNull('s.retention_expires_at')->orWhere('s.retention_expires_at', '>', now('UTC')))
                ->orderBy('e.id')->get(['e.*','s.provider','s.source_url']);
            return ['id' => (string) $finding->id, 'key' => $finding->finding_key, 'title' => $finding->title, 'severity' => $finding->severity, 'recommendation' => $finding->recommendation, 'review_state' => $finding->review_state, 'review_note' => $finding->review_note, 'evidence' => $evidence->map(fn ($e) => ['id' => (string) $e->id, 'summary' => $e->summary, 'state' => $e->observation_state, 'confidence' => $e->confidence, 'observed_at' => S::iso($e->observed_at), 'fresh_until' => S::iso($e->fresh_until), 'stale' => $e->fresh_until && $e->fresh_until < now('UTC')->toDateTimeString(), 'source' => $e->provider, 'source_url' => $e->source_url])];
        });
        return response()->json(['data' => ['id' => (string) $r->id, 'business_id' => (string) $r->business_id, 'business_name' => $business->name, 'service' => $r->service, 'status' => $r->status, 'summary' => $r->summary, 'error_code' => $r->error_code, 'error_message' => $r->error_message, 'audited_at' => S::iso($r->audited_at), 'created_at' => S::iso($r->created_at), 'findings' => $findings]]);
    }
}
