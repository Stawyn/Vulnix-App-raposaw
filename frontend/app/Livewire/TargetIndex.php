<?php

// Documentação leiga: documentacao-leiga/laravel/telas/target-index.md

namespace App\Livewire;

use App\Livewire\Concerns\InteractsWithPaginatedSelection;
use App\Livewire\Concerns\RefreshesWhileAnalysisRuns;
use App\Models\Scan;
use App\Repositories\TargetRepository;
use App\Services\Scans\ScanProfileService;
use App\Services\Scans\ScanService;
use App\Services\Targets\TargetService;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Listagem de alvos.
 *
 * Explicacao leiga: controla a tela onde o usuario ve os alvos, seleciona
 * varios, abre quick scan, batch scan ou confirma exclusao.
 *
 * O componente fica responsavel por estado de tela, modais e redirecionamento.
 * Persistencia, historico, contagens e disparo de scans ficam em camadas
 * reutilizaveis.
 */
class TargetIndex extends Component
{
    use InteractsWithPaginatedSelection;
    use RefreshesWhileAnalysisRuns;
    use WithPagination;

    public string $search = '';

    /** @var array<int, string> Tipo do alvo (web/api/network). */
    public array $typeFilters = [];
    /** @var array<int, string> Status da última varredura. */
    public array $lastScanFilters = [];
    /** @var array<int, string> Severidades: presença de risco. */
    public array $riskFilters = [];

    public string $sortBy = 'created_at';
    public string $sortDir = 'desc';

    public const SORT_OPTIONS = [
        ['value' => 'created_at', 'label' => 'Cadastro'],
        ['value' => 'url', 'label' => 'Endereço'],
        ['value' => 'risk', 'label' => 'Risco'],
        ['value' => 'last_scan', 'label' => 'Última varredura'],
    ];

    public ?int $deletingId = null;
    public bool $showBulkDeleteModal = false;
    public string $viewMode = 'cards';

    public ?int $quickScanTargetId = null;
    public string $quickScanProfile = 'nmap';
    public array $profileAvailability = [];

    public bool $showBatchScanModal = false;
    public string $batchScanProfile = 'nmap';

    private TargetRepository $targets;
    private TargetService $targetService;
    private ScanProfileService $profiles;
    private ScanService $scans;

