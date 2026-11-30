<?php

namespace Tests\Concerns;

use App\Models\Enterprise;
use App\Models\User;

trait CreatesTenants
{
    protected function createEnterprise(array $attributes = []): Enterprise
    {
        return Enterprise::create(array_merge([
            'name' => 'Igreja Teste',
            'email' => 'igreja'.uniqid().'@example.com',
            'position' => 'admin',
        ], $attributes));
    }

    protected function createUser(Enterprise $enterprise, array $attributes = []): User
    {
        return User::create(array_merge([
            'name' => 'Usuario Teste',
            'email' => 'user'.uniqid().'@example.com',
            'password' => 'senha-segura-123',
            'position' => 'admin',
            'active' => 1,
            'enterprise_id' => $enterprise->id,
            'view_enterprise_id' => $enterprise->id,
        ], $attributes));
    }
}
