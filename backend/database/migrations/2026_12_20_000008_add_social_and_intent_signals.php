<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        DB::statement("ALTER TABLE contacts MODIFY channel ENUM('phone','email','website-form','social') NOT NULL");
        Schema::create('business_intent_signals', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('created_by');
            $table->string('signal_type', 40);
            $table->string('source_url', 2048);
            $table->string('source_name', 160);
            $table->string('license_reference', 255)->nullable();
            $table->date('observed_on');
            $table->text('evidence_note');
            $table->string('confidence', 12);
            $table->dateTime('created_at', 6);
            $table->index(['workspace_id', 'business_id', 'observed_on'], 'idx_intent_business_date');
            $table->foreign(['workspace_id', 'business_id'])->references(['workspace_id', 'id'])->on('businesses')->cascadeOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_intent_signals');
        DB::table('contacts')->where('channel', 'social')->delete();
        DB::statement("ALTER TABLE contacts MODIFY channel ENUM('phone','email','website-form') NOT NULL");
    }
};
