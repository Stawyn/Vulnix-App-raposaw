        {{-- ───── TAB: VULNERABILITIES ───── --}}
        @php
            $vulnListTotal = $vulnerabilities->total();
            $sevTotal = ($sevs['critical'] ?? 0) + ($sevs['high'] ?? 0) + ($sevs['medium'] ?? 0) + ($sevs['low'] ?? 0) + ($sevs['info'] ?? 0);
            $hasVulnFilters = $vulnSearch || $vulnSeverityFilter;
            $sevItems = [
                ['key' => 'critical', 'label' => 'Crítico'],
                ['key' => 'high',     'label' => 'Alto'],
                ['key' => 'medium',   'label' => 'Médio'],
                ['key' => 'low',      'label' => 'Baixo'],
                ['key' => 'info',     'label' => 'Info'],
            ];
        @endphp
        <div class="@if($activeTab !== 'vulnerabilities') d-none @endif">
            <div class="owasp-card vx-coverage {{ $covClass('vulnerabilities_tab') }}"
                 @if($showsCoverage) title="{{ $covTitle('vulnerabilities_tab') }}" @endif>
                <div class="owasp-card-header vx-scan-vulns-header">
                    <div class="vx-scan-vulns-commandbar">
                        <div class="vx-scan-vulns-heading">
                            <span class="vx-scan-vulns-title">Vulnerabilidades encontradas</span>
                            <span class="vx-scan-vulns-count">{{ $vulnListTotal }}</span>
                        </div>
                        <div class="vx-scan-vulns-actions">
                            <div class="ax-filter-input-wrap">
                                <span class="ax-filter-icon"><i class="bi bi-search" aria-hidden="true"></i></span>
                                <input type="text"
                                       wire:model.live.debounce.300ms="vulnSearch"
                                       placeholder="Buscar vulnerabilidade..."
                                       aria-label="Buscar vulnerabilidade"
                                       class="ax-filter-input">
                                @if($vulnSearch)
                                    <button type="button"
                                            class="ax-filter-clear"
                                            wire:click="$set('vulnSearch', '')"
                                            aria-label="Limpar busca">
                                        <i class="bi bi-x" aria-hidden="true"></i>
                                    </button>
                                @endif
                            </div>
                            @if($hasVulnFilters)
                                <button type="button"
                                        wire:click="$set('vulnSearch', ''); $set('vulnSeverityFilter', '')"
                                        class="ax-btn"
                                        aria-label="Limpar filtros de vulnerabilidade">
                                    <i class="bi bi-x-lg" aria-hidden="true"></i> Limpar
                                </button>
                            @endif
                        </div>
                    </div>
                    <div class="vx-vuln-sevbar vx-scan-vulns-sevbar" wire:loading.class="is-loading" aria-label="Filtrar por severidade">
                        @foreach($sevItems as $item)
                            @php $active = $vulnSeverityFilter === $item['key']; @endphp
                            <button type="button"
                                    wire:click="$set('vulnSeverityFilter', '{{ $item['key'] }}')"
                                    wire:loading.attr="disabled"
                                    aria-pressed="{{ $active ? 'true' : 'false' }}"
                                    class="vx-vuln-sevchip sev-{{ $item['key'] }} {{ $active ? 'is-active' : '' }}">
                                <span class="vx-vuln-sevchip-count">{{ $sevs[$item['key']] ?? 0 }}</span>
                                <span class="vx-vuln-sevchip-label">{{ $item['label'] }}</span>
                            </button>
                        @endforeach
                        <button type="button"
                                wire:click="$set('vulnSeverityFilter', '')"
                                wire:loading.attr="disabled"
                                aria-pressed="{{ $vulnSeverityFilter === '' ? 'true' : 'false' }}"
                                class="vx-vuln-sevchip is-all {{ $vulnSeverityFilter === '' ? 'is-active' : '' }}">
                            <i class="bi bi-grid-3x3-gap" aria-hidden="true"></i>
                            <span class="vx-vuln-sevchip-label">Todos</span>
                            <span class="vx-vuln-sevchip-count vx-vuln-sevchip-count--muted">{{ $sevTotal }}</span>
                        </button>
                    </div>
                </div>
                <div class="owasp-card-body p-0">
                    <div class="ax-table-wrap vx-crud-table-wrap vx-scan-vulns-table-wrap">
                        <table class="ax-table vx-crud-table vx-scan-vulns-table mb-0">
                            <thead>
                                <tr>
                                    <th class="col-sev" scope="col">Severidade</th>
                                    <th class="col-name" scope="col">Achado</th>
                                    <th class="col-status" scope="col">Status</th>
                                    <th class="col-confidence" scope="col">Confiança</th>
                                    <th class="col-seen" scope="col">Visto em</th>
                                    <th class="col-url" scope="col">@if($isNetworkScan) Endereço @else URL afetada @endif</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($vulnerabilities as $vuln)
                                    @php
                                        $vulnStatus = $vuln->status ?? 'aberto';
                                        $vulnStatusLabel = \App\Models\Vulnerabilidade::STATUS_LABELS[$vulnStatus] ?? 'Aberto';
                                        $sevKey = $vuln->severidade ?? 'info';
                                        $displayTitle = $vuln->nome_exibicao;
                                        $displaySubtitle = $vuln->subtitulo_exibicao;
                                        $seenAt = $vuln->last_seen ?: $vuln->created_at;
                                        $openPort = \App\Support\RelevantOpenPort::isOpenPortFinding($vuln)
                                            ? \App\Support\RelevantOpenPort::parsePort($vuln)
                                            : null;
                                        $endpointLabel = $isNetworkScan && $openPort !== null
                                            ? \App\Support\OpenPortDisplay::endpointLabel($vuln, $openPort)
                                            : ($vuln->url_afetada ?: '—');
                                    @endphp
                                    <tr wire:key="sv-{{ $vuln->id }}"
                                        class="vx-vuln-row @if($selectedVulnId === $vuln->id) is-selected @endif"
                                        data-vuln-id="{{ $vuln->id }}"
                                        data-sev="{{ $sevKey }}"
                                        tabindex="0"
                                        role="button"
                                        aria-label="Abrir detalhes de {{ $displayTitle }}"
                                        wire:click="showVulnerability({{ $vuln->id }})"
                                        wire:keydown.enter="showVulnerability({{ $vuln->id }})"
                                        wire:keydown.space.prevent="showVulnerability({{ $vuln->id }})">
                                        <td class="col-sev">
                                            <x-vx-sev-inline :severity="$sevKey" :label="$vuln->severidade_label" />
                                        </td>
                                        <td class="col-name vx-crud-primary-cell">
                                            <div class="vx-vuln-display">
                                                <span class="vx-vuln-name" title="{{ $displayTitle }}">{{ $displayTitle }}</span>
                                                @if($displaySubtitle)
                                                    <span class="vx-vuln-subtitle" title="{{ $displaySubtitle }}">{{ $displaySubtitle }}</span>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="col-status">
                                            <span class="vx-vuln-status-text vx-vuln-status-text--{{ $vulnStatus }}">{{ $vulnStatusLabel }}</span>
                                        </td>
                                        <td class="col-confidence">
                                            @php($displayConfianca = \App\Support\VulnContentLocalizer::displayConfidence($vuln))
                                            @if($displayConfianca !== null)
                                                <span class="vx-vuln-confidence">{{ $displayConfianca }}%</span>
                                            @else
                                                <span class="vx-vuln-muted">—</span>
                                            @endif
                                        </td>
                                        <td class="col-seen">
                                            @if($seenAt)
                                                <time class="vx-vuln-muted" datetime="{{ $seenAt->toIso8601String() }}">
                                                    {{ $vuln->last_seen ? $vuln->last_seen->format('d/m/Y H:i') : $vuln->created_at->format('d/m/Y H:i') }}
                                                </time>
                                            @else
                                                <span class="vx-vuln-muted">—</span>
                                            @endif
                                        </td>
                                        <td class="col-url">
                                            <span class="vx-vuln-truncate vx-vuln-url @if($isNetworkScan && $openPort !== null) vx-vuln-endpoint @endif"
                                                  title="{{ $vuln->url_afetada ?: $endpointLabel }}">{{ $endpointLabel }}</span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6">
                                            <div class="ax-empty">
                                                <i class="bi bi-shield-check" aria-hidden="true"></i>
                                                @if($isNetworkScan)
                                                    <div class="ax-empty-title">Nenhum achado relevante nesta aba</div>
                                                    <div class="ax-empty-sub">
                                                        Portas abertas sem serviço identificado ficam em
                                                        <button type="button"
                                                                class="ax-btn-text"
                                                                wire:click.prevent="setTab('site_structure')">
                                                            Serviços de Rede
                                                        </button>
                                                        para inventário completo.
                                                    </div>
                                                @else
                                                    <div class="ax-empty-title">Nenhuma vulnerabilidade encontrada</div>
                                                    <div class="ax-empty-sub">Ajuste os filtros ou aguarde novos achados da varredura.</div>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                @if($vulnerabilities->hasPages())
                    <div class="vx-crud-pagination px-3 py-2 border-top" style="border-color: var(--owasp-border) !important;">
                        {{ $vulnerabilities->links() }}
                    </div>
                @endif
            </div>
</div>
