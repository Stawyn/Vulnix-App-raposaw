<?php

namespace App\Services\EmailBreach;

use Illuminate\Support\Facades\Http;

class EmailBreachService
{
    public function check(string $email): array
    {
        $apiUrl = rtrim(config('vulnix.api_url', 'http://127.0.0.1:8001'), '/');

        $response = Http::connectTimeout(3)
            ->timeout(60)
            ->acceptJson()
            ->get($apiUrl . '/api/v1/breach/check', [
                'email' => trim($email),
            ]);

        if ($response->status() === 422) {
            $detail = $response->json('detail');
            $message = is_string($detail) ? $detail : 'Informe um endereço de e-mail válido.';

            return [
                'ok' => false,
                'message' => $message,
                'data' => null,
            ];
        }

        if ($response->status() === 503) {
            $detail = $response->json('detail');

            return [
                'ok' => false,
                'message' => is_string($detail) ? $detail : 'Serviço de consulta indisponível no momento.',
                'data' => null,
            ];
        }

        if (! $response->successful()) {
            return [
                'ok' => false,
                'message' => 'Não foi possível consultar vazamentos. Verifique se o motor da API está em execução.',
                'data' => null,
            ];
        }

        return [
            'ok' => true,
            'message' => null,
            'data' => $response->json(),
        ];
    }
}
