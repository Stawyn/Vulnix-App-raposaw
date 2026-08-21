{{-- Documentação leiga: documentacao-leiga/laravel/telas/target-index.md --}}
<div class="vx-crud vx-crud-targets">
@section('title', 'Vulnix - Alvos')

@php
    $typeOptions = [
        ['value' => 'web', 'label' => 'Web'],
        ['value' => 'api', 'label' => 'API'],
        ['value' => 'network', 'label' => 'Rede'],
    ];
    $lastScanOptions = collect(\App\Models\Scan::STATUS_LABELS)
        ->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values()->all();
    $riskOptions = [
        ['value' => 'critical', 'label' => 'Crítico'],
        ['value' => 'high', 'label' => 'Alto'],
        ['value' => 'medium', 'label' => 'Médio'],
        ['value' => 'low', 'label' => 'Baixo'],
        ['value' => 'info', 'label' => 'Info'],
    ];
    $hasFilters = $search !== '' || $typeFilters || $lastScanFilters || $riskFilters;
@endphp

<x-vx-auto-refresh :active="$this->analysisRunning" />

<div class="vx-crud-sticky-top">

{{-- Toolbar --}}
<div class="ax-toolbar vx-crud-header">
    <div class="vx-crud-heading">
        <a href="{{ route('dashboard') }}" wire:navigate.hover class="ax-toolbar-back" aria-label="Voltar ao dashboard"><i class="bi bi-chevron-left"></i></a>
        <div>
            <h1 class="ax-toolbar-title">Alvos</h1>
            <p>{{ $targets->total() }} {{ $targets->total() === 1 ? 'ativo cadastrado' : 'ativos cadastrados' }}
                @if($hasFilters) · filtros ativos @endif
            </p>
        </div>
    </div>
    <div class="ax-toolbar-actions">
        @if($hasFilters)
            <button type="button" class="ax-btn" wire:click="clearFilters" wire:loading.attr="disabled" aria-label="Limpar filtros dos alvos">
                <i class="bi bi-x-lg" aria-hidden="true"></i> Limpar filtros
            </button>
        @endif
        <a id="vx-btn-new-target" wire:navigate href="{{ route('targets.create') }}" class="ax-btn ax-btn-purple"><i class="bi bi-plus-lg"></i> Novo Alvo</a>
    </div>
</div>

{{-- Ações em massa --}}
<div class="vx-targets-actionbar" aria-label="Ações dos alvos">
    <button type="button" class="ax-btn ax-btn-purple" wire:click="openBatchScan" x-bind:disabled="!$wire.selected.length" wire:loading.attr="disabled" wire:target="openBatchScan" aria-label="Varrer alvos selecionados">
        <i class="bi bi-radar"></i> Varrer
    </button>
    <button type="button" class="ax-btn" wire:click="confirmDeleteSelected" x-bind:disabled="!$wire.selected.length" aria-label="Excluir alvos selecionados">
        <i class="bi bi-trash3"></i> Excluir
    </button>
</div>

</div>

{{-- /.vx-crud-sticky-top --}}

{{-- Filtro --}}
<div class="ax-filter vx-crud-commandbar vx-crud-commandbar--single-line vx-targets-filterbar-multi">
    <div class="ax-filter-input-wrap">
        <span class="ax-filter-icon"><i class="bi bi-search"></i></span>
        <input type="text" class="ax-filter-input" placeholder="Buscar por endereço ou descrição"
               aria-label="Buscar alvos"
               wire:model.live.debounce.300ms="search">
        @if($search)
            <button class="ax-filter-clear" wire:click="$set('search', '')" aria-label="Limpar filtro"><i class="bi bi-x"></i></button>
        @endif
    </div>
    <div class="vx-filter-pickers">
        <x-vx-multi-picker wire-property="typeFilters" :options="$typeOptions" tag="Tipo"
            all-label="Todos os tipos" aria-label="Filtrar por tipo de alvo" />
        <x-vx-multi-picker wire-property="lastScanFilters" :options="$lastScanOptions" tag="Resultado"
            all-label="Qualquer resultado" aria-label="Filtrar por resultado da última varredura" />
        <x-vx-multi-picker wire-property="riskFilters" :options="$riskOptions" tag="Risco"
            all-label="Qualquer risco" aria-label="Filtrar por presença de severidade" />
        <x-vx-sort-button :sort="$sortBy" :dir="$sortDir"
            :options="\App\Livewire\TargetIndex::SORT_OPTIONS"
            aria-label="Ordenação dos alvos" />
    </div>
