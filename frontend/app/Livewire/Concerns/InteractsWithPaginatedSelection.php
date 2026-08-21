<?php

namespace App\Livewire\Concerns;

use Livewire\Attributes\Renderless;

/**
 * Seleção em massa em listas paginadas sem re-render completo a cada clique.
 *
 * A UI atualiza o estado no cliente na hora; setSelected() só persiste no servidor
 * em background (payload mínimo, sem queries do render()).
 */
trait InteractsWithPaginatedSelection
{
    public array $selected = [];

    public bool $selectAll = false;

    #[Renderless]
    public function setSelected(array $selected): void
    {
        $this->selected = array_values(array_unique(array_map(
            static fn ($id): string => (string) $id,
            $selected
        )));
    }

    protected function clearSelection(): void
    {
        $this->selected = [];
        $this->selectAll = false;
    }
}
