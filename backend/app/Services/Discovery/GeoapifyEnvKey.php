<?php

namespace App\Services\Discovery;

use RuntimeException;

final class GeoapifyEnvKey
{
    public function __construct(private readonly ?string $path = null) {}

    public function get(string $name = 'GEOAPIFY_API_KEY'): ?string
    {
        $this->assertAllowed($name);
        $path = $this->path ?? base_path('.env');
        if (! is_file($path) || ! is_readable($path)) return null;
        $handle = fopen($path, 'r');
        if (! $handle) return null;
        try {
            if (! flock($handle, LOCK_SH)) return null;
            $contents = stream_get_contents($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
        if ($contents === false || ! preg_match('/^'.preg_quote($name, '/').'=(.*)$/m', $contents, $matches)) return null;
        $value = trim($matches[1], " \t\r\n\"'");
        return $value !== '' ? $value : null;
    }

    public function put(string $key, string $name = 'GEOAPIFY_API_KEY'): void
    {
        $this->assertAllowed($name);
        $path = $this->path ?? base_path('.env');
        if (! is_file($path) || ! is_writable($path)) throw new RuntimeException('The backend .env file is not writable by the API service.');
        $handle = fopen($path, 'c+');
        if (! $handle) throw new RuntimeException('Could not open the backend .env file.');
        try {
            if (! flock($handle, LOCK_EX)) throw new RuntimeException('Could not lock the backend .env file.');
            $contents = stream_get_contents($handle);
            if ($contents === false) throw new RuntimeException('Could not read the backend .env file.');
            $line = $name.'='.$key;
            $pattern = '/^'.preg_quote($name, '/').'=.*$/m';
            $updated = preg_match($pattern, $contents)
                ? preg_replace($pattern, $line, $contents)
                : rtrim($contents, "\r\n").PHP_EOL.$line.PHP_EOL;
            if ($updated === null) throw new RuntimeException('Could not update the backend .env file.');
            rewind($handle);
            if (! ftruncate($handle, 0) || fwrite($handle, $updated) !== strlen($updated) || ! fflush($handle)) {
                throw new RuntimeException('Could not save the provider key to the backend .env file.');
            }
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
    }

    private function assertAllowed(string $name): void
    {
        if (! in_array($name, ['GEOAPIFY_API_KEY', 'PAGESPEED_API_KEY', 'GEMINI_API_KEY', 'TWILIO_ACCOUNT_SID', 'TWILIO_AUTH_TOKEN', 'BUILTWITH_API_KEY', 'HUNTER_API_KEY'], true)) {
            throw new RuntimeException('Unsupported service key.');
        }
    }
}
