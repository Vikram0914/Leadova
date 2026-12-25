<?php

namespace App\Services\Discovery;

use Illuminate\Support\Facades\Process;
use RuntimeException;

final class OfflineBrowserRunner
{
    public function configured(): bool
    {
        return filled(config('services.browser.image')) && is_file((string) config('services.browser.seccomp_profile'));
    }

    public function inspect(array $pages): array
    {
        if (! $this->configured()) throw new RuntimeException('The isolated browser image and seccomp profile are not configured.');
        if (count($pages) < 1 || count($pages) > 4) throw new RuntimeException('Browser page limit exceeded.');
        $input = json_encode(['pages' => array_map(fn ($page) => ['url' => $page['url'], 'html' => $page['html']], $pages)], JSON_THROW_ON_ERROR);
        if (strlen($input) > 2_500_000) throw new RuntimeException('Browser input limit exceeded.');
        $image = (string) config('services.browser.image');
        if (! preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._:\/-]{2,180}$/', $image)) throw new RuntimeException('Browser image name is invalid.');
        $result = Process::timeout(50)->input($input)->run([
            'docker', 'run', '--rm', '--interactive', '--network', 'none', '--read-only',
            '--security-opt', 'no-new-privileges',
            '--security-opt', 'seccomp='.(string) config('services.browser.seccomp_profile'),
            '--memory', '512m', '--cpus', '1', '--pids-limit', '128', '--shm-size', '128m',
            '--tmpfs', '/tmp:rw,nosuid,nodev,size=128m', $image,
        ]);
        if ($result->failed()) throw new RuntimeException('Isolated browser failed: '.mb_substr(trim($result->errorOutput()), 0, 200));
        if (strlen($result->output()) > 1_000_000) throw new RuntimeException('Browser output limit exceeded.');
        $data = json_decode($result->output(), true);
        if (! is_array($data) || ! isset($data['pages']) || ! is_array($data['pages']) || count($data['pages']) !== count($pages)) throw new RuntimeException('Browser returned invalid observations.');
        foreach ($data['pages'] as $index => $page) {
            if (! is_array($page) || ($page['url'] ?? null) !== $pages[$index]['url'] || ! is_string($page['text'] ?? null)) throw new RuntimeException('Browser returned a mismatched page.');
        }
        return $data;
    }
}
