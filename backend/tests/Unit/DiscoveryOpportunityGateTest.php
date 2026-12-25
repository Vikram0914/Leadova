<?php

namespace Tests\Unit;

use App\Services\Discovery\DiscoveryManager;
use App\Services\Discovery\DiscoveryOpportunityGate;
use App\Services\Intelligence\AuditAnalyzer;
use App\Services\Intelligence\OpportunityScorer;
use App\Services\Intelligence\SafeWebsiteFetcher;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class DiscoveryOpportunityGateTest extends TestCase
{
    public function test_phone_and_supported_gap_are_required_before_promotion(): void
    {
        $gate = app(DiscoveryOpportunityGate::class);
        $this->assertFalse($gate->hasScorableEvidence([['key' => 'advertising_unverified', 'state' => 'unable-to-verify']]));
        $this->assertTrue($gate->hasScorableEvidence([['key' => 'website_not_listed', 'state' => 'not-found-in-check']]));
        $this->expectExceptionMessage('NO_SUPPORTED_OPPORTUNITY');
        $gate->promote(1, 1, ['phone' => '+919876543210'], [], app(DiscoveryManager::class), app(OpportunityScorer::class));
    }

    public function test_approved_phone_and_missing_website_field_promote_with_evidence_and_score(): void
    {
        $this->tables();
        DB::table('workspaces')->insert(['id' => 1, 'retention_days' => 365]);
        DB::table('source_storage_approvals')->insert([
            'workspace_id' => 1, 'provider_key' => 'geoapify', 'source_host' => 'www.openstreetmap.org',
            'license_reference' => 'OpenStreetMap ODbL 1.0; Geoapify Places',
            'allowed_fields' => json_encode(['name', 'industry', 'area', 'city', 'state', 'country', 'pin', 'phone', 'website']),
            'terms_url' => 'https://www.geoapify.com/terms-and-conditions/', 'retention_days' => 365,
            'expires_at' => now('UTC')->addMonth(),
        ]);
        $item = [
            'external_id' => 'geo-1', 'name' => 'Example Bakery', 'industry' => 'Bakery',
            'area' => 'Adyar', 'city' => 'Chennai', 'state' => 'Tamil Nadu', 'country' => 'India', 'pin' => null,
            'website' => null, 'website_listed' => false, 'phone' => '+919876543210', 'email' => null,
            'full_address' => null, 'source_url' => 'https://www.openstreetmap.org/node/123',
            'retrieved_at' => now('UTC')->format('Y-m-d H:i:s.u'),
        ];
        $gate = app(DiscoveryOpportunityGate::class);
        $assessment = $gate->inspect(1, $item, app(SafeWebsiteFetcher::class), app(AuditAnalyzer::class));
        $this->assertCount(1, $assessment);
        $id = $gate->promote(1, 7, $item, $assessment, app(DiscoveryManager::class), app(OpportunityScorer::class));
        $this->assertSame(1, DB::table('businesses')->where('id', $id)->count());
        $this->assertSame(1, DB::table('opportunities')->where('business_id', $id)->where('score', '>', 0)->count());
        $this->assertSame(1, DB::table('discovery_run_results')->where('run_id', 7)->where('business_id', $id)->count());
        $this->assertSame('website_not_listed', DB::table('findings')->value('finding_key'));
    }

    private function tables(): void
    {
        Schema::create('workspaces', function (Blueprint $t): void { $t->id(); $t->unsignedInteger('retention_days'); });
        Schema::create('source_storage_approvals', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('workspace_id'); $t->string('provider_key'); $t->string('source_host');
            $t->string('license_reference'); $t->text('allowed_fields'); $t->string('terms_url');
            $t->unsignedInteger('retention_days'); $t->dateTime('expires_at');
        });
        Schema::create('businesses', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('workspace_id'); $t->string('name'); $t->string('industry');
            foreach (['area', 'city', 'state', 'country', 'pin', 'full_address', 'website', 'canonical_key', 'website_condition'] as $field) $t->string($field)->nullable();
            $t->dateTime('last_discovered_at')->nullable(); $t->dateTime('created_at'); $t->dateTime('updated_at');
        });
        Schema::create('business_aliases', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('business_id');
            $t->string('provider_key'); $t->string('external_id'); $t->dateTime('created_at'); $t->dateTime('updated_at');
        });
        Schema::create('business_merge_reviews', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('candidate_business_id');
            $t->unsignedBigInteger('existing_business_id'); $t->string('status'); $t->text('match_evidence');
            $t->dateTime('created_at'); $t->dateTime('updated_at');
        });
        Schema::create('sources', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('workspace_id'); $t->string('provider'); $t->string('source_url');
            $t->string('external_reference')->nullable(); $t->boolean('website_listed')->nullable();
            $t->dateTime('retrieved_at'); $t->dateTime('retention_expires_at'); $t->string('license_reference'); $t->dateTime('created_at');
        });
        Schema::create('business_sources', function (Blueprint $t): void { $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('business_id'); $t->unsignedBigInteger('source_id'); });
        Schema::create('business_field_observations', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('business_id'); $t->unsignedBigInteger('source_id');
            $t->string('field_name'); $t->text('field_value'); $t->dateTime('retrieved_at'); $t->dateTime('retention_expires_at');
            $t->dateTime('created_at'); $t->dateTime('updated_at');
        });
        Schema::create('contacts', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('business_id'); $t->unsignedBigInteger('source_id');
            $t->string('channel'); $t->string('value'); $t->dateTime('retrieved_at'); $t->dateTime('retention_expires_at');
            $t->dateTime('created_at'); $t->dateTime('updated_at');
        });
        Schema::create('discovery_run_results', function (Blueprint $t): void {
            $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('run_id'); $t->unsignedBigInteger('business_id');
            $t->boolean('is_qualified'); $t->dateTime('discovered_at');
        });
        Schema::create('audits', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('business_id'); $t->string('service');
            $t->string('status'); $t->text('summary'); $t->dateTime('audited_at'); $t->dateTime('started_at'); $t->dateTime('completed_at'); $t->dateTime('created_at');
        });
        Schema::create('findings', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('audit_id'); $t->string('finding_key');
            $t->string('title'); $t->string('severity'); $t->text('recommendation'); $t->string('review_state')->default('unreviewed'); $t->dateTime('created_at');
        });
        Schema::create('evidence', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('finding_id'); $t->unsignedBigInteger('source_id');
            $t->text('summary'); $t->string('observation_state'); $t->string('confidence'); $t->dateTime('observed_at');
            $t->dateTime('fresh_until'); $t->text('detail'); $t->dateTime('created_at');
        });
        Schema::create('opportunities', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('business_id'); $t->string('service');
            $t->unsignedInteger('score')->default(0); $t->string('confidence')->default('low'); $t->dateTime('analyzed_at')->nullable();
            $t->dateTime('created_at'); $t->dateTime('updated_at');
        });
        Schema::create('opportunity_findings', function (Blueprint $t): void { $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('opportunity_id'); $t->unsignedBigInteger('finding_id'); });
        Schema::create('score_rule_versions', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('workspace_id'); $t->unsignedInteger('version'); $t->text('weights');
            $t->boolean('active'); $t->dateTime('created_at'); $t->dateTime('updated_at');
        });
        Schema::create('opportunity_score_factors', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('opportunity_id');
            $t->string('factor_key'); $t->integer('points'); $t->string('explanation');
        });
        Schema::create('opportunity_score_history', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('opportunity_id');
            $t->unsignedBigInteger('score_rule_version_id'); $t->unsignedInteger('score'); $t->string('confidence');
            $t->text('factors'); $t->dateTime('calculated_at');
        });
    }
}
