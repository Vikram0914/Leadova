<?php

namespace Tests\Unit;

use App\Services\Discovery\BrowserPageCollector;
use PHPUnit\Framework\TestCase;

final class BrowserPageCollectorTest extends TestCase
{
    public function test_it_selects_relevant_same_host_pages_and_rejects_unsafe_links(): void
    {
        $html = '<a href="/contact">Contact</a><a href="https://example.com/about">About</a>'
            .'<a href="/services">Services</a><a href="https://evil.example/contact">Other</a>'
            .'<a href="https://example.com:8080/contact">Port</a><a href="/contact#team">Duplicate</a>';
        $links = (new BrowserPageCollector())->links('https://example.com/', $html);

        $this->assertSame([
            'https://example.com/contact',
            'https://example.com/services',
            'https://example.com/about',
        ], $links);
    }
}
