<?php

namespace App\Http\Controllers;

use App\Support\SalesApi as S;
use App\Support\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BusinessController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $v = $request->validate(['search' => 'nullable|string|max:100', 'industry' => 'nullable|string|max:120', 'area' => 'nullable|string|max:120', 'city' => 'nullable|string|max:120', 'service' => ['nullable', Rule::in(S::SERVICES)], 'owner_id' => 'nullable|integer', 'quick' => ['nullable', Rule::in(['all','leads','with','unscored','gaps'])], 'sort' => ['nullable', Rule::in(['name','industry','area','city','website_condition','owner_name','created_at','updated_at','opportunity_count','top_score'])], 'direction' => ['nullable', Rule::in(['asc','desc'])], 'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1|max:100']);
        $workspace = S::workspace($request);
        $opportunitySummary = DB::table('opportunities')->where('workspace_id', $workspace)
            ->select('business_id')->selectRaw('COUNT(*) as opportunity_count, MAX(score) as top_score')->groupBy('business_id');
        $q = DB::table('businesses as b')->leftJoinSub($opportunitySummary, 'os', fn ($join) => $join->on('os.business_id', '=', 'b.id'))
            ->leftJoin('users as owner', 'owner.id', '=', 'b.owner_id')
            ->select('b.*', 'os.opportunity_count', 'os.top_score', 'owner.name as owner_name')
            ->where('b.workspace_id', $workspace)
            ->whereNotIn('b.id', DB::table('business_merge_reviews')->select('candidate_business_id')->where('workspace_id', $workspace)->whereIn('status', ['pending','merged']));
        $base = clone $q;
        $summary = ['total' => (clone $base)->count(), 'leads' => $this->leadCandidates(clone $base, $workspace)->count(), 'with' => (clone $base)->where('os.opportunity_count', '>', 0)->count(), 'unscored' => (clone $base)->whereNull('os.top_score')->count(), 'gaps' => (clone $base)->whereIn('b.website_condition', ['not-listed','unverified'])->count()];
        $filters = [
            'industries' => (clone $base)->select('b.industry')->whereNotNull('b.industry')->distinct()->orderBy('b.industry')->pluck('b.industry'),
            'areas' => (clone $base)->select('b.area')->whereNotNull('b.area')->distinct()->orderBy('b.area')->pluck('b.area'),
            'owners' => (clone $base)->select('b.owner_id', 'owner.name as owner_name')->whereNotNull('b.owner_id')->distinct()->orderBy('owner.name')->get()->map(fn ($r) => ['id' => (string) $r->owner_id, 'name' => $r->owner_name]),
        ];
        if ($s = trim($v['search'] ?? '')) $q->where(fn ($q) => $q->where('b.name', 'like', "%$s%")->orWhere('b.area', 'like', "%$s%")->orWhere('b.industry', 'like', "%$s%"));
        foreach (['industry','area','city','owner_id'] as $key) if (isset($v[$key])) $q->where('b.'.$key, $v[$key]);
        if (isset($v['service'])) $q->whereExists(fn ($q) => $q->selectRaw('1')->from('opportunities as filtered_o')->whereColumn('filtered_o.business_id', 'b.id')->where('filtered_o.workspace_id', $workspace)->where('filtered_o.service', $v['service']));
        if (($v['quick'] ?? 'all') === 'leads') $this->leadCandidates($q, $workspace);
        elseif (($v['quick'] ?? 'all') === 'with') $q->where('os.opportunity_count', '>', 0);
        elseif (($v['quick'] ?? 'all') === 'unscored') $q->whereNull('os.top_score');
        elseif (($v['quick'] ?? 'all') === 'gaps') $q->whereIn('b.website_condition', ['not-listed','unverified']);
        $sort = $v['sort'] ?? 'name';
        $sortColumn = in_array($sort, ['opportunity_count','top_score'], true) ? 'os.'.$sort : ($sort === 'owner_name' ? 'owner.name' : 'b.'.$sort);
        $page = $q->orderBy($sortColumn, $v['direction'] ?? 'asc')->orderBy('b.id')->paginate($v['per_page'] ?? 20);
        return response()->json([...S::page($page, fn ($r) => [...$this->item($r), 'opportunity_count' => (int) ($r->opportunity_count ?? 0), 'top_score' => $r->top_score === null ? null : (int) $r->top_score, 'owner_name' => $r->owner_name]), 'summary' => $summary, 'filters' => $filters]);
    }

    private function leadCandidates($query, int $workspace)
    {
        return $query->where('os.opportunity_count', '>', 0)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('contacts as lead_phone')
                ->whereColumn('lead_phone.business_id', 'b.id')->where('lead_phone.workspace_id', $workspace)
                ->where('lead_phone.channel', 'phone')->whereNotNull('lead_phone.value')->whereRaw("TRIM(lead_phone.value) <> ''")
                ->where(fn ($q) => $q->whereNull('lead_phone.retention_expires_at')->orWhere('lead_phone.retention_expires_at', '>', now('UTC')))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('sources as expired_phone_source')
                    ->whereColumn('expired_phone_source.id', 'lead_phone.source_id')
                    ->where('expired_phone_source.retention_expires_at', '<=', now('UTC'))));
    }

    public function store(Request $request): JsonResponse
    {
        $v = $this->validateBusiness($request);
        S::owner($request, $v['owner_id'] ?? null);
        $key = $this->key($v);
        $existing = DB::table('businesses')->where('workspace_id', S::workspace($request))->where('canonical_key', $key)->first();
        if ($existing) return response()->json(['error' => ['code' => 'DUPLICATE_BUSINESS', 'message' => 'A business with this name and location already exists.', 'business_id' => (string) $existing->id]], 409);
        $id = DB::transaction(function () use ($request, $v, $key) {
            $id = DB::table('businesses')->insertGetId([...$v, 'workspace_id' => S::workspace($request), 'canonical_key' => $key, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            S::activity($request, $id, null, 'system', 'Business created');
            return $id;
        });
        return response()->json(['data' => $this->item(S::find($request, 'businesses', $id))], 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $b = S::find($request, 'businesses', $id);
        $w = S::workspace($request);
        $contacts = DB::table('contacts')->where('workspace_id', $w)->where('business_id', $b->id)
            ->where(fn ($q) => $q->whereNull('retention_expires_at')->orWhere('retention_expires_at', '>', now('UTC')))
            ->orderBy('id')->get()->map(fn ($r) => $this->contactItem($r));
        $opportunities = DB::table('opportunities')->where('workspace_id', $w)->where('business_id', $b->id)->orderBy('id')->get()->map(fn ($r) => ['id' => (string) $r->id, 'service' => $r->service, 'status' => $r->status, 'score' => $r->score, 'owner_id' => S::id($r->owner_id)]);
        $sources = DB::table('business_sources as bs')->join('sources as s', 's.id', '=', 'bs.source_id')->where('bs.workspace_id', $w)->where('bs.business_id', $b->id)
            ->where(fn ($q) => $q->whereNull('s.retention_expires_at')->orWhere('s.retention_expires_at', '>', now('UTC')))
            ->orderBy('s.id')->get(['s.id','s.provider','s.source_url','s.external_reference','s.retrieved_at','s.retention_expires_at','s.license_reference']);
        $fields = DB::table('business_field_observations')->where('workspace_id', $w)->where('business_id', $b->id)
            ->where(fn ($q) => $q->whereNull('retention_expires_at')->orWhere('retention_expires_at', '>', now('UTC')))
            ->orderBy('id')->get();
        $ownerName = $b->owner_id ? DB::table('users')->where('workspace_id', $w)->where('id', $b->owner_id)->value('name') : null;
        return response()->json(['data' => [...$this->item($b), 'owner_name' => $ownerName, 'contacts' => $contacts, 'opportunities' => $opportunities, 'sources' => $sources, 'field_observations' => $fields]]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $b = S::find($request, 'businesses', $id);
        $v = $this->validateBusiness($request);
        S::owner($request, $v['owner_id'] ?? null);
        $key = $this->key($v);
        $duplicate = DB::table('businesses')->where('workspace_id', S::workspace($request))->where('canonical_key', $key)->where('id', '!=', $b->id)->first();
        if ($duplicate) return response()->json(['error' => ['code' => 'DUPLICATE_BUSINESS', 'message' => 'A business with this name and location already exists.', 'business_id' => (string) $duplicate->id]], 409);
        DB::transaction(function () use ($request, $b, $v, $key) {
            foreach (['name','industry','area','city','state','country','pin','full_address','website'] as $field) {
                if (! array_key_exists($field, $v) || ($b->$field ?? null) === $v[$field]) continue;
                DB::table('business_field_observations')->where('workspace_id', S::workspace($request))->where('business_id', $b->id)
                    ->where('field_name', $field)->whereNotNull('source_id')->update(['correction_state' => 'corrected', 'updated_at' => now('UTC')]);
            }
            DB::table('businesses')->where('id', $b->id)->update([...$v, 'canonical_key' => $key, 'data_state' => 'active', 'updated_at' => now('UTC')]);
            foreach (['name','industry','area','city','state','country','pin','full_address','website'] as $field) {
                if (! array_key_exists($field, $v) || ($b->$field ?? null) === $v[$field]) continue;
                DB::table('business_field_observations')->insert([
                    'workspace_id' => S::workspace($request), 'business_id' => $b->id, 'source_id' => null,
                    'field_name' => $field, 'field_value' => $v[$field], 'correction_state' => 'corrected',
                    'retrieved_at' => now('UTC'), 'retention_expires_at' => null,
                    'created_at' => now('UTC'), 'updated_at' => now('UTC'),
                ]);
            }
            if (array_key_exists('website', $v) && $b->website !== $v['website']) {
                $websiteOpportunity = DB::table('opportunities')->where('workspace_id', S::workspace($request))->where('business_id', $b->id)->where('service', 'website')->first(['id']);
                if ($websiteOpportunity) app(\App\Services\Intelligence\OpportunityScorer::class)->score(S::workspace($request), $websiteOpportunity->id);
                DB::table('contacts')->where('workspace_id', S::workspace($request))->where('business_id', $b->id)
                    ->where('verification_method', 'website')->update(['verified' => false, 'verified_at' => null, 'updated_at' => now('UTC')]);
                app(\App\Services\Discovery\LeadQualification::class)->refreshBusiness(S::workspace($request), $b->id);
                app(\App\Services\Discovery\LeadQualification::class)->queueForBusiness(S::workspace($request), $b->id);
                app(\App\Services\Discovery\DiscoveryAuditScheduler::class)->queueForBusiness(S::workspace($request), $b->id, true, true);
            }
            if ($b->owner_id != ($v['owner_id'] ?? null)) {
                S::activity($request, $b->id, null, 'assignment', 'Business owner changed', ['from' => $b->owner_id, 'to' => $v['owner_id'] ?? null]);
                if ($v['owner_id'] ?? null) Notifier::send(S::workspace($request), $v['owner_id'], 'assignments', 'business_assigned', 'Business assigned', $v['name'].' was assigned to you.', '/businesses/'.$b->id, 'business-assigned:'.$b->id.':'.$v['owner_id'].':'.now('UTC')->format('YmdHis.u'));
            }
            else S::activity($request, $b->id, null, 'system', 'Business details updated');
        });
        return response()->json(['data' => $this->item(S::find($request, 'businesses', $id))]);
    }

    public function addContact(Request $request, string $id): JsonResponse
    {
        $b = S::find($request, 'businesses', $id);
        $v = $request->validate(['channel' => ['required', Rule::in(['phone','email','website-form','social'])], 'value' => 'required|string|max:2048', 'source_id' => 'nullable|integer', 'retrieved_at' => 'nullable|date', 'retention_expires_at' => 'nullable|date|after:retrieved_at', 'correction_state' => ['nullable', Rule::in(['unreviewed','confirmed','corrected','rejected'])]]);
        foreach (['retrieved_at','retention_expires_at'] as $date) if (isset($v[$date])) $v[$date] = CarbonImmutable::parse($v[$date])->utc()->format('Y-m-d H:i:s.u');
        if (isset($v['source_id'])) {
            $source = S::find($request, 'sources', $v['source_id']);
            $linked = DB::table('business_sources')->where('workspace_id', S::workspace($request))->where('business_id', $b->id)->where('source_id', $source->id)->exists();
            if (! $linked || ($source->retention_expires_at && $source->retention_expires_at <= now('UTC')->toDateTimeString())) return response()->json(['error' => ['code' => 'SOURCE_UNAVAILABLE', 'message' => 'Select a current source linked to this business.']], 422);
            $v['retrieved_at'] = $source->retrieved_at;
            $v['retention_expires_at'] = $source->retention_expires_at;
        } elseif (isset($v['retrieved_at']) || isset($v['retention_expires_at'])) {
            return response()->json(['error' => ['code' => 'SOURCE_REQUIRED', 'message' => 'Source dates require a linked source.']], 422);
        }
        $contactId = DB::transaction(function () use ($request, $b, $v) {
            $id = DB::table('contacts')->insertGetId(['workspace_id' => S::workspace($request), 'business_id' => $b->id, 'channel' => $v['channel'], 'value' => trim($v['value']), 'verified' => false, 'verified_at' => null, 'source_id' => $v['source_id'] ?? null, 'retrieved_at' => $v['retrieved_at'] ?? null, 'retention_expires_at' => $v['retention_expires_at'] ?? null, 'correction_state' => $v['correction_state'] ?? 'unreviewed', 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            S::activity($request, $b->id, null, 'system', 'Contact added', ['contact_id' => $id, 'channel' => $v['channel']]);
            return $id;
        });
        return response()->json(['data' => $this->contactItem(S::find($request, 'contacts', $contactId))], 201);
    }

    public function updateContact(Request $request, string $id, string $contactId): JsonResponse
    {
        $b = S::find($request, 'businesses', $id);
        $c = S::find($request, 'contacts', $contactId);
        abort_unless($c->business_id === $b->id, 404);
        abort_if($c->retention_expires_at && $c->retention_expires_at <= now('UTC')->toDateTimeString(), 404);
        $v = $request->validate(['channel' => ['sometimes', Rule::in(['phone','email','website-form','social'])], 'value' => 'sometimes|string|max:2048', 'correction_state' => ['sometimes', Rule::in(['unreviewed','confirmed','corrected','rejected'])]]);
        DB::transaction(function () use ($request, $b, $c, $v) {
            $corrected = (isset($v['value']) && $v['value'] !== $c->value) || (isset($v['channel']) && $v['channel'] !== $c->channel) || ($v['correction_state'] ?? null) === 'corrected';
            DB::table('contacts')->where('id', $c->id)->update([...$v,
                'source_id' => $corrected ? null : $c->source_id,
                'retrieved_at' => $corrected ? now('UTC') : $c->retrieved_at,
                'retention_expires_at' => $corrected ? null : $c->retention_expires_at,
                'correction_state' => $corrected ? 'corrected' : ($v['correction_state'] ?? $c->correction_state),
                'verified' => false, 'verified_at' => null, 'verified_by' => null, 'verification_method' => null, 'verification_note' => null, 'updated_at' => now('UTC')]);
            S::activity($request, $b->id, null, 'system', 'Contact updated', ['contact_id' => $c->id]);
            app(\App\Services\Discovery\LeadQualification::class)->refreshBusiness(S::workspace($request), $b->id);
            app(\App\Services\Discovery\LeadQualification::class)->queueForBusiness(S::workspace($request), $b->id);
        });
        return response()->json(['data' => $this->contactItem(S::find($request, 'contacts', $contactId))]);
    }

    private function validateBusiness(Request $request): array
    {
        return $request->validate(['name' => 'required|string|min:2|max:200', 'industry' => 'required|string|max:120', 'area' => 'required|string|max:120', 'city' => 'required|string|max:120', 'state' => 'sometimes|string|max:120', 'country' => 'sometimes|string|max:120', 'pin' => 'nullable|string|max:12', 'full_address' => 'nullable|string|max:2048', 'website' => 'nullable|url:http,https|max:2048', 'website_condition' => ['sometimes', Rule::in(['needs-review','listed','not-listed','unverified'])], 'owner_id' => 'nullable|integer']);
    }

    private function key(array $v): string { return hash('sha256', mb_strtolower(trim($v['name'])).'|'.mb_strtolower(trim($v['area'])).'|'.mb_strtolower(trim($v['city']))); }

    private function item(object $r): array { return ['id' => (string) $r->id, 'name' => $r->name, 'industry' => $r->industry, 'area' => $r->area, 'city' => $r->city, 'state' => $r->state, 'country' => $r->country, 'pin' => $r->pin, 'full_address' => $r->full_address, 'website' => $r->website, 'website_condition' => $r->website_condition, 'data_state' => $r->data_state, 'owner_id' => S::id($r->owner_id), 'created_at' => S::iso($r->created_at), 'updated_at' => S::iso($r->updated_at)]; }
    private function contactItem(object $r): array { return ['id' => (string) $r->id, 'business_id' => (string) $r->business_id, 'source_id' => S::id($r->source_id), 'source_url' => $r->source_id ? DB::table('sources')->where('id', $r->source_id)->value('source_url') : null, 'source_provider' => $r->source_id ? DB::table('sources')->where('id', $r->source_id)->value('provider') : null, 'channel' => $r->channel, 'value' => $r->value, 'verified' => (bool) $r->verified, 'verified_at' => S::iso($r->verified_at), 'verification_method' => $r->verification_method, 'verification_note' => $r->verification_note, 'retrieved_at' => S::iso($r->retrieved_at), 'retention_expires_at' => S::iso($r->retention_expires_at), 'correction_state' => $r->correction_state]; }
}
