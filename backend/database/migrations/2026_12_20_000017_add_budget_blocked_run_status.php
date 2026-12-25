<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement("ALTER TABLE discovery_runs MODIFY status ENUM('queued','running','partial','complete','failed','budget_blocked') NOT NULL DEFAULT 'queued'");
    }

    public function down(): void
    {
        DB::table('discovery_runs')->where('status', 'budget_blocked')->update(['status' => 'failed']);
        DB::statement("ALTER TABLE discovery_runs MODIFY status ENUM('queued','running','partial','complete','failed') NOT NULL DEFAULT 'queued'");
    }
};
