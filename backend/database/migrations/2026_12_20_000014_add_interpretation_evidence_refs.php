<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ai_interpretations', function (Blueprint $table): void {
            $table->json('evidence_refs')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_interpretations', fn (Blueprint $table) => $table->dropColumn('evidence_refs'));
    }
};
