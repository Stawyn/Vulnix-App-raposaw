<?php

namespace App\Services\Backend;

use App\Support\UserFacingSanitizer;
use Illuminate\Support\Facades\Http;

/**
 * Cliente da configuração local da IA. A chave nunca é registrada ou retornada.
 */
class AssistantConfigClient
{
    private const TEST_STATES = ['connected', 'unset', 'invalid', 'error'];

    private function baseUrl(): string
    {
        return rtrim(config('vulnix.api_url', 'http://127.0.0.1:8001'), '/') . '/api/v1/assistant';
    }

    /**
     * @return array{has_key: bool}
     */
    public function status(): array
    {
        try {
            $response = Http::connectTimeout(2)->timeout(6)->get($this->baseUrl() . '/key/status');
            if ($response->successful()) {
                return ['has_key' => (bool) $response->json('has_key', false)];
            }
        } catch (\Throwable) {
            // A tela mantém um estado seguro e orienta o usuário a ativar o motor.
        }

        return ['has_key' => false];
    }

    /**
     * @return array{ok: bool, has_key: bool, test: array{state: string, message: string}}
     */
    public function saveKey(string $apiKey): array
    {
        try {
            $response = Http::connectTimeout(3)->timeout(25)
                ->post($this->baseUrl() . '/key', ['api_key' => $apiKey]);

            if ($response->successful()) {
                return [
                    'ok' => (bool) $response->json('ok', false),
                    'has_key' => (bool) $response->json('has_key', false),
                    'test' => $this->normalizeTest($response->json('test')),
                ];
            }
        } catch (\Throwable) {
            // Nunca registre a requisição: ela contém uma chave privada.
        }

        return [
            'ok' => false,
            'has_key' => false,
            'test' => [
                'state' => 'error',
                'message' => 'Não foi possível salvar a chave agora. Confirme que o motor está ativo.',
            ],
        ];
    }

    /**
     * @return array{state: string, message: string}
     */
    public function test(): array
    {
        try {
            $response = Http::connectTimeout(3)->timeout(25)->post($this->baseUrl() . '/key/test');
            if ($response->successful()) {
                return $this->normalizeTest($response->json());
            }
        } catch (\Throwable) {
            // Estado amigável abaixo.
        }

        return ['state' => 'error', 'message' => 'Não foi possível testar a conexão agora.'];
    }

    /**
     * @return array{ok: bool, has_key: bool}
     */
    public function clearKey(): array
    {
        try {
            $response = Http::connectTimeout(3)->timeout(10)->delete($this->baseUrl() . '/key');
            if ($response->successful()) {
                return [
                    'ok' => (bool) $response->json('ok', false),
                    'has_key' => (bool) $response->json('has_key', false),
                ];
            }
        } catch (\Throwable) {
            // Estado seguro abaixo.
        }

        return ['ok' => false, 'has_key' => true];
    }

    /**
     * @return array{state: string, message: string}
     */
    private function normalizeTest(mixed $raw): array
    {
        $raw = is_array($raw) ? $raw : [];
        $state = (string) ($raw['state'] ?? 'error');

        if (! in_array($state, self::TEST_STATES, true)) {
            $state = 'error';
        }

        $message = UserFacingSanitizer::sanitize((string) ($raw['message'] ?? ''));

        return [
            'state' => $state,
            'message' => is_string($message) ? $message : '',
        ];
    }
}
