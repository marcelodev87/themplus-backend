<?php

namespace App\Providers;

use App\Models\Enterprise;
use App\Observers\EnterpriseObserver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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
        Enterprise::observe(EnterpriseObserver::class);

        $this->configureRateLimiting();
    }

    /**
     * Rate limiters of the public (unauthenticated) endpoints.
     *
     * The login and the sensitive endpoints are limited by e-mail + IP, so that a
     * shared IP (office, proxy) does not block every user at the same time.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            return [
                Limit::perMinute(5)->by($this->emailKey($request)),
                Limit::perMinute(60)->by('ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('auth-sensitive', function (Request $request) {
            return Limit::perMinute(5)->by($this->emailKey($request));
        });

        RateLimiter::for('auth-public', function (Request $request) {
            return Limit::perMinute(10)->by('ip:'.$request->ip());
        });

        RateLimiter::for('public-api', function (Request $request) {
            return Limit::perMinute(60)->by('ip:'.$request->ip());
        });
    }

    private function emailKey(Request $request): string
    {
        return Str::lower((string) $request->input('email')).'|'.$request->ip();
    }
}
