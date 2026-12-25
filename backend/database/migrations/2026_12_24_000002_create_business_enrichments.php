<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('business_enrichments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('business_id');
            $table->string('provider_key', 60);
            $table->string('status', 24)->default('queued');
            $table->json('result')->nullable();
            $table->string('error_code', 80)->nullable();
            $table->string('source_url', 2048)->nullable();
            $table->string('license_reference', 255)->nullable();
            $table->dateTime('retrieved_at', 6)->nullable();
            $table->dateTime('expires_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['workspace_id', 'business_id', 'provider_key', 'created_at'], 'idx_business_enrichments');
            $table->foreign(['workspace_id', 'business_id'], 'fk_enrichment_business')->references(['workspace_id', 'id'])->on('businesses')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_enrichments');
    }
};
