<?php

namespace App\Services\Backend;

use App\Models\Scan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Cliente de saude do motor.
 */
class BackendHealthClient
{
    public function health(bool $patient = false): array
    {
        $connectTimeout = $patient ? 3 : 2;
        $timeout = $patient ? 12 : 8;

        try {
            $response = Http::connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->get($this->apiUrl() . '/health');
            $online = $response->successful();

            return [
                'online' => $online,
                'database_path' => (string) ($response->json('database_path') ?? ''),
                'scanner_profiles' => $online ? ($response->json('scanner_profiles') ?? []) : [],
                'ip_intel' => $online ? (array) ($response->json('ip_intel') ?? []) : [],
            ];
        } catch (\Throwable) {
            return [
                'online' => false,
                'database_path' => '',
                'scanner_profiles' => [],
                'ip_intel' => [],
            ];
        }
    }

    public function apiDiagnostics(bool $online, bool $databaseOk, array $ipIntel = [], array $scannerProfiles = []): array
    {
        $external = $this->externalIpLookupStatus($online, $ipIntel);
        $internetOnline = $this->internetOnline();
        $capabilities = Scan::capabilitiesForDiagnostic($scannerProfiles);
        $aggregate = Scan::aggregateCapabilityStatus($capabilities, $online);

        return [
            [
                'key' => 'internal_services',
                'name' => 'Serviços internos',
                'status' => $aggregate['status'],
                'desc' => $aggregate['desc'],
                'icon' => 'bi-hdd-network-fill',
                'ready' => $aggregate['ready'],
                'total' => $aggregate['total'],
                'capabilitySummary' => $online && $aggregate['total'] > 0
                    ? "{$aggregate['ready']} de {$aggregate['total']}"
                    : null,
                'capabilities' => $online ? $capabilities : [],
            ],
            [
                'key' => 'local_data',
                'name' => 'Dados locais',
                'status' => $online ? ($databaseOk ? 'online' : 'warning') : 'offline',
                'desc' => $online
                    ? ($databaseOk ? 'Banco de dados sincronizado' : 'Banco de dados fora de sincronia')
                    : 'Banco local sem diagnóstico ativo',
                'icon' => 'bi-database-fill',
            ],
            [
                'key' => 'external_services',
                'name' => 'Serviços externos',
                'status' => $external['status'],
                'desc' => $external['desc'],
                'icon' => 'bi-cloud-check-fill',
            ],
            [
                'key' => 'internet',
                'name' => 'Conexão externa',
                'status' => $internetOnline ? 'online' : 'offline',
                'desc' => $internetOnline ? 'Internet ativa' : 'Internet indisponível',
                'icon' => 'bi-globe',
            ],
        ];
    }

    /**
     * @return array{status: string, desc: string}
     */
    private function externalIpLookupStatus(bool $motorOnline, array $ipIntel): array
    {
        $ipApiOnline = $this->ipLookupApiOnline();
        $offlineRdap = $motorOnline && (bool) ($ipIntel['offline_rdap_available'] ?? false);

        if ($motorOnline && $ipApiOnline) {
            return [
                'status' => 'online',
                'desc' => 'Consulta de informações de rede para IPs descobertos disponível',
            ];
        }

        if ($motorOnline && $offlineRdap) {
            return [
                'status' => 'warning',
                'desc' => 'Consulta online indisponível; enriquecimento local de IPs ainda ativo',
            ];
        }

        if (! $motorOnline && $ipApiOnline) {
            return [
                'status' => 'warning',
                'desc' => 'Consulta online disponível; enriquecimento completo ao religar o motor',
            ];
        }

        return [
            'status' => 'offline',
            'desc' => 'Consulta de informações de rede indisponível',
        ];
    }

    public function currentSqliteDatabasePath(): string
    {
        try {
            $row = DB::selectOne('PRAGMA database_list');
            $file = is_object($row) ? ($row->file ?? '') : '';
            if (is_string($file) && $file !== '') {
                return $file;
            }
        } catch (\Throwable) {
            // Fallback below.
        }

        return (string) config('database.connections.sqlite.database');
    }

    public function databaseMatches(mixed $backendPath): bool
    {
        if (!is_string($backendPath) || $backendPath === '') {
            return false;
        }

        $frontendPath = config('database.connections.sqlite.database');
        if (!is_string($frontendPath) || $frontendPath === '' || $frontendPath === ':memory:') {
            return false;
        }

        $normalize = static function (string $path): string {
            $real = realpath($path) ?: $path;
            return strtolower(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $real));
        };

        return $normalize($backendPath) === $normalize($frontendPath);
    }

    private function apiUrl(): string
    {
        return rtrim(config('vulnix.api_url', 'http://127.0.0.1:8001'), '/');
    }

    private function ipLookupApiOnline(): bool
    {
        try {
            $response = Http::connectTimeout(1)
                ->timeout(2)
                ->get('http://ip-api.com/json/1.1.1.1?fields=status');

            return $response->json('status') === 'success';
        } catch (\Throwable) {
            return false;
        }
    }

    private function internetOnline(): bool
    {
        $probes = [
            'https://1.1.1.1/cdn-cgi/trace',
            'http://ip-api.com/json/?fields=status',
            'https://dns.google/resolve?name=example.com&type=A',
        ];

        foreach ($probes as $url) {
            try {
                if (Http::connectTimeout(1)->timeout(2)->get($url)->successful()) {
                    return true;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return false;
    }
}
