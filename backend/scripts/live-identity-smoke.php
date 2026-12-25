<?php

// Run only against a disposable local database and an already running API server.
// Creates temporary users, tests real HTTP cookie/CSRF requests, then removes them.

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

$suffix = bin2hex(random_bytes(5));
$password = 'Smoke-'.bin2hex(random_bytes(12)).'!';
$workspaceId = DB::table('workspaces')->insertGetId([
    'name' => 'Identity smoke '.$suffix, 'timezone' => 'Asia/Kolkata',
    'created_at' => now('UTC'), 'updated_at' => now('UTC'),
]);
$adminEmail = 'admin-'.$suffix.'@example.test';
$staffEmail = 'staff-'.$suffix.'@example.test';
$userIds = [];
foreach ([['Smoke Admin', $adminEmail, 'admin'], ['Smoke Staff', $staffEmail, 'staff']] as [$name, $email, $role]) {
    $userIds[] = DB::table('users')->insertGetId([
        'workspace_id' => $workspaceId, 'name' => $name, 'email' => $email,
        'password_hash' => Hash::make($password), 'role' => $role, 'status' => 'active',
        'joined_at' => now('UTC')->toDateString(), 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
    ]);
}

$handle = curl_init();
curl_setopt_array($handle, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_COOKIEFILE => '',
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_TIMEOUT => 15,
]);
$xsrf = '';
$request = function (string $path, string $method = 'GET', ?array $body = null) use ($handle, &$xsrf): array {
    $headers = ['Accept: application/json', 'Origin: http://localhost:3000', 'Referer: http://localhost:3000/'];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        $headers[] = 'X-XSRF-TOKEN: '.$xsrf;
    }
    curl_setopt_array($handle, [
        CURLOPT_URL => 'http://localhost:8000'.$path,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_POSTFIELDS => $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_HEADERFUNCTION => function ($curl, string $line) use (&$xsrf): int {
            if (preg_match('/^Set-Cookie:\s*XSRF-TOKEN=([^;]+)/i', $line, $match)) {
                $xsrf = rawurldecode($match[1]);
            }
            return strlen($line);
        },
    ]);
    $raw = curl_exec($handle);
    if ($raw === false) throw new RuntimeException(curl_error($handle));
    return [(int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE), json_decode($raw, true)];
};
$expect = function (int $expected, array $response, string $label): void {
    if ($response[0] !== $expected) {
        throw new RuntimeException($label.' expected '.$expected.', received '.$response[0].' '.json_encode($response[1]));
    }
    echo $label.': '.$expected.PHP_EOL;
};

try {
    $expect(204, $request('/sanctum/csrf-cookie'), 'CSRF cookie');
    $expect(200, $request('/api/v1/auth/login', 'POST', ['email' => $adminEmail, 'password' => $password]), 'Admin login');
    $expect(200, $request('/api/v1/auth/me'), 'Session survives request');
    $expect(200, $request('/api/v1/users'), 'Admin staff list');
    $expect(200, $request('/api/v1/workspace'), 'Admin workspace settings');
    $expect(200, $request('/api/v1/auth/logout', 'POST', []), 'Logout');
    $expect(401, $request('/api/v1/auth/me'), 'Session invalidated');
    $expect(204, $request('/sanctum/csrf-cookie'), 'New CSRF cookie');
    $expect(200, $request('/api/v1/auth/login', 'POST', ['email' => $staffEmail, 'password' => $password]), 'Staff login');
    $expect(403, $request('/api/v1/users'), 'Staff admin access denied');
    echo 'Live identity smoke passed.'.PHP_EOL;
} finally {
    DB::table('sessions')->whereIn('user_id', $userIds)->delete();
    DB::table('password_reset_tokens')->whereIn('email', [$adminEmail, $staffEmail])->delete();
    DB::table('audit_logs')->where('workspace_id', $workspaceId)->delete();
    DB::table('notification_preferences')->where('workspace_id', $workspaceId)->delete();
    DB::table('users')->whereIn('id', $userIds)->delete();
    DB::table('workspaces')->where('id', $workspaceId)->delete();
}
