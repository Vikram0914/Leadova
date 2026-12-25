<?php

namespace App\Http\Controllers;

use App\Support\AdminAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WorkspaceController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->item($request)]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:160'],
            'timezone' => ['sometimes', 'required', 'timezone'],
            'daily_digest' => ['sometimes', 'boolean'],
            'overdue_alerts' => ['sometimes', 'boolean'],
            'require_outreach_approval' => ['sometimes', 'boolean'],
            'session_minutes' => ['sometimes', 'integer', 'min:5', 'max:1440'],
            'retention_days' => ['sometimes', 'integer', 'min:1', 'max:3650'],
            'monthly_budget' => ['sometimes', 'numeric', 'min:0', 'max:9999999999'],
        ]);

        DB::transaction(function () use ($request, $data): void {
            DB::table('workspaces')->where('id', $request->user()->workspace_id)->update($data + ['updated_at' => now('UTC')]);
            AdminAudit::record($request, 'workspace.updated', 'workspace', $request->user()->workspace_id, ['fields' => array_keys($data)]);
        });

        return $this->show($request);
    }

    public function notificationPreferences(Request $request): JsonResponse
    {
        $row = DB::table('notification_preferences')->where('workspace_id', $request->user()->workspace_id)
            ->where('user_id', $request->user()->id)->first();

        return response()->json(['data' => [
            'due_follow_ups' => (bool) ($row->due_follow_ups ?? true),
            'run_results' => (bool) ($row->run_results ?? true),
            'assignments' => (bool) ($row->assignments ?? true),
        ]]);
    }

    public function updateNotificationPreferences(Request $request): JsonResponse
    {
        $data = $request->validate([
            'due_follow_ups' => ['sometimes', 'boolean'],
            'run_results' => ['sometimes', 'boolean'],
            'assignments' => ['sometimes', 'boolean'],
        ]);
        DB::table('notification_preferences')->updateOrInsert(
            ['workspace_id' => $request->user()->workspace_id, 'user_id' => $request->user()->id],
            $data
        );

        return $this->notificationPreferences($request);
    }

    private function item(Request $request): array
    {
        $row = DB::table('workspaces')->where('id', $request->user()->workspace_id)->first();

        return [
            'id' => (string) $row->id, 'name' => $row->name, 'timezone' => $row->timezone,
            'daily_digest' => (bool) $row->daily_digest, 'overdue_alerts' => (bool) $row->overdue_alerts,
            'require_outreach_approval' => (bool) $row->require_outreach_approval,
            'session_minutes' => (int) $row->session_minutes, 'retention_days' => (int) $row->retention_days,
            'monthly_budget' => (string) $row->monthly_budget,
        ];
    }
}
