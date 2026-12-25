<?php

namespace App\Http\Controllers;

use App\Support\SalesApi as S;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SuppressionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $v = $request->validate(['page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1|max:100']);
        $page = DB::table('suppression_records')->where('workspace_id', S::workspace($request))->orderByDesc('suppressed_at')->orderByDesc('id')->paginate($v['per_page'] ?? 20);
        return response()->json(S::page($page, fn ($r) => ['id' => (string) $r->id, 'business_id' => S::id($r->business_id), 'channel' => $r->channel, 'normalized_value' => $r->normalized_value, 'reason' => $r->reason, 'suppressed_at' => S::iso($r->suppressed_at)]));
    }

    public function store(Request $request): JsonResponse
    {
        $v = $request->validate(['business_id' => 'nullable|integer', 'channel' => ['required', Rule::in(['email','whatsapp'])], 'value' => 'required|string|max:255', 'reason' => 'required|string|max:120']);
        if (isset($v['business_id'])) S::find($request, 'businesses', $v['business_id']);
        $normalized = mb_strtolower(trim($v['value']));
        $id = DB::table('suppression_records')->insertGetId(['workspace_id' => S::workspace($request), 'business_id' => $v['business_id'] ?? null, 'channel' => $v['channel'], 'normalized_value' => $normalized, 'reason' => $v['reason'], 'suppressed_at' => now('UTC'), 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        $affected = isset($v['business_id']) ? collect([(int) $v['business_id']]) : DB::table('contacts')
            ->where('workspace_id', S::workspace($request))->where('channel', $v['channel'] === 'email' ? 'email' : 'phone')
            ->whereRaw('LOWER(TRIM(value)) = ?', [$normalized])->distinct()->pluck('business_id');
        foreach ($affected as $businessId) {
            app(\App\Services\Discovery\LeadQualification::class)->refreshBusiness(S::workspace($request), (int) $businessId);
            app(\App\Services\Discovery\LeadQualification::class)->queueForBusiness(S::workspace($request), (int) $businessId);
        }
        return response()->json(['data' => ['id' => (string) $id, 'channel' => $v['channel'], 'normalized_value' => $normalized]], 201);
    }
}
