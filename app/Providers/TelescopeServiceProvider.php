<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\Telescope;
use Laravel\Telescope\TelescopeApplicationServiceProvider;

class TelescopeServiceProvider extends TelescopeApplicationServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Telescope::night();

        $this->hideSensitiveRequestDetails();

        $allowTelescope = $this->app->environment('local') || $this->app->environment('development');

        Telescope::filter(function (IncomingEntry $entry) use ($allowTelescope) {
            return $allowTelescope ||
                   $entry->isReportableException() ||
                   $entry->isFailedRequest() ||
                   $entry->isFailedJob() ||
                   $entry->isScheduledTask() ||
                   $entry->hasMonitoredTag();
        });
    }

    /**
     * Prevent sensitive request details from being logged by Telescope.
     */
    protected function hideSensitiveRequestDetails(): void
    {
        if ($this->app->environment('local') || $this->app->environment('development')) {
            return;
        }

        Telescope::hideRequestParameters(['_token']);

        Telescope::hideRequestHeaders([
            'cookie',
            'x-csrf-token',
            'x-xsrf-token',
        ]);
    }

    /**
     * Register the Telescope gate.
     *
     * This gate determines who can access Telescope in non-local environments.
     * Outside "local" only authenticated users listed in TELESCOPE_ALLOWED_EMAILS
     * can open the dashboard; the environment alone is never enough.
     */
    protected function gate(): void
    {
        Gate::define('viewTelescope', function ($user = null) {
            if (app()->environment('local')) {
                return true;
            }

            return $user !== null
                && in_array($user->email, config('telescope.allowed_emails', []), true);
        });
    }
}
