<?php

namespace App\Http\Controllers;

use App\Support\SalesApi as S;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ActivityController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $v = $request->validate(['business_id' => 'nullable|integer', 'opportunity_id' => 'nullable|integer', 'user_id' => 'nullable|integer', 'kind' => 'nullable|string', 'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1|max:100']);
        $q = DB::table('activities as a')->join('businesses as b', 'b.id', '=', 'a.business_id')->where('a.workspace_id', S::workspace($request))->select('a.*','b.name as business_name');
        foreach (['business_id','opportunity_id','user_id','kind'] as $key) if (isset($v[$key])) $q->where('a.'.$key, $v[$key]);
        $page = $q->orderByDesc('a.created_at')->orderByDesc('a.id')->paginate($v['per_page'] ?? 20);
        return response()->json(S::page($page, fn ($r) => $this->item($r)));
    }

    public function store(Request $request): JsonResponse
    {
        $v = $request->validate(['business_id' => 'required|integer', 'opportunity_id' => 'nullable|integer', 'kind' => ['required', Rule::in(['note','call','email'])], 'outcome' => ['nullable', Rule::in(['replied','booked-call'])], 'summary' => 'required|string|min:2|max:10000']);
        if (isset($v['outcome']) && $v['kind'] === 'note') return response()->json(['error' => ['code' => 'INVALID_OUTCOME', 'message' => 'A reply or booked call must be logged as a call or email.']], 422);
        $b = S::find($request, 'businesses', $v['business_id']);
        S::opportunity($request, $v['opportunity_id'] ?? null, $b->id);
        $id = DB::transaction(function () use ($request, $v, $b) {
            return DB::table('activities')->insertGetId(['workspace_id' => S::workspace($request), 'business_id' => $b->id, 'opportunity_id' => $v['opportunity_id'] ?? null, 'user_id' => $request->user()->id, 'kind' => $v['kind'], 'summary' => $v['summary'], 'metadata' => isset($v['outcome']) ? json_encode(['outcome' => $v['outcome']]) : null, 'created_at' => now('UTC')]);
        });
        $r = S::find($request, 'activities', $id);
        return response()->json(['data' => $this->item($r)], 201);
    }

    private function item(object $r): array { return ['id' => (string) $r->id, 'business_id' => (string) $r->business_id, 'business_name' => $r->business_name ?? null, 'opportunity_id' => S::id($r->opportunity_id), 'user_id' => S::id($r->user_id), 'kind' => $r->kind, 'summary' => $r->summary, 'metadata' => $r->metadata ? json_decode($r->metadata, true) : null, 'created_at' => S::iso($r->created_at)]; }
}
