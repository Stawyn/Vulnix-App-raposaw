<?php

// Documentação leiga: documentacao-leiga/laravel/05_INTEGRACAO_BACKEND.md

namespace App\Services\Backend;

use Illuminate\Support\Facades\Http;

/**
 * Cliente HTTP da descoberta.
 *
 * Explicacao leiga: e o "telefone" que o Laravel usa para pedir ao backend
 * Python para descobrir subdominios, varrer portas, cancelar jobs, tirar
 * screenshot e consultar informacoes de IP. Nenhuma tela deve chamar esses
 * endpoints diretamente.
 */
class DiscoveryBackendClient
{
    public function startSubdomainDiscovery(string $domain): array
    {
        $response = Http::timeout(10)->post($this->apiUrl() . '/api/v1/discovery/subfinder/start', [
            'domain' => $domain,
        ]);

        return $this->toResult($response);
    }

    public function pollSubdomainDiscovery(string $jobId): array
    {
        $response = Http::timeout(5)->get($this->apiUrl() . "/api/v1/discovery/subfinder/{$jobId}/status");

        return $this->toResult($response);
    }

    public function cancelSubdomainDiscovery(string $jobId): void
    {
        Http::timeout(5)->delete($this->apiUrl() . "/api/v1/discovery/subfinder/{$jobId}/cancel");
    }

    public function startPortScan(string $domain, array $targets, string $timingTemplate, string $portsRange): array
    {
        $response = Http::timeout(10)->post($this->apiUrl() . '/api/v1/discovery/start', [
            'domain' => $domain,
            'targets' => $targets,
            'timing_template' => $timingTemplate,
            'ports_range' => $portsRange,
        ]);

        return $this->toResult($response);
    }

    public function pollPortScan(string $jobId): array
    {
        $response = Http::timeout(5)->get($this->apiUrl() . "/api/v1/discovery/{$jobId}/status");

        return $this->toResult($response);
    }

    public function cancelPortScan(string $jobId): void
    {
        Http::timeout(5)->delete($this->apiUrl() . "/api/v1/discovery/{$jobId}/cancel");
    }

    /**
     * @return array{b64: ?string, error: ?string}
     */
    public function screenshot(string $url): array
    {
        try {
            $response = Http::timeout(30)->get($this->apiUrl() . '/api/v1/discovery/screenshot', ['url' => $url]);

            if ($response->successful()) {
                return [
                    'b64' => $response->json('screenshot_b64'),
                    'error' => null,
                ];
            }

            $detail = $response->json('detail');
            $error = is_array($detail)
                ? ($detail['error'] ?? 'Captura visual indisponível.')
                : ($detail ?? 'Captura visual indisponível.');

            return [
                'b64' => null,
                'error' => is_string($error) ? $error : 'Captura visual indisponível.',
            ];
        } catch (\Throwable $exception) {
            return [
                'b64' => null,
                'error' => 'Captura visual indisponível. Verifique se o motor de análise está ativo.',
            ];
        }
    }

    public function ipIntel(string $ip): array
    {
        $response = Http::timeout(10)->get($this->apiUrl() . '/api/v1/discovery/ip-intel', ['ip' => $ip]);

        return $this->toResult($response);
    }

    private function toResult($response): array
    {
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
