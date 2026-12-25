<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ai_interpretations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('opportunity_id');
            $table->unsignedBigInteger('requested_by');
            $table->string('status', 20)->default('queued');
            $table->string('model', 100);
            $table->string('schema_version', 20)->default('selection-v1');
            $table->json('evidence_ids')->nullable();
            $table->string('next_action', 40)->nullable();
            $table->text('explanation')->nullable();
            $table->unsignedTinyInteger('score_snapshot')->nullable();
            $table->string('score_rule_version', 30)->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->string('error_code', 80)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('completed_at', 6)->nullable();
            $table->index(['workspace_id', 'opportunity_id', 'created_at'], 'idx_ai_interpretation_opportunity');
            $table->index(['workspace_id', 'created_at'], 'idx_ai_interpretation_daily');
            $table->foreign(['workspace_id', 'business_id'])->references(['workspace_id', 'id'])->on('businesses')->cascadeOnDelete();
            $table->foreign(['workspace_id', 'opportunity_id'])->references(['workspace_id', 'id'])->on('opportunities')->cascadeOnDelete();
            $table->foreign('requested_by')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_interpretations');
    }
};
