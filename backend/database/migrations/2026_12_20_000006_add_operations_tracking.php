<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('automation_executions', function (Blueprint $table): void {
            $table->string('event_key', 180)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('next_attempt_at', 6)->nullable();
            $table->json('event_payload')->nullable();
            $table->unique(['rule_id', 'event_key'], 'uq_automation_event');
        });
        Schema::table('notifications', function (Blueprint $table): void {
            $table->string('dedupe_key', 190)->nullable();
            $table->unique(['workspace_id', 'user_id', 'dedupe_key'], 'uq_notification_dedupe');
        });
        Schema::table('provider_request_logs', function (Blueprint $table): void {
            $table->unsignedBigInteger('discovery_run_id')->nullable();
            $table->string('request_kind', 40)->nullable();
            $table->string('billing_status', 20)->default('reserved');
            $table->decimal('unit_cost', 12, 4)->nullable();
            $table->index(['workspace_id', 'discovery_run_id'], 'idx_provider_log_run');
        });
        Schema::table('usage_records', function (Blueprint $table): void {
            $table->unsignedInteger('credits')->default(0);
            $table->string('cost_basis', 30)->default('estimated');
        });
    }

    public function down(): void
    {
        Schema::table('usage_records', fn (Blueprint $table) => $table->dropColumn(['credits','cost_basis']));
        Schema::table('provider_request_logs', function (Blueprint $table): void { $table->dropIndex('idx_provider_log_run'); $table->dropColumn(['discovery_run_id','request_kind','billing_status','unit_cost']); });
        Schema::table('notifications', function (Blueprint $table): void { $table->dropUnique('uq_notification_dedupe'); $table->dropColumn('dedupe_key'); });
        Schema::table('automation_executions', function (Blueprint $table): void { $table->dropUnique('uq_automation_event'); $table->dropColumn(['event_key','attempts','next_attempt_at','event_payload']); });
    }
};