</div>

{{-- Table --}}
@php
    $pageIds = $targets->pluck('id')->map(fn ($id) => (string) $id)->values()->all();
@endphp
<div id="vx-targets-table" class="ax-table-wrap vx-crud-table-wrap vx-targets-table-wrap">
    <table class="ax-table vx-crud-table vx-targets-table" x-data="{ ...vxBulkSelectTable(@js($pageIds)), selected: @entangle('selected') }" x-effect="syncAllCheckboxVisuals()">
        <thead>
            <tr>
                <th><x-bulk-select-header /></th>
                <th class="col-address">Alvo</th>
                <th class="col-description">Descrição</th>
                <th class="col-type">Tipo</th>
                <th class="col-vulns">Vulnerabilidades</th>
                <th class="col-last-scan">Última varredura</th>
            </tr>
        </thead>
        <tbody>
            @forelse($targets as $target)
                @php
                    $v = array_merge(['critical'=>0,'high'=>0,'medium'=>0,'low'=>0,'info'=>0], $vulnCounts[$target->id] ?? []);
                    $last = $lastScans[$target->id] ?? null;
                    $tipoLabel = match($target->tipo) {
                        'web' => 'Web',
                        'api' => 'API',
                        'network' => 'Rede',
                        default => ucfirst($target->tipo ?? '-'),
                    };
                @endphp
                <tr wire:key="t-{{ $target->id }}">
                    <td><x-bulk-select-checkbox :id="$target->id" :label="'Selecionar alvo '.$target->url" /></td>
                    <td class="col-address">
                        <a wire:navigate href="{{ route('targets.edit', $target->id) }}" class="vx-acx-target-link" title="{{ $target->url }}" aria-label="Abrir alvo {{ $target->url }}">{{ $target->url }}</a>
                        @if($target->cdn_info && !empty($target->cdn_info['is_cdn']))
                            <span class="disc-badge disc-badge-cdn" title="{{ $target->cdn_info['cdn_name'] ?? 'CDN' }}">
                                <i class="bi bi-shield-exclamation"></i> CDN
                            </span>
                        @endif
                    </td>
                    <td class="col-description">
                        <span class="vx-targets-description">{{ $target->descricao ?: '—' }}</span>
                    </td>
                    <td class="col-type">{{ $tipoLabel }}</td>
                    <td class="col-vulns">
                        <x-severity-indicators class="vx-table-sevs" :critical="$v['critical']" :high="$v['high']" :medium="$v['medium']" :low="$v['low']" :info="$v['info']" />
                    </td>
                    <td class="col-last-scan">
                        @if($last)
                            @php
                                $lastScanDate = $last->finalizado_em ?: ($last->iniciado_em ?: $last->created_at);
                            @endphp
                            <a wire:navigate href="{{ route('scans.show', $last->id) }}" class="vx-acx-last-scan-link vx-last-scan-cell" aria-label="Ver última varredura de {{ $target->url }}">
                                <x-status-badge :status="$last->status" :error="$last->getLastError()" />
                                <span class="vx-acx-scan-date">Última varredura em {{ $lastScanDate ? $lastScanDate->format('d/m/Y H:i:s') : '—' }}</span>
                            </a>
                        @else
                            <span class="vx-targets-description">—</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6">
                        <div class="ax-empty">
                            <i class="bi {{ $hasFilters ? 'bi-search' : 'bi-bullseye' }}" aria-hidden="true"></i>
                            @if($hasFilters)
                                <div class="ax-empty-title">Nenhum alvo corresponde aos filtros.</div>
                                <div class="ax-empty-sub">Ajuste os filtros ou limpe a seleção para ver todos os alvos.</div>
                                <button type="button" class="ax-btn ax-btn-purple" wire:click="clearFilters">Limpar filtros</button>
                            @else
                                <div class="ax-empty-title">Nenhum alvo encontrado.</div>
                                <div class="ax-empty-sub">Cadastre um site, API ou servidor para liberar as varreduras.</div>
                                <a wire:navigate href="{{ route('targets.create') }}" class="ax-btn ax-btn-purple">Adicionar alvo</a>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    {{-- Pagination --}}
    <div class="ax-pagination">
        <span class="ax-page-info">{{ $targets->total() > 0 ? $targets->firstItem().' até '.$targets->lastItem().' de '.$targets->total() : '0 resultados' }}</span>
        <div class="ax-page-nav">
            <button class="ax-page-arrow" aria-label="Página anterior" @if(!$targets->onFirstPage()) wire:click="previousPage" @endif @disabled($targets->onFirstPage()) wire:loading.attr="disabled" wire:target="previousPage"><i class="bi bi-chevron-left"></i></button>
            <span class="ax-page-num">{{ $targets->currentPage() }}</span>
            <button class="ax-page-arrow" aria-label="Próxima página" @if($targets->hasMorePages()) wire:click="nextPage" @endif @disabled(!$targets->hasMorePages()) wire:loading.attr="disabled" wire:target="nextPage"><i class="bi bi-chevron-right"></i></button>
        </div>
        <span class="ax-page-size">20 <i class="bi bi-caret-down-fill" style="font-size:10px"></i></span>
    </div>
    @include('livewire.partials.discovery-styles')
