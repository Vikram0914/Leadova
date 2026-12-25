<?php

namespace Tests\Unit;

use App\Services\Discovery\GeoapifyProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GeoapifyProviderTest extends TestCase
{
    public function test_it_normalizes_real_provider_fields_and_filters_keyword(): void
    {
        config(['services.geoapify.key' => 'test-key']);
        Http::fake([
            'api.geoapify.com/v1/geocode/search*' => Http::response(['results' => [['place_id' => 'chennai-area', 'country_code' => 'in', 'state' => 'Tamil Nadu', 'city' => 'Chennai', 'suburb' => 'Adyar', 'postcode' => '600020']]]),
            'api.geoapify.com/v2/places*' => Http::response(['features' => [
                ['properties' => ['place_id' => 'osm-123', 'name' => 'Bayleaf Bakery', 'city' => 'Chennai', 'suburb' => 'Adyar', 'postcode' => '600020', 'street' => 'Sardar Patel Road', 'housenumber' => '12', 'formatted' => '12 Sardar Patel Road, Adyar, Chennai, Tamil Nadu 600020, India', 'website' => 'https://example.test', 'osm_type' => 'node', 'osm_id' => 123, 'contact' => ['phone' => '+919876543210']]],
                ['properties' => ['place_id' => 'osm-124', 'name' => 'Other Store', 'city' => 'Chennai', 'postcode' => '600020']],
            ]]),
        ]);
        $result = app(GeoapifyProvider::class)->search((object) ['pin' => '600020', 'area' => 'Adyar', 'city' => 'Chennai', 'state' => 'Tamil Nadu', 'category' => 'Bakery', 'keywords' => 'Bayleaf', 'result_limit' => 10]);
        $this->assertCount(1, $result['items']);
        $this->assertSame('osm-123', $result['items'][0]['external_id']);
        $this->assertSame('https://www.openstreetmap.org/node/123', $result['items'][0]['source_url']);
        $this->assertSame('12 Sardar Patel Road, Adyar, Chennai, Tamil Nadu 600020, India', $result['items'][0]['full_address']);
        $this->assertSame(2, $result['request_count']);
        Http::assertSentCount(2);
    }

    public function test_all_businesses_uses_broad_categories_and_preserves_provider_industry(): void
    {
        config(['services.geoapify.key' => 'test-key']);
        Http::fake([
            'api.geoapify.com/v1/geocode/search*' => Http::response(['results' => [['place_id' => 'chennai-area', 'country_code' => 'in', 'state' => 'Tamil Nadu', 'city' => 'Chennai']]]),
            'api.geoapify.com/v2/places*' => Http::response(['features' => [
                ['properties' => ['place_id' => 'osm-201', 'name' => 'North Clinic', 'categories' => ['healthcare.clinic'], 'city' => 'Chennai', 'contact' => ['phone' => '+919876543210']]],
                ['properties' => ['place_id' => 'osm-202', 'name' => 'South Cafe', 'categories' => ['catering.cafe'], 'city' => 'Chennai', 'contact' => ['phone' => '+919876543211']]],
            ]]),
        ]);

        $result = app(GeoapifyProvider::class)->search((object) ['pin' => '', 'area' => '', 'city' => 'Chennai', 'state' => 'Tamil Nadu', 'category' => 'All businesses', 'keywords' => '', 'result_limit' => 20]);

        $this->assertSame(['Healthcare', 'Food & drink'], array_column($result['items'], 'industry'));
        Http::assertSent(fn ($request) => str_contains($request->url(), '/v2/places')
            && str_contains($request->data()['categories'], 'healthcare')
            && str_contains($request->data()['categories'], 'catering'));
    }

    public function test_it_reads_nested_osm_provenance_and_rejects_unrecognized_source_ids(): void
    {
        config(['services.geoapify.key' => 'test-key']);
        Http::fake([
            'api.geoapify.com/v1/geocode/search*' => Http::response(['results' => [['place_id' => 'chennai-area', 'country_code' => 'in', 'state' => 'Tamil Nadu', 'city' => 'Chennai']]]),
            'api.geoapify.com/v2/places*' => Http::response(['features' => [
                ['properties' => ['place_id' => 'osm-401', 'name' => 'Nested Source', 'datasource' => ['raw' => ['osm_type' => 'n', 'osm_id' => 401]], 'contact' => ['phone' => '+919876543210']]],
                ['properties' => ['place_id' => 'other-402', 'name' => 'Unverified Source', 'datasource' => ['raw' => ['osm_type' => 'unknown', 'osm_id' => 402]], 'contact' => ['phone' => '+919876543211']]],
            ]]),
        ]);
        $result = app(GeoapifyProvider::class)->search((object) ['pin' => '', 'area' => '', 'city' => 'Chennai', 'state' => 'Tamil Nadu', 'category' => 'All businesses', 'keywords' => '', 'result_limit' => 20]);
        $this->assertSame('https://www.openstreetmap.org/node/401', $result['items'][0]['source_url']);
        $this->assertNull($result['items'][1]['source_url']);
    }

    public function test_provider_website_must_be_a_public_http_url(): void
    {
        config(['services.geoapify.key' => 'test-key']);
        Http::fake([
            'api.geoapify.com/v1/geocode/search*' => Http::response(['results' => [['place_id' => 'chennai-area', 'country_code' => 'in', 'state' => 'Tamil Nadu', 'city' => 'Chennai']]]),
            'api.geoapify.com/v2/places*' => Http::response(['features' => [
                ['properties' => ['place_id' => 'osm-301', 'name' => 'Unsafe Scheme', 'website' => 'javascript:alert(1)', 'contact' => ['phone' => '+919876543210']]],
                ['properties' => ['place_id' => 'osm-302', 'name' => 'Private Host', 'website' => 'http://127.0.0.1/admin', 'contact' => ['phone' => '+919876543211']]],
                ['properties' => ['place_id' => 'osm-303', 'name' => 'Public Website', 'website' => 'https://example.com/contact', 'contact' => ['phone' => '+919876543212']]],
            ]]),
        ]);
        $result = app(GeoapifyProvider::class)->search((object) ['pin' => '', 'area' => '', 'city' => 'Chennai', 'state' => 'Tamil Nadu', 'category' => 'All businesses', 'keywords' => '', 'result_limit' => 20]);
        $this->assertSame([null, null, 'https://example.com/contact'], array_column($result['items'], 'website'));
    }

    public function test_repeat_search_skips_existing_place_ids_and_uses_offset(): void
    {
        config(['services.geoapify.key' => 'test-key']);
        Schema::create('business_aliases', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('workspace_id');
            $table->string('provider_key'); $table->string('external_id');
        });
        DB::table('business_aliases')->insert(['workspace_id' => 1, 'provider_key' => 'geoapify', 'external_id' => 'known-1']);
        Http::fake([
            'api.geoapify.com/v1/geocode/search*' => Http::response(['results' => [['place_id' => 'chennai-area', 'country_code' => 'in', 'state' => 'Tamil Nadu', 'city' => 'Chennai']]]),
            'api.geoapify.com/v2/places*' => Http::response(['features' => [
                ['properties' => ['place_id' => 'known-1', 'name' => 'Known', 'contact' => ['phone' => '+919876543210']]],
                ['properties' => ['place_id' => 'new-2', 'name' => 'New', 'contact' => ['phone' => '+919876543211']]],
                ['properties' => ['place_id' => 'new-2', 'name' => 'New', 'contact' => ['phone' => '+919876543211']]],
            ]]),
        ]);
        $result = app(GeoapifyProvider::class)->search((object) ['workspace_id' => 1, 'provider_offset' => 20, 'pin' => '', 'area' => '', 'city' => 'Chennai', 'state' => 'Tamil Nadu', 'category' => 'All businesses', 'keywords' => '', 'result_limit' => 20]);
        $this->assertSame(['new-2'], array_column($result['items'], 'external_id'));
        Http::assertSent(fn ($request) => str_contains($request->url(), '/v2/places') && (int) $request->data()['offset'] === 20);
    }

    public function test_public_institutions_are_skipped_before_filling_result_limit(): void
    {
        config(['services.geoapify.key' => 'test-key']);
        Http::fake([
            'api.geoapify.com/v1/geocode/search*' => Http::response(['results' => [['place_id' => 'chennai-area', 'country_code' => 'in', 'state' => 'Tamil Nadu', 'city' => 'Chennai']]]),
            'api.geoapify.com/v2/places*' => Http::response(['features' => [
                ['properties' => ['place_id' => 'public-1', 'name' => 'IIT Madras', 'categories' => ['education.university']]],
                ['properties' => ['place_id' => 'public-2', 'name' => 'GH Chennai', 'categories' => ['healthcare.hospital']]],
                ['properties' => ['place_id' => 'private-1', 'name' => 'Bayleaf Bakehouse', 'categories' => ['commercial.food_and_drink.bakery'], 'contact' => ['phone' => '+919876543210']]],
                ['properties' => ['place_id' => 'private-2', 'name' => 'Apollo Clinic', 'categories' => ['healthcare.clinic'], 'contact' => ['phone' => '+919876543211']]],
            ]]),
        ]);
        $result = app(GeoapifyProvider::class)->search((object) ['pin' => '', 'area' => '', 'city' => 'Chennai', 'state' => 'Tamil Nadu', 'category' => 'All businesses', 'keywords' => '', 'result_limit' => 20]);
        $this->assertSame(['Bayleaf Bakehouse', 'Apollo Clinic'], array_column($result['items'], 'name'));
    }

    public function test_zone_only_location_is_not_presented_as_full_street_address(): void
    {
        config(['services.geoapify.key' => 'test-key']);
        Http::fake([
            'api.geoapify.com/v1/geocode/search*' => Http::response(['results' => [['place_id' => 'chennai-area', 'country_code' => 'in', 'state' => 'Tamil Nadu', 'city' => 'Chennai']]]),
            'api.geoapify.com/v2/places*' => Http::response(['features' => [
                ['properties' => ['place_id' => 'osm-zone', 'name' => 'Example Shop', 'address_line1' => 'Zone 6', 'formatted' => 'Zone 6, Chennai, Tamil Nadu, India', 'contact' => ['phone' => '+919876543210']]],
            ]]),
        ]);
        $result = app(GeoapifyProvider::class)->search((object) ['pin' => '', 'area' => '', 'city' => 'Chennai', 'state' => 'Tamil Nadu', 'category' => 'All businesses', 'keywords' => '', 'result_limit' => 20]);
        $this->assertNull($result['items'][0]['full_address']);
    }

    public function test_search_keeps_scanning_past_places_without_phone_before_filling_requested_leads(): void
    {
        config(['services.geoapify.key' => 'test-key']);
        Http::fake([
            'api.geoapify.com/v1/geocode/search*' => Http::response(['results' => [['place_id' => 'kolathur', 'country_code' => 'in', 'state' => 'Tamil Nadu', 'city' => 'Chennai', 'suburb' => 'Kolathur']]]),
            'api.geoapify.com/v2/places*' => Http::response(['features' => [
                ['properties' => ['place_id' => 'no-phone', 'name' => 'First Restaurant']],
                ['properties' => ['place_id' => 'bad-phone', 'name' => 'Second Restaurant', 'contact' => ['phone' => '123']]],
                ['properties' => ['place_id' => 'reachable', 'name' => 'Third Restaurant', 'contact' => ['phone_other' => ['+919876543210']]]],
            ]]),
        ]);

        $result = app(GeoapifyProvider::class)->search((object) ['pin' => '', 'area' => 'Kolathur', 'city' => 'Chennai', 'state' => 'Tamil Nadu', 'category' => 'Restaurant', 'keywords' => '', 'result_limit' => 1]);
        $this->assertSame(['reachable'], array_column($result['items'], 'external_id'));
        $this->assertSame(3, $result['provider_count']);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/v2/places') && (int) $request->data()['limit'] === 100
            && str_contains($request->data()['categories'], 'catering.fast_food'));
    }

    public function test_location_selection_uses_matching_area_instead_of_first_city_result(): void
    {
        config(['services.geoapify.key' => 'test-key']);
        Http::fake([
            'api.geoapify.com/v1/geocode/search*' => Http::response(['results' => [
                ['place_id' => 'wrong-area', 'country_code' => 'in', 'state' => 'Tamil Nadu', 'city' => 'Chennai', 'suburb' => 'Adyar'],
                ['place_id' => 'right-area', 'country_code' => 'in', 'state' => 'Tamil Nadu', 'city' => 'Chennai', 'suburb' => 'Kolathur'],
            ]]),
            'api.geoapify.com/v2/places*' => Http::response(['features' => []]),
        ]);
        app(GeoapifyProvider::class)->search((object) ['pin' => '', 'area' => 'Kolathur', 'city' => 'Chennai', 'state' => 'Tamil Nadu', 'category' => 'All businesses', 'keywords' => '', 'result_limit' => 20]);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/v2/places') && $request->data()['filter'] === 'place:right-area');
    }
}
