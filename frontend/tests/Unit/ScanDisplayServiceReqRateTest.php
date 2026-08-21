<?php

namespace Tests\Unit;

use App\Services\Scans\ScanDisplayService;
use App\Repositories\VulnerabilityRepository;
use PHPUnit\Framework\TestCase;

class ScanDisplayServiceReqRateTest extends TestCase
{
    public function test_uses_reported_rate_when_positive(): void
    {
        $service = new ScanDisplayService($this->createMock(VulnerabilityRepository::class));

        $result = $service->effectiveReqRate(4.5, 100, 80, 1.0, 3.0);

        $this->assertSame(4.5, $result['rate']);
        $this->assertSame(100, $result['previous_req_count']);
    }

    public function test_derives_rate_from_req_count_delta(): void
    {
        $service = new ScanDisplayService($this->createMock(VulnerabilityRepository::class));

        $result = $service->effectiveReqRate(0.0, 50, 20, 1.0, 3.0);

        $this->assertSame(15.0, $result['rate']);
    }

    public function test_format_shows_tilde_for_derived_rate(): void
    {
        $service = new ScanDisplayService($this->createMock(VulnerabilityRepository::class));

        $this->assertSame('~2.5 req/s', $service->formatReqRateDisplay(2.5, 40, true));
        $this->assertSame('4.0 req/s', $service->formatReqRateDisplay(4.0, 40, false));
        $this->assertSame('Aguardando amostra', $service->formatReqRateDisplay(0.0, 12, false));
    }

    public function test_header_hero_uses_contextual_copy_for_completed_scan(): void
    {
        $service = new ScanDisplayService($this->createMock(VulnerabilityRepository::class));

        $hero = $service->headerHero(
            'https://example.com/',
            'concluido',
            'Enumerando portas TCP, serviços e superfície de rede alcançável.',
            '1m 42s',
            0,
            '',
        );

        $this->assertSame('example.com', $hero['host']);
        $this->assertFalse($hero['show_progress']);
        $this->assertFalse($hero['show_context']);
        $this->assertSame('', $hero['context']);
    }

    public function test_header_hero_shows_progress_for_running_scan(): void
    {
        $service = new ScanDisplayService($this->createMock(VulnerabilityRepository::class));

        $hero = $service->headerHero(
            'example.com',
            'em_progresso',
            'Enumerando portas TCP, serviços e superfície de rede alcançável.',
            '12s',
            0,
            'Varredura de portas em andamento',
        );

        $this->assertTrue($hero['show_progress']);
        $this->assertTrue($hero['show_context']);
        $this->assertSame('Enumerando portas TCP, serviços e superfície de rede alcançável.', $hero['context']);
    }
}
