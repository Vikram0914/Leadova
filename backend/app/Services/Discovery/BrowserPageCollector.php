<?php

namespace App\Services\Discovery;

use App\Services\Intelligence\SafeWebsiteFetcher;
use App\Services\Intelligence\WebsiteFetchException;
use DOMDocument;
use DOMXPath;

final class BrowserPageCollector
{
    public function collect(string $website, int $limit, SafeWebsiteFetcher $fetcher, ?array &$failures = null): array
    {
        $failures = [];
        $limit = min(4, max(1, $limit));
        $origin = parse_url($website);
        if (! is_array($origin) || ! isset($origin['scheme'], $origin['host'])) throw new WebsiteFetchException('UNSAFE_URL', 'Business website URL is invalid.');
        $robots = $fetcher->fetchRobots($origin['scheme'].'://'.$origin['host'].'/robots.txt');
        $policy = new RobotsPolicy();
        if (! $policy->allows($robots['body'], $website)) throw new WebsiteFetchException('ROBOTS_DENIED', 'The website disallows this check.');
        $home = $fetcher->fetch($website);
        if (strlen($home['html']) > 500_000) throw new WebsiteFetchException('PAGE_TOO_LARGE', 'Homepage exceeds the browser page limit.');
        $pages = [['url' => $home['url'], 'html' => $home['html'], 'retrieved_at' => $home['retrieved_at']]];
        foreach ($this->links($home['url'], $home['html']) as $url) {
            if (count($pages) >= $limit) break;
            if (! $policy->allows($robots['body'], $url)) { $failures[] = 'ROBOTS_DENIED'; continue; }
            usleep(1_000_000);
            try {
                $page = $fetcher->fetch($url);
                if (strlen($page['html']) > 500_000) { $failures[] = 'PAGE_TOO_LARGE'; continue; }
                $pages[] = ['url' => $page['url'], 'html' => $page['html'], 'retrieved_at' => $page['retrieved_at']];
            } catch (WebsiteFetchException $e) { $failures[] = $e->reason; }
        }
        return $pages;
    }

    public function links(string $baseUrl, string $html): array
    {
        $dom = new DOMDocument();
        $prior = libxml_use_internal_errors(true);
        $dom->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prior);
        $base = parse_url($baseUrl);
        $found = [];
        foreach ((new DOMXPath($dom))->query('//a[@href]') as $anchor) {
            $href = trim($anchor->getAttribute('href'));
            if (! preg_match('~(^|/)(about|services?|contact)([/.-]|$)~i', $href)) continue;
            if (str_starts_with($href, '/')) $url = $base['scheme'].'://'.$base['host'].$href;
            elseif (preg_match('~^https?://~i', $href)) $url = $href;
            elseif (preg_match('~^(?:\./)?(?:about|services?|contact)(?:[/.-]|$)~i', $href)) $url = $base['scheme'].'://'.$base['host'].'/'.ltrim(preg_replace('~^\./~', '', $href), '/');
            else continue;
            $parts = parse_url($url);
            if (! is_array($parts) || strtolower($parts['host'] ?? '') !== strtolower($base['host']) || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])) continue;
            $url = strtok($url, '#');
            if ($url !== $baseUrl) $found[$url] = $url;
        }
        $priority = ['contact' => [], 'service' => [], 'about' => []];
        foreach ($found as $url) foreach (array_keys($priority) as $kind) if (str_contains(strtolower((string) parse_url($url, PHP_URL_PATH)), $kind)) { $priority[$kind][] = $url; break; }
        return array_slice(array_merge(...array_values($priority)), 0, 12);
    }
}
