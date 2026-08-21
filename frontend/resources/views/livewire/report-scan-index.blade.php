<div class="vx-crud vx-reports-flow">
    @section('title', 'Vulnix - Relatórios do Alvo')

    <div class="ax-toolbar vx-crud-header">
        <div class="vx-crud-heading">
            <a wire:navigate href="{{ route('reports.index') }}" class="ax-toolbar-back" aria-label="Voltar aos alvos"><i class="bi bi-chevron-left"></i></a>
            <div>
                <h1 class="ax-toolbar-title">Relatórios do alvo</h1>
                <p>Escolha a varredura para gerar relatório Técnico ou Executivo.</p>
            </div>
        </div>
    </div>

    <x-vx-report-context-bar :target="$target" />

    <div class="ax-filter vx-crud-commandbar">
        <div class="ax-filter-input-wrap">
            <span class="ax-filter-icon"><i class="bi bi-funnel-fill"></i></span>
            <input type="text" class="ax-filter-input" placeholder="Buscar por perfil ou status"
                   aria-label="Filtrar varreduras"
                   wire:model.live.debounce.300ms="search">
            @if($search)
                <button class="ax-filter-clear" wire:click="$set('search', '')" aria-label="Limpar filtro"><i class="bi bi-x"></i></button>
            @endif
        </div>
    </div>

    <div class="owasp-card vx-reports-flow__panel">
        <div class="owasp-card-header">Varreduras do alvo</div>
        <div class="owasp-card-body p-0">
            <div class="ax-table-wrap vx-crud-table-wrap" wire:loading.class="opacity-60">
                <table class="ax-table vx-crud-table">
                    <thead>
                        <tr>
                            <th>Varredura</th>
                            <th>Perfil</th>
                            <th>Status</th>
                            <th>Início</th>
                            <th>Fim</th>
                            <th>Vulnerabilidades</th>
                            <th class="vx-report-actions-col">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($scans as $scan)
                            <tr wire:key="report-scan-{{ $scan->id }}">
                                <td class="mono">#{{ $scan->id }}</td>
                                <td>{{ $scan->tipo_label }}</td>
                                <td><x-status-badge :status="$scan->status" :error="$scan->getLastError()" /></td>
                                <td>{{ $scan->iniciado_em ? $scan->iniciado_em->format('d/m/Y H:i:s') : $scan->created_at?->format('d/m/Y H:i:s') }}</td>
                                <td>{{ $scan->finalizado_em ? $scan->finalizado_em->format('d/m/Y H:i:s') : '—' }}</td>
                                <td>{{ $scan->vulnerabilidades_count }}</td>
                                <td class="vx-report-actions-col">
                                    <a wire:navigate href="{{ route('reports.scan', $scan) }}" class="ax-btn ax-btn-blue-outline vx-report-table-action" title="Escolher tipo de relatório">
                                        <i class="bi bi-file-earmark-text" aria-hidden="true"></i> Escolher
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7">
                                    <div class="ax-empty">Nenhuma varredura encontrada para este alvo.</div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>

                <div class="ax-pagination vx-crud-pagination">
                    <span class="ax-page-info">{{ $scans->total() > 0 ? $scans->firstItem().' até '.$scans->lastItem().' de '.$scans->total() : '0 resultados' }}</span>
                    <div class="ax-page-nav">
                        <button class="ax-page-arrow" aria-label="Página anterior" @if(!$scans->onFirstPage()) wire:click="previousPage" @endif @disabled($scans->onFirstPage()) wire:loading.attr="disabled"><i class="bi bi-chevron-left"></i></button>
                        <span class="ax-page-num">{{ $scans->currentPage() }}</span>
                        <button class="ax-page-arrow" aria-label="Próxima página" @if($scans->hasMorePages()) wire:click="nextPage" @endif @disabled(!$scans->hasMorePages()) wire:loading.attr="disabled"><i class="bi bi-chevron-right"></i></button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
