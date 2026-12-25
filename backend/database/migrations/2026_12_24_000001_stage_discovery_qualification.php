<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('discovery_candidates', function (Blueprint $table): void {
            $table->json('provider_payload')->nullable();
        });
        Schema::table('discovery_runs', function (Blueprint $table): void {
            $table->dateTime('provider_finished_at', 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('discovery_runs', fn (Blueprint $table) => $table->dropColumn('provider_finished_at'));
        Schema::table('discovery_candidates', fn (Blueprint $table) => $table->dropColumn('provider_payload'));
    }
};