</div>

{{-- Modal de confirmação: exclusão em massa --}}
@if($showBulkDeleteModal)
<div class="disc-modal-overlay" wire:click.self="$set('showBulkDeleteModal', false)">
    <div class="disc-modal" role="dialog" aria-modal="true" aria-labelledby="bulk-delete-targets-title" tabindex="-1" wire:click.stop>
        <div class="disc-modal-header">
            <h3 id="bulk-delete-targets-title"><i class="bi bi-trash3" style="color:var(--sev-critical-text)"></i> Excluir Alvos</h3>
            <button wire:click="$set('showBulkDeleteModal', false)" class="disc-modal-close" aria-label="Fechar modal de exclusao" data-modal-close data-modal-initial-focus><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="disc-modal-body">
            <p style="color:var(--vx-text);font-size:14px;margin:0">Remover <strong>{{ count($selected) }}</strong> alvo(s) selecionado(s)?</p>
            <p style="color:var(--vx-text-dim);font-size:12px;margin-top:8px">Esta ação não pode ser desfeita.</p>
        </div>
        <div class="disc-modal-footer">
            <button wire:click="$set('showBulkDeleteModal', false)" class="disc-modal-cancel-btn" aria-label="Cancelar exclusao de alvos">Cancelar</button>
            <button wire:click="deleteSelected" class="disc-delete-confirm-btn" wire:loading.attr="disabled" wire:target="deleteSelected" aria-label="Confirmar exclusao dos alvos selecionados">
                <span wire:loading.remove wire:target="deleteSelected"><i class="bi bi-trash3"></i> Confirmar exclusão</span>
                <span wire:loading wire:target="deleteSelected"><span class="disc-spinner"></span> Excluindo...</span>
            </button>
        </div>
    </div>
</div>
@endif

{{-- ═════════════════════════════════════════════════════
     BATCH SCAN MODAL — varre múltiplos alvos selecionados
     ═════════════════════════════════════════════════════ --}}
