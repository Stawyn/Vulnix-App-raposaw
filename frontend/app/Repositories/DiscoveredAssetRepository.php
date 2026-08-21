<?php

namespace App\Repositories;

use App\Models\DiscoveredAsset;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Repositorio de assets descobertos.
 *
 * Explicacao leiga: tudo que a tela de Descoberta encontrou e quer guardar,
 * listar ou apagar passa por aqui. Assim a regra de "como agrupar por dominio"
 * ou "como salvar porta/servico" nao fica espalhada pela tela.
 */
class DiscoveredAssetRepository
{
    public function getGroupedTree(): Collection
    {
        return DiscoveredAsset::query()
            ->whereNotNull('port')
            ->orderBy('domain')
            ->orderBy('subdomain')
            ->orderBy('port')
            ->get()
            ->groupBy('domain')
            ->map(fn (Collection $domainAssets) => $domainAssets->groupBy(
                fn (DiscoveredAsset $asset) => $asset->subdomain ?: $asset->domain
            ));
    }

    public function getExistingSubdomains(string $domain): array
    {
        $subdomains = DiscoveredAsset::query()
            ->where('domain', $domain)
            ->whereNotNull('subdomain')
            ->pluck('subdomain')
            ->map(fn ($subdomain) => strtolower((string) $subdomain))
            ->unique()
            ->values()
            ->toArray();

        $mainExists = DiscoveredAsset::query()
            ->where('domain', $domain)
            ->whereNull('subdomain')
            ->exists();

        if ($mainExists) {
            $subdomains[] = $domain;
        }

        return $subdomains;
    }

    public function upsertFromScanResults(string $domain, array $results): void
    {
        $domain = $this->normalizeDomain($domain);

        foreach ($results as $port) {
            $host = $this->normalizeHost((string) ($port['host'] ?? $domain), $domain);
            $subdomain = $host !== $domain ? $host : null;
            $hostInfo = $this->normalizeJsonField($port['host_info'] ?? null);

            DiscoveredAsset::query()->updateOrCreate(
                [
                    'domain' => $domain,
                    'subdomain' => $subdomain,
                    'port' => (string) ($port['port'] ?? ''),
                ],
                [
                    'ip' => $port['ip'] ?? null,
                    'service' => $port['service'] ?? null,
                    'status' => 'discovered',
                    'metadata' => [
                        'protocol' => $port['protocol'] ?? null,
                        'service_detail' => $port['service_detail'] ?? null,
                    ],
                    'host_info' => $hostInfo,
                    'last_seen' => now(),
                ]
            );
        }
    }

    /** Remove portas antigas dos hosts varridos e grava só o resultado atual. */
    public function replaceFromScanResults(string $domain, array $results, array $scannedHosts): void
    {
        $domain = $this->normalizeDomain($domain);
        $hosts = $this->normalizeScannedHosts($domain, $scannedHosts, $results);

        $this->withSqliteRetry(function () use ($domain, $results, $hosts): void {
            foreach ($hosts as $host) {
                $query = DiscoveredAsset::query()->where('domain', $domain);

                if ($host !== $domain) {
                    $query->where('subdomain', $host);
                } else {
                    $query->whereNull('subdomain');
                }

                $query->delete();
            }

            if ($results !== []) {
                $this->upsertFromScanResults($domain, $results);
            }
        });
    }

    public function findById(int $id): ?DiscoveredAsset
    {
        return DiscoveredAsset::query()->find($id);
    }

    public function deleteByDomain(string $domain): void
    {
        $this->withSqliteRetry(function () use ($domain): void {
            DiscoveredAsset::query()->where('domain', $this->normalizeDomain($domain))->delete();
        });
    }

    public function deleteById(int $id): void
    {
        $this->withSqliteRetry(function () use ($id): void {
            DiscoveredAsset::query()->whereKey($id)->delete();
        });
    }

    public function deleteByHost(string $domain, string $hostName): void
    {
        $domain = $this->normalizeDomain($domain);
        $hostName = $this->normalizeHost($hostName, $domain);

        $this->withSqliteRetry(function () use ($domain, $hostName): void {
            $query = DiscoveredAsset::query()->where('domain', $domain);

            if ($hostName !== $domain) {
                $query->where('subdomain', $hostName);
            } else {
                $query->whereNull('subdomain');
            }

            $query->delete();
        });
    }

    public function markPromoted(int $id): void
    {
        DiscoveredAsset::query()->whereKey($id)->update(['status' => 'promoted']);
    }

    public function resetPromotedByHost(string $host): void
    {
        if ($host === '') {
            return;
        }

        DiscoveredAsset::query()
            ->where('status', 'promoted')
            ->where(fn ($query) => $query->where('domain', $host)->orWhere('subdomain', $host))
            ->update(['status' => 'discovered']);
    }

    public function updateMetadata(int $id, array $metadata): void
    {
        DiscoveredAsset::query()
            ->whereKey($id)
            ->update([
                'metadata' => $metadata,
                'updated_at' => now(),
            ]);
    }

    private function normalizeDomain(string $domain): string
    {
        return strtolower(trim($domain));
    }

    private function normalizeHost(string $host, string $domain): string
    {
        $host = strtolower(trim($host));

        return $host !== '' ? $host : $domain;
    }

    /**
     * @param  list<string>  $scannedHosts
     * @param  list<array<string, mixed>>  $results
     * @return list<string>
     */
    private function normalizeScannedHosts(string $domain, array $scannedHosts, array $results): array
    {
        $hosts = collect($scannedHosts)
            ->map(fn ($host) => $this->normalizeHost((string) $host, $domain))
            ->filter()
            ->unique()
            ->values();

        if ($hosts->isEmpty()) {
            $hosts = collect($results)
                ->pluck('host')
                ->map(fn ($host) => $this->normalizeHost((string) $host, $domain))
                ->filter()
                ->unique()
                ->values();
        }

        if ($hosts->isEmpty()) {
            return [$domain];
        }

        return $hosts->all();
    }

    private function normalizeJsonField(mixed $value): ?array
    {
        if (is_array($value)) {
            return $value;
        }

        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : null;
        }

        return null;
    }

    private function withSqliteRetry(callable $callback): void
    {
        $attempt = 0;

        while (true) {
            try {
                DB::transaction($callback);

                return;
            } catch (QueryException $exception) {
                $attempt++;
                $message = strtolower($exception->getMessage());

                if ($attempt >= 5 || !str_contains($message, 'database is locked')) {
                    throw $exception;
                }

                Log::warning('[DiscoveredAssetRepository] SQLite locked; retrying save', [
                    'attempt' => $attempt,
                ]);
                usleep(200000 * $attempt);
            }
        }
    }
}
