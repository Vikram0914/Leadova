<?php

namespace Tests\Unit;

use App\Services\Discovery\WebsiteContactFinder;
use Tests\TestCase;

class WebsiteContactFinderTest extends TestCase
{
    public function test_it_extracts_only_published_contact_paths_with_page_provenance(): void
    {
        $items = app(WebsiteContactFinder::class)->extractPage([
            'url' => 'https://bakery.example/contact',
            'html' => '<a href="mailto:hello@bakery.example?subject=Hi">Email</a><a href="tel:+91 44 1234 5678">Call</a><a href="https://instagram.com/bakery">Instagram</a><form><input name="email"><textarea></textarea></form><a href="mailto:not-an-email">Bad</a>',
        ]);
        $this->assertCount(4, $items);
        $this->assertSame(['email','phone','social','website-form'], array_column($items, 'channel'));
        $this->assertSame('hello@bakery.example', $items[0]['value']);
        $this->assertSame('https://bakery.example/contact', $items[0]['source_url']);
    }
}
