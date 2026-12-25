<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('source_storage_approvals', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workspace_id');
            $table->string('source_host', 253);
            $table->string('license_reference', 255);
            $table->json('allowed_fields');
            $table->unsignedSmallInteger('retention_days');
            $table->text('review_note');
            $table->unsignedBigInteger('approved_by');
            $table->dateTime('approved_at', 6);
            $table->dateTime('expires_at', 6);
            $table->unique(['workspace_id', 'source_host', 'license_reference'], 'uq_storage_approval');
            $table->foreign('workspace_id')->references('id')->on('workspaces')->cascadeOnDelete();
            $table->foreign('approved_by')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_storage_approvals');
    }
};
