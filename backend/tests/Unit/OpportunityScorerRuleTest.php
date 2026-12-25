<?php

namespace Tests\Unit;

use App\Services\Intelligence\OpportunityScorer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OpportunityScorerRuleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('workspaces', function (Blueprint $table): void { $table->id(); });
        Schema::create('score_rule_versions', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('workspace_id'); $table->unsignedInteger('version');
            $table->text('weights'); $table->boolean('active'); $table->dateTime('created_at'); $table->dateTime('updated_at');
        });
        DB::table('workspaces')->insert(['id' => 1]);
    }

    public function test_legacy_default_upgrades_once_and_preserves_old_version(): void
    {
        $legacy = ['https_missing' => 25, 'viewport_missing' => 20, 'title_missing' => 25, 'description_missing' => 15, 'h1_missing' => 15, 'noindex_observed' => 35];
        DB::table('score_rule_versions')->insert(['workspace_id' => 1, 'version' => 1, 'weights' => json_encode($legacy), 'active' => true, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        $scorer = app(OpportunityScorer::class);
        $this->assertSame(2, $scorer->activeRule(1)->version);
        $this->assertSame(2, $scorer->activeRule(1)->version);
        $this->assertSame(2, DB::table('score_rule_versions')->count());
        $this->assertSame(75, json_decode($scorer->activeRule(1)->weights, true)['website_not_listed']);
    }

    public function test_custom_rule_is_not_replaced(): void
    {
        DB::table('score_rule_versions')->insert(['workspace_id' => 1, 'version' => 7, 'weights' => json_encode(['viewport_missing' => 3]), 'active' => true, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        $this->assertSame(7, app(OpportunityScorer::class)->activeRule(1)->version);
        $this->assertSame(1, DB::table('score_rule_versions')->count());
    }
}
