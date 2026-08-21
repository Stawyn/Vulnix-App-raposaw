<?php

// Documentação leiga: documentacao-leiga/laravel/telas/scan-index.md

namespace App\Livewire;

use App\Livewire\Concerns\InteractsWithPaginatedSelection;
use App\Livewire\Concerns\RefreshesWhileAnalysisRuns;
use App\Models\Scan;
use App\Repositories\ScanRepository;
use App\Services\Scans\ScanService;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Listagem de scans.
 *
 * Explicacao leiga: controla a tabela/lista de varreduras, incluindo busca,
 * selecao em massa, iniciar, cancelar e remover.
 *
 * Mantem apenas estado de UI; queries, exclusao e integracao com o motor ficam
 * nos repositorios/servicos.
 */
class ScanIndex extends Component
{
    use InteractsWithPaginatedSelection;
    use RefreshesWhileAnalysisRuns;
    use WithPagination;

    public string $search = '';

    /** @var array<int, string> */
    public array $statusFilters = [];
    /** @var array<int, string> */
    public array $profileFilters = [];
    /** @var array<int, string> Severidades: presença de risco. */
    public array $riskFilters = [];

    public string $sortBy = 'executed_at';
    public string $sortDir = 'desc';

    public const SORT_OPTIONS = [
        ['value' => 'executed_at', 'label' => 'Execução'],
        ['value' => 'target', 'label' => 'Alvo'],
        ['value' => 'risk', 'label' => 'Risco'],
        ['value' => 'status', 'label' => 'Status'],
    ];

    public bool $showBulkDeleteModal = false;

    private ScanRepository $scans;
    private ScanService $scanService;

    public function boot(ScanRepository $scans, ScanService $scanService): void
    {
        $this->scans = $scans;
        $this->scanService = $scanService;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    public function updatedStatusFilters(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    public function updatedProfileFilters(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    public function updatedRiskFilters(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    public function cycleSort(): void
    {
        $values = array_column(self::SORT_OPTIONS, 'value');
        $current = array_search($this->sortBy, $values, true);
        $next = $current === false ? 0 : ($current + 1) % count($values);

        $this->sortBy = $values[$next];
        $this->sortDir = in_array($this->sortBy, ['target', 'status'], true) ? 'asc' : 'desc';
        $this->resetPage();
        $this->clearSelection();
    }

    public function toggleSortDir(): void
    {
        $this->sortDir = $this->sortDir === 'asc' ? 'desc' : 'asc';
        $this->resetPage();
        $this->clearSelection();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'statusFilters', 'profileFilters', 'riskFilters']);
        $this->resetPage();
        $this->clearSelection();
    }

    public function confirmDeleteSelected(): void
    {
        if (!empty($this->selected)) {
            $this->showBulkDeleteModal = true;
        }
    }

    public function runSelected()
    {
        if (empty($this->selected)) {
            return;
        }

        $runnable = Scan::query()
            ->whereIn('id', $this->selected)
            ->whereIn('status', ['aguardando', 'falhou', 'cancelado'])
            ->orderBy('id')
            ->get();

        if ($runnable->isEmpty()) {
            $this->dispatch('toast', message: 'Nenhuma varredura selecionada pode ser iniciada.', type: 'warning');
            return;
        }

        if ($runnable->count() === 1) {
            return $this->runScan((int) $runnable->first()->id);
        }

        $started = 0;
        foreach ($runnable as $scan) {
            $result = $this->scanService->run((int) $scan->id);
            if ($result['ok']) {
                $started++;
            }
        }

        $message = $started > 0
            ? "{$started} varredura(s) iniciada(s)."
            : 'Não foi possível iniciar as varreduras selecionadas.';
        $this->dispatch('toast', message: $message, type: $started > 0 ? 'success' : 'warning');
    }

    public function cancelSelected(): void
    {
        if (empty($this->selected)) {
            return;
        }

        $active = Scan::query()
            ->whereIn('id', $this->selected)
            ->where('status', 'em_progresso')
            ->get();

        if ($active->isEmpty()) {
            $this->dispatch('toast', message: 'Nenhuma varredura em andamento entre as selecionadas.', type: 'warning');
            return;
        }

        $cancelled = 0;
        foreach ($active as $scan) {
            $result = $this->scanService->cancel((int) $scan->id);
            if ($result['ok']) {
                $cancelled++;
            }
        }

        $message = $cancelled > 0
            ? "{$cancelled} varredura(s) cancelada(s)."
            : 'Não foi possível cancelar as varreduras selecionadas.';
        $this->dispatch('toast', message: $message, type: $cancelled > 0 ? 'success' : 'warning');
    }

    public function deleteSelected(): void
    {
        if (empty($this->selected)) {
            return;
        }

        $this->scans->deleteMany($this->selected);
        $this->clearSelection();
        $this->showBulkDeleteModal = false;
        session()->flash('success', 'Varreduras selecionadas foram removidas.');
        $this->dispatch('toast', message: 'Varreduras selecionadas foram removidas.', type: 'success');
    }

    public function runScan(int $id)
    {
        $result = $this->scanService->run($id);

        if ($result['ok']) {
            session()->flash('success', 'Varredura iniciada. Acompanhe o progresso ao vivo.');
            return $this->redirect(route('scans.show', $id), navigate: true);
        }

        session()->flash('warning', $result['message']);
        $this->dispatch('toast', message: $result['message'], type: 'warning');
    }

    public function cancelScan(int $id): void
    {
        $result = $this->scanService->cancel($id);
        session()->flash($result['ok'] ? 'success' : 'warning', $result['message']);
        $this->dispatch('toast', message: $result['message'], type: $result['ok'] ? 'success' : 'warning');
    }

    protected function activeAnalysisCount(): int
    {
        return Scan::where('status', 'em_progresso')->count();
    }

    public function render()
    {
        $scans = $this->scans
            ->queryForIndex(
                $this->search,
                $this->statusFilters,
                $this->profileFilters,
                $this->riskFilters,
                $this->sortBy,
                $this->sortDir,
            )
            ->paginate(20);
        $vulnCounts = $this->scans->severityCountsForScans($scans->pluck('id'));

        return view('livewire.scan-index', compact('scans', 'vulnCounts'))
            ->layout('layouts.app');
    }
}
