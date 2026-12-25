<?php

namespace App\Http\Controllers;

use App\Jobs\RunBrowserInspection;
use App\Services\Discovery\OfflineBrowserRunner;
use App\Services\Discovery\CostReservations;
use App\Services\Discovery\DiscoveryProviderException;
use App\Support\SalesApi as S;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class BrowserInspectionController extends Controller
{
    public function store(Request $request, string $id, OfflineBrowserRunner $runner): JsonResponse
    {
        $business = S::find($request, 'businesses', $id);
        $v = $request->validate(['page_limit' => 'required|integer|min:1|max:4']);
        if (! $business->website) return response()->json(['error' => ['code' => 'NO_WEBSITE', 'message' => 'Add a public business website first.']], 409);
        if (! $runner->configured()) return response()->json(['error' => ['code' => 'BROWSER_UNAVAILABLE', 'message' => 'The isolated browser image and seccomp profile are not configured.']], 409);
        try {
            $inspectionId = DB::transaction(function () use ($request, $business, $v) {
                $workspace = S::workspace($request);
                DB::table('workspaces')->where('id', $workspace)->lockForUpdate()->first();
                if (DB::table('browser_inspections')->where('workspace_id', $workspace)->where('business_id', $business->id)->whereIn('status', ['queued', 'running'])->exists()) {
                    throw new DiscoveryProviderException('INSPECTION_IN_PROGRESS', 'This business already has a browser inspection in progress.', false);
                }
                $id = DB::table('browser_inspections')->insertGetId([
                    'workspace_id' => $workspace, 'business_id' => $business->id, 'requested_by' => $request->user()->id,
                    'status' => 'queued', 'page_limit' => $v['page_limit'], 'created_at' => now('UTC'),
                ]);
                $caps = config('services.discovery_cost');
                app(CostReservations::class)->reserve($workspace, 'browser', 'inspection', $id, $business->id, $v['page_limit'], 0,
                    $caps['browser_pages_per_day'], $caps['browser_pages_per_month'], $caps['browser_pages_per_business_month']);
                return $id;
            });
        } catch (DiscoveryProviderException $e) {
            return response()->json(['error' => ['code' => $e->reason, 'message' => $e->getMessage()]], 409);
        }
        RunBrowserInspection::dispatch($inspectionId)->afterCommit();
        return response()->json(['data' => ['id' => (string) $inspectionId, 'status' => 'queued']], 202);
    }

    public function index(Request $request, string $id): JsonResponse
    {
        $business = S::find($request, 'businesses', $id);
        $v = $request->validate(['page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1|max:50']);
        $page = DB::table('browser_inspections')->where('workspace_id', S::workspace($request))->where('business_id', $business->id)->orderByDesc('id')->paginate($v['per_page'] ?? 10);
        return response()->json(S::page($page, fn ($r) => $this->item($r)));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $inspection = S::find($request, 'browser_inspections', $id);
        $pages = DB::table('browser_page_observations')->where('inspection_id', $inspection->id)->orderBy('id')->get();
        return response()->json(['data' => [...$this->item($inspection), 'pages' => $pages->map(fn ($p) => [
            'url' => $p->url, 'title' => $p->title, 'description' => $p->description,
            'headings' => json_decode($p->headings, true), 'visible_text' => $p->visible_text,
            'links' => json_decode($p->links, true), 'contact_forms' => $p->contact_forms,
            'viewport' => $p->viewport, 'retrieved_at' => S::iso($p->retrieved_at),
        ])]]);
    }

    private function item(object $r): array
    {
        return ['id' => (string) $r->id, 'business_id' => (string) $r->business_id, 'status' => $r->status,
            'page_limit' => $r->page_limit, 'pages_inspected' => $r->pages_inspected,
            'blocked_requests' => $r->blocked_requests, 'error_code' => $r->error_code,
            'error_message' => $r->error_message, 'created_at' => S::iso($r->created_at),
            'started_at' => S::iso($r->started_at), 'completed_at' => S::iso($r->completed_at)];
    }
}
