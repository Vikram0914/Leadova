<?php

namespace App\Services\Intelligence;

use DOMDocument;
use DOMXPath;

final class AuditAnalyzer
{
    public function analyzeChannelLinks(array $pages): array
    {
        if (! $pages) return [];
        $hosts = ['instagram.com', 'facebook.com', 'youtube.com', 'linkedin.com', 'wa.me'];
        foreach ($pages as $page) {
            $dom = new DOMDocument();
            $previous = libxml_use_internal_errors(true);
            $dom->loadHTML($page['html'], LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            foreach ((new DOMXPath($dom))->query('//a[@href]') as $link) {
                $host = strtolower((string) parse_url($link->getAttribute('href'), PHP_URL_HOST));
                if (! $host) continue;
                foreach ($hosts as $channel) {
                    if ($host !== $channel && ! str_ends_with($host, '.'.$channel)) continue;
                    return [[
                        'key' => 'online_channel_link_observed', 'title' => 'Online channel link observed',
                        'severity' => 'info', 'state' => 'observed', 'confidence' => 'medium',
                        'summary' => 'A link to '.$channel.' was found on a checked business website page. This does not verify campaign activity or account ownership.',
                        'recommendation' => 'Review the linked channel manually before discussing marketing needs.',
                        'source_url' => $page['url'], 'retrieved_at' => $page['retrieved_at'],
                    ]];
                }
            }
        }
        return [[
            'key' => 'online_channel_link_not_found', 'title' => 'Online channel link not found on checked pages',
            'severity' => 'info', 'state' => 'not-found-in-check', 'confidence' => 'low',
            'summary' => 'No Instagram, Facebook, YouTube, LinkedIn, or WhatsApp link was found in the HTML of '.count($pages).' checked page(s). This does not establish that the business has no digital marketing.',
            'recommendation' => 'Confirm marketing channels with the business before proposing a service.',
            'source_url' => $pages[0]['url'], 'retrieved_at' => $pages[0]['retrieved_at'],
        ]];
    }

    public function analyzeBrowserPages(string $service, array $pages): array
    {
        if ($service !== 'website' || ! $pages) return [];
        $findings = [];
        $contactPage = null;
        foreach ($pages as $page) {
            $url = strtolower((string) ($page['url'] ?? ''));
            if (preg_match('~/(contact|enquiry|inquiry)(/|[.?#]|$)~', $url)) { $contactPage = $page; break; }
        }
        if ($contactPage) {
            $findings[] = [
                'key' => 'contact_page_observed', 'title' => 'Contact page observed', 'severity' => 'info',
                'state' => 'observed', 'confidence' => 'high', 'source_url' => $contactPage['url'],
                'retrieved_at' => $contactPage['retrieved_at'],
                'summary' => 'A contact page was rendered in the bounded browser inspection.',
                'recommendation' => '',
            ];
        }
        foreach ($pages as $page) {
            if ((int) ($page['contact_forms'] ?? 0) < 1) continue;
            $findings[] = [
                'key' => 'contact_form_observed', 'title' => 'Contact form observed', 'severity' => 'info',
                'state' => 'observed', 'confidence' => 'medium', 'source_url' => $page['url'],
                'retrieved_at' => $page['retrieved_at'],
                'summary' => 'A rendered page contained a form with an email input or message field. Submission was not tested.',
                'recommendation' => '',
            ];
            break;
        }
        return $findings;
    }

    public function analyze(string $service, ?array $page): array
    {
        if (in_array($service, ['google-ads', 'meta-ads'], true)) return $this->marketingSignals($service, $page);
        if ($service === 'business-profile') return [[
            'key' => 'profile_unverified', 'title' => 'Business profile could not be verified', 'severity' => 'info',
            'recommendation' => 'Connect an approved profile source or confirm the profile manually.',
            'state' => 'unable-to-verify', 'confidence' => 'low', 'summary' => 'This check has no approved business-profile verification source.',
        ]];
        if (! $page) return [];
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML($page['html'], LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($dom);
        $findings = [];
        $add = function (string $key, string $title, string $severity, string $state, string $summary, string $recommendation = '') use (&$findings): void {
            $findings[] = compact('key', 'title', 'severity', 'state', 'summary', 'recommendation') + ['confidence' => $state === 'observed' ? 'high' : 'medium'];
        };
        if ($service === 'website') {
            $add('website_reachable', 'Website homepage responded', 'info', 'observed', 'The homepage returned HTML during this dated check.');
            if (! str_starts_with($page['url'], 'https://')) $add('https_missing', 'Homepage was checked over HTTP', 'high', 'observed', 'The submitted homepage URL used HTTP.', 'Use HTTPS with a valid certificate.');
            if (! $this->meta($xpath, 'viewport')) $add('viewport_missing', 'Mobile viewport declaration not found', 'medium', 'not-found-in-check', 'No viewport meta tag was found in the fetched homepage HTML.', 'Add a responsive viewport declaration and review mobile layout.');
            if ($xpath->query('//form')->length > 0) $add('homepage_form_observed', 'Homepage form observed', 'info', 'observed', 'The fetched homepage HTML contained a form; submission and delivery were not tested.');
        }
        if ($service === 'seo') {
            if (! trim((string) $xpath->evaluate('string(//title[1])'))) $add('title_missing', 'Page title not found', 'high', 'not-found-in-check', 'No non-empty title was found in the fetched homepage HTML.', 'Add a descriptive homepage title.');
            if (! $this->meta($xpath, 'description')) $add('description_missing', 'Meta description not found', 'medium', 'not-found-in-check', 'No description meta tag was found in the fetched homepage HTML.', 'Add a concise description aligned with the business.');
            if ($xpath->query('//h1')->length === 0) $add('h1_missing', 'Main heading not found', 'medium', 'not-found-in-check', 'No H1 was found in the fetched homepage HTML.', 'Add a clear primary heading.');
            $robots = mb_strtolower($this->meta($xpath, 'robots'));
            if (str_contains($robots, 'noindex')) $add('noindex_observed', 'Noindex directive observed', 'high', 'observed', 'The homepage robots meta tag contained noindex.', 'Confirm whether search exclusion is intended.');
            $canonical = $xpath->query('//link[translate(@rel,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="canonical"]');
            if ($canonical->length === 0) $add('canonical_not_found', 'Canonical link not found in homepage HTML', 'info', 'not-found-in-check', 'No canonical link element was found in this homepage response.', 'Review canonical URL strategy for the homepage.');
            $images = $xpath->query('//img');
            $missingAlt = 0;
            foreach ($images as $image) if (! $image->hasAttribute('alt')) $missingAlt++;
            if ($missingAlt > 0) $add('image_alt_not_found', 'Image alt attributes missing', 'medium', 'not-found-in-check', $missingAlt.' of '.$images->length.' homepage image elements had no alt attribute.', 'Add meaningful alt text or an empty alt attribute for decorative images.');
            if ($xpath->query('//script[@type="application/ld+json"]')->length > 0) $add('structured_data_observed', 'Structured data script observed', 'info', 'observed', 'The homepage HTML contained a JSON-LD script; its validity was not verified.');
            $host = strtolower((string) parse_url($page['url'], PHP_URL_HOST));
            $internalLinks = 0;
            foreach ($xpath->query('//a[@href]') as $link) {
                $href = trim($link->getAttribute('href'));
                if (str_starts_with($href, '/') && ! str_starts_with($href, '//')) $internalLinks++;
                elseif (preg_match('~^https?://~i', $href) && strtolower((string) parse_url($href, PHP_URL_HOST)) === $host) $internalLinks++;
            }
            if ($internalLinks === 0) $add('internal_links_not_found', 'Internal links not found in homepage HTML', 'info', 'not-found-in-check', 'No same-site links were found in this homepage response; client-rendered navigation was not assessed.', 'Review whether visitors and crawlers can navigate to important pages.');
            if (! array_intersect(['title_missing', 'description_missing', 'h1_missing'], array_column($findings, 'key'))) $add('seo_basics_observed', 'Homepage SEO basics observed', 'info', 'observed', 'Title, description, and H1 were present in the fetched homepage HTML.');
        }
        return $findings;
    }

    private function meta(DOMXPath $xpath, string $name): string
    {
        foreach ($xpath->query('//meta[@name]') as $node) if (strtolower($node->getAttribute('name')) === $name) return trim($node->getAttribute('content'));
        return '';
    }

    private function marketingSignals(string $service, ?array $page): array
    {
        $findings = [[
            'key' => 'advertising_unverified', 'title' => 'Advertising activity could not be verified', 'severity' => 'info',
            'recommendation' => 'Ask the business about its current campaigns and goals, or review an approved account or transparency source before proposing an advertising plan.',
            'state' => 'unable-to-verify', 'confidence' => 'low',
            'summary' => 'The business website and place listing do not establish whether paid campaigns exist, perform well, or are needed.',
        ]];
        if (! $page) return $findings;

        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML($page['html'], LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($dom);
        $bodyText = [];
        foreach ($xpath->query('//body//text()') as $node) $bodyText[] = trim($node->textContent);
        $text = mb_strtolower(preg_replace('/\s+/u', ' ', implode(' ', $bodyText)));
        $links = [];
        foreach ($xpath->query('//a[@href]') as $link) {
            $links[] = ['href' => $link->getAttribute('href'), 'text' => mb_strtolower(trim($link->textContent))];
        }
        $inquiry = $xpath->query('//form')->length > 0;
        foreach ($links as $link) {
            if (preg_match('~^(tel:|mailto:|https?://(wa\.me|api\.whatsapp\.com)/)~i', $link['href'])) $inquiry = true;
        }
        if ($inquiry) $findings[] = [
            'key' => 'marketing_inquiry_path_observed', 'title' => 'Customer inquiry path observed on website',
            'severity' => 'info', 'state' => 'observed', 'confidence' => 'medium',
            'summary' => 'The checked homepage contains a form or direct phone, email, or WhatsApp link. Delivery and conversion were not tested.',
            'recommendation' => 'If the business wants more inquiries, confirm the destination works and discuss campaign goals, budget, and measurement.',
        ];
        if ($service === 'meta-ads') {
            foreach ($links as $link) {
                $host = strtolower((string) parse_url($link['href'], PHP_URL_HOST));
                if (! in_array($host, ['facebook.com', 'www.facebook.com', 'instagram.com', 'www.instagram.com'], true)) continue;
                $findings[] = [
                    'key' => 'meta_channel_link_observed', 'title' => 'Meta channel link observed on website',
                    'severity' => 'info', 'state' => 'observed', 'confidence' => 'medium',
                    'summary' => 'The checked homepage links to Facebook or Instagram. This does not prove account ownership, ad activity, or campaign performance.',
                    'recommendation' => 'Confirm the linked account belongs to the business and ask about its marketing goals before proposing Meta Ads.',
                ];
                break;
            }
        }
        if ($service === 'google-ads' && preg_match('/\b(book now|request a quote|get a quote|contact us|enquire now|inquire now)\b/u', $text)) $findings[] = [
            'key' => 'marketing_call_to_action_observed', 'title' => 'Inquiry call to action observed',
            'severity' => 'info', 'state' => 'observed', 'confidence' => 'medium',
            'summary' => 'The checked homepage includes an inquiry call to action. Its effectiveness and the business demand for paid search were not verified.',
            'recommendation' => 'Confirm this action works and discuss search demand, conversion tracking, and budget with the business before proposing Google Ads.',
        ];
        return $findings;
    }
}
