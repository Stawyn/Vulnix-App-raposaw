<?php

namespace Database\Seeders;

use App\Models\Target;
use App\Repositories\DiscoveredAssetRepository;
use Illuminate\Database\Seeder;

/**
 * Preenche a tela Descoberta com example.com (dados de varredura manual).
 *
 * Executar: php artisan db:seed --class=DiscoveryExampleSeeder
 */
class DiscoveryExampleSeeder extends Seeder
{
    private const DEMO_URL = 'https://example.com';

    public function run(): void
    {
        $domain = 'example.com';
        $ip = $this->resolveIp($domain);

        $results = [
            [
                'host' => $domain,
                'ip' => $ip,
                'port' => '80',
                'protocol' => 'tcp',
                'service' => 'http',
                'service_detail' => 'Cloudflare http proxy',
                'host_info' => $this->hostInfo($domain, $ip),
            ],
            [
                'host' => $domain,
                'ip' => $ip,
                'port' => '443',
                'protocol' => 'tcp',
                'service' => 'https',
                'service_detail' => 'Cloudflare http proxy',
                'host_info' => $this->hostInfo($domain, $ip),
            ],
            [
                'host' => 'www.'.$domain,
                'ip' => $ip,
                'port' => '443',
                'protocol' => 'tcp',
                'service' => 'https',
                'service_detail' => 'Cloudflare http proxy',
                'host_info' => $this->hostInfo('www.'.$domain, $ip),
            ],
        ];

        $repository = new DiscoveredAssetRepository();
        $repository->replaceFromScanResults($domain, $results, [$domain, 'www.'.$domain]);

        $this->ensureDemoTarget();

        $this->command?->info("Discovery: {$domain} — ".count($results).' portas gravadas (IP '.$ip.').');
    }

    private function ensureDemoTarget(): void
    {
        $existing = Target::withTrashed()->where('url', self::DEMO_URL)->first();

        if ($existing) {
            $existing->forceFill([
                'descricao' => 'Domínio de referência IANA (sempre online)',
                'tipo' => 'web',
                'ativo' => true,
                'deleted_at' => null,
            ])->save();

            return;
        }

        Target::create([
            'url' => self::DEMO_URL,
            'descricao' => 'Domínio de referência IANA (sempre online)',
            'tipo' => 'web',
            'ativo' => true,
        ]);
    }

    private function resolveIp(string $domain): string
    {
        $records = @dns_get_record($domain, DNS_A);

        if (is_array($records) && $records !== []) {
            $ip = $records[0]['ip'] ?? null;
            if (is_string($ip) && $ip !== '') {
                return $ip;
            }
        }

        $fallback = gethostbyname($domain);

        return $fallback !== $domain ? $fallback : '93.184.216.34';
    }

    /**
     * @return array<string, mixed>
     */
    private function hostInfo(string $hostname, string $ip): array
    {
        return [
            'ip' => $ip,
            'hostname' => $hostname,
            'country' => 'United States',
            'country_code' => 'US',
            'org' => 'IANA / Cloudflare',
            'isp' => 'Cloudflare, Inc.',
            'is_cdn' => true,
            'cdn_name' => 'Cloudflare',
        ];
    }
}
