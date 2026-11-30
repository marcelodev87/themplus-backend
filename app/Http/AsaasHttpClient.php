<?php

namespace App\Http;

use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class AsaasHttpClient
{
    private const TIMEOUT_SECONDS = 15;

    private const CONNECT_TIMEOUT_SECONDS = 5;

    private const RETRIES = 2;

    private const RETRY_DELAY_MS = 300;

    private string $token;

    private string $baseUrl;

    public function __construct()
    {
        $this->token = config('app.asaas_api_key');
        $this->baseUrl = config('app.asaas_url');
    }

    private function request(string $method, string $uri, array $data = [])
    {
        $request = Http::withHeaders([
            'accept' => 'application/json',
            'content-type' => 'application/json',
            'access_token' => $this->token,
        ])
            ->timeout(self::TIMEOUT_SECONDS)
            ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS);

        // Só repete requisições idempotentes e apenas quando a conexão falhou.
        // POST/PUT nunca são repetidos para não duplicar cobranças.
        if (in_array($method, ['get', 'delete'], true)) {
            $request = $request->retry(
                self::RETRIES,
                self::RETRY_DELAY_MS,
                fn ($exception) => $exception instanceof ConnectionException,
                throw: false,
            );
        }

        try {
            $response = $request->{$method}($this->baseUrl.$uri, $data);
        } catch (ConnectionException) {
            throw new Exception('Não foi possível comunicar com o Asaas no momento. Tente novamente em instantes.');
        }

        $json = $response->json();
        if ($response->failed() || isset($json['errors'])) {
            $message = $json['errors'][0]['description'] ?? 'Erro desconhecido comunicando com o Asaas.';
            throw new Exception($message);
        }

        return $json;
    }

    public function post(string $uri, array $data = [])
    {
        return $this->request('post', $uri, $data);
    }

    public function get(string $uri)
    {
        return $this->request('get', $uri);
    }

    public function put(string $uri, array $data = [])
    {
        return $this->request('put', $uri, $data);
    }

    public function delete(string $uri)
    {
        return $this->request('delete', $uri);
    }
}