@if($showBatchScanModal)
    <div class="disc-modal-overlay" wire:click.self="closeBatchScan">
        <div class="disc-modal" role="dialog" aria-modal="true" aria-labelledby="batch-scan-title" tabindex="-1" wire:click.stop style="max-width: 860px;">
            <div class="disc-modal-header">
                <h3 id="batch-scan-title" style="display:flex; align-items:center; gap: 8px;">
                    <i class="bi bi-broadcast-pin" style="color: var(--vx-primary)"></i>
                    Varrer {{ count($selected) }} Alvo(s) Selecionado(s)
                </h3>
                <button wire:click="closeBatchScan" class="disc-modal-close" aria-label="Fechar batch scan" data-modal-close data-modal-initial-focus><i class="bi bi-x-lg"></i></button>
            </div>

            <div class="disc-modal-body" style="padding: 18px 20px;">
                <div style="background: var(--vx-bg-darker); border: 1px solid var(--vx-border); border-radius: 6px; padding: 10px 14px; margin-bottom: 16px;">
                    <div style="font-size: 10px; color: var(--vx-text-dim); text-transform: uppercase; margin-bottom: 6px; font-weight: 600;">Alvos selecionados</div>
                    @foreach(\App\Models\Target::whereIn('id', $selected)->orderBy('url')->get() as $t)
                        <div style="font-family: 'JetBrains Mono', monospace; font-size: 12px; color: var(--vx-text); padding: 2px 0;">
                            <i class="bi bi-globe2" style="color:var(--vx-text-dim); margin-right:5px;"></i>{{ $t->url }}
                        </div>
                    @endforeach
                </div>

                <label style="display:block; font-size:11px; font-weight:600; text-transform:uppercase; color: var(--vx-text-dim); margin-bottom:8px;">
                    Perfil de Varredura
                </label>
                @include('livewire.partials.scan-profile-picker', [
                    'wireModel' => 'batchScanProfile',
                    'selectedProfile' => $batchScanProfile,
                    'profileAvailability' => $profileAvailability,
                    'compact' => true,
                ])

                <div style="margin-top:14px; font-size: 11px; color: var(--vx-text-dim);">
                    <i class="bi bi-lightbulb"></i>
                    Cada alvo receberá uma varredura independente com o mesmo perfil. Você será redirecionado para a lista de varreduras.
                </div>
            </div>

            <div class="disc-modal-footer">
                <button wire:click="closeBatchScan" class="disc-modal-cancel-btn">Cancelar</button>
                <button wire:click="startBatchScan" class="ax-btn ax-btn-green" wire:loading.attr="disabled" wire:target="startBatchScan">
                    <span wire:loading.remove wire:target="startBatchScan"><i class="bi bi-play-fill"></i> Iniciar {{ count($selected) }} Varredura(s)</span>
                    <span wire:loading wire:target="startBatchScan"><span class="disc-spinner"></span> Disparando...</span>
                </button>
            </div>
        </div>
    </div>
@endif

{{-- ═════════════════════════════════════════════════════
     QUICK SCAN MODAL
     1 click no alvo -> escolhe perfil tecnico -> comeca scan + auto-redirect
     ═════════════════════════════════════════════════════ --}}
