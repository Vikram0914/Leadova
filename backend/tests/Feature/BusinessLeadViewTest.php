<?php

namespace Tests\Feature;

use App\Models\User;
use App\Http\Middleware\EnsureActiveSession;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class BusinessLeadViewTest extends TestCase
{
    public function test_leads_require_a_current_phone_and_an_opportunity(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('workspace_id'); $table->string('name');
            $table->string('email'); $table->string('password_hash'); $table->string('role');
            $table->string('status'); $table->date('joined_at'); $table->timestamps();
        });
        Schema::create('businesses', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('workspace_id'); $table->unsignedBigInteger('owner_id')->nullable();
            $table->string('name'); $table->string('industry'); $table->string('area'); $table->string('city');
            $table->string('state')->nullable(); $table->string('country')->nullable(); $table->string('pin')->nullable();
            $table->string('full_address')->nullable(); $table->string('website')->nullable();
            $table->string('website_condition')->nullable(); $table->string('data_state')->nullable(); $table->timestamps();
        });
        Schema::create('opportunities', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('workspace_id'); $table->unsignedBigInteger('business_id');
            $table->integer('score')->nullable(); $table->string('service');
        });
        Schema::create('contacts', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('workspace_id'); $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('source_id')->nullable(); $table->string('channel'); $table->string('value');
            $table->dateTime('retention_expires_at')->nullable();
        });
        Schema::create('sources', function (Blueprint $table): void {
            $table->id(); $table->dateTime('retention_expires_at')->nullable();
        });
        Schema::create('business_merge_reviews', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('workspace_id'); $table->unsignedBigInteger('candidate_business_id');
            $table->string('status');
        });
        $user = User::query()->create(['workspace_id' => 1, 'name' => 'Staff', 'email' => 'staff@example.test',
            'password_hash' => 'unused', 'role' => 'staff', 'status' => 'active', 'joined_at' => today()->toDateString()]);
        $this->withoutMiddleware(EnsureActiveSession::class)->actingAs($user, 'sanctum');
        foreach (['Lead', 'No phone', 'No opportunity', 'Expired phone', 'Expired source'] as $name) {
            DB::table('businesses')->insert(['workspace_id' => 1, 'name' => $name, 'industry' => 'Bakery',
                'area' => 'Chennai', 'city' => 'Chennai', 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        }
        foreach ([1, 2, 4, 5] as $id) DB::table('opportunities')->insert(['workspace_id' => 1, 'business_id' => $id, 'score' => 30, 'service' => 'website']);
        DB::table('sources')->insert(['id' => 1, 'retention_expires_at' => now('UTC')->subDay()]);
        foreach ([
            ['business_id' => 1, 'source_id' => null, 'retention_expires_at' => null],
            ['business_id' => 3, 'source_id' => null, 'retention_expires_at' => null],
            ['business_id' => 4, 'source_id' => null, 'retention_expires_at' => now('UTC')->subDay()],
            ['business_id' => 5, 'source_id' => 1, 'retention_expires_at' => null],
        ] as $contact) DB::table('contacts')->insert(['workspace_id' => 1, 'channel' => 'phone', 'value' => '9876543210', ...$contact]);

        $this->getJson('/api/v1/businesses?quick=leads')->assertOk()
            ->assertJsonPath('summary.leads', 1)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Lead');
    }
}
