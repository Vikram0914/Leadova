<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('integration_accounts', function (Blueprint $table): void {
            $table->string('model_name', 100)->nullable();
            $table->unsignedSmallInteger('daily_request_cap')->nullable();
            $table->decimal('input_price_per_1000', 12, 6)->nullable();
            $table->decimal('output_price_per_1000', 12, 6)->nullable();
        });
        Schema::table('ai_interpretations', function (Blueprint $table): void {
            $table->decimal('input_price_per_1000', 12, 6)->nullable();
            $table->decimal('output_price_per_1000', 12, 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_interpretations', fn (Blueprint $table) => $table->dropColumn(['input_price_per_1000', 'output_price_per_1000']));
        Schema::table('integration_accounts', fn (Blueprint $table) => $table->dropColumn([
            'model_name', 'daily_request_cap', 'input_price_per_1000', 'output_price_per_1000',
        ]));
    }
};
