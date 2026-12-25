<?php

namespace Tests\Unit;

use App\Services\Discovery\GeoapifyEnvKey;
use PHPUnit\Framework\TestCase;

final class GeoapifyEnvKeyTest extends TestCase
{
    public function test_it_replaces_only_the_geoapify_key_and_reads_it_back(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'leadova-env-');
        self::assertNotFalse($path);
        try {
            file_put_contents($path, "APP_NAME=Leadova\nGEOAPIFY_API_KEY=old_key_123456\nOTHER_SECRET=unchanged\n");
            $key = new GeoapifyEnvKey($path);
            $key->put('new_key_123456789');
            self::assertSame('new_key_123456789', $key->get());
            self::assertSame("APP_NAME=Leadova\nGEOAPIFY_API_KEY=new_key_123456789\nOTHER_SECRET=unchanged\n", file_get_contents($path));
        } finally {
            unlink($path);
        }
    }
}
