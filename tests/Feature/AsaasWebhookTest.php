<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AsaasWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.asaas_webhook_token' => 'token-de-teste']);
    }

    public function test_rejects_request_without_token(): void
    {
        $this->postJson('/api/webhook-asaas', ['event' => 'PAYMENT_RECEIVED'])
            ->assertStatus(403)
            ->assertJsonPath('message', 'Token inválido');
    }

    public function test_rejects_request_with_wrong_token(): void
    {
        $this->withHeaders(['asaas-access-token' => 'outro-token'])
            ->postJson('/api/webhook-asaas', ['event' => 'PAYMENT_RECEIVED'])
            ->assertStatus(403);
    }

    public function test_request_with_valid_token_reaches_the_controller(): void
    {
        $response = $this->withHeaders(['asaas-access-token' => 'token-de-teste'])
            ->postJson('/api/webhook-asaas', []);

        $this->assertNotSame(403, $response->status(), 'token válido não pode ser barrado pelo middleware');
    }
}
