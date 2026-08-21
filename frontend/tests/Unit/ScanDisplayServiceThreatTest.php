<?php

namespace Tests\Unit;

use App\Services\Scans\ScanDisplayService;
use App\Repositories\VulnerabilityRepository;
use PHPUnit\Framework\TestCase;

class ScanDisplayServiceThreatTest extends TestCase
{
    private ScanDisplayService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ScanDisplayService($this->createMock(VulnerabilityRepository::class));
    }

    public function test_threat_tone_maps_severity_classes(): void
    {
        $this->assertSame('is-critical', $this->service->threatTone('critical'));
        $this->assertSame('is-high', $this->service->threatTone('high'));
        $this->assertSame('is-medium', $this->service->threatTone('medium'));
        $this->assertSame('is-low', $this->service->threatTone('low'));
        $this->assertSame('is-info', $this->service->threatTone('info'));
        $this->assertSame('is-empty', $this->service->threatTone('clean'));
    }

    public function test_threat_ring_percent_increases_with_severity(): void
    {
        $this->assertSame(38, $this->service->threatRingPercent('critical'));
        $this->assertSame(34, $this->service->threatRingPercent('high'));
        $this->assertSame(30, $this->service->threatRingPercent('medium'));
        $this->assertSame(26, $this->service->threatRingPercent('low'));
        $this->assertSame(22, $this->service->threatRingPercent('info'));
        $this->assertSame(22, $this->service->threatRingPercent('clean'));
    }

    public function test_threat_headline_for_clean_and_high(): void
    {
        $this->assertSame('Sem ameaças identificadas', $this->service->threatHeadline('clean', 'Sem risco'));
        $this->assertSame('Nível de ameaça alto', $this->service->threatHeadline('high', 'Alto'));
        $this->assertSame('Ainda sem achados registrados', $this->service->threatHeadline('info', 'Sem achados'));
    }

    public function test_threat_description_mentions_open_findings(): void
    {
        $text = $this->service->threatDescription('high', 3, 'concluido');
        $this->assertStringContainsString('3 achados abertos', $text);
        $this->assertStringContainsString('alta severidade', $text);
    }

    public function test_threat_open_findings_label(): void
    {
        $this->assertSame('4 achados abertos', $this->service->threatOpenFindingsLabel(4, 'concluido'));
        $this->assertSame('Nenhum achado registrado', $this->service->threatOpenFindingsLabel(0, 'concluido'));
        $this->assertSame('Nenhum achado registrado até agora', $this->service->threatOpenFindingsLabel(0, 'em_progresso'));
    }
}
