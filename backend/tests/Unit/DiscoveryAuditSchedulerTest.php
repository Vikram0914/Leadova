<?php

namespace Tests\Unit;

use App\Jobs\RunAudit;
use App\Services\Discovery\DiscoveryAuditScheduler;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DiscoveryAuditSchedulerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('businesses', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('workspace_id'); $table->string('website')->nullable(); $table->string('data_state')->default('active');
        });
        Schema::create('workspaces', function (Blueprint $table): void {
            $table->id(); $table->decimal('monthly_budget', 12, 2)->default(0);
        });
        DB::table('workspaces')->insert(['id' => 1, 'monthly_budget' => 0]);
        Schema::create('audits', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('workspace_id'); $table->unsignedBigInteger('business_id');
            $table->string('service'); $table->string('status'); $table->dateTime('created_at');
        });
        Schema::create('sources', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('workspace_id'); $table->string('provider');
            $table->boolean('website_listed')->nullable(); $table->dateTime('retention_expires_at')->nullable();
        });
        Schema::create('business_sources', function (Blueprint $table): void {
            $table->unsignedBigInteger('workspace_id'); $table->unsignedBigInteger('business_id'); $table->unsignedBigInteger('source_id');
        });
        Queue::fake();
    }

    public function test_import_queues_website_seo_and_ad_assessments_once_per_business(): void
    {
        $id = DB::table('businesses')->insertGetId(['workspace_id' => 1, 'website' => 'https://example.com']);
        $scheduler = app(DiscoveryAuditScheduler::class);
        $scheduler->queueForBusiness(1, $id);
        $scheduler->queueForBusiness(1, $id);

        $this->assertSame(['google-ads', 'meta-ads', 'seo', 'website'], DB::table('audits')->orderBy('service')->pluck('service')->all());
        Queue::assertPushed(RunAudit::class, 4);
        Queue::assertPushed(RunAudit::class, fn (RunAudit $job) => $job->includePageSpeed === false);
    }

    public function test_business_without_website_gets_a_report_even_when_the_source_check_is_unknown(): void
    {
        $id = DB::table('businesses')->insertGetId(['workspace_id' => 1, 'website' => null]);
        app(DiscoveryAuditScheduler::class)->queueForBusiness(1, $id);
        $this->assertSame(['website', 'google-ads', 'meta-ads'], DB::table('audits')->pluck('service')->all());
        Queue::assertPushed(RunAudit::class, 3);

        $source = DB::table('sources')->insertGetId(['workspace_id' => 1, 'provider' => 'geoapify', 'website_listed' => false, 'retention_expires_at' => now('UTC')->addMonth()]);
        DB::table('business_sources')->insert(['workspace_id' => 1, 'business_id' => $id, 'source_id' => $source]);
        app(DiscoveryAuditScheduler::class)->queueForBusiness(1, $id);
        $this->assertSame(['website', 'google-ads', 'meta-ads'], DB::table('audits')->pluck('service')->all());
        Queue::assertPushed(RunAudit::class, 3);
    }

    public function test_failed_audits_retry_only_when_requested(): void
    {
        $id = DB::table('businesses')->insertGetId(['workspace_id' => 1, 'website' => 'https://example.com']);
        DB::table('audits')->insert(['workspace_id' => 1, 'business_id' => $id, 'service' => 'website', 'status' => 'failed', 'created_at' => now('UTC')]);
        $scheduler = app(DiscoveryAuditScheduler::class);
        $scheduler->queueForBusiness(1, $id);
        $this->assertSame(1, DB::table('audits')->where('service', 'website')->count());
        $scheduler->queueForBusiness(1, $id, true);
        $this->assertSame(2, DB::table('audits')->where('service', 'website')->count());
        $scheduler->queueForBusiness(1, $id, true);
        $this->assertSame(2, DB::table('audits')->where('service', 'website')->count());
    }
}
