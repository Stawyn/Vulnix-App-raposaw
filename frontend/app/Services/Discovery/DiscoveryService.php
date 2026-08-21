<?php

// Documentação leiga: documentacao-leiga/laravel/04_SERVICES.md

namespace App\Services\Discovery;

use App\Models\Target;
use App\Repositories\DiscoveredAssetRepository;
use App\Repositories\TargetRepository;
use App\Services\Backend\DiscoveryBackendClient;
use App\Services\Backend\HttpProbeClient;
use App\Support\BackendErrorMapper;
use App\Support\DomainNormalizer;
use Illuminate\Support\Facades\Log;

/**
 * Servico de descoberta de ativos.
 *
 * Explicacao leiga: esta classe coordena o fluxo inteiro da tela Descoberta.
 * Ela limpa o dominio digitado, pede jobs ao backend, interpreta resultados,
 * salva assets encontrados e transforma um asset em alvo monitorado quando o
 * usuario clica em promover.
 */
class DiscoveryService
{
    public function __construct(
        private DiscoveryBackendClient $backend,
        private HttpProbeClient $probeClient,
        private DiscoveredAssetRepository $assets,
        private TargetRepository $targets,
        private DomainNormalizer $domains,
        private BackendErrorMapper $errors,
    ) {
    }

    public function cleanDomain(string $input): string
    {
        return $this->domains->clean($input);
    }

    public function resolvePortsRangeForScan(string $portsRange, string $rawDomainInput): string
    {
        if ($portsRange !== 'none') {
            return $portsRange;
        }

        $port = $this->domains->resolveImplicitScanPort($rawDomainInput);

        return 'p:' . $port;
    }

    public function isValidHost(string $host): bool
    {
        return $this->domains->isValidDiscoveryHost($host);
    }

    public function groupedTree()
    {
        return $this->assets->getGroupedTree();
    }

    public function targetUrls(): array
    {
        return $this->targets->urls();
    }

    public function startSubdomainDiscovery(string $domain): array
    {
        try {
            $result = $this->backend->startSubdomainDiscovery($domain);

            if (!$result['ok']) {
                return ['ok' => false, 'message' => $this->errors->discoveryStartFailure($result['detail'])];
            }

            $jobId = $result['data']['job_id'] ?? null;
            if (!$jobId) {
                return ['ok' => false, 'message' => 'O motor retornou um identificador inválido. Tente novamente.'];
            }

            return ['ok' => true, 'job_id' => $jobId];
        } catch (\Throwable) {
            return ['ok' => false, 'message' => $this->errors->discoveryBackendOffline()];
        }
    }

    public function pollSubdomainDiscovery(string $jobId, string $domain, int $maxTargets): array
    {
        try {
            $result = $this->backend->pollSubdomainDiscovery($jobId);
            if (!$result['ok']) {
                return ['status' => 'running'];
            }

            $data = $result['data'];
            $status = $data['status'] ?? 'running';

            if ($status === 'done') {
                $subdomains = $this->filterSubdomains($domain, (array) ($data['subdomains'] ?? []));
                $existing = $this->assets->getExistingSubdomains($domain);
                $selected = array_slice(array_merge([$domain], $subdomains), 0, $maxTargets);

                return [
                    'status' => 'done',
                    'subdomains' => $subdomains,
                    'existing' => $existing,
                    'selected' => $selected,
                ];
            }

            if ($status === 'failed' || $status === 'cancelled') {
                return [
                    'status' => $status,
                    'message' => $data['message'] ?? 'A enumeracao de subdominios falhou ou foi cancelada.',
                ];
            }

            return ['status' => 'running'];
        } catch (\Throwable) {
            return ['status' => 'running'];
        }
    }

    public function cancelSubdomainDiscovery(?string $jobId): void
    {
        if (!$jobId) {
            return;
        }

        try {
            $this->backend->cancelSubdomainDiscovery($jobId);
        } catch (\Throwable) {
            // Cancel should still restore UI state even if backend is unavailable.
        }
    }