    public function boot(
        TargetRepository $targets,
        TargetService $targetService,
        ScanProfileService $profiles,
        ScanService $scans
    ): void {
        $this->targets = $targets;
        $this->targetService = $targetService;
        $this->profiles = $profiles;
        $this->scans = $scans;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    public function updatedTypeFilters(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    public function updatedLastScanFilters(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    public function updatedRiskFilters(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'typeFilters', 'lastScanFilters', 'riskFilters']);
        $this->resetPage();
        $this->clearSelection();
    }

    public function cycleSort(): void
    {
        $values = array_column(self::SORT_OPTIONS, 'value');
        $current = array_search($this->sortBy, $values, true);
        $next = $current === false ? 0 : ($current + 1) % count($values);

        $this->sortBy = $values[$next];
        $this->sortDir = $this->sortBy === 'url' ? 'asc' : 'desc';
        $this->resetPage();
        $this->clearSelection();
    }

    public function toggleSortDir(): void
    {
        $this->sortDir = $this->sortDir === 'asc' ? 'desc' : 'asc';
        $this->resetPage();
        $this->clearSelection();
    }

    public function confirmDelete(int $id): void
    {
        $this->deletingId = $id;
        $this->dispatch('open-modal', id: 'delete-confirm');
    }

    public function deleteTarget(): void
    {
        if (!$this->deletingId) {
            return;
        }

        $this->targetService->deleteTarget($this->deletingId);
        $this->deletingId = null;
        session()->flash('success', 'Alvo removido com sucesso.');
        $this->dispatch('toast', message: 'Alvo removido com sucesso.', type: 'success');
    }

    public function confirmDeleteSelected(): void
    {
        if (!empty($this->selected)) {
            $this->showBulkDeleteModal = true;
        }
    }

    public function deleteSelected(): void
    {
        if (empty($this->selected)) {
            return;
        }

        $this->targetService->deleteTargets($this->selected);
        $this->clearSelection();
        $this->showBulkDeleteModal = false;
        session()->flash('success', 'Alvos selecionados foram removidos.');
        $this->dispatch('toast', message: 'Alvos selecionados foram removidos.', type: 'success');
    }

    public function openQuickScan(int $targetId): void
    {
        $this->quickScanTargetId = $targetId;
        $this->refreshProfileAvailability();
        $this->quickScanProfile = Scan::firstAvailableProfile($this->profileAvailability, 'nmap');
    }

    public function closeQuickScan(): void
    {
        $this->quickScanTargetId = null;
    }

    public function startQuickScan()
    {
        if (!$this->quickScanTargetId) {
            return;
        }

        $target = $this->targets->findById($this->quickScanTargetId);
        if (!$target) {
            session()->flash('warning', 'Alvo não encontrado.');
            $this->closeQuickScan();
            return;
        }

        if (!array_key_exists($this->quickScanProfile, Scan::visibleProfiles())) {
            session()->flash('warning', 'Perfil de varredura inválido.');
            return;
        }

        $this->refreshProfileAvailability();
        if (!$this->quickScanProfileAvailable()) {
            session()->flash('warning', 'Perfil indisponível.');
            return;
        }

        $scan = $this->scans->createQueued($target->id, $this->quickScanProfile);

        $this->closeQuickScan();
        session()->flash('success', "Varredura de {$target->url} criada. Iniciando o motor agora.");

        return $this->redirect(
            route('scans.show', ['scan' => $scan->id, 'autostart' => 1]),
            navigate: true
        );
    }

    public function refreshProfileAvailability(): void
    {
        $this->profileAvailability = $this->profiles->availability();
    }

    public function quickScanProfileAvailable(): bool
    {
        return (bool) ($this->profileAvailability[$this->quickScanProfile]['available'] ?? true);
    }

    public function quickScanProfileMessage(): string
    {
        return (string) (
            $this->profileAvailability[$this->quickScanProfile]['message']
            ?? $this->profileAvailability[$this->quickScanProfile]['reason']
            ?? 'Serviços internos indisponíveis agora.'
        );
    }

    public function openBatchScan(): void
    {
        if (empty($this->selected)) {
            return;
        }

        $this->refreshProfileAvailability();
        $this->batchScanProfile = Scan::firstAvailableProfile($this->profileAvailability, 'nmap');
        $this->showBatchScanModal = true;
    }

    public function closeBatchScan(): void
    {
        $this->showBatchScanModal = false;
    }

    public function startBatchScan()
    {
        if (empty($this->selected)) {
            return;
        }

        if (!array_key_exists($this->batchScanProfile, Scan::visibleProfiles())) {
            session()->flash('warning', 'Perfil de varredura inválido.');
            return;
        }

        $this->refreshProfileAvailability();
        if (!($this->profileAvailability[$this->batchScanProfile]['available'] ?? true)) {
            session()->flash('warning', 'Perfil indisponível.');
            return;
        }

        $count = $this->scans->startBatch($this->selected, $this->batchScanProfile);

        $this->clearSelection();
        $this->showBatchScanModal = false;
        session()->flash('success', "{$count} varredura(s) iniciada(s). Acesse a lista de varreduras para acompanhar.");

        return $this->redirect(route('scans.index'), navigate: true);
    }

    protected function activeAnalysisCount(): int
    {
        return Scan::where('status', 'em_progresso')->count();
    }

    public function render()
    {
        $targets = $this->targets
            ->queryForIndex(
                $this->search,
                $this->typeFilters,
                $this->lastScanFilters,
                $this->riskFilters,
                $this->sortBy,
                $this->sortDir,
            )
            ->paginate(20);
        $targetIds = $targets->pluck('id');
        $vulnCounts = $this->targets->severityCountsForTargets($targetIds);
        $lastScans = $this->targetService->lastScansForTargets($targetIds);

        return view('livewire.target-index', compact('targets', 'vulnCounts', 'lastScans'))
            ->layout('layouts.app');
    }
}
