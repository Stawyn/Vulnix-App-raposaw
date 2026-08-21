{{-- Documentação leiga: documentacao-leiga/laravel/telas/scan-index.md --}}
<div class="vx-crud vx-crud-scans">
@section('title', 'Vulnix - Varreduras')

@php
    $statusOptions = collect(\App\Models\Scan::STATUS_LABELS)
        ->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values()->all();
    $profileOptions = collect(\App\Models\Scan::visibleProfiles())
        ->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values()->all();
    $riskOptions = [
        ['value' => 'critical', 'label' => 'Crítico'],
        ['value' => 'high', 'label' => 'Alto'],
        ['value' => 'medium', 'label' => 'Médio'],
        ['value' => 'low', 'label' => 'Baixo'],
        ['value' => 'info', 'label' => 'Info'],
    ];
    $hasFilters = $search !== '' || $statusFilters || $profileFilters || $riskFilters;
@endphp

<x-vx-auto-refresh :active="$this->analysisRunning" />

<div class="vx-crud-sticky-top">

{{-- Toolbar --}}
<div class="ax-toolbar vx-crud-header">
    <div class="vx-crud-heading">
        <a href="{{ route('dashboard') }}" wire:navigate.hover class="ax-toolbar-back" aria-label="Voltar ao dashboard"><i class="bi bi-chevron-left"></i></a>
        <div>
            <h1 class="ax-toolbar-title">Varreduras</h1>
            <p>{{ $scans->total() }} {{ $scans->total() === 1 ? 'execução registrada' : 'execuções registradas' }}
                @if($hasFilters) · filtros ativos @endif
            </p>
        </div>
    </div>
    <div class="ax-toolbar-actions">
        @if($hasFilters)
            <button type="button" class="ax-btn" wire:click="clearFilters" wire:loading.attr="disabled" aria-label="Limpar filtros das varreduras">
                <i class="bi bi-x-lg" aria-hidden="true"></i> Limpar filtros
            </button>
        @endif
        <a id="vx-btn-new-scan" wire:navigate href="{{ route('scans.create') }}" class="ax-btn ax-btn-purple"><i class="bi bi-plus-lg"></i> Nova Varredura</a>
    </div>
</div>

{{-- Ações em massa --}}
<div class="vx-targets-actionbar" aria-label="Ações das varreduras">
    <button type="button" class="ax-btn ax-btn-purple" wire:click="runSelected" x-bind:disabled="!$wire.selected.length" wire:loading.attr="disabled" wire:target="runSelected" aria-label="Iniciar varreduras selecionadas">
        <i class="bi bi-play-fill"></i> Iniciar
    </button>
    <button type="button" class="ax-btn" wire:click="cancelSelected" x-bind:disabled="!$wire.selected.length" wire:loading.attr="disabled" wire:target="cancelSelected" aria-label="Cancelar varreduras selecionadas">
        <i class="bi bi-stop-fill"></i> Cancelar
    </button>
    <button type="button" class="ax-btn" wire:click="confirmDeleteSelected" x-bind:disabled="!$wire.selected.length" aria-label="Excluir varreduras selecionadas">
        <i class="bi bi-trash3"></i> Excluir
    </button>
</div>

</div>

{{-- /.vx-crud-sticky-top --}}

{{-- Filtro --}}
<div class="ax-filter vx-crud-commandbar vx-crud-commandbar--single-line vx-scans-filterbar">
    <div class="ax-filter-input-wrap">
        <span class="ax-filter-icon"><i class="bi bi-search"></i></span>
        <input type="text" class="ax-filter-input" placeholder="Buscar por alvo ou descrição"
               aria-label="Buscar varreduras"
               wire:model.live.debounce.300ms="search">
        @if($search)
            <button class="ax-filter-clear" wire:click="$set('search', '')" aria-label="Limpar filtro"><i class="bi bi-x"></i></button>
        @endif
    </div>
    <div class="vx-filter-pickers">
        <x-vx-multi-picker wire-property="statusFilters" :options="$statusOptions" tag="Status"
            all-label="Todos os status" aria-label="Filtrar por status" />
        <x-vx-multi-picker wire-property="profileFilters" :options="$profileOptions" tag="Perfil"
            all-label="Todos os perfis" aria-label="Filtrar por perfil" />
        <x-vx-multi-picker wire-property="riskFilters" :options="$riskOptions" tag="Risco"
            all-label="Qualquer risco" aria-label="Filtrar por presença de severidade" />
        <x-vx-sort-button :sort="$sortBy" :dir="$sortDir"
            :options="\App\Livewire\ScanIndex::SORT_OPTIONS"
            aria-label="Ordenação das varreduras" />
    </div>
