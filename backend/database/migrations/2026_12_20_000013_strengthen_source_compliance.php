<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('source_storage_approvals', 'provider_key')) Schema::table('source_storage_approvals', fn (Blueprint $table) => $table->string('provider_key', 60)->default('operator-licensed'));
        if (! Schema::hasColumn('source_storage_approvals', 'terms_url')) Schema::table('source_storage_approvals', fn (Blueprint $table) => $table->string('terms_url', 2048)->nullable());
        $indexes = collect(DB::select('SHOW INDEX FROM source_storage_approvals'))->pluck('Key_name')->all();
        if (! in_array('idx_storage_approval_workspace', $indexes, true)) Schema::table('source_storage_approvals', fn (Blueprint $table) => $table->index('workspace_id', 'idx_storage_approval_workspace'));
        if (! in_array('uq_storage_approval_provider', $indexes, true)) Schema::table('source_storage_approvals', fn (Blueprint $table) => $table->unique(['workspace_id', 'provider_key', 'source_host', 'license_reference'], 'uq_storage_approval_provider'));
        if (in_array('uq_storage_approval', $indexes, true)) Schema::table('source_storage_approvals', fn (Blueprint $table) => $table->dropUnique('uq_storage_approval'));
        Schema::table('businesses', function (Blueprint $table): void {
            $table->string('data_state', 20)->default('active');
        });
        DB::statement("UPDATE sources s JOIN workspaces w ON w.id = s.workspace_id SET s.retention_expires_at = DATE_ADD(s.retrieved_at, INTERVAL w.retention_days DAY) WHERE s.retention_expires_at IS NULL");
        DB::table('business_field_observations')->whereNull('retention_expires_at')->whereNotNull('source_id')
            ->update(['retention_expires_at' => DB::raw('(SELECT s.retention_expires_at FROM sources s WHERE s.id = business_field_observations.source_id)')]);
        DB::table('contacts')->whereNull('retention_expires_at')->whereNotNull('source_id')
            ->update(['retention_expires_at' => DB::raw('(SELECT s.retention_expires_at FROM sources s WHERE s.id = contacts.source_id)')]);
    }

    public function down(): void
    {
        Schema::table('businesses', fn (Blueprint $table) => $table->dropColumn('data_state'));
        Schema::table('source_storage_approvals', function (Blueprint $table): void {
            $table->unique(['workspace_id', 'source_host', 'license_reference'], 'uq_storage_approval');
            $table->dropUnique('uq_storage_approval_provider');
            $table->dropIndex('idx_storage_approval_workspace');
            $table->dropColumn(['provider_key', 'terms_url']);
        });
    }
};
