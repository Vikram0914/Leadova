<?php

namespace App\Services\Automation;

use App\Support\Notifier;
use Illuminate\Support\Facades\DB;

final class DueFollowUpNotifier
{
    public function run(): int
    {
        $count = 0;
        $now = now('UTC');
        DB::table('follow_ups')->whereNull('completed_at')->where('due_at', '<=', $now)->orderBy('due_at')->chunkById(100, function ($rows) use (&$count, $now) {
            foreach ($rows as $row) {
                $workspace = DB::table('workspaces')->where('id', $row->workspace_id)->first();
                if (! $workspace || ! $workspace->overdue_alerts) continue;
                $key = 'follow-up-overdue:'.$row->id.':'.$row->due_at;
                Notifier::send($row->workspace_id, $row->owner_id, 'due_follow_ups', 'follow_up_overdue', 'Follow-up overdue', $row->title.' is overdue.', '/follow-ups/'.$row->id, $key);
                app(AutomationEngine::class)->emit($row->workspace_id, 'follow_up_overdue', $key, ['message' => $row->title.' is overdue.', 'path' => '/follow-ups/'.$row->id]);
                $count++;
            }
        });
        return $count;
    }
}
