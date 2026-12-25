<?php

namespace App\Http\Controllers;

use App\Support\SalesApi as S;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class IntentSignalController extends Controller
{
    public function index(Request $request, string $id): JsonResponse
    {
        $business = S::find($request, 'businesses', $id);
        $rows = DB::table('business_intent_signals')->where('workspace_id', S::workspace($request))
            ->where('business_id', $business->id)->orderByDesc('observed_on')->orderByDesc('id')->limit(50)->get();
        return response()->json(['data' => $rows->map(fn ($r) => $this->item($r))]);
    }

    public function store(Request $request, string $id): JsonResponse
    {
        $business = S::find($request, 'businesses', $id);
        $v = $request->validate([
            'signal_type' => ['required', Rule::in(['hiring-marketing','new-outlet','new-registration'])],
            'source_url' => 'required|url:http,https|max:2048',
            'source_name' => 'required|string|min:2|max:160',
            'license_reference' => 'required|string|min:3|max:255',
            'observed_on' => 'required|date|before_or_equal:today',
            'evidence_note' => 'required|string|min:20|max:2000',
            'confidence' => ['required', Rule::in(['low','medium','high'])],
        ]);
        $signalId = DB::transaction(function () use ($request, $business, $v) {
            $signalId = DB::table('business_intent_signals')->insertGetId($v + [
                'workspace_id' => S::workspace($request), 'business_id' => $business->id,
                'created_by' => $request->user()->id, 'created_at' => now('UTC'),
            ]);
            S::activity($request, $business->id, null, 'system', 'Intent signal recorded', ['signal_id' => $signalId, 'signal_type' => $v['signal_type']]);
            return $signalId;
        });
        return response()->json(['data' => $this->item(DB::table('business_intent_signals')->find($signalId))], 201);
    }

    private function item(object $r): array
    {
        return ['id' => (string) $r->id, 'business_id' => (string) $r->business_id, 'signal_type' => $r->signal_type,
            'source_url' => $r->source_url, 'source_name' => $r->source_name, 'license_reference' => $r->license_reference,
            'observed_on' => $r->observed_on, 'evidence_note' => $r->evidence_note, 'confidence' => $r->confidence,
            'created_by' => (string) $r->created_by, 'created_at' => S::iso($r->created_at)];
    }
}
