<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('discovery_candidates', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('run_id');
            $table->unsignedBigInteger('business_id')->nullable();
            $table->string('provider_key', 60);
            $table->string('external_id', 255);
            $table->string('name', 200);
            $table->string('area', 120)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('source_url', 2048);
            $table->string('status', 30)->default('staged');
            $table->string('error_code', 80)->nullable();
            $table->dateTime('retrieved_at', 6);
            $table->dateTime('retention_expires_at', 6);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['workspace_id', 'run_id', 'provider_key', 'external_id'], 'uq_candidate_per_run');
            $table->index(['workspace_id', 'run_id', 'status'], 'idx_candidate_status');
            $table->foreign(['workspace_id', 'run_id'])->references(['workspace_id', 'id'])->on('discovery_runs')->cascadeOnDelete();
            $table->foreign('business_id')->references('id')->on('businesses')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discovery_candidates');
    }
};
