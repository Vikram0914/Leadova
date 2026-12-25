<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class IdentityApiTest extends TestCase
{
    private User $admin;

    public function test_protected_api_returns_unauthorized_without_json_accept_header(): void
    {
        $this->get('/api/v1/auth/me')->assertStatus(401);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('workspaces', function (Blueprint $table): void {
            $table->id(); $table->string('name'); $table->string('timezone');
            $table->boolean('daily_digest')->default(true); $table->boolean('overdue_alerts')->default(true);
            $table->boolean('require_outreach_approval')->default(true); $table->integer('session_minutes')->default(60);
            $table->integer('retention_days')->default(365); $table->decimal('monthly_budget', 12, 2)->default(0); $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('workspace_id'); $table->string('name');
            $table->string('email')->unique(); $table->string('mobile')->nullable(); $table->string('password_hash');
            $table->rememberToken(); $table->string('role'); $table->string('status');
            $table->date('joined_at'); $table->dateTime('last_login_at')->nullable(); $table->timestamps();
        });
        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->string('email')->primary(); $table->string('token'); $table->dateTime('created_at')->nullable();
        });
        Schema::create('sessions', function (Blueprint $table): void {
            $table->string('id')->primary(); $table->unsignedBigInteger('user_id')->nullable();
            $table->string('ip_address')->nullable(); $table->text('user_agent')->nullable();
            $table->longText('payload'); $table->integer('last_activity');
        });
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('workspace_id'); $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('action'); $table->string('entity_type'); $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('detail')->nullable(); $table->string('result'); $table->binary('ip_address')->nullable(); $table->dateTime('created_at');
        });
        Schema::create('activities', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('workspace_id'); $table->unsignedBigInteger('user_id');
            $table->string('kind'); $table->text('summary'); $table->dateTime('created_at');
        });
        Schema::create('businesses', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('workspace_id'); $table->unsignedBigInteger('owner_id')->nullable();
            $table->string('name'); $table->string('industry'); $table->string('area');
        });
        Schema::create('opportunities', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('workspace_id'); $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('owner_id')->nullable(); $table->string('service');
            $table->string('status'); $table->integer('score');
        });
        Schema::create('follow_ups', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('workspace_id'); $table->unsignedBigInteger('owner_id');
            $table->string('title'); $table->dateTime('due_at'); $table->dateTime('completed_at')->nullable();
        });
        Schema::create('notification_preferences', function (Blueprint $table): void {
            $table->unsignedBigInteger('workspace_id'); $table->unsignedBigInteger('user_id');
            $table->boolean('due_follow_ups')->default(true); $table->boolean('run_results')->default(true);
            $table->boolean('assignments')->default(true); $table->primary(['workspace_id', 'user_id']);
        });
        Schema::create('notifications', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('workspace_id'); $table->unsignedBigInteger('user_id');
            $table->string('type'); $table->string('title'); $table->text('body')->nullable();
            $table->string('target_path')->nullable(); $table->dateTime('read_at')->nullable();
            $table->dateTime('created_at');
        });
        $workspace = Workspace::query()->create(['name' => 'Leadova', 'timezone' => 'Asia/Kolkata']);
        $this->admin = User::query()->create(['workspace_id' => $workspace->id, 'name' => 'Admin User',
            'email' => 'admin@example.com', 'password_hash' => Hash::make('correct-password-123'),
            'role' => 'admin', 'status' => 'active', 'joined_at' => today()->toDateString()]);
        $this->withHeader('Origin', 'http://localhost:3000');
    }

    public function test_login_me_logout_and_invalid_login(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => $this->admin->email, 'password' => 'wrong-password'])->assertStatus(422);
        $this->postJson('/api/v1/auth/login', ['email' => $this->admin->email, 'password' => 'correct-password-123'])
            ->assertOk()->assertJsonPath('data.role', 'admin');
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.email', 'admin@example.com');
        $this->postJson('/api/v1/auth/logout')->assertOk();
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_admin_can_create_staff_and_staff_cannot_manage_team(): void
    {
        $this->actingAs($this->admin);
        $created = $this->postJson('/api/v1/users', ['name' => 'Staff User', 'email' => 'staff@example.com',
            'mobile' => '9876543210', 'role' => 'staff', 'status' => 'active',
            'password' => 'secure-password-123', 'password_confirmation' => 'secure-password-123']);
        $created->assertCreated()->assertJsonPath('data.role', 'staff');
        $id = $created->json('data.id');
        $this->getJson('/api/v1/users/'.$id)->assertOk()->assertJsonPath('data.mobile', '9876543210');
        $this->getJson('/api/v1/users/'.$id.'/assignments')->assertOk()->assertJsonCount(0, 'data.businesses');
        $this->getJson('/api/v1/users?search=Staff&per_page=1')->assertOk()->assertJsonPath('meta.total', 1);
        $this->patchJson('/api/v1/users/'.$id.'/status', ['status' => 'inactive'])->assertOk()->assertJsonPath('data.status', 'inactive');
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff.created', 'entity_id' => $id]);
        $staff = User::query()->findOrFail($id);
        $staff->update(['status' => 'active']);
        $this->be($staff);
        $this->getJson('/api/v1/users')->assertStatus(403);
        $this->patchJson('/api/v1/workspace', ['name' => 'Other'])->assertStatus(403);
    }

    public function test_password_reset_and_workspace_settings(): void
    {
        Notification::fake();
        DB::table('sessions')->insert([
            ['id' => 'reset-target-session', 'user_id' => $this->admin->id, 'payload' => 'session', 'last_activity' => time()],
            ['id' => 'other-user-session', 'user_id' => $this->admin->id + 1, 'payload' => 'session', 'last_activity' => time()],
        ]);
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'unknown@example.com'])->assertOk();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $this->admin->email])->assertOk();
        $token = Password::createToken($this->admin);
        $this->postJson('/api/v1/auth/reset-password', ['email' => $this->admin->email, 'token' => $token,
            'password' => 'a-new-password-123', 'password_confirmation' => 'a-new-password-123'])->assertOk();
        $this->assertTrue(Hash::check('a-new-password-123', $this->admin->fresh()->password_hash));
        $this->assertDatabaseMissing('sessions', ['id' => 'reset-target-session']);
        $this->assertDatabaseHas('sessions', ['id' => 'other-user-session']);
        $this->actingAs($this->admin);
        $this->patchJson('/api/v1/workspace', ['name' => 'New name', 'monthly_budget' => 150])
            ->assertOk()->assertJsonPath('data.name', 'New name');
        $this->assertDatabaseHas('audit_logs', ['action' => 'workspace.updated']);
    }

    public function test_staff_cannot_reject_an_outreach_draft(): void
    {
        Schema::create('outreach_drafts', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('business_id'); $table->unsignedBigInteger('opportunity_id');
            $table->string('approval_status');
        });
        $id = DB::table('outreach_drafts')->insertGetId([
            'workspace_id' => $this->admin->workspace_id, 'business_id' => 1,
            'opportunity_id' => 1, 'approval_status' => 'pending',
        ]);
        $approvedId = DB::table('outreach_drafts')->insertGetId([
            'workspace_id' => $this->admin->workspace_id, 'business_id' => 1,
            'opportunity_id' => 1, 'approval_status' => 'approved',
        ]);
        $staff = User::query()->create([
            'workspace_id' => $this->admin->workspace_id, 'name' => 'Staff User',
            'email' => 'staff@example.com', 'password_hash' => Hash::make('staff-password-123'),
            'role' => 'staff', 'status' => 'active', 'joined_at' => today()->toDateString(),
        ]);
        $this->actingAs($staff);
        $this->patchJson('/api/v1/outreach-drafts/'.$id.'/approval', ['approval_status' => 'rejected'])
            ->assertStatus(403);
        $this->assertDatabaseHas('outreach_drafts', ['id' => $id, 'approval_status' => 'pending']);
        $this->patchJson('/api/v1/outreach-drafts/'.$approvedId.'/approval', ['approval_status' => 'pending'])
            ->assertStatus(409)->assertJsonPath('error.code', 'INVALID_APPROVAL_TRANSITION');
        $this->assertDatabaseHas('outreach_drafts', ['id' => $approvedId, 'approval_status' => 'approved']);
    }

    public function test_expired_provider_contact_cannot_be_read_by_update_or_verification(): void
    {
        Schema::create('contacts', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('business_id'); $table->string('channel');
            $table->string('value'); $table->dateTime('retention_expires_at')->nullable();
        });
        $businessId = DB::table('businesses')->insertGetId([
            'workspace_id' => $this->admin->workspace_id, 'name' => 'Expired Source',
            'industry' => 'Retail', 'area' => 'Chennai',
        ]);
        $contactId = DB::table('contacts')->insertGetId([
            'workspace_id' => $this->admin->workspace_id, 'business_id' => $businessId,
            'channel' => 'email', 'value' => 'expired@example.com',
            'retention_expires_at' => now('UTC')->subDay(),
        ]);
        $this->actingAs($this->admin);
        $this->patchJson('/api/v1/businesses/'.$businessId.'/contacts/'.$contactId, ['value' => 'new@example.com'])->assertNotFound();
        $this->patchJson('/api/v1/businesses/'.$businessId.'/contacts/'.$contactId.'/verification', [
            'decision' => 'verified', 'method' => 'email-response', 'note' => 'Received a direct reply.',
        ])->assertNotFound();
        $this->assertDatabaseHas('contacts', ['id' => $contactId, 'value' => 'expired@example.com']);
    }

    public function test_expired_session_is_rejected(): void
    {
        $this->actingAs($this->admin);
        $this->withSession(['leadova_last_seen' => time() - 3700]);
        $this->getJson('/api/v1/auth/me')->assertStatus(401)->assertJsonPath('error.code', 'SESSION_EXPIRED');
    }

    public function test_second_user_can_sign_in_and_admin_can_change_staff_password(): void
    {
        $this->actingAs($this->admin);
        $created = $this->postJson('/api/v1/users', [
            'name' => 'Second User', 'email' => 'second@example.com', 'mobile' => '9876543211', 'role' => 'staff', 'status' => 'active',
            'password' => 'staff-password-123', 'password_confirmation' => 'staff-password-123',
        ])->assertCreated();
        $id = $created->json('data.id');
        $this->patchJson('/api/v1/users/'.$id, [
            'name' => 'Second User', 'email' => 'second@example.com', 'role' => 'staff', 'status' => 'active',
            'password' => 'changed-password-123', 'password_confirmation' => 'changed-password-123',
        ])->assertOk();
        $this->assertTrue(Hash::check('changed-password-123', User::query()->findOrFail($id)->password_hash));
        $this->postJson('/api/v1/auth/logout')->assertOk();
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->postJson('/api/v1/auth/login', ['email' => 'second@example.com', 'password' => 'changed-password-123'])
            ->assertOk()->assertJsonPath('data.role', 'staff');
        $this->getJson('/api/v1/users')->assertStatus(403);
    }

    public function test_notification_preferences_and_inbox_are_scoped_to_current_user(): void
    {
        $other = User::query()->create(['workspace_id' => $this->admin->workspace_id, 'name' => 'Other User',
            'email' => 'other@example.com', 'password_hash' => Hash::make('another-password-123'),
            'role' => 'staff', 'status' => 'active', 'joined_at' => today()->toDateString()]);
        $mine = \Illuminate\Support\Facades\DB::table('notifications')->insertGetId([
            'workspace_id' => $this->admin->workspace_id, 'user_id' => $this->admin->id,
            'type' => 'assignment', 'title' => 'New assignment', 'created_at' => now(),
        ]);
        \Illuminate\Support\Facades\DB::table('notifications')->insert([
            'workspace_id' => $this->admin->workspace_id, 'user_id' => $other->id,
            'type' => 'assignment', 'title' => 'Private notification', 'created_at' => now(),
        ]);
        $this->actingAs($this->admin);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('unread_count', 1);
        $this->patchJson('/api/v1/notifications/'.$mine.'/read')->assertOk();
        $this->getJson('/api/v1/notifications')->assertJsonPath('unread_count', 0);
        $this->patchJson('/api/v1/notification-preferences', ['due_follow_ups' => false])
            ->assertOk()->assertJsonPath('data.due_follow_ups', false);
    }

    public function test_repeated_invalid_logins_are_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'someone@example.com', 'password' => 'invalid'])
                ->assertStatus(422);
        }
        $this->postJson('/api/v1/auth/login', ['email' => 'someone@example.com', 'password' => 'invalid'])
            ->assertStatus(429);
    }
}
