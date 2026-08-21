<?php

// Documentação leiga: documentacao-leiga/laravel/telas/dashboard.md

namespace App\Livewire;

use App\Services\Ui\DashboardService;
use Livewire\Component;

/**
 * Tela inicial do Vulnix.
 *
 * Explicacao leiga: este componente quase nao calcula nada. Ele so pede ao
 * DashboardService os numeros prontos e entrega para o Blade desenhar.
 */
class Dashboard extends Component
{
    private DashboardService $dashboard;

    public function boot(DashboardService $dashboard): void
    {
        $this->dashboard = $dashboard;
    }

    public function render()
    {
        return view('livewire.dashboard', $this->dashboard->data())
            ->layout('layouts.app');
    }
}
