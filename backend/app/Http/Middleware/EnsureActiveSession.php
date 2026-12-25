<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || $user->status !== 'active' || ! $request->hasSession()) {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return response()->json(['error' => ['code' => 'UNAUTHENTICATED', 'message' => 'Sign in to continue.']], 401);
        }

        $minutes = (int) $user->workspace->session_minutes;
        $lastSeen = (int) $request->session()->get('leadova_last_seen', time());
        if (time() - $lastSeen > $minutes * 60) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return response()->json(['error' => ['code' => 'SESSION_EXPIRED', 'message' => 'Your session has expired.']], 401);
        }

        $request->session()->put('leadova_last_seen', time());

        return $next($request);
    }
}
