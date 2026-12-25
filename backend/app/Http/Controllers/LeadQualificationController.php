<?php

namespace App\Http\Controllers;

use App\Services\Discovery\LeadQualification;
use App\Services\Discovery\Contactability;
use App\Services\Discovery\DiscoveryGovernance;
use App\Services\Discovery\WebsiteContactFinder;
use App\Services\Intelligence\SafeWebsiteFetcher;
use App\Services\Intelligence\WebsiteFetchException;
use App\Support\SalesApi as S;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

final class LeadQualificationController extends Controller
{
    public function scanContacts(Request $request, string $id, WebsiteContactFinder $finder, SafeWebsiteFetcher $fetcher): JsonResponse
    {
        $business = S::find($request, 'businesses', $id);
        if (! $business->website) return response()->json(['error' => ['code' => 'NO_WEBSITE', 'message' => 'Add a public business website first.']], 409);
        $host = strtolower((string) parse_url($business->website, PHP_URL_HOST));
        if (! Cache::add('contact-scan:'.hash('sha256', $host), true, now()->addSeconds(30))) return response()->json(['error' => ['code' => 'RATE_LIMITED', 'message' => 'Wait 30 seconds before checking this website again.']], 429);
        try { $items = $finder->find($business->website, $fetcher); }
        catch (WebsiteFetchException $e) { return response()->json(['error' => ['code' => $e->reason, 'message' => $e->getMessage()]], 422); }
        $approvals = [];
        try {
            foreach ($items as $item) {
                app(DiscoveryGovernance::class)->assertStorable('business-website', $item['channel'], $item['source_url'], 'Public business website; robots checked');
                $approvals[$item['source_url']] = app(DiscoveryGovernance::class)->operatorApproval(S::workspace($request), 'business-website', $item['source_url'], 'Public business website; robots checked', [$item['channel']], now('UTC')->toDateTimeString());
            }
        } catch (\InvalidArgumentException $e) { return response()->json(['error' => ['code' => 'STORAGE_APPROVAL_REQUIRED', 'message' => $e->getMessage()]], 409); }
        $created = DB::transaction(function () use ($request, $business, $items, $approvals) {
            $created = 0;
            $retentionDays = (int) DB::table('workspaces')->where('id', S::workspace($request))->value('retention_days');
            foreach ($items as $item) {
                $expires = now('UTC')->addDays(min($retentionDays, (int) $approvals[$item['source_url']]->retention_days));
                if (DB::table('contacts')->where('workspace_id', S::workspace($request))->where('business_id', $business->id)->where('channel', $item['channel'])->where('value', $item['value'])->exists()) continue;
                $sourceId = DB::table('sources')->insertGetId([
                    'workspace_id' => S::workspace($request), 'provider' => 'business-website',
                    'source_url' => $item['source_url'], 'retrieved_at' => now('UTC'), 'retention_expires_at' => $expires, 'license_reference' => 'Public business website; robots checked', 'created_at' => now('UTC'),
                ]);
                DB::table('business_sources')->insertOrIgnore(['workspace_id' => S::workspace($request), 'business_id' => $business->id, 'source_id' => $sourceId]);
                DB::table('contacts')->insert([
                    'workspace_id' => S::workspace($request), 'business_id' => $business->id, 'source_id' => $sourceId,
                    'channel' => $item['channel'], 'value' => $item['value'], 'verified' => false,
                    'retrieved_at' => now('UTC'), 'retention_expires_at' => $expires, 'correction_state' => 'unreviewed',
                    'created_at' => now('UTC'), 'updated_at' => now('UTC'),
                ]);
                $created++;
            }
            S::activity($request, $business->id, null, 'system', 'Public website contacts checked', ['found' => count($items), 'created' => $created]);
            return $created;
        });
        return response()->json(['data' => ['found' => count($items), 'created' => $created, 'message' => 'Website contacts require staff verification before qualification.']]);
    }

