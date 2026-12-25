<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('browser_inspections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('requested_by');
            $table->string('status', 20)->default('queued');
            $table->unsignedTinyInteger('page_limit');
            $table->unsignedTinyInteger('pages_inspected')->default(0);
            $table->unsignedSmallInteger('blocked_requests')->default(0);
            $table->string('error_code', 80)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->dateTime('started_at', 6)->nullable();
            $table->dateTime('completed_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->index(['workspace_id', 'business_id', 'created_at'], 'idx_browser_business');
            $table->foreign(['workspace_id', 'business_id'])->references(['workspace_id', 'id'])->on('businesses')->cascadeOnDelete();
            $table->foreign('requested_by')->references('id')->on('users')->restrictOnDelete();
        });
        Schema::create('browser_page_observations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('inspection_id');
            $table->string('url', 2048);
            $table->string('title', 300)->nullable();
            $table->string('description', 500)->nullable();
            $table->json('headings');
            $table->text('visible_text')->nullable();
            $table->json('links');
            $table->unsignedSmallInteger('contact_forms')->default(0);
            $table->string('viewport', 300)->nullable();
            $table->dateTime('retrieved_at', 6);
            $table->dateTime('created_at', 6);
            $table->foreign('inspection_id')->references('id')->on('browser_inspections')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('browser_page_observations');
        Schema::dropIfExists('browser_inspections');
    }
};
