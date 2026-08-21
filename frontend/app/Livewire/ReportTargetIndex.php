<?php

namespace App\Livewire;

use App\Models\Target;
use App\Repositories\TargetRepository;
use App\Services\Targets\TargetService;
use Livewire\Component;
use Livewire\WithPagination;

class ReportTargetIndex extends Component
{
    use WithPagination;

    public string $search = '';

    /** @var array<int, string> Tipo do alvo (web/api/network). */
    public array $typeFilters = [];
    /** @var array<int, string> Status da última varredura. */
    public array $lastScanFilters = [];
    /** @var array<int, string> Severidades: presença de risco. */
    public array $riskFilters = [];

    private TargetRepository $targets;
    private TargetService $targetService;

    public function boot(TargetRepository $targets, TargetService $targetService): void
    {
        $this->targets = $targets;
        $this->targetService = $targetService;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedTypeFilters(): void
    {
        $this->resetPage();
    }

    public function updatedLastScanFilters(): void
    {
        $this->resetPage();
    }

    public function updatedRiskFilters(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'typeFilters', 'lastScanFilters', 'riskFilters']);
        $this->resetPage();
    }

    public function render()
    {
        $query = Target::query()
            ->whereHas('scans')
            ->withCount('scans')
            ->withMax('scans', 'created_at')
            ->when($this->search !== '', function ($query) {
                $term = '%' . $this->search . '%';
                $query->where(function ($inner) use ($term) {
                    $inner->where('url', 'like', $term)
                        ->orWhere('descricao', 'like', $term)
                        ->orWhere('tipo', 'like', $term);
                });
            })
            ;

        $query = $this->targets->applyIndexFilters(
            $query,
            $this->typeFilters,
            $this->lastScanFilters,
            $this->riskFilters
        );

        $targets = $query->orderByDesc('scans_max_created_at')->paginate(20);

        $targetIds = $targets->pluck('id');
        $vulnCounts = $this->targets->severityCountsForTargets($targetIds);
        $lastScans = $this->targetService->lastScansForTargets($targetIds);

        return view('livewire.report-target-index', compact('targets', 'vulnCounts', 'lastScans'))
            ->layout('layouts.app');
    }
}