    public function verifyContact(Request $request, string $id, string $contactId): JsonResponse
    {
        $business = S::find($request, 'businesses', $id);
        $contact = DB::table('contacts')->where('workspace_id', S::workspace($request))->where('business_id', $business->id)->where('id', $contactId)
            ->where(fn ($q) => $q->whereNull('retention_expires_at')->orWhere('retention_expires_at', '>', now('UTC')))->first();
        abort_unless($contact, 404);
        $v = $request->validate([
            'decision' => ['required', Rule::in(['verified','rejected','bounced'])],
            'method' => ['required', Rule::in(['website','phone-call','email-response','delivery-report'])],
            'note' => 'required|string|min:10|max:2000',
        ]);
        if ($v['decision'] === 'bounced' && ($contact->channel !== 'email' || $v['method'] !== 'delivery-report')) return response()->json(['error' => ['code' => 'METHOD_MISMATCH', 'message' => 'A bounce must be an observed email delivery report.']], 422);
        if ($v['decision'] === 'verified' && $v['method'] === 'delivery-report') return response()->json(['error' => ['code' => 'METHOD_MISMATCH', 'message' => 'A delivery report cannot verify a contact.']], 422);
        if ($v['decision'] === 'verified' && $contact->channel === 'phone' && ! app(Contactability::class)->validPhone($contact->value)) return response()->json(['error' => ['code' => 'INVALID_PHONE', 'message' => 'This phone number is not valid for its numbering region. Correct it before verification.']], 422);
        if ($v['decision'] === 'verified' && $contact->channel === 'email' && ! filter_var($contact->value, FILTER_VALIDATE_EMAIL)) return response()->json(['error' => ['code' => 'INVALID_EMAIL', 'message' => 'Correct the email address before verification.']], 422);
        if ($v['decision'] === 'verified' && $contact->channel === 'email' && $v['method'] !== 'email-response') {
            $latest = DB::table('contact_verification_events')->where('workspace_id', S::workspace($request))->where('contact_id', $contact->id)->orderByDesc('id')->value('decision');
            if ($latest === 'bounced') return response()->json(['error' => ['code' => 'BOUNCED_EMAIL', 'message' => 'A bounced email requires a new confirmed reply or a corrected address.']], 409);
        }
        if ($v['decision'] === 'verified' && $v['method'] === 'website') {
            $source = $contact->source_id ? DB::table('sources')->where('workspace_id', S::workspace($request))->where('id', $contact->source_id)->first() : null;
            if (! $source || $source->provider !== 'business-website'
                || ! $business->website || strtolower((string) parse_url($source->source_url, PHP_URL_HOST)) !== strtolower((string) parse_url($business->website, PHP_URL_HOST))) {
                return response()->json(['error' => ['code' => 'SOURCE_REQUIRED', 'message' => 'This contact needs a recorded source on the business website for website verification.']], 422);
            }
        }
        if ($v['decision'] === 'verified' && (($v['method'] === 'phone-call' && $contact->channel !== 'phone') || ($v['method'] === 'email-response' && $contact->channel !== 'email'))) {
            return response()->json(['error' => ['code' => 'METHOD_MISMATCH', 'message' => 'Choose a verification method that matches the contact channel.']], 422);
        }
        DB::transaction(function () use ($request, $business, $contact, $v) {
            $verified = $v['decision'] === 'verified';
            DB::table('contacts')->where('id', $contact->id)->update([
                'verified' => $verified, 'verified_at' => $verified ? now('UTC') : null,
                'verified_by' => $request->user()->id, 'verification_method' => $v['method'],
                'verification_note' => $v['note'], 'correction_state' => $verified ? 'confirmed' : 'rejected',
                'updated_at' => now('UTC'),
            ]);
            DB::table('contact_verification_events')->insert([
                'workspace_id' => S::workspace($request), 'business_id' => $business->id, 'contact_id' => $contact->id,
                'actor_user_id' => $request->user()->id, 'decision' => $v['decision'], 'method' => $v['method'],
                'note' => $v['note'], 'created_at' => now('UTC'),
            ]);
            S::activity($request, $business->id, null, 'system', 'Contact '.$v['decision'], ['contact_id' => $contact->id, 'method' => $v['method']]);
            app(LeadQualification::class)->refreshBusiness(S::workspace($request), $business->id);
            app(LeadQualification::class)->queueForBusiness(S::workspace($request), $business->id);
        });
        return response()->json(['data' => ['id' => (string) $contact->id, 'verified' => $v['decision'] === 'verified', 'contactability' => app(Contactability::class)->score(S::workspace($request), $business->id)]]);
    }

