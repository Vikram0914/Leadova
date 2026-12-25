<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminAudit
{
    public static function record(Request $request, string $action, string $entityType, ?int $entityId, array $detail = []): void
    {
        DB::table('audit_logs')->insert([
            'workspace_id' => $request->user()->workspace_id,
            'actor_user_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'detail' => json_encode($detail, JSON_THROW_ON_ERROR),
            'result' => 'success',
            'ip_address' => inet_pton($request->ip() ?? '127.0.0.1'),
            'created_at' => now('UTC'),
        ]);
    }
}
