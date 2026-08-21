<?php

namespace Tests\Feature;

use App\Livewire\ReportOptions;
use App\Livewire\ReportScanIndex;
use App\Livewire\ReportTargetIndex;
use App\Models\Scan;
use App\Models\Target;
use App\Models\Vulnerabilidade;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ScanReportFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_generate_reports_lists_targets_with_scans(): void
    {
        [$target] = $this->seedScan();

        Livewire::test(ReportTargetIndex::class)
            ->assertSee('Alvos com varreduras')
            ->assertDontSee('Arquivos baixados')
            ->assertSee('Relatórios');
    }

    public function test_target_reports_lists_scans(): void
    {
        [$target, $scan] = $this->seedScan();

        Livewire::test(ReportScanIndex::class, ['target' => $target->id])
            ->assertSee('#' . $scan->id)
            ->assertSee('Escolher');
    }

    public function test_report_options_offers_two_report_types(): void
    {
        [, $scan] = $this->seedScan();

        Livewire::test(ReportOptions::class, ['scan' => $scan->id])
            ->assertSee('Relatório Técnico')
            ->assertSee('Relatório Executivo de Segurança')
            ->assertSee('Escolher relatório')
            ->assertDontSee('Relatório de Superfície Afetada');
    }

    public function test_typed_scan_report_routes_render(): void
    {
        [, $scan] = $this->seedScan('XSS refletido');

        $this->get(route('scans.report', ['scan' => $scan, 'type' => 'technical']))
            ->assertOk()
            ->assertSee('Relatório Técnico Vulnix')
            ->assertSee('XSS refletido');

        $this->get(route('scans.report', ['scan' => $scan, 'type' => 'executive']))
            ->assertOk()
            ->assertSee('Relat&oacute;rio Executivo de Seguran&ccedil;a Vulnix', false);

        $this->get(route('scans.report', ['scan' => $scan, 'type' => 'affected']))
            ->assertOk()
            ->assertSee('Relat&oacute;rio de Superf&iacute;cie Afetada Vulnix', false);
    }

    public function test_invalid_report_type_returns_not_found(): void
    {
        [, $scan] = $this->seedScan();

        $this->get(route('scans.report', ['scan' => $scan, 'type' => 'invalid']))
            ->assertNotFound();
    }

    /**
     * @return array{0: Target, 1: Scan}
     */
    private function seedScan(?string $vulnName = null): array
    {
        $target = Target::query()->create([
            'url' => 'https://example.test',
            'descricao' => 'Alvo de teste',
            'tipo' => 'web',
        ]);

        $scan = Scan::query()->create([
            'target_id' => $target->id,
            'tipo_scan' => 'owasp',
            'status' => 'concluido',
            'total_vulnerabilidades' => $vulnName ? 1 : 0,
        ]);

        if ($vulnName) {
            Vulnerabilidade::query()->create([
                'scan_id' => $scan->id,
                'target_id' => $target->id,
                'nome' => $vulnName,
                'descricao' => 'Descrição de teste',
                'severidade' => 'high',
                'url_afetada' => 'https://example.test/vuln',
            ]);
        }

        return [$target, $scan];
    }
}
