<?php

namespace App\Livewire\Concerns;

use Livewire\Attributes\Computed;

/**
 * Atualiza listas enquanto houver uma análise em andamento e re-renderiza os
 * dados quando ela termina.
 */
trait RefreshesWhileAnalysisRuns
{
    public ?int $analysisSeenCount = null;

    abstract protected function activeAnalysisCount(): int;

    #[Computed]
    public function analysisRunning(): bool
    {
        return $this->activeAnalysisCount() > 0;
    }

    public function pollAnalysis(): void
    {
        $current = $this->activeAnalysisCount();

        if ($this->analysisSeenCount !== null && $current < $this->analysisSeenCount) {
            $this->onAnalysisCompleted();
        }

        $this->analysisSeenCount = $current;
    }

    protected function onAnalysisCompleted(): void
    {
    }
}
