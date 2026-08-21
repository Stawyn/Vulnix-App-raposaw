        {{-- ───── TAB: SCAN SUMMARY ───── --}}
        <div class="@if($activeTab !== 'summary') d-none @endif">
            @if($showsCoverage)
                <p class="vx-coverage-legend mb-3" role="note">
                    <span class="vx-coverage-dot vx-coverage--ok"></span> dado real do scan
                    <span class="vx-coverage-dot vx-coverage--missing ms-3"></span> dado ausente
                    <span class="vx-coverage-dot vx-coverage--unsupported ms-3"></span> motor não reporta
                </p>
            @endif
            <div class="owasp-card owasp-risk-overview mb-3 vx-coverage {{ $covClass('risk_overview') }}"
                 @if($showsCoverage) title="{{ $covTitle('risk_overview') }}" @endif>
                <div class="vx-scan-threat-layout owasp-risk-summary {{ $threatClass }}">
                    @php
                        $threatRingLabel = match ($threatClass) {
                            'clean' => 'Limpo',
                            default => $threatText,
                        };
                    @endphp

                    <div class="vx-scan-threat-hero">
                        <x-vx-threat-ring
                            class="vx-scan-threat-ring"
                            variant="threat"
                            :tone="$threatTone"
                            :percent="$threatRingPct"
                            :label="$threatRingLabel"
                            :icon="$threatIcon"
                            :aria-label="$threatHeadline"
                        />

                        <div class="vx-scan-threat-copy">
                            <h3 class="vx-scan-threat-title">
                                <i class="bi {{ $threatTitleIcon }} vx-scan-threat-warn" aria-hidden="true"></i>
                                {{ $threatHeadline }}
                            </h3>
                            <p class="vx-scan-threat-desc">{{ $threatDescription }}</p>
                        </div>
                    </div>

                    <div class="vx-scan-sev-card">
                        <header class="vx-scan-sev-card__header">
                            <span class="vx-scan-sev-card__title">Achados abertos por severidade</span>
                            <span class="vx-scan-sev-card__total">({{ $totalVulns }})</span>
                        </header>
                        <div class="vx-scan-sev-pills">
                            @foreach(['critical', 'high', 'medium', 'low', 'info'] as $sev)
                                @php
                                    $severityLabel = match ($sev) {
                                        'critical' => 'Crítica',
                                        'high' => 'Alta',
                                        'medium' => 'Média',
                                        'low' => 'Baixa',
                                        'info' => 'Info',
                                        default => ucfirst($sev),
                                    };
                                    $sevCount = (int) ($sevs[$sev] ?? 0);
                                @endphp
                                <button type="button"
                                        class="vx-scan-sev-pill {{ $sev }} @if($sevCount > 0) has-findings @endif @if($vulnSeverityFilter === $sev) active-filter @endif"
                                        aria-label="Ver achados de severidade {{ $severityLabel }}"
                                        wire:click="setTab('vulnerabilities'); $set('vulnSeverityFilter', '{{ $sev }}')">
                                    <span class="vx-scan-sev-pill__label">{{ $severityLabel }}</span>
                                    <strong class="vx-scan-sev-pill__count">{{ $sevCount }}</strong>
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="vx-scan-stats-strip @if($showsCoverage) vx-coverage {{ $covClass('scan_stats_duration') }} @endif"
                     @if($showsCoverage) title="{{ $covTitle('scan_stats_duration') }}" @endif>
                    <div class="vx-scan-stat">
                        <span class="vx-scan-stat__label">Duração do scan</span>
                        <span class="vx-scan-stat__value">{{ $scanDuration }}</span>
                    </div>
                    <div class="vx-scan-stat">
                        <span class="vx-scan-stat__label">{{ $primaryMetricLabel }}</span>
                        <span class="vx-scan-stat__value">{{ number_format($primaryMetricValue) }}</span>
                    </div>
                    <div class="vx-scan-stat"
                         @if($respTimeStripHint) title="{{ $respTimeStripHint }}" @endif>
                        <span class="vx-scan-stat__label">{{ $respTimeStripLabel }}</span>
                        <span class="vx-scan-stat__value">{{ $respTimeStrip }}</span>
                    </div>
                    <div class="vx-scan-stat">
                        <span class="vx-scan-stat__label">
                            @if($isNetworkScan)
                                Hosts identificados
                            @else
                                {{ $pathMetricLabel }}
                            @endif
                        </span>
                        <span class="vx-scan-stat__value">
                            @if($isNetworkScan)
                                {{ collect($networkServices)->pluck('host')->unique()->count() }}
                            @else
                                {{ number_format($identifiedCount) }}
                            @endif
                        </span>
                    </div>
                    @if(! $isWebAuditScan)
                    <div class="vx-scan-stat vx-scan-stat--progress">
                        <span class="vx-scan-stat__label">Progresso</span>
                        <span class="vx-scan-stat__value">{{ round($percentValue) }}%</span>
                        <div class="vx-scan-stat__track"
                             role="progressbar"
                             aria-valuenow="{{ $percentValue }}"
                             aria-valuemin="0"
                             aria-valuemax="100"
                             aria-label="Progresso da varredura">
                            <span class="vx-scan-stat__fill {{ $cls }}" style="--vx-pct: {{ $percentValue }}%;"></span>
                        </div>
                    </div>
                    @endif
                </div>
            </div>

            <div class="vx-scan-context owasp-card vx-coverage {{ $covClass('target_details') }}"
                 @if($showsCoverage) title="{{ $covTitle('target_details') }}" @endif>
                <div class="vx-scan-context__grid">
                    <div class="vx-scan-context__item">
                        <span class="vx-scan-context__label">Perfil</span>
                        <span class="vx-scan-context__value">{{ $scan->tipo_label }}</span>
                    </div>
                    <div class="vx-scan-context__item">
                        <span class="vx-scan-context__label">Início</span>
                        <span class="vx-scan-context__value">{{ $displayStart ? \Carbon\Carbon::parse($displayStart)->format('d/m/Y H:i:s') : '—' }}</span>
                    </div>
                    <div class="vx-scan-context__item">
                        <span class="vx-scan-context__label">Fim</span>
                        <span class="vx-scan-context__value">{{ $scan->finalizado_em ? \Carbon\Carbon::parse($scan->finalizado_em)->format('d/m/Y H:i:s') : '—' }}</span>
                    </div>
                    <div class="vx-scan-context__item">
                        <span class="vx-scan-context__label">Status</span>
                        <span class="vx-scan-context__value">
                            <span class="vx-scan-context__status vx-scan-context__status--{{ $cls }}">{{ $statusLabel }}</span>
                        </span>
                    </div>
                    @if($scan->agendamento)
                        <div class="vx-scan-context__item vx-scan-context__item--wide">
                            <span class="vx-scan-context__label">Agendado</span>
                            <span class="vx-scan-context__value">
                                {{ $scan->agendamento->format('d/m/Y H:i:s') }}
                                @if($scan->iniciado_em && $scan->iniciado_em->lt($scan->agendamento))
                                    <span class="vx-scan-context__hint">executado antes do horário</span>
                                @endif
                            </span>
                        </div>
                    @endif
                </div>

                @if($status === 'em_progresso' && $isWebAuditScan && $progressMessage !== '')
                    <div class="vx-scan-context__phase-only" role="status">
                        <p class="vx-scan-context__phase">{{ $progressMessage }}</p>
                    </div>
                @elseif($status === 'em_progresso' && ! $isWebAuditScan)
                    <div class="vx-scan-context__phase-only" role="status">
                        <p class="vx-scan-context__phase">{{ $scanPhaseDescription }}</p>
                    </div>
                @elseif($status === 'falhou' && $lastErrorText)
                    <div class="vx-scan-context__alert" role="alert">{{ $lastErrorText }}</div>
                @endif
            </div>

            @if($scan->tipo_scan === 'owasp_owaspr' && count($motorResults) > 0)
                <div class="owasp-card mt-3 vx-coverage {{ $covClass('motor_breakdown') }}"
                     @if($showsCoverage) title="{{ $covTitle('motor_breakdown') }}" @endif>
                    <div class="owasp-card-header">Motores da varredura</div>
                    <div class="owasp-card-body">
                        <div class="row g-2">
                            @foreach($motorResults as $motorKey => $motor)
                                <div class="col-md-4">
                                    <div class="owasp-metric-item h-100">
                                        <span class="owasp-stat-label">{{ $motor['label'] }}</span>
                                        <span class="owasp-stat-val {{ $motor['ok'] ? 'text-success' : 'text-danger' }}">
                                            {{ $motor['ok'] ? 'Concluído' : 'Falhou ou pulado' }}
                                        </span>
                                        <span class="text-muted" style="font-size: 12px;">{{ $motor['count'] }} achados</span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif

            {{-- Timeline --}}
            <div class="owasp-card mt-3 vx-coverage {{ $covClass('timeline_scan') }}"
                 @if($showsCoverage) title="{{ $covTitle('timeline_scan') }}" @endif>
                <div class="owasp-card-header">Linha do Tempo da Atividade</div>
                <div class="owasp-card-body">
                    <div class="owasp-timeline">
                        <div class="owasp-timeline-item">
                            <div class="owasp-timeline-badge @if($displayStart) success @endif"></div>
                            <div class="owasp-timeline-content">
                                <div class="owasp-timeline-header">
                                    <span>Inicialização e Conexão com o Alvo</span>
                                    <span class="owasp-timeline-time">
                                        @if($displayStart)
                                            {{ \Carbon\Carbon::parse($displayStart)->format('H:i:s') }}
                                        @else
                                            Pendente
                                        @endif
                                    </span>
                                </div>
                                <div class="owasp-timeline-desc">
                                    @if($displayStart)
                                        Varredura iniciada e alvo registrado no motor.
                                    @else
                                        Aguardando início da varredura.
                                    @endif
                                </div>
                            </div>
                        </div>
                        <div class="owasp-timeline-item">
                            <div class="owasp-timeline-badge @if($status === 'em_progresso') running @elseif($status === 'concluido' || $status === 'falhou') success @endif"></div>
                            <div class="owasp-timeline-content">
                                <div class="owasp-timeline-header">
                                    <span>Varredura de Vulnerabilidades</span>
                                    <span class="owasp-timeline-time">
                                        @if($status === 'em_progresso') Executando varredura...
                                        @elseif($status === 'concluido') Concluído
                                        @elseif($status === 'falhou') Falhou
                                        @else Na fila
                                        @endif
                                    </span>
                                </div>
                                <div class="owasp-timeline-desc">
                                    @if($status === 'falhou' && $lastErrorText)
                                        {{ $lastErrorText }}
                                    @else
                                        {{ $scanPhaseDescription }}
                                    @endif
                                </div>
                            </div>
                        </div>
                        <div class="owasp-timeline-item">
                            <div class="owasp-timeline-badge @if($status === 'concluido') success @endif"></div>
                            <div class="owasp-timeline-content">
                                <div class="owasp-timeline-header">
                                    <span>Compilação de Achados</span>
                                    <span class="owasp-timeline-time">@if($status === 'concluido') Concluído @else Pendente @endif</span>
                                </div>
                                <div class="owasp-timeline-desc">{{ $compileDescription }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
