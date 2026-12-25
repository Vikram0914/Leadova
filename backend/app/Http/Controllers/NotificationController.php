<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $query = DB::table('notifications')->where('workspace_id', $request->user()->workspace_id)
            ->where('user_id', $request->user()->id);
        $unread = (clone $query)->whereNull('read_at')->count();
        $page = $query->orderByDesc('created_at')->orderByDesc('id')->paginate($data['per_page'] ?? 10);
        $records = collect($page->items())->map(fn ($row) => [
            'id' => (string) $row->id, 'type' => $row->type, 'title' => $row->title,
            'body' => $row->body, 'target_path' => $row->target_path,
            'read_at' => $row->read_at, 'created_at' => $row->created_at,
        ]);

        return response()->json(['data' => $records, 'meta' => ['page' => $page->currentPage(),
            'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()], 'unread_count' => $unread]);
    }

    public function markRead(Request $request, string $id): JsonResponse
    {
        $affected = DB::table('notifications')->where('workspace_id', $request->user()->workspace_id)
            ->where('user_id', $request->user()->id)->where('id', $id)->update(['read_at' => now('UTC')]);
        if (! $affected) {
            return response()->json(['error' => ['code' => 'NOT_FOUND', 'message' => 'Notification not found.']], 404);
        }

        return response()->json(['data' => ['read' => true]]);
    }
}
