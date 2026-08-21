<div class="vx-crud vx-reports-hub" id="vx-reports-hub">
    @section('title', 'Vulnix - Relatórios')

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

    <div class="ax-toolbar vx-crud-header">
        <div class="vx-crud-heading">
            <a href="{{ route('dashboard') }}" wire:navigate class="ax-toolbar-back" aria-label="Voltar ao painel"><i class="bi bi-chevron-left" aria-hidden="true"></i></a>
            <div>
                <h1 class="ax-toolbar-title">Relatórios</h1>
                <p>Escolha o alvo, a varredura e o tipo (Técnico ou Executivo).
                    @if($hasFilters) · filtros ativos @endif
                </p>
            </div>
        </div>
        @if($hasFilters)
            <div class="ax-toolbar-actions">
                <button type="button" class="ax-btn" wire:click="clearFilters" wire:loading.attr="disabled" aria-label="Limpar filtros dos relatórios">
                    <i class="bi bi-x-lg" aria-hidden="true"></i> Limpar filtros
                </button>
            </div>
        @endif
    </div>

    <div class="ax-filter vx-crud-commandbar">
        <div class="ax-filter-input-wrap">
            <span class="ax-filter-icon"><i class="bi bi-funnel-fill" aria-hidden="true"></i></span>
            <input type="text" class="ax-filter-input" placeholder="Buscar por alvo, descrição ou tipo"
                   aria-label="Filtrar alvos com relatórios"
                   wire:model.live.debounce.300ms="search">
            @if($search)
                <button class="ax-filter-clear" wire:click="$set('search', '')" aria-label="Limpar filtro"><i class="bi bi-x" aria-hidden="true"></i></button>
            @endif
        </div>
        <div class="vx-filter-pickers">
            <x-vx-multi-picker wire-property="typeFilters" :options="$typeOptions" tag="Tipo"
                all-label="Todos os tipos" aria-label="Filtrar por tipo de alvo" />
            <x-vx-multi-picker wire-property="lastScanFilters" :options="$lastScanOptions" tag="Resultado"
                all-label="Qualquer resultado" aria-label="Filtrar por resultado da última varredura" />
            <x-vx-multi-picker wire-property="riskFilters" :options="$riskOptions" tag="Risco"
                all-label="Qualquer risco" aria-label="Filtrar por presença de severidade" />
        </div>
    </div>

    <div class="owasp-card vx-reports-hub__panel">
        <div class="owasp-card-header">Alvos com varreduras</div>
        <div class="owasp-card-body p-0">
            <div class="ax-table-wrap vx-crud-table-wrap" wire:loading.class="opacity-60">
                <table class="ax-table vx-crud-table vx-targets-table">
                    <thead>
                        <tr>
                            <th>Alvo</th>
                            <th>Descrição</th>
                            <th>Tipo</th>
                            <th>Varreduras</th>
                            <th>Vulnerabilidades</th>
                            <th>Última varredura</th>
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
                                    default => ucfirst($target->tipo ?? 'web'),
                                };
                            @endphp
                            <tr wire:key="report-target-{{ $target->id }}" class="vx-reports-hub__row">
                                <td>
                                    <a wire:navigate href="{{ route('reports.target', $target) }}" class="vx-reports-hub__target-link" title="{{ $target->url }}">{{ $target->url }}</a>
                                </td>
                                <td class="col-desc">{{ $target->descricao ?: '—' }}</td>
                                <td><span class="vx-target-type">{{ $tipoLabel }}</span></td>
                                <td>{{ $target->scans_count }}</td>
                                <td class="col-vulns">
                                    <x-severity-indicators class="vx-table-sevs" :critical="$v['critical']" :high="$v['high']" :medium="$v['medium']" :low="$v['low']" :info="$v['info']" />
                                </td>
                                <td class="col-last-scan">
                                    @if($last)
                                        @php
                                            $lastScanDate = $last->finalizado_em ?: ($last->iniciado_em ?: $last->created_at);
                                        @endphp
                                        <a wire:navigate href="{{ route('reports.target', $target) }}" class="vx-acx-last-scan-link vx-last-scan-cell" aria-label="Escolher varredura de {{ $target->url }}">
                                            <x-status-badge :status="$last->status" :error="$last->getLastError()" />
                                            <span class="vx-acx-scan-date">{{ $lastScanDate ? $lastScanDate->format('d/m/Y H:i:s') : '—' }}</span>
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
                                        @if($hasFilters)
                                            <i class="bi bi-search" aria-hidden="true"></i>
                                            <div class="ax-empty-title">Nenhum alvo corresponde aos filtros.</div>
                                            <div class="ax-empty-sub">Ajuste os filtros ou limpe a seleção para ver todos os alvos com varreduras.</div>
                                            <button type="button" class="ax-btn ax-btn-purple" wire:click="clearFilters">Limpar filtros</button>
                                        @else
                                            <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                                            <div class="ax-empty-title">Nenhum alvo com varreduras encontrado.</div>
                                            <div class="ax-empty-sub">Cadastre um alvo e crie uma varredura para gerar relatórios.</div>
                                            <a wire:navigate href="{{ route('targets.create') }}" class="ax-btn ax-btn-purple">Adicionar alvo</a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>

                <div class="ax-pagination vx-crud-pagination">
                    <span class="ax-page-info">{{ $targets->total() > 0 ? $targets->firstItem().' até '.$targets->lastItem().' de '.$targets->total() : '0 resultados' }}</span>
                    <div class="ax-page-nav">
                        <button class="ax-page-arrow" aria-label="Página anterior" @if(!$targets->onFirstPage()) wire:click="previousPage" @endif @disabled($targets->onFirstPage()) wire:loading.attr="disabled"><i class="bi bi-chevron-left" aria-hidden="true"></i></button>
                        <span class="ax-page-num">{{ $targets->currentPage() }}</span>
                        <button class="ax-page-arrow" aria-label="Próxima página" @if($targets->hasMorePages()) wire:click="nextPage" @endif @disabled(!$targets->hasMorePages()) wire:loading.attr="disabled"><i class="bi bi-chevron-right" aria-hidden="true"></i></button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
