<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_default_development_page_is_not_public(): void
    {
        $response = $this->get('/');

        $response->assertNotFound();
    }
}
