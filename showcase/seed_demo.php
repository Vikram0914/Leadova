<?php
// Local-only synthetic workspace for filming. Never run against a nonempty database.
require __DIR__.'/../backend/vendor/autoload.php';
$app = require __DIR__.'/../backend/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

if (! app()->environment('local') || DB::table('users')->exists() || DB::table('businesses')->exists()) {
    fwrite(STDERR, "Demo seeding requires a local, empty database.\n");
    exit(1);
}

$password = bin2hex(random_bytes(12));
$now = now();
$workspace = DB::transaction(function () use ($password, $now) {
    $w = DB::table('workspaces')->insertGetId(['name' => 'Leadova Demo Workspace', 'monthly_budget' => 1000]);
    $admin = DB::table('users')->insertGetId(['workspace_id' => $w, 'name' => 'Demo Admin', 'email' => 'demo-admin@leadova.local', 'password_hash' => password_hash($password, PASSWORD_BCRYPT), 'role' => 'admin', 'joined_at' => $now->toDateString()]);
    $staff = DB::table('users')->insertGetId(['workspace_id' => $w, 'name' => 'Demo Staff', 'email' => 'demo-staff@leadova.local', 'password_hash' => password_hash($password, PASSWORD_BCRYPT), 'role' => 'staff', 'joined_at' => $now->toDateString()]);
    $search = DB::table('discovery_searches')->insertGetId(['workspace_id' => $w, 'created_by' => $admin, 'name' => 'Demo Chennai local businesses', 'search_type' => 'manual', 'country' => 'India', 'state' => 'Tamil Nadu', 'city' => 'Chennai', 'category' => 'All businesses', 'service' => 'any', 'provider_key' => 'demo-fixture', 'result_limit' => 20]);
    $run = DB::table('discovery_runs')->insertGetId(['workspace_id' => $w, 'search_id' => $search, 'status' => 'complete', 'result_count' => 8, 'qualified_count' => 8, 'processed_count' => 8, 'provider_count' => 8, 'started_at' => $now->copy()->subMinutes(18)->toDateTimeString(), 'completed_at' => $now->copy()->subMinutes(12)->toDateTimeString(), 'provider_finished_at' => $now->copy()->subMinutes(12)->toDateTimeString()]);
    $names = [
        ['Demo Bayleaf Bakehouse', 'Food & beverage', 'Anna Nagar', 'website', 'new', 88, 'No website listed in the synthetic demo profile.', 'Create a mobile friendly site with menu and contact details.'],
        ['Demo Kaveri Dental Studio', 'Healthcare', 'Adyar', 'seo', 'qualified', 79, 'The fictional website profile lacks local service pages.', 'Improve local service pages and discoverability.'],
        ['Demo Copper Cup Cafe', 'Food & beverage', 'Mylapore', 'business-profile', 'contacted', 74, 'The synthetic business profile has incomplete opening hours.', 'Complete the local profile and hours.'],
        ['Demo Northstar Fitness', 'Fitness', 'Velachery', 'website', 'interested', 83, 'No website listed in the synthetic demo profile.', 'Publish class schedule and enquiry form.'],
        ['Demo Bloom Interiors', 'Home services', 'Nungambakkam', 'seo', 'negotiation', 76, 'The fictional site has no project location pages.', 'Add a structured portfolio and location pages.'],
        ['Demo Marina Pet Care', 'Pet services', 'Besant Nagar', 'business-profile', 'new', 69, 'The synthetic profile lacks service details.', 'Add service descriptions and booking information.'],
        ['Demo Southline Optics', 'Retail', 'T Nagar', 'website', 'converted', 81, 'No website listed in the synthetic demo profile.', 'Create a catalogue and store contact page.'],
        ['Demo Cedar Learning', 'Education', 'Guindy', 'seo', 'new', 72, 'The fictional site has limited course detail pages.', 'Create course pages with clear enquiry calls to action.'],
    ];
    foreach ($names as $i => [$name, $industry, $area, $service, $stage, $score, $observation, $recommendation]) {
        $business = DB::table('businesses')->insertGetId(['workspace_id' => $w, 'owner_id' => $i % 2 ? $staff : $admin, 'name' => $name, 'canonical_key' => 'demo-'.($i+1), 'industry' => $industry, 'area' => $area, 'city' => 'Chennai', 'full_address' => ($i+10).', Demo Street, '.$area.', Chennai, Tamil Nadu 6000'.str_pad((string)($i+1), 2, '0', STR_PAD_LEFT), 'website_condition' => 'not-listed', 'last_discovered_at' => $now->copy()->subMinutes(15)->toDateTimeString()]);
        $source = DB::table('sources')->insertGetId(['workspace_id' => $w, 'provider' => 'demo-fixture', 'external_reference' => 'synthetic-'.($i+1), 'retrieved_at' => $now->toDateTimeString(), 'retention_expires_at' => $now->copy()->addYear()->toDateTimeString(), 'license_reference' => 'Synthetic demo data', 'website_listed' => false]);
        DB::table('contacts')->insert(['workspace_id' => $w, 'business_id' => $business, 'source_id' => $source, 'channel' => 'phone', 'value' => '+91 00000 '.str_pad((string)($i+1), 5, '0', STR_PAD_LEFT), 'verified' => false, 'retrieved_at' => $now->toDateTimeString(), 'retention_expires_at' => $now->copy()->addYear()->toDateTimeString()]);
        DB::table('discovery_run_results')->insert(['workspace_id' => $w, 'run_id' => $run, 'business_id' => $business, 'is_qualified' => true, 'discovered_at' => $now->copy()->subMinutes(12)->toDateTimeString()]);
        $audit = DB::table('audits')->insertGetId(['workspace_id' => $w, 'business_id' => $business, 'service' => $service, 'status' => 'complete', 'summary' => 'Synthetic report for product demonstration.', 'audited_at' => $now->toDateTimeString(), 'started_at' => $now->toDateTimeString(), 'completed_at' => $now->toDateTimeString()]);
        $finding = DB::table('findings')->insertGetId(['workspace_id' => $w, 'audit_id' => $audit, 'title' => $observation, 'severity' => $score >= 80 ? 'high' : 'medium', 'recommendation' => $recommendation, 'finding_key' => 'demo-finding-'.($i+1)]);
        DB::table('evidence')->insert(['workspace_id' => $w, 'finding_id' => $finding, 'source_id' => $source, 'summary' => $observation.' Synthetic demo observation only.', 'observation_state' => 'observed', 'confidence' => 'medium', 'observed_at' => $now->toDateTimeString(), 'fresh_until' => $now->copy()->addMonth()->toDateTimeString()]);
        $opp = DB::table('opportunities')->insertGetId(['workspace_id' => $w, 'business_id' => $business, 'service' => $service, 'score' => $score, 'confidence' => 'medium', 'status' => $stage, 'owner_id' => $i % 2 ? $staff : $admin, 'analyzed_at' => $now->toDateTimeString()]);
        DB::table('opportunity_findings')->insert(['workspace_id' => $w, 'opportunity_id' => $opp, 'finding_id' => $finding]);
        DB::table('activities')->insert(['workspace_id' => $w, 'business_id' => $business, 'opportunity_id' => $opp, 'user_id' => $admin, 'kind' => 'note', 'summary' => 'Synthetic demo lead reviewed for showcase.', 'created_at' => $now->copy()->subHours(8-$i)->toDateTimeString()]);
        if ($i < 5) DB::table('follow_ups')->insert(['workspace_id' => $w, 'business_id' => $business, 'opportunity_id' => $opp, 'owner_id' => $i % 2 ? $staff : $admin, 'created_by' => $admin, 'title' => 'Demo follow-up: '.$name, 'notes' => 'Synthetic product demo. Discuss the listed service opportunity.', 'due_at' => $now->copy()->addDays($i-1)->toDateTimeString()]);
        if ($i < 3) DB::table('outreach_drafts')->insert(['workspace_id' => $w, 'business_id' => $business, 'opportunity_id' => $opp, 'created_by' => $admin, 'channel' => 'whatsapp', 'body' => 'Hello, this is a synthetic example of a human-reviewed outreach draft for '.$name.'.', 'approval_status' => 'draft']);
    }
    return $w;
});

$dir = __DIR__.'/input';
if (! is_dir($dir)) mkdir($dir, 0700, true);
file_put_contents($dir.'/demo-login.json', json_encode(['email' => 'demo-admin@leadova.local', 'password' => $password], JSON_PRETTY_PRINT));
echo "Seeded synthetic local workspace {$workspace}; credentials saved to showcase/input/demo-login.json\n";
