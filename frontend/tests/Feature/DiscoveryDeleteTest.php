<?php

namespace Tests\Feature;

use App\Livewire\DiscoveryIndex;
use App\Models\DiscoveredAsset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DiscoveryDeleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirm_delete_removes_discovered_assets_for_domain(): void
    {
        DiscoveredAsset::query()->create([
            'domain' => 'example.com',
            'subdomain' => null,
            'ip' => '93.184.216.34',
            'port' => '80',
            'service' => 'http',
            'status' => 'discovered',
        ]);

        Livewire::test(DiscoveryIndex::class)
            ->set('deleteDomainName', 'example.com')
            ->set('showDeleteModal', true)
            ->call('confirmDelete')
            ->assertSet('showDeleteModal', false)
            ->assertSet('deleteDomainName', '')
            ->assertSet('scanMessage', 'Resultados da descoberta excluídos.');

        $this->assertDatabaseMissing('discovered_assets', [
            'domain' => 'example.com',
            'port' => '80',
        ]);
    }

    public function test_cancel_delete_keeps_discovered_assets(): void
    {
        DiscoveredAsset::query()->create([
            'domain' => 'example.com',
            'subdomain' => null,
            'ip' => '93.184.216.34',
            'port' => '443',
            'service' => 'ssl/http',
            'status' => 'discovered',
        ]);

        Livewire::test(DiscoveryIndex::class)
            ->call('openDeleteModal', 'example.com')
            ->assertSet('showDeleteModal', true)
            ->call('cancelDelete')
            ->assertSet('showDeleteModal', false)
            ->assertSet('deleteDomainName', '');

        $this->assertDatabaseHas('discovered_assets', [
            'domain' => 'example.com',
            'port' => '443',
        ]);
    }

    public function test_confirm_delete_clears_domain_filter_state(): void
    {
        DiscoveredAsset::query()->create([
            'domain' => 'example.com',
            'subdomain' => null,
            'ip' => '93.184.216.34',
            'port' => '80',
            'service' => 'http',
            'status' => 'discovered',
        ]);

        $domainKey = md5('example.com');

        Livewire::test(DiscoveryIndex::class)
            ->set('domainFilters', [$domainKey => 'api'])
            ->set('domainServiceFilters', [$domainKey => 'web'])
            ->set('domainHostLimits', ['example.com' => 100])
            ->set('deleteDomainName', 'example.com')
            ->call('confirmDelete')
            ->assertSet('domainFilters', [])
            ->assertSet('domainServiceFilters', [])
            ->assertSet('domainHostLimits', []);
    }

    public function test_delete_asset_removes_single_discovered_service(): void
    {
        $asset = DiscoveredAsset::query()->create([
            'domain' => 'example.com',
            'subdomain' => 'www.example.com',
            'ip' => '93.184.216.34',
            'port' => '443',
            'service' => 'https',
            'status' => 'discovered',
        ]);

        Livewire::test(DiscoveryIndex::class)
            ->call('deleteAsset', $asset->id)
            ->assertSet('scanMessage', 'Serviço removido da descoberta.');

        $this->assertDatabaseMissing('discovered_assets', [
            'id' => $asset->id,
        ]);
    }

    public function test_delete_host_removes_all_services_for_subdomain(): void
    {
        DiscoveredAsset::query()->create([
            'domain' => 'example.com',
            'subdomain' => 'www.example.com',
            'ip' => '93.184.216.34',
            'port' => '443',
            'service' => 'https',
            'status' => 'discovered',
        ]);

        DiscoveredAsset::query()->create([
            'domain' => 'example.com',
            'subdomain' => null,
            'ip' => '93.184.216.34',
            'port' => '80',
            'service' => 'http',
            'status' => 'discovered',
        ]);

        Livewire::test(DiscoveryIndex::class)
            ->call('deleteHost', 'example.com', 'www.example.com')
            ->assertSet('scanMessage', 'Host www.example.com removido da descoberta.');

        $this->assertDatabaseMissing('discovered_assets', [
            'domain' => 'example.com',
            'subdomain' => 'www.example.com',
        ]);

        $this->assertDatabaseHas('discovered_assets', [
            'domain' => 'example.com',
            'port' => '80',
        ]);
    }
}
