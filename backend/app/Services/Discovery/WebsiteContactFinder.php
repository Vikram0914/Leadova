<?php

namespace App\Services\Discovery;

use App\Services\Intelligence\SafeWebsiteFetcher;
use DOMDocument;
use DOMXPath;

final class WebsiteContactFinder
{
    public function find(string $website, SafeWebsiteFetcher $fetcher): array
    {
        $parts = parse_url($website);
        $robotsUrl = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').'/robots.txt';
        $robots = $fetcher->fetchRobots($robotsUrl);
        $policy = new RobotsPolicy();
        if (! $policy->allows($robots['body'], $website)) throw new \App\Services\Intelligence\WebsiteFetchException('ROBOTS_DENIED', 'The website disallows this contact check.');
        usleep(1_000_000);
        $pages = [$fetcher->fetch($website)];
        $contactUrl = $this->contactPageUrl($pages[0]);
        if ($contactUrl && $policy->allows($robots['body'], $contactUrl)) {
            usleep(1_000_000);
            try { $pages[] = $fetcher->fetch($contactUrl); }
            catch (\App\Services\Intelligence\WebsiteFetchException) { /* Homepage evidence remains usable. */ }
        }
        $found = [];
        foreach ($pages as $page) {
            foreach ($this->extractPage($page) as $item) $found[$item['channel'].':'.$item['value']] = $item;
        }
        return array_slice(array_values($found), 0, 20);
    }

    public function extractPage(array $page): array
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML($page['html'], LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($dom);
        $found = [];
        foreach ($xpath->query('//a[@href]') as $anchor) {
            $href = trim($anchor->getAttribute('href'));
            if (str_starts_with(strtolower($href), 'mailto:')) {
                $value = rawurldecode(explode('?', substr($href, 7), 2)[0]);
                if (filter_var($value, FILTER_VALIDATE_EMAIL)) $found['email:'.strtolower($value)] = ['channel' => 'email', 'value' => $value, 'source_url' => $page['url']];
            }
            if (str_starts_with(strtolower($href), 'tel:')) {
                $value = preg_replace('/[^\d+]/', '', substr($href, 4));
                if (strlen($value) >= 8 && strlen($value) <= 16) $found['phone:'.$value] = ['channel' => 'phone', 'value' => $value, 'source_url' => $page['url']];
            }
            $socialHost = strtolower((string) parse_url($href, PHP_URL_HOST));
            if (in_array($socialHost, ['www.instagram.com','instagram.com','www.facebook.com','facebook.com','www.linkedin.com','linkedin.com'], true)) {
                $clean = strtok($href, '?#');
                if ($clean && filter_var($clean, FILTER_VALIDATE_URL)) $found['social:'.$clean] = ['channel' => 'social', 'value' => $clean, 'source_url' => $page['url']];
            }
        }
        if ($xpath->query('//form[.//input[@type="email" or @name="email"] or .//textarea]')->length > 0) {
            $found['form:'.$page['url']] = ['channel' => 'website-form', 'value' => $page['url'], 'source_url' => $page['url']];
        }
        return array_values($found);
    }

    private function contactPageUrl(array $page): ?string
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML($page['html'], LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($dom);
        $base = parse_url($page['url']);
        foreach ($xpath->query('//a[@href]') as $anchor) {
            $href = trim($anchor->getAttribute('href'));
            if (! preg_match('~(^|/)contact([/-]|$)~i', $href)) continue;
            if (str_starts_with($href, '/')) $candidate = $base['scheme'].'://'.$base['host'].$href;
            elseif (preg_match('~^https?://~i', $href)) $candidate = $href;
            else continue;
            $parts = parse_url($candidate);
            if (is_array($parts) && strtolower($parts['host'] ?? '') === strtolower($base['host'] ?? '')) return $candidate;
        }
        return null;
    }
}
