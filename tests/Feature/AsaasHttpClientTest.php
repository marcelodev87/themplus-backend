<?php

namespace Tests\Feature;

use App\Http\AsaasHttpClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class AsaasHttpClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.asaas_url' => 'https://asaas.test/v3', 'app.asaas_api_key' => 'chave-de-teste']);
        Sleep::fake();
    }

    public function test_get_is_retried_after_a_connection_failure(): void
    {
        Http::fake([
            'asaas.test/*' => Http::sequence()
                ->pushFailedConnection()
                ->push(['id' => 'cus_1'], 200),
        ]);

        $result = (new AsaasHttpClient)->get('/customers/cus_1');

        $this->assertSame(['id' => 'cus_1'], $result);
        Http::assertSentCount(2);
    }

    public function test_post_is_never_retried_to_avoid_duplicated_charges(): void
    {
        Http::fake(['asaas.test/*' => Http::sequence()->pushFailedConnection()->push(['id' => 'pay_1'], 200)]);

        try {
            (new AsaasHttpClient)->post('/payments', ['value' => 10]);
            $this->fail('deveria lançar exceção na falha de conexão');
        } catch (\Exception $e) {
            $this->assertSame(\Exception::class, $e::class, 'precisa ser \Exception para a mensagem chegar ao usuário');
            $this->assertStringContainsString('Não foi possível comunicar com o Asaas', $e->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_asaas_error_description_becomes_the_exception_message(): void
    {
        Http::fake(['asaas.test/*' => Http::response(['errors' => [['description' => 'CPF inválido']]], 400)]);

        $this->expectExceptionMessage('CPF inválido');

        (new AsaasHttpClient)->post('/customers', ['cpfCnpj' => '1']);
    }

    public function test_put_sends_the_request_body(): void
    {
        Http::fake(['asaas.test/*' => Http::response(['ok' => true], 200)]);

        (new AsaasHttpClient)->put('/subscriptions/sub_1', ['value' => 99.9]);

        Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
            && $request->url() === 'https://asaas.test/v3/subscriptions/sub_1'
            && $request['value'] === 99.9
            && $request->hasHeader('access_token', 'chave-de-teste'));
    }
}
