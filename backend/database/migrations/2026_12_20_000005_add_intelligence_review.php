<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('audits', function (Blueprint $table): void {
            $table->string('error_code', 80)->nullable();
            $table->text('error_message')->nullable();
            $table->dateTime('started_at', 6)->nullable();
            $table->dateTime('completed_at', 6)->nullable();
        });
        Schema::table('findings', function (Blueprint $table): void {
            $table->string('finding_key', 100)->nullable();
            $table->enum('review_state', ['unreviewed', 'confirmed', 'rejected'])->default('unreviewed');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->dateTime('reviewed_at', 6)->nullable();
            $table->text('review_note')->nullable();
            $table->index(['workspace_id', 'audit_id', 'review_state'], 'idx_finding_review');
        });
        Schema::table('evidence', function (Blueprint $table): void {
            $table->dateTime('fresh_until', 6)->nullable();
            $table->json('detail')->nullable();
        });
        Schema::table('opportunities', function (Blueprint $table): void {
            $table->enum('review_state', ['unreviewed', 'confirmed', 'rejected'])->default('unreviewed');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->dateTime('reviewed_at', 6)->nullable();
            $table->text('review_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('opportunities', fn (Blueprint $table) => $table->dropColumn(['review_state','reviewed_by','reviewed_at','review_note']));
        Schema::table('evidence', fn (Blueprint $table) => $table->dropColumn(['fresh_until','detail']));
        Schema::table('findings', function (Blueprint $table): void { $table->dropIndex('idx_finding_review'); $table->dropColumn(['finding_key','review_state','reviewed_by','reviewed_at','review_note']); });
        Schema::table('audits', fn (Blueprint $table) => $table->dropColumn(['error_code','error_message','started_at','completed_at']));
    }
};
