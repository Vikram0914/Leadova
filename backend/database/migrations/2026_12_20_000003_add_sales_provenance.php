<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table): void {
            $table->string('correction_state', 20)->default('unreviewed');
            $table->dateTime('retrieved_at', 6)->nullable();
            $table->dateTime('retention_expires_at', 6)->nullable();
        });
        Schema::create('business_field_observations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('field_name', 60);
            $table->text('field_value')->nullable();
            $table->string('correction_state', 20)->default('unreviewed');
            $table->dateTime('retrieved_at', 6);
            $table->dateTime('retention_expires_at', 6)->nullable();
            $table->timestamps(6);
            $table->index(['workspace_id', 'business_id', 'field_name'], 'idx_field_observation');
            $table->foreign(['workspace_id', 'business_id'])->references(['workspace_id', 'id'])->on('businesses')->cascadeOnDelete();
            $table->foreign(['workspace_id', 'source_id'])->references(['workspace_id', 'id'])->on('sources')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_field_observations');
        Schema::table('contacts', function (Blueprint $table): void {
            $table->dropColumn(['correction_state', 'retrieved_at', 'retention_expires_at']);
        });
    }
};
