<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OvertureImportValidationTest extends TestCase
{
    public function test_place_without_state_is_skipped_without_failing_the_import(): void
    {
        Schema::create('workspaces', function (Blueprint $table): void { $table->id(); });
        DB::table('workspaces')->insert(['id' => 1]);
        $file = tempnam(sys_get_temp_dir(), 'leadova-overture-');
        try {
            file_put_contents($file, json_encode([
                'id' => 'place-1',
                'geometry' => ['coordinates' => [80.2, 13.0]],
                'properties' => [
                    'names' => ['primary' => 'Bayleaf Bakehouse'], 'basic_category' => 'bakery',
                    'addresses' => [['locality' => 'Chennai', 'country' => 'IN']],
                    'sources' => [['license' => 'CDLA-Permissive-2.0']],
                ],
            ], JSON_THROW_ON_ERROR)."\n");
            $this->artisan('leadova:import-overture', ['file' => $file, '--workspace' => 1, '--release' => '2026-12-17.0', '--limit' => 10])
                ->expectsOutputToContain('"skipped":1')->assertExitCode(0);
        } finally {
            @unlink($file);
        }
    }
}
