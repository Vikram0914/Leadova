<?php

namespace App\Services\Intelligence;

use RuntimeException;

final class SafeWebsiteFetcher
{
    public function fetch(string $url): array
    {
        return $this->request($url, false);
    }

    public function fetchRobots(string $url): array
    {
        return $this->request($url, true);
    }

    private function request(string $url, bool $robots): array
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http','https'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            throw new WebsiteFetchException('UNSAFE_URL', 'Only public HTTP or HTTPS websites on standard ports can be checked.');
        }
        $host = strtolower(rtrim($parts['host'], '.'));
        if (! preg_match('/^(?=.{4,253}$)[a-z0-9.-]+\.[a-z]{2,}$/', $host) || filter_var($host, FILTER_VALIDATE_IP)
            || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            throw new WebsiteFetchException('UNSAFE_HOST', 'The website host is not a public domain.');
        }
        $records = dns_get_record($host, DNS_A | DNS_AAAA);
        if (! $records) throw new WebsiteFetchException('DNS_UNAVAILABLE', 'Website DNS could not be resolved.');
        $addresses = [];
        foreach ($records as $record) if (isset($record['ip']) || isset($record['ipv6'])) $addresses[] = $record['ip'] ?? $record['ipv6'];
        if (! $this->allPublicAddresses($addresses)) {
            throw new WebsiteFetchException('UNSAFE_ADDRESS', 'Website DNS resolved to an unsafe address.');
        }
        $ipv4 = array_values(array_filter($addresses, fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)));
        if (! $ipv4) throw new WebsiteFetchException('IPV4_REQUIRED', 'This check currently requires a public IPv4 address.');
        $scheme = strtolower($parts['scheme']);
        $port = $scheme === 'https' ? 443 : 80;
        $body = '';
        $oversized = false;
        $handle = curl_init($url);
        $options = [
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXREDIRS => 0,
            CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 12,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_PROXY => '', CURLOPT_RESOLVE => ["$host:$port:{$ipv4[0]}"],
            CURLOPT_USERAGENT => 'LeadovaBot/1.0 (+website intelligence and public contact checks)',
            CURLOPT_HTTPHEADER => [$robots ? 'Accept: text/plain' : 'Accept: text/html', 'Accept-Encoding: identity'],
            CURLOPT_WRITEFUNCTION => function ($handle, string $chunk) use (&$body, &$oversized): int {
                if (strlen($body) + strlen($chunk) > 2_000_000) { $oversized = true; return 0; }
                $body .= $chunk;
                return strlen($chunk);
            },
        ];
        if (config('services.audit.ca_bundle')) $options[CURLOPT_CAINFO] = config('services.audit.ca_bundle');
        curl_setopt_array($handle, $options);
        $ok = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $type = strtolower((string) curl_getinfo($handle, CURLINFO_CONTENT_TYPE));
        $error = curl_error($handle);
        if ($oversized) throw new WebsiteFetchException('RESPONSE_TOO_LARGE', 'Website response exceeded the 2 MB check limit.');
        if ($ok === false) throw new WebsiteFetchException('FETCH_FAILED', $error ?: 'Website could not be fetched.');
        $this->rejectRedirect($status);
        if ($robots && $status === 404) return ['url' => $url, 'body' => '', 'status' => 404];
        if ($status < 200 || $status >= 300) throw new WebsiteFetchException('HTTP_ERROR', "Website returned HTTP $status.");
        if (! str_contains($type, $robots ? 'text/plain' : 'text/html')) throw new WebsiteFetchException($robots ? 'NOT_ROBOTS' : 'NOT_HTML', $robots ? 'robots.txt was not plain text.' : 'Website did not return HTML.');
        return ['url' => $url, $robots ? 'body' : 'html' => $body, 'status' => $status, 'content_type' => $type, 'retrieved_at' => now('UTC')->format('Y-m-d H:i:s.u')];
    }

    public function allowedIp(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) return false;
        // Deprecated anycast space is not globally reachable, but PHP still accepts it.
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $octets = explode('.', $ip);
            if ($octets[0] === '192' && $octets[1] === '88' && $octets[2] === '99') return false;
        }
        return true;
    }

    public function allPublicAddresses(array $addresses): bool
    {
        return $addresses !== [] && count(array_filter($addresses, fn ($ip) => is_string($ip) && $this->allowedIp($ip))) === count($addresses);
    }

    public function rejectRedirect(int $status): void
    {
        if ($status >= 300 && $status < 400) throw new WebsiteFetchException('REDIRECT_NOT_FOLLOWED', 'Website redirects require a separately verified target.');
    }
}
