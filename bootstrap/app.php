<?php

use App\Http\Middleware\EnforceAccountStanding;
use App\Http\Middleware\EnsureSourceAnswered;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'source-answered' => EnsureSourceAnswered::class,
        ]);

        // Brief 8a: banned / suspended accounts are signed out, held
        // accounts become read-only. Runs on every web request.
        $middleware->appendToGroup('web', EnforceAccountStanding::class);

        // Security headers on every web response (CSP report-only;
        // HSTS deliberately not hardcoded — deploy-time decision).
        $middleware->appendToGroup('web', SecurityHeaders::class);

        // Admin pages send guests to the admin login, everything else to the marketplace login.
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('admin', 'admin/*') ? route('admin.login') : route('login')
        );
        $middleware->redirectUsersTo(
            fn (Request $request) => $request->is('admin', 'admin/*') ? route('admin.dashboard') : route('dashboard')
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