    public function assess(Request $request, string $id, LeadQualification $rules): JsonResponse
    {
        $opportunity = S::find($request, 'opportunities', $id);
        $assessment = $rules->assess(S::workspace($request), $opportunity);
        DB::transaction(function () use ($request, $opportunity, $assessment) {
            $existing = DB::table('lead_reviews')->where('workspace_id', S::workspace($request))->where('opportunity_id', $opportunity->id)->lockForUpdate()->first();
            $values = [
                'status' => $assessment['eligible'] ? 'pending' : 'blocked',
                'contact_id' => $assessment['contact_id'], 'finding_id' => $assessment['finding_id'],
                'criteria' => json_encode($assessment['criteria']), 'rule_version' => $assessment['rule_version'],
                'reviewed_by' => null, 'reviewed_at' => null, 'review_note' => null, 'updated_at' => now('UTC'),
            ];
            if ($existing && $existing->status === 'qualified') return;
            if ($existing) DB::table('lead_reviews')->where('id', $existing->id)->update($values);
            else DB::table('lead_reviews')->insert($values + [
                'workspace_id' => S::workspace($request), 'business_id' => $opportunity->business_id,
                'opportunity_id' => $opportunity->id, 'created_at' => now('UTC'),
            ]);
            S::activity($request, $opportunity->business_id, $opportunity->id, 'system', 'Lead qualification assessed', ['eligible' => $assessment['eligible'], 'rule_version' => $assessment['rule_version']]);
        });
        return response()->json(['data' => $assessment]);
    }

    public function index(Request $request): JsonResponse
    {
        $v = $request->validate(['status' => ['nullable', Rule::in(['pending','blocked','qualified','rejected'])], 'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1|max:100']);
        $q = DB::table('lead_reviews as r')->join('businesses as b', 'b.id', '=', 'r.business_id')
            ->join('opportunities as o', 'o.id', '=', 'r.opportunity_id')
            ->where('r.workspace_id', S::workspace($request))->select('r.*', 'b.name as business_name', 'b.area', 'o.service', 'o.score');
        if (isset($v['status'])) $q->where('r.status', $v['status']);
        return response()->json(S::page($q->orderByDesc('r.updated_at')->orderByDesc('r.id')->paginate($v['per_page'] ?? 20), fn ($r) => [
            'id' => (string) $r->id, 'business_id' => (string) $r->business_id, 'business_name' => $r->business_name,
            'opportunity_id' => (string) $r->opportunity_id, 'service' => $r->service, 'area' => $r->area,
            'score' => $r->score, 'contactability' => app(Contactability::class)->score(S::workspace($request), $r->business_id), 'status' => $r->status, 'criteria' => json_decode($r->criteria, true),
            'contact_id' => S::id($r->contact_id), 'finding_id' => S::id($r->finding_id),
            'review_note' => $r->review_note, 'updated_at' => S::iso($r->updated_at),
        ]));
    }

