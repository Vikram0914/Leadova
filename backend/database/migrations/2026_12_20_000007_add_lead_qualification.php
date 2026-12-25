<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table): void {
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->string('verification_method', 40)->nullable();
            $table->text('verification_note')->nullable();
        });
        Schema::create('lead_reviews', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('opportunity_id');
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->unsignedBigInteger('finding_id')->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('rule_version', 30)->default('lead-v1');
            $table->json('criteria');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->text('review_note')->nullable();
            $table->dateTime('reviewed_at', 6)->nullable();
            $table->timestamps(6);
            $table->unique(['workspace_id', 'opportunity_id']);
            $table->index(['workspace_id', 'status', 'created_at']);
            $table->foreign(['workspace_id', 'business_id'])->references(['workspace_id', 'id'])->on('businesses')->cascadeOnDelete();
            $table->foreign(['workspace_id', 'opportunity_id'])->references(['workspace_id', 'id'])->on('opportunities')->cascadeOnDelete();
            $table->foreign('contact_id')->references('id')->on('contacts')->nullOnDelete();
            $table->foreign('finding_id')->references('id')->on('findings')->nullOnDelete();
            $table->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();
        });
        Schema::create('contact_verification_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('contact_id');
            $table->unsignedBigInteger('actor_user_id');
            $table->string('decision', 20);
            $table->string('method', 40);
            $table->text('note')->nullable();
            $table->dateTime('created_at', 6);
            $table->index(['workspace_id', 'contact_id', 'created_at'], 'idx_contact_verification');
            $table->foreign(['workspace_id', 'business_id'])->references(['workspace_id', 'id'])->on('businesses')->cascadeOnDelete();
            $table->foreign('contact_id')->references('id')->on('contacts')->cascadeOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_verification_events');
        Schema::dropIfExists('lead_reviews');
        Schema::table('contacts', function (Blueprint $table): void {
            $table->dropColumn(['verified_by', 'verification_method', 'verification_note']);
        });
    }
};
