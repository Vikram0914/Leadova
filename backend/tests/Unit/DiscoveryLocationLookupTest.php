<?php

namespace Tests\Unit;

use App\Services\Discovery\DiscoveryLocationLookup;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DiscoveryLocationLookupTest extends TestCase
{
    public function test_it_filters_suggestions_by_indian_state_and_city(): void
    {
        config(['services.geoapify.key' => 'test-key']);
        Cache::flush();
        Http::fake(['api.geoapify.com/v1/geocode/autocomplete*' => Http::response(['results' => [
            ['suburb' => 'Adyar', 'city' => 'Chennai', 'state' => 'Tamil Nadu', 'country_code' => 'in'],
            ['suburb' => 'Adyar', 'city' => 'Chennai', 'state' => 'Tamil Nadu', 'country_code' => 'in'],
            ['suburb' => 'Adyar', 'city' => 'Bengaluru', 'state' => 'Karnataka', 'country_code' => 'in'],
            ['suburb' => 'Adyar', 'city' => 'Chennai', 'state' => 'Tamil Nadu', 'country_code' => 'us'],
        ]])]);

        $locations = app(DiscoveryLocationLookup::class);
        $this->assertSame(['Adyar'], $locations->suggestions('area', 'Adyar', 'Tamil Nadu', 'Chennai'));
        $this->assertTrue($locations->matches('area', 'Adyar', 'Tamil Nadu', 'Chennai'));
        $this->assertFalse($locations->matches('area', 'Invented Place', 'Tamil Nadu', 'Chennai'));
        Http::assertSentCount(2);
    }

    public function test_it_suggests_states_and_cities_outside_tamil_nadu(): void
    {
        config(['services.geoapify.key' => 'test-key']);
        Cache::flush();
        Http::fake(['api.geoapify.com/v1/geocode/autocomplete*' => Http::response(['results' => [
            ['state' => 'Karnataka', 'city' => 'Bengaluru', 'country_code' => 'in'],
            ['state' => 'Kerala', 'city' => 'Kochi', 'country_code' => 'in'],
        ]])]);

        $locations = app(DiscoveryLocationLookup::class);
        $this->assertSame(['Karnataka', 'Kerala'], $locations->suggestions('state', 'Kar', null, null));
        $this->assertSame(['Bengaluru'], $locations->suggestions('city', 'Beng', 'Karnataka', null));
        $this->assertTrue($locations->matches('city', 'Bengaluru', 'Karnataka', null));
        $this->assertFalse($locations->matches('city', 'Kochi', 'Karnataka', null));
    }

    public function test_pin_suggestions_fill_location_only_from_matching_indian_results(): void
    {
        config(['services.geoapify.key' => 'test-key']);
        Cache::flush();
        Http::fake(['api.geoapify.com/v1/geocode/autocomplete*' => Http::response(['results' => [
            ['postcode' => '600020', 'suburb' => 'Adyar', 'city' => 'Chennai', 'state' => 'Tamil Nadu', 'country_code' => 'in'],
            ['postcode' => '600021', 'suburb' => 'Washermanpet', 'city' => 'Chennai', 'state' => 'Tamil Nadu', 'country_code' => 'in'],
            ['postcode' => '560001', 'city' => 'Bengaluru', 'state' => 'Karnataka', 'country_code' => 'in'],
            ['postcode' => '600022', 'city' => 'Chennai', 'state' => 'Tamil Nadu', 'country_code' => 'us'],
        ]])]);

        $this->assertSame([
            ['main' => '600020', 'sub' => 'Adyar, Chennai, Tamil Nadu', 'fill' => ['area' => 'Adyar', 'city' => 'Chennai', 'state' => 'Tamil Nadu']],
            ['main' => '600021', 'sub' => 'Washermanpet, Chennai, Tamil Nadu', 'fill' => ['area' => 'Washermanpet', 'city' => 'Chennai', 'state' => 'Tamil Nadu']],
        ], app(DiscoveryLocationLookup::class)->pins('600', 'Tamil Nadu', 'Chennai'));
    }

    public function test_city_suggestions_can_fill_state_without_a_preselected_state(): void
    {
        config(['services.geoapify.key' => 'test-key']);
        Cache::flush();
        Http::fake(['api.geoapify.com/v1/geocode/autocomplete*' => Http::response(['results' => [
            ['city' => 'Kochi', 'state' => 'Kerala', 'country_code' => 'in'],
            ['city' => 'Kochi', 'state' => 'Kerala', 'country_code' => 'in'],
            ['city' => 'Kochi', 'state' => 'Kerala', 'country_code' => 'us'],
        ]])]);

        $this->assertSame([
            ['main' => 'Kochi', 'sub' => 'Kerala, India', 'fill' => ['state' => 'Kerala']],
        ], app(DiscoveryLocationLookup::class)->cities('Kochi', null));
    }

    public function test_area_suggestions_include_only_matching_city_and_valid_pin(): void
    {
        config(['services.geoapify.key' => 'test-key']);
        Cache::flush();
        Http::fake(['api.geoapify.com/v1/geocode/autocomplete*' => Http::response(['results' => [
            ['suburb' => 'Adyar', 'postcode' => '600020', 'city' => 'Chennai', 'state' => 'Tamil Nadu', 'country_code' => 'in'],
            ['suburb' => 'Adyar', 'postcode' => '560020', 'city' => 'Bengaluru', 'state' => 'Karnataka', 'country_code' => 'in'],
        ]])]);

        $this->assertSame([
            ['main' => 'Adyar', 'sub' => 'Chennai · 600020', 'fill' => ['pin' => '600020']],
        ], app(DiscoveryLocationLookup::class)->areas('Adyar', 'Tamil Nadu', 'Chennai'));
    }
}
