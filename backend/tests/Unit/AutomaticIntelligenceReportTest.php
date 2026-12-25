<?php

namespace Tests\Unit;

use App\Services\Intelligence\AuditAnalyzer;
use App\Services\Intelligence\AuditEngine;
use App\Services\Intelligence\OpportunityScorer;
use App\Services\Intelligence\PageSpeedProvider;
use App\Services\Intelligence\SafeWebsiteFetcher;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AutomaticIntelligenceReportTest extends TestCase
{
    public function test_missing_website_without_source_snapshot_creates_honest_report_and_no_opportunity(): void
    {
        Schema::create('workspaces', function (Blueprint $t): void { $t->id(); $t->unsignedInteger('retention_days'); });
        Schema::create('businesses', function (Blueprint $t): void { $t->id(); $t->unsignedBigInteger('workspace_id'); $t->string('website')->nullable(); });
        Schema::create('audits', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('business_id'); $t->string('service'); $t->string('status');
            $t->dateTime('started_at')->nullable(); $t->dateTime('audited_at')->nullable(); $t->dateTime('completed_at')->nullable();
            $t->text('summary')->nullable(); $t->string('error_code')->nullable(); $t->text('error_message')->nullable();
        });
        Schema::create('business_sources', function (Blueprint $t): void { $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('business_id'); $t->unsignedBigInteger('source_id'); });
        Schema::create('sources', function (Blueprint $t): void { $t->id(); $t->unsignedBigInteger('workspace_id'); $t->string('provider'); $t->boolean('website_listed')->nullable(); $t->string('source_url')->nullable(); $t->string('license_reference')->nullable(); $t->dateTime('retrieved_at')->nullable(); $t->dateTime('retention_expires_at')->nullable(); });
        Schema::create('browser_inspections', function (Blueprint $t): void { $t->id(); $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('business_id'); $t->string('status'); $t->dateTime('completed_at')->nullable(); });
        Schema::create('findings', function (Blueprint $t): void { $t->id(); $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('audit_id'); $t->string('finding_key'); $t->string('title'); $t->string('severity'); $t->text('recommendation')->nullable(); $t->dateTime('created_at'); });
        Schema::create('evidence', function (Blueprint $t): void { $t->id(); $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('finding_id'); $t->unsignedBigInteger('source_id')->nullable(); $t->text('summary'); $t->string('observation_state'); $t->string('confidence'); $t->dateTime('observed_at'); $t->dateTime('fresh_until')->nullable(); $t->text('detail')->nullable(); $t->dateTime('created_at'); });
        Schema::create('opportunities', function (Blueprint $t): void { $t->id(); $t->unsignedBigInteger('workspace_id'); $t->unsignedBigInteger('business_id'); });
        DB::table('workspaces')->insert(['id' => 1, 'retention_days' => 30]);
        DB::table('businesses')->insert(['id' => 2, 'workspace_id' => 1, 'website' => null]);
        DB::table('audits')->insert(['id' => 3, 'workspace_id' => 1, 'business_id' => 2, 'service' => 'website', 'status' => 'queued']);

        app(AuditEngine::class)->run(3, app(SafeWebsiteFetcher::class), app(AuditAnalyzer::class), app(OpportunityScorer::class), app(PageSpeedProvider::class), false);

        $this->assertSame('partial', DB::table('audits')->where('id', 3)->value('status'));
        $this->assertSame('website_presence_unverified', DB::table('findings')->value('finding_key'));
        $this->assertSame('unable-to-verify', DB::table('evidence')->value('observation_state'));
        $this->assertSame(0, DB::table('opportunities')->count());
    }
}