</div>

{{-- Table --}}
@php
    $pageIds = $scans->pluck('id')->map(fn ($id) => (string) $id)->values()->all();
@endphp
<div id="vx-scans-table" class="ax-table-wrap vx-crud-table-wrap vx-scans-table-wrap">
    <table class="ax-table vx-crud-table vx-scans-table" x-data="{ ...vxBulkSelectTable(@js($pageIds)), selected: @entangle('selected') }" x-effect="syncAllCheckboxVisuals()">
        <thead>
            <tr>
                <th><x-bulk-select-header /></th>
                <th class="col-address">Alvo</th>
                <th class="col-description">Descrição</th>
                <th class="col-profile">Perfil</th>
                <th class="col-schedule">Agendamento</th>
                <th class="col-vulns">Vulnerabilidades</th>
                <th class="col-last-scan">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($scans as $scan)
                @php
                    $sv = array_merge(['critical'=>0,'high'=>0,'medium'=>0,'low'=>0,'info'=>0], $vulnCounts[$scan->id] ?? []);
                    $statusDate = $scan->finalizado_em ?: ($scan->iniciado_em ?: $scan->created_at);
                    $metaLine = '#'.$scan->id.($scan->target?->descricao ? ' · '.$scan->target->descricao : '');
                @endphp
                <tr wire:key="s-{{ $scan->id }}">
                    <td><x-bulk-select-checkbox :id="$scan->id" :label="'Selecionar varredura #'.$scan->id" /></td>
                    <td class="col-address">
                        <a wire:navigate href="{{ route('scans.show', $scan->id) }}" class="vx-acx-target-link" title="{{ $scan->target->url ?? 'N/A' }}" aria-label="Ver varredura de {{ $scan->target->url ?? 'N/A' }}">{{ $scan->target->url ?? 'N/A' }}</a>
                    </td>
                    <td class="col-description">
                        <span class="vx-targets-description" title="{{ $metaLine }}">{{ $scan->target?->descricao ?: '—' }}</span>
                    </td>
                    <td class="col-profile">{{ $scan->tipo_label }}</td>
                    <td class="col-schedule">
                        @if($scan->agendamento && $scan->iniciado_em && $scan->iniciado_em->lt($scan->agendamento))
                            <span>Executado manualmente</span>
                            <span class="vx-targets-description">Agendado: {{ $scan->agendamento->format('d/m/Y H:i') }}</span>
                        @elseif($scan->agendamento)
                            {{ $scan->agendamento->format('d/m/Y H:i') }}
                        @else
                            <span class="vx-targets-description">—</span>
                        @endif
                    </td>
                    <td class="col-vulns">
                        <x-severity-indicators class="vx-table-sevs" :critical="$sv['critical']" :high="$sv['high']" :medium="$sv['medium']" :low="$sv['low']" :info="$sv['info']" />
                    </td>
                    <td class="col-last-scan">
                        <a wire:navigate href="{{ route('scans.show', $scan->id) }}" class="vx-acx-last-scan-link vx-last-scan-cell" aria-label="Ver varredura #{{ $scan->id }}">
                            <x-status-badge :status="$scan->status" :error="$scan->getLastError()" />
                            @if($scan->status === 'falhou' && $scan->getLastError())
                                <span class="vx-acx-scan-date" title="{{ $scan->getLastError() }}">{{ \Illuminate\Support\Str::limit($scan->getLastError(), 48) }}</span>
                            @elseif($statusDate)
                                <span class="vx-acx-scan-date">{{ $statusDate->format('d/m/Y H:i:s') }}</span>
                            @endif
                        </a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7">
                        <div class="ax-empty">
                            <i class="bi {{ $hasFilters ? 'bi-search' : 'bi-radar' }}" aria-hidden="true"></i>
                            @if($hasFilters)
                                <div class="ax-empty-title">Nenhuma varredura corresponde aos filtros.</div>
                                <div class="ax-empty-sub">Ajuste os filtros ou limpe a seleção para ver todas as varreduras.</div>
                                <button type="button" class="ax-btn ax-btn-purple" wire:click="clearFilters">Limpar filtros</button>
                            @else
                                <div class="ax-empty-title">Nenhuma varredura encontrada.</div>
                                <div class="ax-empty-sub">Crie uma varredura para acompanhar status, achados e histórico.</div>
                                <a wire:navigate href="{{ route('scans.create') }}" class="ax-btn ax-btn-purple">Criar varredura</a>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    {{-- Pagination --}}
    <div class="ax-pagination">
        <span class="ax-page-info">{{ $scans->total() > 0 ? $scans->firstItem().' até '.$scans->lastItem().' de '.$scans->total() : '0 resultados' }}</span>
        <div class="ax-page-nav">
            <button class="ax-page-arrow" aria-label="Página anterior" @if(!$scans->onFirstPage()) wire:click="previousPage" @endif @disabled($scans->onFirstPage()) wire:loading.attr="disabled" wire:target="previousPage"><i class="bi bi-chevron-left"></i></button>
            <span class="ax-page-num">{{ $scans->currentPage() }}</span>
            <button class="ax-page-arrow" aria-label="Próxima página" @if($scans->hasMorePages()) wire:click="nextPage" @endif @disabled(!$scans->hasMorePages()) wire:loading.attr="disabled" wire:target="nextPage"><i class="bi bi-chevron-right"></i></button>
        </div>
        <span class="ax-page-size">20 <i class="bi bi-caret-down-fill" style="font-size:10px"></i></span>
    </div>
    @include('livewire.partials.discovery-styles')
