<?php

namespace Tests\Feature;

use App\Livewire\ReportTargetIndex;
use App\Models\Scan;
use App\Models\Target;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReportIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_page_lists_targets(): void
    {
        $target = Target::query()->create([
            'url' => 'https://example.test',
            'descricao' => 'Alvo de teste',
            'tipo' => 'web',
        ]);

        Scan::query()->create([
            'target_id' => $target->id,
            'tipo_scan' => 'nmap',
            'status' => 'concluido',
        ]);

        Livewire::test(ReportTargetIndex::class)
            ->assertSee('Alvos com varreduras')
            ->assertSee('https://example.test')
            ->assertDontSee('Arquivos baixados')
            ->assertDontSee('relatório disponível no histórico')
            ->assertDontSee('Gerar relatório');
    }

    public function test_reports_index_route_uses_target_hub(): void
    {
        $this->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Escolha o alvo, a varredura e o tipo');
    }
}
