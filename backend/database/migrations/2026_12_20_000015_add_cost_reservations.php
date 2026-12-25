<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('cost_reservations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('business_id')->nullable();
            $table->unsignedBigInteger('run_id')->nullable();
            $table->string('kind', 30);
            $table->string('subject_type', 40);
            $table->unsignedBigInteger('subject_id');
            $table->unsignedInteger('reserved_units');
            $table->unsignedInteger('actual_units')->nullable();
            $table->decimal('reserved_cost', 12, 4)->default(0);
            $table->decimal('actual_cost', 12, 4)->nullable();
            $table->string('status', 20)->default('reserved');
            $table->dateTime('created_at', 6);
            $table->dateTime('finished_at', 6)->nullable();
            $table->unique(['workspace_id', 'kind', 'subject_type', 'subject_id'], 'uq_cost_subject');
            $table->index(['workspace_id', 'kind', 'created_at'], 'idx_cost_period');
            $table->index(['workspace_id', 'business_id', 'kind'], 'idx_cost_business');
            $table->foreign('workspace_id')->references('id')->on('workspaces')->cascadeOnDelete();
            $table->foreign('business_id')->references('id')->on('businesses')->nullOnDelete();
            $table->foreign('run_id')->references('id')->on('discovery_runs')->nullOnDelete();
        });
    }

    public function down(): void { Schema::dropIfExists('cost_reservations'); }
};
