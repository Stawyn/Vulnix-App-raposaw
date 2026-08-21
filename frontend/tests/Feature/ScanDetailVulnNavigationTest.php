<?php

namespace Tests\Feature;

use App\Livewire\ScanDetail;
use App\Models\Scan;
use App\Models\Target;
use App\Models\Vulnerabilidade;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ScanDetailVulnNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_navigate_vulnerability_cycles_through_filtered_list(): void
    {
        [$scan, $first, $second] = $this->seedScanWithVulnerabilities();

        Livewire::test(ScanDetail::class, ['scan' => $scan->id])
            ->call('showVulnerability', $first->id)
            ->assertSet('selectedVulnId', $first->id)
            ->call('navigateVulnerability', 'next')
            ->assertSet('selectedVulnId', $second->id)
            ->call('navigateVulnerability', 'prev')
            ->assertSet('selectedVulnId', $first->id);
    }

    public function test_navigate_vulnerability_wraps_at_list_edges(): void
    {
        [$scan, $first, $second] = $this->seedScanWithVulnerabilities();

        Livewire::test(ScanDetail::class, ['scan' => $scan->id])
            ->call('showVulnerability', $first->id)
            ->call('navigateVulnerability', 'prev')
            ->assertSet('selectedVulnId', $second->id)
            ->call('navigateVulnerability', 'next')
            ->assertSet('selectedVulnId', $first->id);
    }

    /**
     * @return array{0: Scan, 1: Vulnerabilidade, 2: Vulnerabilidade}
     */
    private function seedScanWithVulnerabilities(): array
    {
        $target = Target::query()->create([
            'url' => 'https://example.test',
            'descricao' => 'Test target',
            'tipo' => 'web',
        ]);

        $scan = Scan::query()->create([
            'target_id' => $target->id,
            'tipo_scan' => 'owasp',
            'status' => 'concluido',
            'total_vulnerabilidades' => 2,
        ]);

        $first = Vulnerabilidade::query()->create([
            'scan_id' => $scan->id,
            'target_id' => $target->id,
            'nome' => 'Achado A',
            'descricao' => 'Descrição A',
            'severidade' => 'high',
            'url_afetada' => 'https://example.test/a',
        ]);

        $second = Vulnerabilidade::query()->create([
            'scan_id' => $scan->id,
            'target_id' => $target->id,
            'nome' => 'Achado B',
            'descricao' => 'Descrição B',
            'severidade' => 'medium',
            'url_afetada' => 'https://example.test/b',
        ]);

        return [$scan, $first, $second];
    }
}
