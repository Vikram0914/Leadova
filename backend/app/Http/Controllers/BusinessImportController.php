<?php

namespace App\Http\Controllers;

use App\Services\Discovery\DiscoveryGovernance;
use App\Services\Discovery\Contactability;
use App\Support\SalesApi as S;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BusinessImportController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $v = $request->validate(['provider' => ['required', Rule::in(['operator-licensed'])], 'external_id' => 'required|string|max:255', 'source_url' => 'required|url:http,https|max:2048', 'retrieved_at' => 'required|date', 'retention_expires_at' => 'nullable|date|after:retrieved_at', 'license_reference' => 'required|string|min:5|max:255', 'name' => 'required|string|min:2|max:200', 'industry' => 'required|string|max:120', 'area' => 'required|string|max:120', 'city' => 'required|string|max:120', 'website' => 'nullable|url:http,https|max:2048', 'contacts' => 'sometimes|array|max:20', 'contacts.*.channel' => ['required', Rule::in(['phone','email','website-form'])], 'contacts.*.value' => 'required|string|max:2048']);
        if (! collect($v['contacts'] ?? [])->contains(fn ($contact) => $contact['channel'] === 'phone' && app(Contactability::class)->validPhone($contact['value']))) {
            return response()->json(['error' => ['code' => 'PHONE_REQUIRED', 'message' => 'A valid phone number is required before importing a lead.']], 422);
        }
        $v['retrieved_at'] = CarbonImmutable::parse($v['retrieved_at'])->utc()->format('Y-m-d H:i:s.u');
        if (isset($v['retention_expires_at'])) $v['retention_expires_at'] = CarbonImmutable::parse($v['retention_expires_at'])->utc()->format('Y-m-d H:i:s.u');
        $w = S::workspace($request);
        $fields = ['name', 'industry', 'area', 'city'];
        if (filled($v['website'] ?? null)) $fields[] = 'website';
        foreach ($v['contacts'] ?? [] as $contact) $fields[] = $contact['channel'];
        try { $approval = app(DiscoveryGovernance::class)->operatorApproval($w, $v['provider'], $v['source_url'], $v['license_reference'], array_unique($fields), $v['retrieved_at']); }
        catch (\InvalidArgumentException $e) { return response()->json(['error' => ['code' => 'STORAGE_APPROVAL_REQUIRED', 'message' => $e->getMessage()]], 409); }
        $workspaceRetention = (int) DB::table('workspaces')->where('id', $w)->value('retention_days');
        $expires = CarbonImmutable::parse($v['retrieved_at'])->addDays(min($workspaceRetention, (int) $approval->retention_days));
        if (! isset($v['retention_expires_at']) || CarbonImmutable::parse($v['retention_expires_at'])->greaterThan($expires)) $v['retention_expires_at'] = $expires->format('Y-m-d H:i:s.u');
        if (CarbonImmutable::parse($v['retention_expires_at'])->isPast()) return response()->json(['error' => ['code' => 'SOURCE_EXPIRED', 'message' => 'The imported record is beyond its approved retention period.']], 409);
        $alias = DB::table('business_aliases')->where('workspace_id', $w)->where('provider_key', $v['provider'])->where('external_id', $v['external_id'])->first();
        if ($alias) return response()->json(['data' => ['status' => 'existing', 'business_id' => (string) $alias->business_id]]);
        $normalized = fn ($s) => mb_strtolower(trim(preg_replace('/\s+/', ' ', $s)));
        $key = hash('sha256', $normalized($v['name']).'|'.$normalized($v['area']).'|'.$normalized($v['city']));
        $existing = DB::table('businesses')->where('workspace_id', $w)->where('canonical_key', $key)->first();
        $possible = DB::table('businesses')->where('workspace_id', $w)->where('city', $v['city'])->where('name', 'like', '%'.$v['name'].'%')->first();
        return DB::transaction(function () use ($request, $v, $w, $key, $existing, $possible) {
            $sourceId = DB::table('sources')->insertGetId(['workspace_id' => $w, 'provider' => $v['provider'], 'source_url' => $v['source_url'] ?? null, 'external_reference' => $v['external_id'], 'retrieved_at' => $v['retrieved_at'], 'retention_expires_at' => $v['retention_expires_at'] ?? null, 'license_reference' => $v['license_reference'] ?? null, 'created_at' => now('UTC')]);
            $id = DB::table('businesses')->insertGetId(['workspace_id' => $w, 'name' => $v['name'], 'industry' => $v['industry'], 'area' => $v['area'], 'city' => $v['city'], 'website' => $v['website'] ?? null, 'canonical_key' => ($existing || $possible) ? null : $key, 'last_discovered_at' => $v['retrieved_at'], 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            DB::table('business_aliases')->insert(['workspace_id' => $w, 'business_id' => $id, 'provider_key' => $v['provider'], 'external_id' => $v['external_id'], 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            DB::table('business_sources')->insert(['workspace_id' => $w, 'business_id' => $id, 'source_id' => $sourceId]);
            foreach (['name','industry','area','city','website'] as $field) if (isset($v[$field])) DB::table('business_field_observations')->insert(['workspace_id' => $w, 'business_id' => $id, 'source_id' => $sourceId, 'field_name' => $field, 'field_value' => $v[$field], 'retrieved_at' => $v['retrieved_at'], 'retention_expires_at' => $v['retention_expires_at'] ?? null, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            foreach ($v['contacts'] ?? [] as $c) DB::table('contacts')->insert(['workspace_id' => $w, 'business_id' => $id, 'source_id' => $sourceId, 'channel' => $c['channel'], 'value' => $c['value'], 'retrieved_at' => $v['retrieved_at'], 'retention_expires_at' => $v['retention_expires_at'] ?? null, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            $match = $existing ?? $possible;
            if ($match) DB::table('business_merge_reviews')->insert(['workspace_id' => $w, 'candidate_business_id' => $id, 'existing_business_id' => $match->id, 'status' => 'pending', 'match_evidence' => json_encode(['name' => $v['name'], 'area' => $v['area'], 'city' => $v['city']]), 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            S::activity($request, $id, null, 'system', $match ? 'Business imported for duplicate review' : 'Business imported', ['source_id' => $sourceId]);
            return response()->json(['data' => ['status' => $match ? 'review_required' : 'created', 'business_id' => (string) $id, 'possible_match_id' => $match ? (string) $match->id : null]], 201);
        });
    }

    public function reviews(Request $request): JsonResponse
    {
        $v = $request->validate(['page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1|max:100']);
        $page = DB::table('business_merge_reviews')->where('workspace_id', S::workspace($request))->where('status', 'pending')->orderBy('created_at')->orderBy('id')->paginate($v['per_page'] ?? 20);
        return response()->json(S::page($page, fn ($r) => ['id' => (string) $r->id, 'candidate_business_id' => (string) $r->candidate_business_id, 'existing_business_id' => (string) $r->existing_business_id, 'match_evidence' => json_decode($r->match_evidence, true), 'status' => $r->status]));
    }

    public function decide(Request $request, string $id): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        $r = S::find($request, 'business_merge_reviews', $id);
        $v = $request->validate(['decision' => ['required', Rule::in(['separate','merged'])]]);
        if ($r->status !== 'pending') return response()->json(['error' => ['code' => 'CONFLICT', 'message' => 'This review is already resolved.']], 409);
        DB::transaction(function () use ($request, $r, $v) {
            if ($v['decision'] === 'merged') {
                $w = S::workspace($request);
                $hasSales = DB::table('opportunities')->where('workspace_id', $w)->where('business_id', $r->candidate_business_id)->exists()
                    || DB::table('follow_ups')->where('workspace_id', $w)->where('business_id', $r->candidate_business_id)->exists();
                if ($hasSales) abort(409, 'Candidate has sales records and needs manual resolution.');
                foreach (DB::table('business_sources')->where('workspace_id', $w)->where('business_id', $r->candidate_business_id)->pluck('source_id') as $sourceId) {
                    DB::table('business_sources')->insertOrIgnore(['workspace_id' => $w, 'business_id' => $r->existing_business_id, 'source_id' => $sourceId]);
                }
                DB::table('contacts')->where('workspace_id', $w)->where('business_id', $r->candidate_business_id)->update(['business_id' => $r->existing_business_id]);
                DB::table('business_field_observations')->where('workspace_id', $w)->where('business_id', $r->candidate_business_id)->update(['business_id' => $r->existing_business_id]);
                DB::table('business_aliases')->where('workspace_id', S::workspace($request))->where('business_id', $r->candidate_business_id)->update(['business_id' => $r->existing_business_id]);
                // Keep the candidate as an immutable import trail, hidden from the directory.
            }
            DB::table('business_merge_reviews')->where('id', $r->id)->update(['status' => $v['decision'], 'reviewed_by' => $request->user()->id, 'reviewed_at' => now('UTC'), 'updated_at' => now('UTC')]);
            S::activity($request, $r->candidate_business_id, null, 'system', 'Duplicate review marked '.$v['decision'], ['existing_business_id' => $r->existing_business_id]);
        });
        return response()->json(['data' => ['id' => (string) $r->id, 'status' => $v['decision']]]);
    }
}
