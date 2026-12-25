<?php

namespace App\Http\Controllers;

use App\Services\Discovery\Contactability;
use App\Support\SalesApi as S;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OutreachController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $v = $request->validate(['opportunity_id' => 'nullable|integer', 'approval_status' => ['nullable', Rule::in(['draft','pending','approved','rejected'])], 'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1|max:100']);
        $q = DB::table('outreach_drafts')->where('workspace_id', S::workspace($request));
        foreach (['opportunity_id','approval_status'] as $key) if (isset($v[$key])) $q->where($key, $v[$key]);
        return response()->json(S::page($q->orderByDesc('updated_at')->orderByDesc('id')->paginate($v['per_page'] ?? 20), fn ($r) => $this->item($r)));
    }

    public function store(Request $request): JsonResponse
    {
        $v = $request->validate(['opportunity_id' => 'required|integer', 'channel' => ['required', Rule::in(['email','whatsapp'])], 'language' => ['sometimes', Rule::in(['english','tamil'])], 'subject' => 'nullable|string|max:255', 'body' => 'required|string|min:2|max:20000']);
        $o = S::find($request, 'opportunities', $v['opportunity_id']);
        if (! $this->contactable($request, $o->business_id, $v['channel'])) return response()->json(['error' => ['code' => 'CONTACT_UNVERIFIED', 'message' => 'A verified Indian mobile and a verified contact for this outreach channel are required.']], 409);
        $id = DB::transaction(function () use ($request, $v, $o) {
            $id = DB::table('outreach_drafts')->insertGetId(['workspace_id' => S::workspace($request), 'business_id' => $o->business_id, 'opportunity_id' => $o->id, 'created_by' => $request->user()->id, 'channel' => $v['channel'], 'language' => $v['language'] ?? 'english', 'subject' => $v['subject'] ?? null, 'body' => $v['body'], 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            S::activity($request, $o->business_id, $o->id, 'draft', 'Outreach draft created', ['draft_id' => $id]);
            return $id;
        });
        return $this->show($request, (string) $id)->setStatusCode(201);
    }

    public function show(Request $request, string $id): JsonResponse { return response()->json(['data' => $this->item(S::find($request, 'outreach_drafts', $id))]); }

    public function update(Request $request, string $id): JsonResponse
    {
        $r = S::find($request, 'outreach_drafts', $id);
        $v = $request->validate(['subject' => 'nullable|string|max:255', 'body' => 'sometimes|string|min:2|max:20000', 'language' => ['sometimes', Rule::in(['english','tamil'])]]);
        DB::transaction(function () use ($request, $r, $v) {
            DB::table('outreach_drafts')->where('id', $r->id)->update([...$v, 'approval_status' => 'draft', 'approved_at' => null, 'approved_by' => null, 'updated_at' => now('UTC')]);
            S::activity($request, $r->business_id, $r->opportunity_id, 'draft', 'Outreach draft edited', ['draft_id' => $r->id]);
        });
        return $this->show($request, $id);
    }

    public function approval(Request $request, string $id): JsonResponse
    {
        $r = S::find($request, 'outreach_drafts', $id);
        $v = $request->validate(['approval_status' => ['required', Rule::in(['pending','approved','rejected'])]]);
        if ($v['approval_status'] !== 'pending') {
            abort_unless($request->user()->role === 'admin', 403);
        }
        $allowedFrom = $v['approval_status'] === 'pending' ? ['draft'] : ['pending'];
        if (! in_array($r->approval_status, $allowedFrom, true)) {
            return response()->json(['error' => ['code' => 'INVALID_APPROVAL_TRANSITION', 'message' => 'This draft is not in the required approval state.']], 409);
        }
        if ($v['approval_status'] === 'approved') {
            if ($this->suppressed($request, $r)) return response()->json(['error' => ['code' => 'SUPPRESSED', 'message' => 'This contact is suppressed for outreach.']], 409);
            if (! $this->contactable($request, $r->business_id, $r->channel)) return response()->json(['error' => ['code' => 'CONTACT_UNVERIFIED', 'message' => 'A verified Indian mobile and a verified contact for this outreach channel are required.']], 409);
        }
        DB::transaction(function () use ($request, $r, $v) {
            DB::table('outreach_drafts')->where('id', $r->id)->update(['approval_status' => $v['approval_status'], 'approved_at' => $v['approval_status'] === 'approved' ? now('UTC') : null, 'approved_by' => $v['approval_status'] === 'approved' ? $request->user()->id : null, 'updated_at' => now('UTC')]);
            S::activity($request, $r->business_id, $r->opportunity_id, 'draft', 'Outreach draft '.$v['approval_status'], ['draft_id' => $r->id]);
        });
        return $this->show($request, $id);
    }

    private function suppressed(Request $request, object $draft): bool
    {
        $w = S::workspace($request);
        if (DB::table('suppression_records')->where('workspace_id', $w)->where('business_id', $draft->business_id)->where('channel', $draft->channel)->exists()) return true;
        $channel = $draft->channel === 'email' ? 'email' : 'phone';
        $values = DB::table('contacts')->where('workspace_id', $w)->where('business_id', $draft->business_id)->where('channel', $channel)->pluck('value')->map(fn ($s) => mb_strtolower(trim($s)));
        return DB::table('suppression_records')->where('workspace_id', $w)->where('channel', $draft->channel)->whereIn('normalized_value', $values)->exists();
    }

    private function contactable(Request $request, int $businessId, string $channel): bool
    {
        $contacts = app(Contactability::class);
        $workspace = S::workspace($request);
        return count($contacts->verifiedContacts($workspace, $businessId, 'phone')) > 0
            && count($contacts->verifiedContacts($workspace, $businessId, $channel === 'email' ? 'email' : 'phone')) > 0;
    }

    private function item(object $r): array { return ['id' => (string) $r->id, 'business_id' => (string) $r->business_id, 'opportunity_id' => (string) $r->opportunity_id, 'channel' => $r->channel, 'language' => $r->language, 'subject' => $r->subject, 'body' => $r->body, 'approval_status' => $r->approval_status, 'approved_by' => S::id($r->approved_by), 'approved_at' => S::iso($r->approved_at), 'created_at' => S::iso($r->created_at), 'updated_at' => S::iso($r->updated_at)]; }
}
