<?php

namespace App\Livewire;

use App\Models\Scan;
use Livewire\Component;

class ReportOptions extends Component
{
    public int $scanId;

    public function mount(int $scan): void
    {
        $this->scanId = $scan;
    }

    public function render()
    {
        $scan = Scan::with('target')->findOrFail($this->scanId);

        return view('livewire.report-options', compact('scan'))
            ->layout('layouts.app');
    }
}
