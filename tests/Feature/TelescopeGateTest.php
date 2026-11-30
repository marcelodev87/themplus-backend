<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class TelescopeGateTest extends TestCase
{
    public function test_local_environment_can_open_the_dashboard(): void
    {
        $this->app['env'] = 'local';

        $this->assertTrue(Gate::allows('viewTelescope'));
    }

    public function test_development_environment_alone_is_not_enough(): void
    {
        $this->app['env'] = 'development';

        $this->assertFalse(Gate::allows('viewTelescope'), 'visitante anônimo não pode abrir o Telescope');
        $this->assertFalse(Gate::forUser(new User(['email' => 'qualquer@example.com']))->allows('viewTelescope'));
    }

    public function test_only_allowlisted_emails_can_open_the_dashboard_outside_local(): void
    {
        $this->app['env'] = 'production';
        config(['telescope.allowed_emails' => ['dev@example.com']]);

        $this->assertTrue(Gate::forUser(new User(['email' => 'dev@example.com']))->allows('viewTelescope'));
        $this->assertFalse(Gate::forUser(new User(['email' => 'outro@example.com']))->allows('viewTelescope'));
    }
}
