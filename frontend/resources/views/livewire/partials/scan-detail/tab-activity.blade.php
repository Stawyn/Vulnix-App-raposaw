        {{-- ───── TAB: ACTIVITY (LIGHT LOG LIST) ───── --}}
        <div class="@if($activeTab !== 'activity') d-none @endif vx-scan-activity-tab">
            <div class="owasp-card vx-scan-activity-panel {{ $showsCoverage ? 'vx-coverage ' . $covClass('activity_tab') : '' }}"
                 @if($showsCoverage) title="{{ $covTitle('activity_tab') }}" @endif>
                <div class="owasp-card-header vx-scan-activity-panel__header">
                    <div class="vx-scan-activity-panel__heading">
                        <span class="vx-scan-activity-panel__title">
                            <i class="bi bi-journal-text" aria-hidden="true"></i>
                            Log de atividades da varredura
                        </span>
                        <span class="vx-scan-activity-panel__subtitle">Últimas {{ count($structuredLogs) }} entradas</span>
                    </div>
                    <button type="button"
                            wire:click="toggleTerminal"
                            class="ax-btn vx-scan-activity-panel__toggle"
                            aria-pressed="{{ $showTerminal ? 'true' : 'false' }}">
                        @if($showTerminal)
                            Ocultar terminal
                        @else
                            Mostrar terminal
                        @endif
                    </button>
                </div>
                <div class="owasp-card-body p-0">
                    @if($showTerminal)
                        <div class="owasp-loglist" x-data x-effect="$nextTick(() => { $el.scrollTop = $el.scrollHeight })">
                            @forelse($structuredLogs as $log)
                                <div class="log-line">
                                    <i class="log-icon bi
                                        @switch($log['icon'])
                                            @case('success') bi-check-circle-fill success @break
                                            @case('warn')    bi-exclamation-triangle-fill warn @break
                                            @case('error')   bi-x-octagon-fill error @break
                                            @default        bi-info-circle-fill info
                                        @endswitch
                                    "></i>
                                    @if($log['timestamp'])
                                        <span class="log-timestamp">{{ $log['timestamp'] }}</span>
                                    @endif
                                    <span class="log-content">{{ $log['message'] }}</span>
                                </div>
                            @empty
                                <div class="owasp-loglist-empty">
                                    <i class="bi bi-hourglass-split" aria-hidden="true"></i>
                                    Aguardando dados do motor de varredura...
                                </div>
                            @endforelse
                        </div>
                    @else
                        <div class="owasp-loglist-empty vx-scan-activity-panel__hidden-terminal">
                            <i class="bi bi-terminal" aria-hidden="true"></i>
                            O terminal de logs foi ocultado. Clique em "Mostrar terminal" para reexibir.
                        </div>
                    @endif
                </div>
            </div>

            <div class="owasp-card vx-scan-activity-panel vx-scan-activity-panel--reports">
                <div class="owasp-card-header vx-scan-activity-panel__header">
                    <span class="vx-scan-activity-panel__title"><i class="bi bi-file-earmark-text" aria-hidden="true"></i> Relatórios desta varredura</span>
                </div>
                <div class="owasp-card-body vx-scan-activity-panel__reports-body">
                    <x-vx-report-type-cards :scan="$scan" compact />
                </div>
            </div>
        </div>
