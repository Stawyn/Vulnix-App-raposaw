<?php

namespace Tests\Unit;

use App\Models\Scan;
use App\Repositories\VulnerabilityRepository;
use App\Services\Scans\ScanDisplayService;
use PHPUnit\Framework\TestCase;

class ScanDisplayServicePortsProfileTest extends TestCase
{
    private ScanDisplayService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ScanDisplayService($this->createMock(VulnerabilityRepository::class));
    }

    public function test_full_profile_without_config_shows_all_ports_range(): void
    {
        $scan = new Scan(['tipo_scan' => 'full', 'configuracoes' => []]);

        $this->assertSame('1–65535 portas todas', $this->service->portsProfileLabel($scan));
    }

    public function test_nmap_profile_without_config_shows_top_1000(): void
    {
        $scan = new Scan(['tipo_scan' => 'nmap', 'configuracoes' => []]);

        $this->assertSame('Top 1000', $this->service->portsProfileLabel($scan));
    }

    public function test_rapido_profile_without_config_shows_common_ports(): void
    {
        $scan = new Scan(['tipo_scan' => 'rapido', 'configuracoes' => []]);

        $this->assertSame('Portas comuns', $this->service->portsProfileLabel($scan));
    }

    public function test_explicit_ports_range_all_overrides_profile(): void
    {
        $scan = new Scan([
            'tipo_scan' => 'nmap',
            'configuracoes' => ['ports_range' => 'all'],
        ]);

        $this->assertSame('1–65535 portas todas', $this->service->portsProfileLabel($scan));
    }

    public function test_explicit_ports_range_top1000(): void
    {
        $scan = new Scan([
            'tipo_scan' => 'full',
            'configuracoes' => ['ports_range' => 'top1000'],
        ]);

        $this->assertSame('Top 1000', $this->service->portsProfileLabel($scan));
    }

    public function test_single_port_from_discovery_none_resolution(): void
    {
        $scan = new Scan([
            'tipo_scan' => 'nmap',
            'configuracoes' => ['ports_range' => 'p:443'],
        ]);

        $this->assertSame('Porta 443', $this->service->portsProfileLabel($scan));
    }

    public function test_none_ports_range_shows_target_port_label(): void
    {
        $scan = new Scan([
            'tipo_scan' => 'nmap',
            'configuracoes' => ['ports_range' => 'none'],
        ]);

        $this->assertSame('Porta do alvo', $this->service->portsProfileLabel($scan));
    }
}
