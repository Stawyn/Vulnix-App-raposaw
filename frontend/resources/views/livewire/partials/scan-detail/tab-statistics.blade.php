        {{-- ───── TAB: SCAN STATISTICS ───── --}}
        <div class="@if($activeTab !== 'statistics') d-none @endif">
            @if($isNetworkScan && $portScanStats)
                <div class="vx-port-scan-stats">
                    <div class="vx-port-scan-stats-hero">
                        <div class="vx-port-scan-stat-card">
                            <span class="vx-port-scan-stat-card__label">Portas abertas</span>
                            <strong class="vx-port-scan-stat-card__value">{{ $portScanStats['open_ports'] }}</strong>
                        </div>
                        <div class="vx-port-scan-stat-card">
                            <span class="vx-port-scan-stat-card__label">Hosts</span>
                            <strong class="vx-port-scan-stat-card__value">{{ $portScanStats['hosts'] }}</strong>
                        </div>
                        <div class="vx-port-scan-stat-card">
                            <span class="vx-port-scan-stat-card__label">Latência média</span>
                            <strong class="vx-port-scan-stat-card__value">{{ $portScanStats['latency_label'] }}</strong>
                            <span class="vx-port-scan-stat-card__hint">SRTT da varredura de rede</span>
                        </div>
                        <div class="vx-port-scan-stat-card">
                            <span class="vx-port-scan-stat-card__label">Duração</span>
                            <strong class="vx-port-scan-stat-card__value">{{ $portScanStats['duration'] }}</strong>
                        </div>
                    </div>

                    <div class="vx-port-scan-stats-grid">
                        <div class="vx-port-scan-stats-grid__main">
                            <div class="owasp-card h-100">
                                <div class="owasp-card-header">
                                    <span>Portas e serviços detectados</span>
                                    <span class="vx-port-scan-stats-badge">{{ $portScanStats['open_ports'] }} abertas</span>
                                </div>
                                <div class="owasp-card-body p-0">
                                    @if($portScanStats['port_rows'] === [])
                                        <div class="vx-port-scan-empty">Nenhuma porta aberta registrada nesta varredura.</div>
                                    @else
                                        <div class="ax-table-wrap">
                                            <table class="ax-table vx-port-scan-table mb-0">
                                                <thead>
                                                    <tr>
                                                        <th scope="col">Porta</th>
                                                        <th scope="col">Serviço</th>
                                                        <th scope="col">Severidade</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($portScanStats['port_rows'] as $row)
                                                        <tr>
                                                            <td class="mono">
                                                                <strong>{{ $row['port'] }}</strong><span class="vx-port-scan-proto">/{{ $row['protocol'] }}</span>
                                                            </td>
                                                            <td>{{ $row['service'] }}</td>
                                                            <td>
                                                                <x-vx-sev-inline :severity="$row['severity_key']" :label="$row['severity']" />
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="vx-port-scan-stats-grid__side">
                            <div class="owasp-card flex-fill">
                                <div class="owasp-card-header">Resumo da varredura</div>
                                <div class="owasp-card-body">
                                    <div class="owasp-stat-list">
                                        <div class="owasp-stat-row">
                                            <span class="owasp-stat-label">Alvo</span>
                                            <span class="owasp-stat-val mono" title="{{ $targetUrl }}">{{ $targetHost }}</span>
                                        </div>
                                        <div class="owasp-stat-row">
                                            <span class="owasp-stat-label">Faixa de portas</span>
                                            <span class="owasp-stat-val">{{ $portScanStats['ports_profile'] }}</span>
                                        </div>
                                        <div class="owasp-stat-row">
                                            <span class="owasp-stat-label">Velocidade</span>
                                            <span class="owasp-stat-val">{{ $portScanStats['timing_label'] }}</span>
                                        </div>
                                        <div class="owasp-stat-row">
                                            <span class="owasp-stat-label">HTTP confirmado</span>
                                            <span class="owasp-stat-val">{{ $portScanStats['http_confirmed'] }} {{ $portScanStats['http_confirmed'] === 1 ? 'porta' : 'portas' }}</span>
                                        </div>
                                        <div class="owasp-stat-row">
                                            <span class="owasp-stat-label">Achados relevantes</span>
                                            <span class="owasp-stat-val">{{ $portScanStats['relevant_findings'] }} de {{ $portScanStats['total_findings'] }}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            @if($portScanStats['severity_rows'] !== [])
                                <div class="owasp-card flex-fill">
                                    <div class="owasp-card-header">Achados por severidade</div>
                                    <div class="owasp-card-body vx-port-scan-sev-summary">
                                        @foreach($portScanStats['severity_rows'] as $sevRow)
                                            <div class="vx-port-scan-sev-summary__row">
                                                <span class="ax-sev ax-sev-{{ $sevRow['key'] }}">{{ $sevRow['count'] }}</span>
                                                <span class="vx-port-scan-sev-summary__label">{{ $sevRow['label'] }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            @else
            @php
                $statsChartRate = max($effectiveReqRate, $reqRate);
                $statsHasChartData = $statsChartRate > 0 || ($status === 'em_progresso' && $reqCount > 0);
            @endphp
            <div class="row g-3 vx-coverage {{ $covClass('statistics_tab') }}"
                 @if($showsCoverage) title="{{ $covTitle('statistics_tab') }}" @endif>
                <div class="col-md-8">
                    <div class="owasp-card vx-stats-chart-card">
                        <div class="owasp-card-header">
                            <span>Velocidade da varredura</span>
                            <div class="d-flex align-items-center gap-2">
                                @if($status === 'em_progresso' && $statsChartRate > 0)
                                    <span class="owasp-live-dot" aria-hidden="true"></span>
                                @endif
                                <span class="vx-stats-chart-rate">{{ $reqRateDisplay }}</span>
                            </div>
                        </div>
                        <div class="owasp-card-body vx-stats-chart-body">
                            @if($statsHasChartData)
                                <div class="owasp-chart-wrap" wire:ignore>
                                    <canvas id="chartReqRate" aria-hidden="true"></canvas>
                                </div>
                            @else
                                <div class="vx-stats-chart-empty" role="status">
                                    <i class="bi bi-graph-up" aria-hidden="true"></i>
                                    <p>As métricas de velocidade aparecem aqui durante a execução da varredura.</p>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="owasp-card">
                        <div class="owasp-card-header">Métricas de desempenho</div>
                        <div class="owasp-card-body">
                            <div class="owasp-stat-list">
                                <div class="owasp-stat-row">
                                    <span class="owasp-stat-label">Taxa atual</span>
                                    <span class="owasp-stat-val text-success">{{ $reqRateDisplay }}</span>
                                </div>
                                <div class="owasp-stat-row">
                                    <span class="owasp-stat-label">Tempo médio de resposta</span>
                                    <span class="owasp-stat-val text-info">{{ $respTimeDisplay }}</span>
                                </div>
                                <div class="owasp-stat-row">
                                    <span class="owasp-stat-label">Total de requisições</span>
                                    <span class="owasp-stat-val">{{ number_format($reqCount) }}</span>
                                </div>
                                <div class="owasp-stat-row">
                                    <span class="owasp-stat-label">Duração</span>
                                    <span class="owasp-stat-val">{{ $scanDuration }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            @endif

            @if($statsHasChartData ?? false)
            {{-- Reactive bridge: pushes Livewire reqRate into Chart.js --}}
            <div id="reqRateTracker"
                 data-rate="{{ $statsChartRate }}"
                 x-data="{ rate: @js($statsChartRate) }"
                 x-effect="rate = @js($statsChartRate); $el.dataset.rate = rate; window.vulnixRefreshReqRateChart?.()"
                 class="d-none"></div>
            @endif
        </div>
