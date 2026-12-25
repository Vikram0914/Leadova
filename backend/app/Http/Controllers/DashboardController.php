<?php

namespace App\Http\Controllers;

use App\Support\SalesApi as S;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $w = S::workspace($request);
        $tz = DB::table('workspaces')->where('id', $w)->value('timezone') ?: 'Asia/Kolkata';
        $today = CarbonImmutable::now($tz)->startOfDay();
        $todayUtc = $today->utc();
        $tomorrowUtc = $today->addDay()->utc();
        $nowUtc = CarbonImmutable::now('UTC');
        $businesses = DB::table('businesses')->where('workspace_id', $w)->whereNotIn('id', DB::table('business_merge_reviews')->select('candidate_business_id')->where('workspace_id', $w)->whereIn('status', ['pending','merged']));
        $opportunities = DB::table('opportunities')->where('workspace_id', $w);
        $followUps = DB::table('follow_ups')->where('workspace_id', $w)->whereNull('completed_at');
        $allFollowUps = DB::table('follow_ups')->where('workspace_id', $w);
        $runs = DB::table('discovery_runs')->where('workspace_id', $w);
        $trend = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = $today->subDays($i);
            $from = $day->utc(); $to = $day->addDay()->utc();
            $aggregate = (clone $runs)->where('created_at', '>=', $from)->where('created_at', '<', $to)->selectRaw('COUNT(*) as runs, COALESCE(SUM(result_count),0) as results')->first();
            $trend[] = ['date' => $day->toDateString(), 'label' => $day->format('j M'), 'runs' => (int) $aggregate->runs, 'results' => (int) $aggregate->results];
        }
        $counts = fn ($query, $field) => $query->select($field.' as name')->selectRaw('COUNT(*) as value')->groupBy($field)->orderByDesc('value')->orderBy('name')->get()->map(fn ($r) => ['name' => $r->name, 'value' => (int) $r->value]);
        $recent = (clone $businesses)->orderByDesc('updated_at')->orderByDesc('id')->limit(5)->get(['id','name','industry','area','updated_at'])->map(fn ($b) => ['id' => (string) $b->id, 'name' => $b->name, 'industry' => $b->industry, 'area' => $b->area, 'updatedAt' => S::iso($b->updated_at), 'opportunityCount' => DB::table('opportunities')->where('business_id', $b->id)->count()]);
        $upcoming = DB::table('follow_ups as f')->join('businesses as b','b.id','=','f.business_id')->join('users as u','u.id','=','f.owner_id')->where('f.workspace_id', $w)->whereNull('f.completed_at')->orderBy('f.due_at')->orderBy('f.id')->limit(10)->get(['f.id','f.business_id','b.name as business_name','f.title','f.due_at','u.name as owner_name'])->map(fn ($f) => ['id' => (string) $f->id, 'businessId' => (string) $f->business_id, 'businessName' => $f->business_name, 'title' => $f->title, 'dueAt' => S::iso($f->due_at), 'ownerName' => $f->owner_name, 'timing' => $f->due_at < $nowUtc->toDateTimeString() ? 'overdue' : ($f->due_at < $tomorrowUtc->toDateTimeString() ? 'today' : 'upcoming')]);
        return response()->json(['data' => [
            'asOf' => $today->toDateString(), 'timezone' => $tz,
            'windows' => ['discovery_days' => 7, 'discovery_from' => $today->subDays(6)->utc()->toIso8601String(), 'discovery_to_exclusive' => $tomorrowUtc->toIso8601String()],
            'kpis' => ['businesses' => (clone $businesses)->count(), 'opportunities' => (clone $opportunities)->count(), 'qualified' => DB::table('lead_reviews')->where('workspace_id', $w)->where('status', 'qualified')->distinct()->count('business_id'), 'openFollowUps' => (clone $followUps)->count(), 'overdueFollowUps' => (clone $followUps)->where('due_at','<',$nowUtc)->count(), 'discoveryResults' => (clone $runs)->sum('result_count')],
            'crmSummary' => ['open' => (clone $opportunities)->whereNotIn('status', ['converted','lost'])->count(), 'averageOpenScore' => (clone $opportunities)->whereNotIn('status', ['converted','lost'])->whereNotNull('analyzed_at')->avg('score'), 'converted' => (clone $opportunities)->where('status', 'converted')->count(), 'lost' => (clone $opportunities)->where('status', 'lost')->count()],
            'followUpProgress' => ['total' => (clone $allFollowUps)->count(), 'completed' => (clone $allFollowUps)->whereNotNull('completed_at')->count()],
            'discoveryTrend' => $trend,
            'serviceMix' => $counts(clone $opportunities, 'service'),
            'pipeline' => $counts(clone $opportunities, 'status'),
            'industries' => $counts(clone $businesses, 'industry'),
            'locations' => $counts(clone $businesses, 'area'),
            'recentBusinesses' => $recent, 'upcomingFollowUps' => $upcoming,
        ]]);
    }
}
