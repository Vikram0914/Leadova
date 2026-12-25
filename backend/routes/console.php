<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\DB;
use App\Services\Discovery\DiscoveryManager;
use App\Services\Automation\DueFollowUpNotifier;
use App\Services\Discovery\LeadQualification;
use App\Services\Discovery\SourceRetention;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('leadova:expire-sources {--workspace=}', function (SourceRetention $retention) {
    $workspace = $this->option('workspace');
    $this->info(json_encode($retention->run($workspace === null || $workspace === '' ? null : (int) $workspace), JSON_THROW_ON_ERROR));
})->purpose('Remove expired provider-derived data while retaining unrelated sales history');

Schedule::command('leadova:expire-sources')->daily()->onOneServer()->withoutOverlapping(30);

Schedule::command('queue:monitor redis:default --max=100')->everyFiveMinutes();
Schedule::command('queue:prune-failed --hours=168')->daily();
Schedule::call(function (): void {
    $manager = app(DiscoveryManager::class);
    DB::table('discovery_searches')->where('search_type', 'scheduled')->where('enabled', true)
        ->where('next_run_at', '<=', now('UTC'))->orderBy('next_run_at')->limit(50)
        ->get(['id', 'workspace_id', 'next_run_at'])->each(fn ($search) => $manager->queue($search->workspace_id, $search->id, $search->next_run_at));
})->name('leadova-discovery-schedules')->everyMinute()->onOneServer()->withoutOverlapping(10);
Schedule::call(fn () => app(DueFollowUpNotifier::class)->run())->name('leadova-due-follow-ups')->everyFiveMinutes()->onOneServer()->withoutOverlapping(10);
Schedule::call(function (): void {
    $rules = app(LeadQualification::class);
    DB::table('lead_reviews')->where('status', 'qualified')->select('workspace_id', 'business_id')->distinct()
        ->orderBy('workspace_id')->orderBy('business_id')->get()
        ->each(fn ($row) => $rules->refreshBusiness($row->workspace_id, $row->business_id));
})->name('leadova-qualified-lead-revalidation')->daily()->onOneServer()->withoutOverlapping(30);
