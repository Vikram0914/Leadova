<?php

namespace App\Http\Controllers;

use App\Services\Discovery\DiscoveryGovernance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Support\AdminAudit;
use Carbon\CarbonImmutable;

final class DiscoveryGovernanceController extends Controller
{
    public function show(DiscoveryGovernance $governance): JsonResponse
    {
        return response()->json(['data' => $governance->aiReady()]);
    }

    public function start(): JsonResponse
    {
        return response()->json(['error' => ['code' => 'AI_DISCOVERY_NOT_READY', 'message' => 'AI discovery remains disabled until isolated browser execution and enforced cost limits pass their gates.']], 409);
    }

    public function approveSource(Request $request): JsonResponse
    {
        $v = $request->validate([
            'provider_key' => ['required', Rule::in(['geoapify','overture','business-website','operator-licensed','twilio','builtwith','hunter'])],
            'source_host' => 'required|string|regex:/^[a-z0-9.-]+\.[a-z]{2,}$/|max:253',
            'license_reference' => 'required|string|min:5|max:255',
            'terms_url' => 'required|url:http,https|max:2048',
            'allowed_fields' => 'required|array|min:1',
            'allowed_fields.*' => ['required', Rule::in(['name','industry','area','city','state','country','pin','full_address','website','phone','email','website-form','social','line_type','technology'])],
            'retention_days' => 'required|integer|min:1|max:3650',
            'review_note' => 'required|string|min:20|max:2000',
            'expires_at' => 'required|date|after:now',
        ]);
        if (array_diff($v['allowed_fields'], $governance->allowedFieldsFor($v['provider_key']))) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'allowed_fields' => 'One or more fields are not supported for this provider.',
            ]);
        }
        $v['expires_at'] = CarbonImmutable::parse($v['expires_at'])->utc()->format('Y-m-d H:i:s.u');
        $host = strtolower($v['source_host']);
        $id = DB::transaction(function () use ($request, $v, $host) {
            $key = ['workspace_id' => $request->user()->workspace_id, 'provider_key' => $v['provider_key'], 'source_host' => $host, 'license_reference' => $v['license_reference']];
            DB::table('source_storage_approvals')->updateOrInsert($key, [
                'allowed_fields' => json_encode(array_values(array_unique($v['allowed_fields']))),
                'terms_url' => $v['terms_url'],
                'retention_days' => $v['retention_days'], 'review_note' => $v['review_note'],
                'approved_by' => $request->user()->id, 'approved_at' => now('UTC'), 'expires_at' => $v['expires_at'],
            ]);
            $id = DB::table('source_storage_approvals')->where($key)->value('id');
            AdminAudit::record($request, 'source.storage_approved', 'source_storage_approval', $id, ['provider' => $v['provider_key'], 'host' => $host, 'terms_url' => $v['terms_url'], 'fields' => $v['allowed_fields'], 'retention_days' => $v['retention_days']]);
            return $id;
        });
        return response()->json(['data' => ['id' => (string) $id, 'source_host' => $host]], 201);
    }
}