    public function startPortScan(string $domain, array $targets, string $timingTemplate, string $portsRange, string $rawDomainInput = ''): array
    {
        try {
            $resolvedPorts = $this->resolvePortsRangeForScan($portsRange, $rawDomainInput !== '' ? $rawDomainInput : $domain);
            $result = $this->backend->startPortScan($domain, $targets, $timingTemplate, $resolvedPorts);

            if (!$result['ok']) {
                return ['ok' => false, 'message' => 'Falha ao iniciar varredura. Tente novamente.'];
            }

            return [
                'ok' => true,
                'job_id' => $result['data']['job_id'] ?? null,
                'targets_count' => (int) ($result['data']['targets_count'] ?? max(count($targets), 1)),
            ];
        } catch (\Throwable) {
            return ['ok' => false, 'message' => $this->errors->discoveryBackendOffline()];
        }
    }

    public function pollPortScan(string $jobId, array $scannedHosts = []): array
    {
        try {
            $result = $this->backend->pollPortScan($jobId);
            if (!$result['ok']) {
                return ['status' => 'running'];
            }

            $data = $result['data'];
            if (($data['status'] ?? '') === 'completed') {
                $this->persistPortScanResults(
                    (string) ($data['domain'] ?? ''),
                    (array) ($data['results'] ?? []),
                    $scannedHosts,
                );
            }

            return $data;
        } catch (\Throwable $exception) {
            Log::error('[DiscoveryService] pollPortScan failed', [
                'job_id' => $jobId,
                'error' => $exception->getMessage(),
            ]);

            return [
                'status' => 'failed',
                'message' => 'Não foi possível salvar os serviços descobertos. Tente novamente.',
            ];
        }
    }

    public function persistPortScanResults(string $domain, array $results, array $scannedHosts = []): void
    {
        $domain = $this->cleanDomain($domain);
        if ($domain === '') {
            throw new \InvalidArgumentException('Domínio inválido para persistir descoberta.');
        }

        $this->assets->replaceFromScanResults($domain, $results, $scannedHosts);
    }

    public function cancelPortScan(?string $jobId): void
    {
        if (!$jobId) {
            return;
        }

        try {
            $this->backend->cancelPortScan($jobId);
        } catch (\Throwable) {
            // UI state should recover even when cancel cannot reach backend.
        }
    }

    public function preparePromotion(int $assetId): array
    {
        $asset = $this->assets->findById($assetId);
        if (!$asset) {
            return ['ok' => false, 'message' => 'Ativo não encontrado.'];
        }

        return [
            'ok' => true,
            'asset' => $asset,
            'url' => $this->assetUrl($asset),
            'host_info' => $asset->host_info ?: null,
        ];
    }

    public function promoteAsset(int $assetId, string $url, string $description = ''): array
    {
        if (Target::where('url', $url)->exists()) {
            return ['ok' => false, 'message' => "O alvo {$url} já existe na lista de alvos."];
        }

        $asset = $this->assets->findById($assetId);
        if (!$asset) {
            return ['ok' => false, 'message' => 'Ativo não encontrado.'];
        }

        Target::create([
            'url' => $url,
            'descricao' => $description ?: 'Descoberto via varredura de portas',
            'tipo' => 'web',
            'ativo' => true,
            'cdn_info' => $asset->host_info ?: null,
        ]);

        $this->assets->markPromoted($assetId);

        return ['ok' => true, 'message' => "Alvo {$url} adicionado com sucesso."];
    }

    public function deleteDomain(string $domain): void
    {
        $this->assets->deleteByDomain($domain);
    }

    public function deleteAsset(int $id): void
    {
        $this->assets->deleteById($id);
    }

    public function deleteHost(string $domain, string $hostName): void
    {
        $this->assets->deleteByHost($domain, $hostName);
    }

