<?php

namespace App\Http\Controllers;

use App\Support\SalesApi as S;
use App\Support\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FollowUpController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $v = $request->validate(['status' => ['nullable', Rule::in(['open','overdue','today','upcoming','completed'])], 'search' => 'nullable|string|max:100', 'owner_id' => 'nullable|integer', 'business_id' => 'nullable|integer', 'from' => 'nullable|date', 'to' => 'nullable|date', 'view' => ['nullable', Rule::in(['list','calendar'])], 'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1|max:100']);
        $workspace = S::workspace($request);
        $q = DB::table('follow_ups as f')->join('businesses as b', 'b.id', '=', 'f.business_id')->leftJoin('users as u', 'u.id', '=', 'f.owner_id')->where('f.workspace_id', $workspace)->select('f.*', 'b.name as business_name', 'u.name as owner_name');
        $today = CarbonImmutable::now(DB::table('workspaces')->where('id', $workspace)->value('timezone') ?: 'Asia/Kolkata');
        $startToday = $today->startOfDay()->utc();
        $startTomorrow = $today->addDay()->startOfDay()->utc();
        foreach (['owner_id','business_id'] as $key) if (isset($v[$key])) $q->where('f.'.$key, $v[$key]);
        if ($search = trim($v['search'] ?? '')) $q->where(fn ($q) => $q->where('f.title', 'like', "%$search%")->orWhere('b.name', 'like', "%$search%"));
        if (isset($v['from'])) $q->where('f.due_at', '>=', $v['from']);
        if (isset($v['to'])) $q->where('f.due_at', '<=', $v['to']);
        if (($v['status'] ?? null) === 'completed') $q->whereNotNull('f.completed_at');
        elseif (($v['status'] ?? null) === 'overdue') $q->whereNull('f.completed_at')->where('f.due_at', '<', $startToday);
        elseif (($v['status'] ?? null) === 'open') $q->whereNull('f.completed_at');
        elseif (($v['status'] ?? null) === 'today') $q->whereNull('f.completed_at')->where('f.due_at', '>=', $startToday)->where('f.due_at', '<', $startTomorrow);
        elseif (($v['status'] ?? null) === 'upcoming') $q->whereNull('f.completed_at')->where('f.due_at', '>=', $startTomorrow);
        $page = $q->orderBy('f.due_at')->orderBy('f.id')->paginate($v['per_page'] ?? 20);
        $base = DB::table('follow_ups')->where('workspace_id', $workspace);
        $summary = [
            'total' => (clone $base)->count(),
            'completed' => (clone $base)->whereNotNull('completed_at')->count(),
            'overdue' => (clone $base)->whereNull('completed_at')->where('due_at', '<', $startToday)->count(),
            'today' => (clone $base)->whereNull('completed_at')->where('due_at', '>=', $startToday)->where('due_at', '<', $startTomorrow)->count(),
            'upcoming' => (clone $base)->whereNull('completed_at')->where('due_at', '>=', $startTomorrow)->count(),
        ];
        $owners = DB::table('follow_ups as f')->join('users as u', 'u.id', '=', 'f.owner_id')->where('f.workspace_id', $workspace)->distinct()->orderBy('u.name')->get(['u.id','u.name'])->map(fn ($u) => ['id' => (string) $u->id, 'name' => $u->name]);
        return response()->json([...S::page($page, fn ($r) => $this->item($r)), 'summary' => $summary, 'owners' => $owners]);
    }

    public function store(Request $request): JsonResponse
    {
        $v = $this->validateInput($request, true);
        $b = S::find($request, 'businesses', $v['business_id']);
        S::opportunity($request, $v['opportunity_id'] ?? null, $b->id);
        S::owner($request, $v['owner_id']);
        $id = DB::transaction(function () use ($request, $v, $b) {
            $id = DB::table('follow_ups')->insertGetId(['workspace_id' => S::workspace($request), 'business_id' => $b->id, 'opportunity_id' => $v['opportunity_id'] ?? null, 'owner_id' => $v['owner_id'], 'created_by' => $request->user()->id, 'title' => $v['title'], 'notes' => $v['notes'] ?? null, 'due_at' => $v['due_at'], 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            S::activity($request, $b->id, $v['opportunity_id'] ?? null, 'follow-up', 'Follow-up scheduled', ['follow_up_id' => $id, 'due_at' => $v['due_at']]);
            if ($v['owner_id'] != $request->user()->id) Notifier::send(S::workspace($request), $v['owner_id'], 'assignments', 'follow_up_assigned', 'Follow-up assigned', $v['title'].' was assigned to you.', '/follow-ups/'.$id, 'follow-up-assigned:'.$id.':'.$v['owner_id']);
            return $id;
        });
        return $this->show($request, (string) $id)->setStatusCode(201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $r = S::find($request, 'follow_ups', $id);
        $b = S::find($request, 'businesses', $r->business_id);
        $ownerName = DB::table('users')->where('workspace_id', S::workspace($request))->where('id', $r->owner_id)->value('name');
        return response()->json(['data' => [...$this->item($r, $b->name), 'owner_name' => $ownerName]]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $r = S::find($request, 'follow_ups', $id);
        $v = $this->validateInput($request, false);
        $completed = $v['completed'] ?? null;
        unset($v['completed']);
        if (isset($v['owner_id'])) S::owner($request, $v['owner_id']);
        if (array_key_exists('opportunity_id', $v)) S::opportunity($request, $v['opportunity_id'], $r->business_id);
        DB::transaction(function () use ($request, $r, $v, $completed) {
            $updates = [...$v, 'updated_at' => now('UTC')];
            if ($completed !== null) $updates['completed_at'] = $completed ? ($r->completed_at ?? now('UTC')) : null;
            DB::table('follow_ups')->where('id', $r->id)->update($updates);
            $kind = isset($v['owner_id']) && $v['owner_id'] != $r->owner_id ? 'assignment' : 'follow-up';
            S::activity($request, $r->business_id, $r->opportunity_id, $kind, 'Follow-up updated', ['follow_up_id' => $r->id, 'changes' => [...array_keys($v), ...($completed !== null ? ['completed'] : [])]]);
            if ($kind === 'assignment') Notifier::send(S::workspace($request), $v['owner_id'], 'assignments', 'follow_up_assigned', 'Follow-up assigned', ($v['title'] ?? $r->title).' was assigned to you.', '/follow-ups/'.$r->id, 'follow-up-assigned:'.$r->id.':'.$v['owner_id'].':'.now('UTC')->format('YmdHis.u'));
        });
        return $this->show($request, $id);
    }

    public function complete(Request $request, string $id): JsonResponse { return $this->setCompletion($request, $id, true); }
    public function reopen(Request $request, string $id): JsonResponse { return $this->setCompletion($request, $id, false); }

    private function setCompletion(Request $request, string $id, bool $done): JsonResponse
    {
        $r = S::find($request, 'follow_ups', $id);
        DB::transaction(function () use ($request, $r, $done) {
            DB::table('follow_ups')->where('id', $r->id)->update(['completed_at' => $done ? now('UTC') : null, 'updated_at' => now('UTC')]);
            S::activity($request, $r->business_id, $r->opportunity_id, 'follow-up', $done ? 'Follow-up completed' : 'Follow-up reopened', ['follow_up_id' => $r->id]);
        });
        return $this->show($request, $id);
    }

    private function validateInput(Request $request, bool $create): array
    {
        $r = $create ? 'required' : 'sometimes';
        $data = $request->validate(['business_id' => $create ? 'required|integer' : 'prohibited', 'opportunity_id' => 'nullable|integer', 'owner_id' => "$r|integer", 'title' => "$r|string|min:2|max:255", 'notes' => 'nullable|string|max:10000', 'due_at' => "$r|date", 'completed' => $create ? 'prohibited' : 'sometimes|boolean']);
        if (isset($data['due_at'])) $data['due_at'] = CarbonImmutable::parse($data['due_at'])->utc()->format('Y-m-d H:i:s.u');
        return $data;
    }

    private function item(object $r, ?string $name = null): array
    {
        $status = $r->completed_at ? 'completed' : ($r->due_at < now('UTC')->toDateTimeString() ? 'overdue' : 'open');
        return ['id' => (string) $r->id, 'business_id' => (string) $r->business_id, 'business_name' => $name ?? $r->business_name ?? null, 'opportunity_id' => S::id($r->opportunity_id), 'owner_id' => (string) $r->owner_id, 'owner_name' => $r->owner_name ?? null, 'created_by' => S::id($r->created_by), 'title' => $r->title, 'notes' => $r->notes, 'due_at' => S::iso($r->due_at), 'completed_at' => S::iso($r->completed_at), 'status' => $status, 'created_at' => S::iso($r->created_at), 'updated_at' => S::iso($r->updated_at)];
    }
}
