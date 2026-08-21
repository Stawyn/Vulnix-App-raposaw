<?php

namespace Tests\Feature;

use App\Livewire\ScanIndex;
use App\Livewire\TargetIndex;
use App\Livewire\VulnerabilityIndex;
use App\Livewire\ReportTargetIndex;
use App\Models\Scan;
use App\Models\Target;
use App\Models\Vulnerabilidade;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class IndexFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_target_filters_by_type_and_sort_cycles(): void
    {
        Target::create(['url' => 'https://web.test', 'tipo' => 'web', 'ativo' => true]);
        Target::create(['url' => 'https://rede.test', 'tipo' => 'network', 'ativo' => true]);

        $component = Livewire::test(TargetIndex::class)
            ->set('typeFilters', ['web'])
            ->call('cycleSort');

        $this->assertSame(['https://web.test'], $component->viewData('targets')->pluck('url')->all());
        $component->assertSet('sortBy', 'url')->assertSet('sortDir', 'asc');
    }

    public function test_scan_filters_by_status_and_profile(): void
    {
        $target = Target::create(['url' => 'https://alvo.test', 'tipo' => 'web', 'ativo' => true]);
        Scan::create(['target_id' => $target->id, 'tipo_scan' => 'nmap', 'status' => 'concluido']);
        Scan::create(['target_id' => $target->id, 'tipo_scan' => 'nuclei', 'status' => 'falhou']);

        $component = Livewire::test(ScanIndex::class)
            ->set('statusFilters', ['concluido'])
            ->set('profileFilters', ['nmap']);

        $this->assertCount(1, $component->viewData('scans'));
        $this->assertSame('nmap', $component->viewData('scans')->first()->tipo_scan);
    }

    public function test_vulnerability_filters_by_multiple_severities_and_date(): void
    {
        $target = Target::create(['url' => 'https://alvo.test', 'tipo' => 'web', 'ativo' => true]);
        $scan = Scan::create(['target_id' => $target->id, 'tipo_scan' => 'nmap', 'status' => 'concluido']);
        $high = Vulnerabilidade::create([
            'scan_id' => $scan->id,
            'target_id' => $target->id,
            'nome' => 'Falha alta',
            'descricao' => 'teste',
            'severidade' => 'high',
            'status' => 'aberto',
        ]);
        $high->forceFill(['created_at' => '2026-08-01 10:00:00'])->save();
        $low = Vulnerabilidade::create([
            'scan_id' => $scan->id,
            'target_id' => $target->id,
            'nome' => 'Falha baixa',
            'descricao' => 'teste',
            'severidade' => 'low',
            'status' => 'aberto',
        ]);
        $low->forceFill(['created_at' => '2026-07-01 10:00:00'])->save();

        $component = Livewire::test(VulnerabilityIndex::class)
            ->set('severityFilters', ['high', 'low'])
            ->set('dateFrom', '2026-08-01');

        $this->assertSame(['Falha alta'], $component->viewData('vulns')->pluck('nome')->all());
    }

    public function test_list_clear_filters_resets_state_consistently(): void
    {
        Livewire::test(TargetIndex::class)
            ->set('search', 'web')
            ->set('typeFilters', ['web'])
            ->set('riskFilters', ['high'])
            ->call('clearFilters')
            ->assertSet('search', '')
            ->assertSet('typeFilters', [])
            ->assertSet('riskFilters', []);

        Livewire::test(ReportTargetIndex::class)
            ->set('search', 'web')
            ->set('lastScanFilters', ['concluido'])
            ->call('clearFilters')
            ->assertSet('search', '')
            ->assertSet('lastScanFilters', []);

        Livewire::test(VulnerabilityIndex::class)
            ->set('search', 'CVE')
            ->set('severityFilters', ['high'])
            ->set('dateFrom', '2026-08-01')
            ->call('clearFilters')
            ->assertSet('search', '')
            ->assertSet('severityFilters', [])
            ->assertSet('dateFrom', '');
    }
}
