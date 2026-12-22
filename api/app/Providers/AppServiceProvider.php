<?php

namespace App\Providers;

use App\Mail\ResendApiTransport;
use App\Stats\StatsView;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Spatie\Health\Checks\Checks\DatabaseCheck;
use Spatie\Health\Checks\Checks\UsedDiskSpaceCheck;
use Spatie\Health\Facades\Health;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One per request: SetStatsView sets it from `?view=`, the stats read it.
        $this->app->scoped(StatsView::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Mail::extend('resend_api', fn (array $config): ResendApiTransport => new ResendApiTransport(
            (string) ($config['key'] ?? ''),
            (string) ($config['endpoint'] ?? 'https://api.resend.com/emails'),
        ));

        // Logged out after inactivity: a token unused for sanctum.idle_timeout
        // minutes no longer works. Checked before Sanctum records this use.
        Sanctum::authenticateAccessTokensUsing(function (PersonalAccessToken $token, bool $isValid): bool {
            $idle = (int) config('sanctum.idle_timeout');
            $lastUse = $token->last_used_at ?? $token->created_at;

            return $isValid && ($idle <= 0 || $lastUse === null || $lastUse->gt(now()->subMinutes($idle)));
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute((int) config('app.api_rate_limit'))->by($request->ip());
        });

        // Login: 5 tries a minute per email and IP, against password guessing.
        RateLimiter::for('admin-login', function (Request $request) {
            return Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip());
        });

        // Ask the data: each question costs model requests from a shared daily quota.
        RateLimiter::for('ask', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        Health::checks([
            DatabaseCheck::new(),
            UsedDiskSpaceCheck::new(),
        ]);
    }
}
