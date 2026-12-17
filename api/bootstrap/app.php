<?php

use App\Http\Middleware\EnsureActiveAdmin;
use App\Http\Middleware\EnsurePageAccess;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetStatsView;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Sentry\Laravel\Integration;
use Spatie\Health\Http\Controllers\HealthCheckJsonResultsController;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        then: function (): void {
            // Outside the web/api groups: no session, no cookies. Polled by UptimeRobot.
            Route::get('/health', HealthCheckJsonResultsController::class)
                ->middleware('throttle:api')
                ->name('health');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        // Railway's edge proxy is the only way in: trust the connecting proxy so
        // the client IP (audit log, login rate limit) is the one the edge appends
        // to X-Forwarded-For, not the proxy's own. Spoofed entries to its left
        // are ignored.
        $middleware->trustProxies(at: '*');
        $middleware->throttleApi();
        $middleware->alias([
            'admin.active' => EnsureActiveAdmin::class,
            'page' => EnsurePageAccess::class,
            'stats.view' => SetStatsView::class,
        ]);
        // No login page to redirect to: a guest always gets 401 JSON.
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Unhandled exceptions go to Sentry when SENTRY_LARAVEL_DSN is set; without it nothing is sent.
        // Laravel's own don't-report list (404, 401, 422, 429...) still applies.
        Integration::handles($exceptions);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