    public function review(Request $request, string $id, LeadQualification $rules): JsonResponse
    {
        $v = $request->validate(['decision' => ['required', Rule::in(['qualified','rejected'])], 'note' => 'required|string|min:10|max:2000']);
        $review = S::find($request, 'lead_reviews', $id);
        if ($review->status !== 'pending') return response()->json(['error' => ['code' => 'CONFLICT', 'message' => 'Only pending leads can be reviewed.']], 409);
        $opportunity = S::find($request, 'opportunities', $review->opportunity_id);
        $assessment = $rules->assess(S::workspace($request), $opportunity);
        if ($v['decision'] === 'qualified' && ! $assessment['eligible']) return response()->json(['error' => ['code' => 'NOT_ELIGIBLE', 'message' => 'The qualification criteria are no longer met. Reassess the lead.']], 409);
        DB::transaction(function () use ($request, $review, $opportunity, $assessment, $v, $rules) {
            $updated = DB::table('lead_reviews')->where('id', $review->id)->where('status', 'pending')->update([
                'status' => $v['decision'], 'contact_id' => $assessment['contact_id'], 'finding_id' => $assessment['finding_id'],
                'criteria' => json_encode($assessment['criteria']), 'reviewed_by' => $request->user()->id,
                'review_note' => $v['note'], 'reviewed_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
            abort_unless($updated === 1, 409, 'This lead was reviewed by another user.');
            if ($v['decision'] === 'qualified' && $opportunity->status === 'new') {
                DB::table('opportunities')->where('id', $opportunity->id)->update(['status' => 'qualified', 'updated_at' => now('UTC')]);
            }
            $rules->syncRunCounts(S::workspace($request), $opportunity->business_id);
            S::activity($request, $opportunity->business_id, $opportunity->id, 'system', 'Lead '.$v['decision'], ['review_id' => $review->id, 'rule_version' => $assessment['rule_version'], 'note' => $v['note']]);
        });
        return response()->json(['data' => ['id' => (string) $review->id, 'status' => $v['decision']]]);
    }

    public function funnel(Request $request): JsonResponse
    {
        $v = $request->validate(['days' => 'nullable|integer|min:1|max:365']);
        $since = now('UTC')->subDays((int) ($v['days'] ?? 30));
        $workspace = S::workspace($request);
        $sources = DB::table('sources')->where('workspace_id', $workspace)->where('retrieved_at', '>=', $since)
            ->whereIn('provider', ['geoapify','overture'])->distinct()->pluck('provider');
        $rows = [];
        $categoryRows = [];
        foreach ($sources as $provider) {
            $ids = DB::table('business_sources as bs')->join('sources as s', 's.id', '=', 'bs.source_id')
                ->where('bs.workspace_id', $workspace)->where('s.provider', $provider)->where('s.retrieved_at', '>=', $since)
                ->distinct()->pluck('bs.business_id');
            $unique = DB::table('businesses')->where('workspace_id', $workspace)->whereIn('id', $ids)
                ->whereNotIn('id', DB::table('business_merge_reviews')->where('workspace_id', $workspace)->whereIn('status', ['pending','merged'])->select('candidate_business_id'))->pluck('id');
            $contactable = $unique->filter(fn ($id) => count(app(Contactability::class)->verifiedContacts($workspace, $id, 'phone')) > 0)->values();
            $evidence = DB::table('opportunities as o')->join('opportunity_findings as of', 'of.opportunity_id', '=', 'o.id')
                ->join('evidence as e', 'e.finding_id', '=', 'of.finding_id')
                ->where('o.workspace_id', $workspace)->whereIn('o.business_id', $unique)
                ->where('o.score', '>', 0)->whereNotNull('o.analyzed_at')->where('e.fresh_until', '>', now('UTC'))
                ->distinct()->pluck('o.business_id');
            $qualified = DB::table('lead_reviews')->where('workspace_id', $workspace)->whereIn('business_id', $unique)->where('status', 'qualified')->distinct()->pluck('business_id');
            $contacted = DB::table('opportunities')->where('workspace_id', $workspace)->whereIn('business_id', $qualified)->whereIn('status', ['contacted','interested','negotiation','converted'])->distinct()->pluck('business_id');
            $interested = DB::table('opportunities')->where('workspace_id', $workspace)->whereIn('business_id', $qualified)->whereIn('status', ['interested','negotiation','converted'])->distinct()->pluck('business_id');
            $replied = DB::table('activities')->where('workspace_id', $workspace)->whereIn('business_id', $unique)->where('metadata->outcome', 'replied')->distinct()->pluck('business_id');
            $booked = DB::table('activities')->where('workspace_id', $workspace)->whereIn('business_id', $unique)->where('metadata->outcome', 'booked-call')->distinct()->pluck('business_id');
            $rows[] = [
                'provider' => $provider, 'discovered' => $ids->count(), 'unique' => $unique->count(),
                'contactable' => $contactable->count(), 'evidence_backed' => $evidence->count(),
                'qualified' => $qualified->count(),
                'contacted' => $contacted->count(), 'interested' => $interested->count(), 'replied' => $replied->count(), 'booked_calls' => $booked->count(),
            ];
            $groups = DB::table('businesses')->where('workspace_id', $workspace)->whereIn('id', $ids)->get(['id','industry'])->groupBy('industry');
            foreach ($groups as $category => $businesses) {
                $groupIds = $businesses->pluck('id');
                $categoryRows[] = [
                    'provider' => $provider, 'category' => $category,
                    'discovered' => $groupIds->count(), 'unique' => $groupIds->intersect($unique)->count(),
                    'contactable' => $groupIds->intersect($contactable)->count(),
                    'evidence_backed' => $groupIds->intersect($evidence)->count(),
                    'qualified' => $groupIds->intersect($qualified)->count(),
                    'contacted' => $groupIds->intersect($contacted)->count(),
                    'interested' => $groupIds->intersect($interested)->count(),
                    'replied' => $groupIds->intersect($replied)->count(), 'booked_calls' => $groupIds->intersect($booked)->count(),
                ];
            }
        }
        return response()->json(['data' => ['window_days' => (int) ($v['days'] ?? 30), 'as_of' => now('UTC')->toIso8601String(), 'by_source' => $rows, 'by_category' => $categoryRows]]);
    }
}