</div>

{{-- Modal de confirmação: exclusão em massa --}}
@if($showBulkDeleteModal)
<div class="disc-modal-overlay" wire:click.self="$set('showBulkDeleteModal', false)">
    <div class="disc-modal" role="dialog" aria-modal="true" aria-labelledby="bulk-delete-scans-title" tabindex="-1" wire:click.stop>
        <div class="disc-modal-header">
            <h3 id="bulk-delete-scans-title"><i class="bi bi-exclamation-triangle" style="color:var(--sev-critical-text)"></i> Excluir Varreduras</h3>
            <button wire:click="$set('showBulkDeleteModal', false)" class="disc-modal-close" aria-label="Fechar modal de exclusao" data-modal-close data-modal-initial-focus><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="disc-modal-body">
            <p style="color:var(--vx-text);font-size:14px;margin:0">Remover <strong>{{ count($selected) }}</strong> varredura(s) selecionada(s)?</p>
            <p style="color:var(--vx-text-dim);font-size:12px;margin-top:8px">Esta ação não pode ser desfeita.</p>
        </div>
        <div class="disc-modal-footer">
            <button wire:click="$set('showBulkDeleteModal', false)" class="disc-modal-cancel-btn" aria-label="Cancelar exclusao de varreduras">Cancelar</button>
            <button wire:click="deleteSelected" class="disc-delete-confirm-btn" wire:loading.attr="disabled" wire:target="deleteSelected" aria-label="Confirmar exclusao das varreduras selecionadas">
                <span wire:loading.remove wire:target="deleteSelected"><i class="bi bi-trash3"></i> Confirmar exclusão</span>
                <span wire:loading wire:target="deleteSelected"><span class="disc-spinner"></span> Excluindo...</span>
            </button>
        </div>
    </div>
</div>
@endif

</div>
