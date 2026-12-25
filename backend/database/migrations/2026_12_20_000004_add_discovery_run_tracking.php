<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('discovery_runs', function (Blueprint $table): void {
            $table->dateTime('scheduled_for', 6)->nullable();
            $table->unsignedInteger('processed_count')->default(0);
            $table->unsignedInteger('provider_count')->nullable();
            $table->string('error_code', 80)->nullable();
            $table->dateTime('progress_at', 6)->nullable();
            $table->unique(['search_id', 'scheduled_for'], 'uq_run_due_window');
        });
        Schema::table('provider_limits', function (Blueprint $table): void {
            $table->unsignedInteger('monthly_credit_cap')->nullable();
        });
        Schema::table('provider_request_logs', function (Blueprint $table): void {
            $table->unsignedInteger('credits')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('provider_request_logs', fn (Blueprint $table) => $table->dropColumn('credits'));
        Schema::table('provider_limits', fn (Blueprint $table) => $table->dropColumn('monthly_credit_cap'));
        Schema::table('discovery_runs', function (Blueprint $table): void {
            $table->dropUnique('uq_run_due_window');
            $table->dropColumn(['scheduled_for', 'processed_count', 'provider_count', 'error_code', 'progress_at']);
        });
    }
};
