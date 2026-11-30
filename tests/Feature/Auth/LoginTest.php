<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    public function test_login_returns_token_and_enterprise_data(): void
    {
        $enterprise = $this->createEnterprise(['name' => 'Igreja Central']);
        $user = $this->createUser($enterprise, ['email' => 'admin@example.com']);

        $response = $this->postJson('/api/login', ['email' => 'admin@example.com', 'password' => 'senha-segura-123']);

        $response->assertOk()
            ->assertJsonStructure(['user' => ['id', 'email'], 'token', 'enterprise', 'enterprise_name'])
            ->assertJsonPath('user.email', 'admin@example.com')
            ->assertJsonPath('enterprise_name', 'Igreja Central');

        $this->assertNotEmpty($response->json('token'));
        $this->assertNotNull($user->tokens()->first()->expires_at, 'o token do login deve expirar');
        $this->assertArrayNotHasKey('password', $response->json('user'));
    }

    public function test_wrong_password_returns_the_validation_message_and_no_token(): void
    {
        $enterprise = $this->createEnterprise();
        $this->createUser($enterprise, ['email' => 'admin@example.com']);

        $response = $this->postJson('/api/login', ['email' => 'admin@example.com', 'password' => 'senha-errada']);

        $response->assertJsonPath('message', 'Credenciais não constam em nosso registro.');
        $this->assertNull($response->json('token'));
    }

    public function test_inactive_user_cannot_login(): void
    {
        $enterprise = $this->createEnterprise();
        $this->createUser($enterprise, ['email' => 'inativo@example.com', 'active' => 0]);

        $response = $this->postJson('/api/login', ['email' => 'inativo@example.com', 'password' => 'senha-segura-123']);

        $this->assertNull($response->json('token'));
        $this->assertStringContainsString('inativo', (string) $response->json('message'));
    }

    public function test_login_is_rate_limited_per_email_and_returns_a_portuguese_message(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/login', ['email' => 'alvo@example.com', 'password' => 'x'])
                ->assertStatus(500); // credenciais inválidas (comportamento atual da API)
        }

        $blocked = $this->postJson('/api/login', ['email' => 'alvo@example.com', 'password' => 'x']);

        $blocked->assertStatus(429)
            ->assertJsonPath('message', 'Muitas tentativas. Aguarde um momento e tente novamente.')
            ->assertHeader('Retry-After');

        // Outro e-mail, mesmo IP, não é bloqueado junto.
        $this->postJson('/api/login', ['email' => 'outro@example.com', 'password' => 'x'])
            ->assertStatus(500);
    }

    public function test_public_endpoints_have_a_throttle_middleware(): void
    {
        $expected = [
            'api/login' => 'throttle:login',
            'api/register' => 'throttle:auth-public',
            'api/reset' => 'throttle:auth-sensitive',
            'api/verify' => 'throttle:auth-sensitive',
            'api/newPassword' => 'throttle:auth-sensitive',
            'api/create-pre-registration' => 'throttle:public-api',
            'api/enterprise/get-api' => 'throttle:public-api',
            'api/enterprise/store-api' => 'throttle:public-api',
            'api/active-pre-registration/{id}' => 'throttle:public-api',
        ];

        foreach ($expected as $uri => $middleware) {
            $route = collect(app('router')->getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === $uri);
            $this->assertNotNull($route, "rota {$uri} não encontrada");
            $this->assertContains($middleware, $route->gatherMiddleware(), "rota {$uri} sem {$middleware}");
        }
    }
}
