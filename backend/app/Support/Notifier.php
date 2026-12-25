<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class Notifier
{
    public static function send(int $workspace, int $user, string $preference, string $type, string $title, string $body, string $path, string $dedupe): void
    {
        $active = DB::table('users')->where('workspace_id', $workspace)->where('id', $user)->where('status', 'active')->exists();
        if (! $active) return;
        $prefs = DB::table('notification_preferences')->where('workspace_id', $workspace)->where('user_id', $user)->first();
        if ($prefs && ! (bool) $prefs->{$preference}) return;
        DB::table('notifications')->insertOrIgnore(['workspace_id' => $workspace, 'user_id' => $user, 'type' => $type, 'title' => $title, 'body' => $body, 'target_path' => $path, 'dedupe_key' => $dedupe, 'created_at' => now('UTC')]);
    }

    public static function admins(int $workspace, string $type, string $title, string $body, string $path, string $dedupe): void
    {
        foreach (DB::table('users')->where('workspace_id', $workspace)->where('role', 'admin')->where('status', 'active')->pluck('id') as $id) {
            self::send($workspace, $id, 'run_results', $type, $title, $body, $path, $dedupe);
        }
    }
}
