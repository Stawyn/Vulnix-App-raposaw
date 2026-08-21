{{-- Documentação leiga: documentacao-leiga/laravel/telas/discovery-index.md --}}
<div>
    @section('title', 'Vulnix - Descoberta')
    @php
        $progressValue = max(0, min(100, (float) $scanProgress));
        if ($progressValue >= 100) {
            $progressLabel = '100';
        } elseif ($progressValue > 0 && $progressValue < 10) {
            $progressLabel = number_format($progressValue, 1);
        } else {
            $progressLabel = (string) floor($progressValue);
        }
    @endphp
    @if($isScanning)<div wire:poll.2s="pollProgress"></div>@endif
    @if($subdomainLoading)<div wire:poll.2s="pollSubdomainProgress"></div>@endif

    <div class="ax-toolbar">
        <div class="ax-toolbar-left" style="display: flex; align-items: center; gap: 4px;">
            <h1 class="ax-page-title" style="margin: 0;">Descoberta</h1>
            <span class="vx-hint" tabindex="0" aria-label="Sobre a Descoberta" aria-describedby="hint-discovery-about" style="margin-left: 6px;">
                ?
                <span class="vx-hint-bubble vx-hint-bubble-bottom" role="tooltip" id="hint-discovery-about" style="width: 320px;">
                    O módulo de <strong>Descoberta</strong> mapeia a infraestrutura externa de um domínio.<br><br>
                    Ele descobre subdomínios e identifica portas e serviços abertos, facilitando o inventário de ativos e a preparação de varreduras de vulnerabilidades.
                </span>
            </span>
        </div>
    </div>

    @include('livewire.partials.discovery.search-bar')

    @include('livewire.partials.discovery.asset-tree')

    @include('livewire.partials.discovery.modal-subdomains')

    @include('livewire.partials.discovery.modal-promote')

    @include('livewire.partials.discovery.modal-delete')

    @include('livewire.partials.discovery.modal-probe-details')

    @include('livewire.partials.discovery.modal-ip-intel')

    @include('livewire.partials.discovery-styles')
</div>
