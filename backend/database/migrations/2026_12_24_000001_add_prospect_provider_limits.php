<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('provider_limits', function (Blueprint $table): void {
            $table->unsignedInteger('daily_request_cap')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('provider_limits', fn (Blueprint $table) => $table->dropColumn('daily_request_cap'));
    }
};
