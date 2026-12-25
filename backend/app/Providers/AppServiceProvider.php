<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('admin', fn (User $user): bool => $user->status === 'active' && $user->role === 'admin');

        RateLimiter::for('login', fn ($request) => Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip()));
        RateLimiter::for('password-reset', fn ($request) => Limit::perMinute(3)->by($request->ip()));
        RateLimiter::for('discovery', fn ($request) => Limit::perMinute(3)->by(($request->user()?->id ?? $request->ip()).'|discovery'));
        RateLimiter::for('location-suggestions', fn ($request) => Limit::perMinute(30)->by(($request->user()?->id ?? $request->ip()).'|location-suggestions'));
        RateLimiter::for('audits', fn ($request) => Limit::perMinute(10)->by(($request->user()?->id ?? $request->ip()).'|audits'));

        ResetPassword::createUrlUsing(fn (User $user, string $token): string => rtrim((string) config('app.frontend_url'), '/').'/reset-password?token='.urlencode($token).'&email='.urlencode($user->email)
        );
    }
}
