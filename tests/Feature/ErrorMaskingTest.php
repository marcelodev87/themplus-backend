<?php

namespace Tests\Feature;

use App\Support\ApiError;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class ErrorMaskingTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    public function test_unauthenticated_request_keeps_the_message_the_frontend_relies_on(): void
    {
        $this->getJson('/api/department')
            ->assertStatus(401)
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_database_errors_are_not_exposed_to_the_client(): void
    {
        $user = $this->createUser($this->createEnterprise());
        Sanctum::actingAs($user);

        Schema::drop('departments'); // força uma QueryException dentro do controller

        $response = $this->getJson('/api/department');

        $response->assertStatus(500)->assertJsonPath('message', ApiError::GENERIC_MESSAGE);
        $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
        $this->assertStringNotContainsString('departments', $response->getContent());
    }

    public function test_business_error_messages_are_still_shown(): void
    {
        $this->postJson('/api/login', ['email' => 'ninguem@example.com', 'password' => 'x'])
            ->assertJsonPath('message', 'Credenciais não constam em nosso registro.');
    }
}
