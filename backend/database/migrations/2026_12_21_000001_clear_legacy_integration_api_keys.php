<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('integration_accounts')
            ->whereIn('provider_key', ['geoapify', 'gemini', 'pagespeed'])
            ->update(['encrypted_api_key' => null]);
    }

    public function down(): void
    {
        // Cleared secrets cannot be recovered from the database.
    }
};
