<?php

namespace Tests\Unit;

use App\Models\DiscoveredAsset;
use App\Repositories\DiscoveredAssetRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiscoveredAssetRepositoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_replace_from_scan_results_persists_when_scanned_hosts_is_empty(): void
    {
        $repository = new DiscoveredAssetRepository();

        $repository->replaceFromScanResults('Example.COM', [
            [
                'host' => 'example.com',
                'ip' => '93.184.216.34',
                'port' => '443',
                'protocol' => 'tcp',
                'service' => 'https',
                'service_detail' => 'nginx',
                'host_info' => ['country' => 'US'],
            ],
        ], []);

        $this->assertDatabaseHas('discovered_assets', [
            'domain' => 'example.com',
            'subdomain' => null,
            'port' => '443',
            'service' => 'https',
            'ip' => '93.184.216.34',
        ]);

        $asset = DiscoveredAsset::query()->first();
        $this->assertIsArray($asset->metadata);
        $this->assertSame('tcp', $asset->metadata['protocol']);
        $this->assertIsArray($asset->host_info);
        $this->assertSame('US', $asset->host_info['country']);
    }
}
