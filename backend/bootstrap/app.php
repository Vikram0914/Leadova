<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\EnsureActiveSession;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/login');
        $middleware->alias(['active.session' => EnsureActiveSession::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if ($request->is('api/*')) return response()->json(['error' => ['code' => 'UNAUTHENTICATED', 'message' => 'Sign in to continue.']], 401);
        });
        $exceptions->render(function (AuthorizationException $exception, Request $request) {
            if ($request->is('api/*')) return response()->json(['error' => ['code' => 'FORBIDDEN', 'message' => 'You do not have access to this action.']], 403);
        });
        $exceptions->render(function (AccessDeniedHttpException $exception, Request $request) {
            if ($request->is('api/*')) return response()->json(['error' => ['code' => 'FORBIDDEN', 'message' => 'You do not have access to this action.']], 403);
        });
        $exceptions->render(function (ModelNotFoundException $exception, Request $request) {
            if ($request->is('api/*')) return response()->json(['error' => ['code' => 'NOT_FOUND', 'message' => 'Record not found.']], 404);
        });
        $exceptions->render(function (ValidationException $exception, Request $request) {
            if ($request->is('api/*')) return response()->json(['error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Check the submitted fields.', 'fields' => $exception->errors()]], 422);
        });
    })->create();
