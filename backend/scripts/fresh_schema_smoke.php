<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$original = (string) config('database.connections.mysql.database');
$originalUser = (string) config('database.connections.mysql.username');
$originalPassword = (string) config('database.connections.mysql.password');
$adminUser = getenv('PHASE8_MYSQL_ADMIN_USER') ?: $originalUser;
$adminPassword = getenv('PHASE8_MYSQL_ADMIN_PASSWORD') ?: $originalPassword;
$temporary = 'leadova_phase8_'.bin2hex(random_bytes(5));
if (config('database.default') !== 'mysql' || ! preg_match('/^leadova_phase8_[a-f0-9]{10}$/', $temporary)
    || $temporary === $original) throw new RuntimeException('The disposable MySQL database name is unsafe.');

config(['database.connections.mysql.username' => $adminUser, 'database.connections.mysql.password' => $adminPassword]);
DB::purge('mysql');
try {
    DB::statement("CREATE DATABASE `$temporary` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
} catch (Throwable $e) {
    config(['database.connections.mysql.username' => $originalUser, 'database.connections.mysql.password' => $originalPassword]);
    DB::purge('mysql');
    throw $e;
}
try {
    config(['database.connections.mysql.database' => $temporary]);
    DB::purge('mysql');
    if (DB::connection('mysql')->selectOne('SELECT DATABASE() AS name')->name !== $temporary) throw new RuntimeException('Migration target did not switch to the temporary database.');
    $status = Artisan::call('migrate', ['--force' => true]);
    if ($status !== 0 || ! Schema::hasTable('ai_interpretations') || ! Schema::hasTable('browser_inspections')
        || ! Schema::hasTable('discovery_candidates') || ! Schema::hasTable('opportunities')) {
        throw new RuntimeException('Fresh schema migration or required table check failed: '.Artisan::output());
    }
    if (DB::table('businesses')->count() !== 0) throw new RuntimeException('Fresh schema contains fictional business data.');
    echo "Fresh MySQL schema smoke passed in disposable database.\n";
} finally {
    config(['database.connections.mysql.database' => $original]);
    DB::purge('mysql');
    if (DB::connection('mysql')->selectOne('SELECT DATABASE() AS name')->name !== $original) throw new RuntimeException('Could not restore the original database connection.');
    DB::statement("DROP DATABASE IF EXISTS `$temporary`");
    config(['database.connections.mysql.username' => $originalUser, 'database.connections.mysql.password' => $originalPassword]);
    DB::purge('mysql');
}