@if($quickScanTargetId)
    @php $qst = \App\Models\Target::find($quickScanTargetId) @endphp
    <div class="disc-modal-overlay" wire:click.self="closeQuickScan">
        <div class="disc-modal" role="dialog" aria-modal="true" aria-labelledby="quick-scan-title" tabindex="-1" wire:click.stop style="max-width: 860px;">
            <div class="disc-modal-header">
                <h3 id="quick-scan-title" style="display:flex; align-items:center; gap: 8px;">
                    <i class="bi bi-broadcast" style="color: var(--vx-primary)"></i>
                    Nova Varredura
                </h3>
                <button wire:click="closeQuickScan" class="disc-modal-close" aria-label="Fechar quick scan" data-modal-close data-modal-initial-focus><i class="bi bi-x-lg"></i></button>
            </div>

            <div class="disc-modal-body" style="padding: 18px 20px;">
                <div style="background: var(--vx-bg-darker); border: 1px solid var(--vx-border); border-radius: 6px; padding: 10px 14px; margin-bottom: 16px;">
                    <div style="font-size: 10px; color: var(--vx-text-dim); text-transform: uppercase; margin-bottom: 4px; font-weight: 600;">Alvo</div>
                    <div style="font-family: 'JetBrains Mono', monospace; font-size: 13px; color: var(--vx-text); word-break: break-all;">{{ $qst?->url ?? '—' }}</div>
                    @if($qst?->descricao)
                        <div style="font-size: 12px; color: var(--vx-text-dim); margin-top: 4px;">{{ $qst->descricao }}</div>
                    @endif
                </div>

                <label style="display:block; font-size:11px; font-weight:600; text-transform:uppercase; color: var(--vx-text-dim); margin-bottom:8px;">
                    Perfil de Varredura
                </label>
                @include('livewire.partials.scan-profile-picker', [
                    'wireModel' => 'quickScanProfile',
                    'selectedProfile' => $quickScanProfile,
                    'profileAvailability' => $profileAvailability,
                    'compact' => true,
                ])

                <div style="margin-top:14px; font-size: 11px; color: var(--vx-text-dim);">
                    <i class="bi bi-lightbulb"></i>
                    A varredura iniciará imediatamente. Você será redirecionado para acompanhar o progresso ao vivo.
                </div>
            </div>

            <div class="disc-modal-footer">
                <button wire:click="closeQuickScan" class="disc-modal-cancel-btn" aria-label="Cancelar quick scan">Cancelar</button>
                <button wire:click="startQuickScan" class="ax-btn ax-btn-green" wire:loading.attr="disabled" wire:target="startQuickScan" @disabled(isset($profileAvailability[$quickScanProfile]) && !($profileAvailability[$quickScanProfile]['available'] ?? true)) aria-label="Iniciar varredura do alvo selecionado">
                    <span wire:loading.remove wire:target="startQuickScan"><i class="bi bi-play-fill"></i> Iniciar Varredura</span>
                    <span wire:loading wire:target="startQuickScan"><span class="disc-spinner"></span> Disparando...</span>
                </button>
            </div>
        </div>
    </div>
@endif

{{-- Modal de confirmação: exclusão unitária --}}
@if($deletingId)
    @php $dt = \App\Models\Target::find($deletingId); @endphp
    <div class="disc-modal-overlay" wire:click.self="$set('deletingId', null)">
        <div class="disc-modal" role="dialog" aria-modal="true" aria-labelledby="delete-target-title" tabindex="-1" wire:click.stop>
            <div class="disc-modal-header">
                <h3 id="delete-target-title"><i class="bi bi-exclamation-triangle" style="color:var(--sev-critical-text)"></i> Excluir Alvo</h3>
                <button wire:click="$set('deletingId', null)" class="disc-modal-close" aria-label="Fechar modal de exclusão" data-modal-close data-modal-initial-focus><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="disc-modal-body">
                <p style="color:var(--vx-text);font-size:14px;margin:0">Deseja remover o alvo <strong style="font-family: monospace; word-break: break-all;">{{ $dt?->url ?? '—' }}</strong>?</p>
                <p style="color:var(--vx-text-dim);font-size:12px;margin-top:8px">Esta ação não pode ser desfeita e removerá todo o histórico de varreduras associado.</p>
            </div>
            <div class="disc-modal-footer">
                <button wire:click="$set('deletingId', null)" class="disc-modal-cancel-btn" aria-label="Cancelar exclusão">Cancelar</button>
                <button wire:click="deleteTarget" class="disc-delete-confirm-btn" wire:loading.attr="disabled" wire:target="deleteTarget" aria-label="Confirmar exclusão do alvo">
                    <span wire:loading.remove wire:target="deleteTarget"><i class="bi bi-trash3"></i> Confirmar exclusão</span>
                    <span wire:loading wire:target="deleteTarget"><span class="disc-spinner"></span> Excluindo...</span>
                </button>
            </div>
        </div>
    </div>
@endif

</div>
