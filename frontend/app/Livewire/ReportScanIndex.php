<?php

namespace App\Livewire;

use App\Models\Scan;
use App\Models\Target;
use Livewire\Component;
use Livewire\WithPagination;

class ReportScanIndex extends Component
{
    use WithPagination;

    public int $targetId;
    public string $search = '';

    public function mount(int $target): void
    {
        $this->targetId = $target;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $target = Target::findOrFail($this->targetId);

        $scans = Scan::query()
            ->where('target_id', $target->id)
            ->withCount('vulnerabilidades')
            ->when($this->search !== '', function ($query) {
                $term = '%' . $this->search . '%';
                $query->where(function ($inner) use ($term) {
                    $inner->where('tipo_scan', 'like', $term)
                        ->orWhere('status', 'like', $term);
                });
            })
            ->orderByDesc('created_at')
            ->paginate(20);

        return view('livewire.report-scan-index', compact('target', 'scans'))
            ->layout('layouts.app');
    }
}
