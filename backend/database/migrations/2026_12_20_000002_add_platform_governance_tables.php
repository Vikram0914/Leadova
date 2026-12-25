<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sources', function (Blueprint $table): void {
            $table->dateTime('retention_expires_at', 6)->nullable();
            $table->string('license_reference', 255)->nullable();
        });

        Schema::create('business_aliases', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('business_id');
            $table->string('provider_key', 60);
            $table->string('external_id', 255);
            $table->timestamps(6);
            $table->unique(['workspace_id', 'provider_key', 'external_id'], 'uq_alias_identity');
            $table->foreign(['workspace_id', 'business_id'], 'fk_alias_business')->references(['workspace_id', 'id'])->on('businesses')->cascadeOnDelete();
        });

        Schema::create('business_merge_reviews', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('candidate_business_id');
            $table->unsignedBigInteger('existing_business_id');
            $table->enum('status', ['pending', 'merged', 'separate'])->default('pending');
            $table->json('match_evidence')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->dateTime('reviewed_at', 6)->nullable();
            $table->timestamps(6);
            $table->index(['workspace_id', 'status', 'created_at'], 'idx_merge_review_queue');
            $table->foreign(['workspace_id', 'candidate_business_id'], 'fk_merge_candidate')->references(['workspace_id', 'id'])->on('businesses')->restrictOnDelete();
            $table->foreign(['workspace_id', 'existing_business_id'], 'fk_merge_existing')->references(['workspace_id', 'id'])->on('businesses')->restrictOnDelete();
            $table->foreign(['workspace_id', 'reviewed_by'], 'fk_merge_reviewer')->references(['workspace_id', 'id'])->on('users')->restrictOnDelete();
        });

        Schema::create('score_rule_versions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedInteger('version');
            $table->json('weights');
            $table->boolean('active')->default(false);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps(6);
            $table->unique(['workspace_id', 'version']);
            $table->unique(['workspace_id', 'id']);
            $table->foreign('workspace_id')->references('id')->on('workspaces')->cascadeOnDelete();
            $table->foreign(['workspace_id', 'created_by'], 'fk_score_rule_creator')->references(['workspace_id', 'id'])->on('users')->restrictOnDelete();
        });

        Schema::create('opportunity_score_history', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('opportunity_id');
            $table->unsignedBigInteger('score_rule_version_id');
            $table->unsignedTinyInteger('score');
            $table->enum('confidence', ['high', 'medium', 'low']);
            $table->json('factors');
            $table->dateTime('calculated_at', 6);
            $table->index(['workspace_id', 'opportunity_id', 'calculated_at'], 'idx_score_history_opp');
            $table->foreign(['workspace_id', 'opportunity_id'], 'fk_score_history_opp')->references(['workspace_id', 'id'])->on('opportunities')->cascadeOnDelete();
            $table->foreign(['workspace_id', 'score_rule_version_id'], 'fk_score_history_rule')->references(['workspace_id', 'id'])->on('score_rule_versions')->restrictOnDelete();
        });

        Schema::create('suppression_records', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('business_id')->nullable();
            $table->string('channel', 30);
            $table->string('normalized_value', 255);
            $table->string('reason', 120);
            $table->dateTime('suppressed_at', 6);
            $table->timestamps(6);
            $table->unique(['workspace_id', 'channel', 'normalized_value'], 'uq_suppression_target');
            $table->foreign('workspace_id')->references('id')->on('workspaces')->cascadeOnDelete();
            $table->foreign(['workspace_id', 'business_id'], 'fk_suppression_business')->references(['workspace_id', 'id'])->on('businesses')->restrictOnDelete();
        });

        Schema::create('notification_preferences', function (Blueprint $table): void {
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('user_id');
            $table->boolean('due_follow_ups')->default(true);
            $table->boolean('run_results')->default(true);
            $table->boolean('assignments')->default(true);
            $table->primary(['workspace_id', 'user_id']);
            $table->foreign(['workspace_id', 'user_id'], 'fk_notification_pref_user')->references(['workspace_id', 'id'])->on('users')->cascadeOnDelete();
        });

        Schema::create('provider_limits', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('integration_id');
            $table->unsignedInteger('monthly_request_cap')->nullable();
            $table->decimal('monthly_cost_cap', 12, 2)->nullable();
            $table->boolean('pause_when_exceeded')->default(true);
            $table->unique(['workspace_id', 'integration_id']);
            $table->foreign(['workspace_id', 'integration_id'], 'fk_provider_limit_integration')->references(['workspace_id', 'id'])->on('integration_accounts')->cascadeOnDelete();
        });

        Schema::create('provider_request_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('integration_id');
            $table->string('provider_request_id', 255)->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->decimal('estimated_cost', 12, 4)->default(0);
            $table->dateTime('requested_at', 6);
            $table->index(['workspace_id', 'integration_id', 'requested_at'], 'idx_provider_requests');
            $table->foreign(['workspace_id', 'integration_id'], 'fk_provider_request_integration')->references(['workspace_id', 'id'])->on('integration_accounts')->restrictOnDelete();
        });

        Schema::create('job_attempts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workspace_id');
            $table->string('job_type', 120);
            $table->string('subject_type', 80)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->unsignedSmallInteger('attempt');
            $table->enum('status', ['started', 'success', 'failed']);
            $table->text('error_message')->nullable();
            $table->dateTime('started_at', 6);
            $table->dateTime('finished_at', 6)->nullable();
            $table->index(['workspace_id', 'job_type', 'started_at'], 'idx_job_attempts');
            $table->foreign('workspace_id')->references('id')->on('workspaces')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['job_attempts', 'provider_request_logs', 'provider_limits',
            'notification_preferences', 'suppression_records', 'opportunity_score_history',
            'score_rule_versions', 'business_merge_reviews', 'business_aliases'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('sources', function (Blueprint $table): void {
            $table->dropColumn(['retention_expires_at', 'license_reference']);
        });
    }
};