    public function findAsset(int $id)
    {
        return $this->assets->findById($id);
    }

    public function probeAsset(int $assetId): ?string
    {
        $asset = $this->assets->findById($assetId);
        if (!$asset) {
            return null;
        }

        $url = $this->assetUrl($asset);
        $metadata = is_array($asset->metadata) ? $asset->metadata : [];

        try {
            $probe = $this->probeClient->probe($url);

            $metadata['http_probed'] = true;
            $metadata['http_status'] = $probe['status'];
            $metadata['http_title'] = $probe['title'];
            $metadata['http_response_time'] = $probe['elapsed_ms'];
            $metadata['http_server'] = $probe['server'];
            $metadata['http_headers'] = array_map(fn ($value) => is_array($value) ? implode(', ', $value) : $value, $probe['headers']);
            $metadata['probed_at'] = now()->toDateTimeString();
            unset($metadata['http_error_msg']);

            $shot = $this->backend->screenshot($url);
            $metadata['screenshot_b64'] = $shot['b64'];
            $metadata['screenshot_error'] = $shot['b64']
                ? null
                : ($shot['error'] ?? 'Captura visual indisponível. Instale o navegador do motor de snapshot (Playwright Chromium).');

            $this->assets->updateMetadata($assetId, $metadata);

            return "Porta {$asset->port} verificada: HTTP {$probe['status']}";
        } catch (\Throwable $exception) {
            $metadata['http_probed'] = true;
            $metadata['http_status'] = 'Error';
            $metadata['http_title'] = 'Erro de Conexao';
            $metadata['http_response_time'] = 0;
            $metadata['http_error_msg'] = $exception->getMessage();
            $metadata['screenshot_b64'] = null;
            $metadata['screenshot_error'] = null;
            $metadata['probed_at'] = now()->toDateTimeString();

            $this->assets->updateMetadata($assetId, $metadata);
            Log::warning("[probeAsset] Falha ao conectar em {$url}: " . $exception->getMessage());

            return null;
        }
    }

    public function ipIntel(string $ip): array
    {
        if ($ip === '') {
            return ['ok' => false, 'message' => 'IP inválido ou não disponível.'];
        }

        try {
            $result = $this->backend->ipIntel($ip);
            if ($result['ok']) {
                return ['ok' => true, 'data' => $result['data']];
            }

            return ['ok' => false, 'message' => 'Falha ao buscar inteligência do IP: ' . ($result['detail'] ?? 'Erro desconhecido')];
        } catch (\Throwable $exception) {
            return ['ok' => false, 'message' => 'Não foi possível conectar ao motor de análise. Verifique se o serviço está ativo e tente novamente.'];
        }
    }

    private function filterSubdomains(string $domain, array $rawSubdomains): array
    {
        $cleaned = array_values(array_unique(array_map(
            fn ($subdomain) => strtolower(trim((string) $subdomain)),
            $rawSubdomains
        )));

        $filtered = [];
        foreach ($cleaned as $subdomain) {
            if ($subdomain === '' || $subdomain === $domain) {
                continue;
            }

            if (str_starts_with($subdomain, 'www.')) {
                $base = substr($subdomain, 4);
                if ($base === $domain || in_array($base, $cleaned, true)) {
                    continue;
                }
            }

            $filtered[] = $subdomain;
        }

        return $filtered;
    }

    private function assetUrl($asset): string
    {
        $host = $asset->subdomain ?: $asset->domain;
        $port = $asset->port;
        $service = strtolower($asset->service ?? '');
        $protocol = in_array($service, ['https', 'https-alt', 'ssl', 'ssl/http', 'ssl/https'], true) ? 'https' : 'http';
        $isStandard = ($protocol === 'http' && (int) $port === 80) || ($protocol === 'https' && (int) $port === 443);

        return $isStandard ? "{$protocol}://{$host}/" : "{$protocol}://{$host}:{$port}/";
    }
}
