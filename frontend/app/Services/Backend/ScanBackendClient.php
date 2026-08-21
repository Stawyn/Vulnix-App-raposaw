<?php

// Documentação leiga: documentacao-leiga/laravel/05_INTEGRACAO_BACKEND.md

namespace App\Services\Backend;

use Illuminate\Support\Facades\Http;

/**
 * Cliente HTTP de varreduras.
 *
 * Explicacao leiga: e o ponto unico que conversa com o backend Python para
 * iniciar, cancelar ou consultar o progresso de uma varredura. Ele devolve
 * arrays simples para os servicos internos.
 */
class ScanBackendClient
{
    public function status(int $scanId): array
    {
        $response = Http::timeout(4)->get($this->apiUrl() . "/api/v1/scans/{$scanId}/status");

        return [
            'ok' => $response->successful(),
            'status' => $response->status(),
            'data' => $response->successful() ? $response->json() : [],
            'detail' => $response->json('detail') ?? null,
        ];
    }

    public function run(int $scanId): array
    {
        $response = Http::timeout(5)->post($this->apiUrl() . "/api/v1/scans/{$scanId}/run");

        return [
            'ok' => $response->successful(),
            'status' => $response->status(),
            'data' => $response->json() ?? [],
            'detail' => $response->json('detail') ?? null,
        ];
    }

    public function cancel(int $scanId): array
    {
        $response = Http::timeout(5)->delete($this->apiUrl() . "/api/v1/scans/{$scanId}/cancel");

        return [
            'ok' => $response->successful(),
            'status' => $response->status(),
            'data' => $response->json() ?? [],
            'detail' => $response->json('detail') ?? null,
        ];
    }

    private function apiUrl(): string
    {
        return rtrim(config('vulnix.api_url', 'http://localhost:8001'), '/');
    }
}
