{{-- Documentação leiga: documentacao-leiga/laravel/telas/dashboard.md --}}
<div class="vx-dashboard">
@section('title', 'Vulnix — Painel')

{{-- ═══════════════════════════════════════════════════════════
     EMPTY STATE — primeira vez que o usuário abre o app
     ════════════════════════════════════════════════════════ --}}
@if($totalTargets === 0 && $totalScans === 0)

    <div class="vx-onboard" role="main" aria-label="Guia de início rápido">
        <span class="vx-onboard-badge">
            <i class="bi bi-compass" aria-hidden="true"></i>
            Primeiros passos
        </span>

        <h1 class="vx-onboard-title">Configure sua primeira análise</h1>
        <p class="vx-onboard-sub">
            Cadastre o que será analisado, descubra ativos relacionados se necessário
            e crie uma varredura.
        </p>

        <div class="vx-onboard-steps">
            <div class="vx-onboard-step">
                <div class="vx-onboard-step-num" aria-hidden="true">1</div>
                <div class="vx-onboard-step-title">Cadastre um alvo</div>
                <p class="vx-onboard-step-desc">
                    Informe o endereço do site, API ou servidor que será analisado.
                </p>
                <a wire:navigate href="{{ route('targets.create') }}" class="vx-onboard-action is-primary">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i>
                    Cadastrar alvo
                </a>
            </div>

            <div class="vx-onboard-step">
                <div class="vx-onboard-step-num" aria-hidden="true">2</div>
                <div class="vx-onboard-step-title">
                    Descubra ativos
                    <span class="vx-onboard-optional">Opcional</span>
                </div>
                <p class="vx-onboard-step-desc">
                    Localize subdomínios e hosts relacionados antes da varredura.
                </p>
                <a wire:navigate href="{{ route('discovery') }}" class="vx-onboard-action">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    Abrir Descoberta
                </a>
            </div>

            <div class="vx-onboard-step">
                <div class="vx-onboard-step-num" aria-hidden="true">3</div>
                <div class="vx-onboard-step-title">Crie uma varredura</div>
                <p class="vx-onboard-step-desc">
                    Selecione o alvo e o perfil de análise que deseja executar.
                </p>
                <a wire:navigate href="{{ route('scans.create') }}" class="vx-onboard-action is-primary">
                    <i class="bi bi-play-fill" aria-hidden="true"></i>
                    Criar varredura
                </a>
            </div>
        </div>
    </div>

@else

{{-- ═══════════════════════════════════════════════════════════
     COMMAND BAR — resumo compacto com ações principais
     ════════════════════════════════════════════════════════ --}}
<section class="vx-dashboard-commandbar" aria-label="Resumo do painel">
    <div class="vx-dashboard-command-main">
        <h1 class="vx-dashboard-title">Painel</h1>
        <p class="vx-dashboard-subtitle">
            {{ $totalTargets }} {{ $totalTargets === 1 ? 'alvo' : 'alvos' }} &middot;
            {{ $totalScans }} {{ $totalScans === 1 ? 'varredura' : 'varreduras' }} &middot;
            {{ number_format($totalVulns, 0, ',', '.') }} {{ $totalVulns === 1 ? 'vulnerabilidade' : 'vulnerabilidades' }}
        </p>
    </div>

    <div class="vx-dashboard-command-side">
        <div class="vx-dashboard-actions">
            <a wire:navigate href="{{ route('targets.create') }}" class="ax-btn ax-btn-purple">
                <i class="bi bi-plus-lg" aria-hidden="true"></i>
                Adicionar alvo
            </a>
        </div>
    </div>
</section>

{{-- ═══════════════════════════════════════════════════════════
     STAT CARDS — indicadores rápidos
     ════════════════════════════════════════════════════════ --}}
<section class="ax-dashboard-grid" aria-label="Indicadores principais">
    <div class="ax-stat-card">
        <span class="ax-stat-icon"><i class="bi bi-bullseye" aria-hidden="true"></i></span>
        <div class="ax-stat-value">{{ number_format($totalTargets, 0, ',', '.') }}</div>
        <div class="ax-stat-label">Alvos monitorados</div>
    </div>
    <div class="ax-stat-card">
        <span class="ax-stat-icon"><i class="bi bi-broadcast" aria-hidden="true"></i></span>
        <div class="ax-stat-value">{{ number_format($totalScans, 0, ',', '.') }}</div>
        <div class="ax-stat-label">Varreduras realizadas</div>
    </div>
    <div class="ax-stat-card">
        <span class="ax-stat-icon" style="background: var(--vx-accent-soft); color: var(--status-running);">
            <i class="bi bi-play-circle" aria-hidden="true"></i>
        </span>
        <div class="ax-stat-value" style="color: {{ $scansAtivos > 0 ? 'var(--status-running)' : 'var(--vx-text)' }}">
            {{ number_format($scansAtivos, 0, ',', '.') }}
        </div>
        <div class="ax-stat-label">Em andamento agora</div>
    </div>
    <div class="ax-stat-card">
        <span class="ax-stat-icon" style="background: var(--sev-critical-soft); color: var(--sev-critical);">
            <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>
        </span>
        <div class="ax-stat-value" style="{{ (($severidades['critical'] ?? 0) + ($severidades['high'] ?? 0)) > 0 ? 'color: var(--sev-critical)' : '' }}">
            {{ number_format(($severidades['critical'] ?? 0) + ($severidades['high'] ?? 0), 0, ',', '.') }}
        </div>
        <div class="ax-stat-label">Críticos + altos</div>
    </div>
</section>

{{-- ═══════════════════════════════════════════════════════════
     GRADE PRINCIPAL — risco + alvos com atenção
     ════════════════════════════════════════════════════════ --}}
<section class="vx-dashboard-main-grid">

    {{-- Painel de risco --}}
    <div class="vx-panel vx-priority-panel" style="overflow: visible; z-index: 10;">
        <div class="vx-panel-header">
            <div>
                <h2 class="vx-panel-title">
                    Nível de risco atual
                    <span class="vx-hint" tabindex="0" aria-label="Como o score de risco é calculado?" aria-describedby="hint-risk-score" style="margin-left: 6px;">
                        ?<span class="vx-hint-bubble vx-hint-bubble-bottom" role="tooltip" id="hint-risk-score" style="width: 310px; font-weight: 400; font-size: 0.85rem; text-transform: none; letter-spacing: normal;">
                            <strong>A nota vai de 0 a 10</strong> e reflete o perigo do seu ambiente (média de todos os achados).<br><br>
                            • Falhas <strong>Críticas</strong> e <strong>Altas</strong> puxam a nota para perto de 10.<br>
                            • Avisos <strong>Informativos</strong> têm peso quase zero.<br><br>
                            Uma nota <strong>Baixa</strong> significa que o sistema encontrou apenas alertas preventivos e nenhum perigo imediato.
                        </span>
                    </span>
                </h2>
                <p class="vx-panel-subtitle">Calculado com base nos achados registrados no banco ativo.</p>
            </div>
        </div>
        <div class="vx-panel-body vx-risk-panel-new">

            {{-- Layout: gauge circular (esquerda) + conteúdo (direita) --}}
            @php
                $riskLevelText = match($riskTone) {
                    'is-low'      => 'Baixo',
                    'is-medium'   => 'Médio',
                    'is-high'     => 'Alto',
                    'is-critical' => 'Crítico',
                    default       => 'N/A',
                };
                // SVG gauge — círculo com r=52, circunferência = 2π×52 ≈ 326.7
                $gaugeR    = 52;
                $gaugeCirc = round(2 * M_PI * $gaugeR, 2); // 326.73
                $gaugeDash = round($riskPercent / 100 * $gaugeCirc, 2);
                // Cor do arco pelo tone
                $gaugeColor = match($riskTone) {
                    'is-low'      => 'var(--sev-low)',
                    'is-medium'   => 'var(--sev-medium)',
                    'is-high'     => 'var(--sev-high)',
                    'is-critical' => 'var(--sev-critical)',
                    default       => 'var(--vx-border-strong)',
                };
            @endphp

            <div class="vx-risk-top-layout">

                {{-- Gauge SVG circular --}}
                <div id="vx-risk-gauge" class="vx-risk-gauge-wrap" aria-label="Score de risco: {{ number_format($riskScore, 1) }} / 10" role="img">
                    <svg class="vx-risk-gauge-svg" viewBox="0 0 120 120" fill="none" xmlns="http://www.w3.org/2000/svg">
                        {{-- Trilho (track) --}}
                        <circle
                            cx="60" cy="60" r="{{ $gaugeR }}"
                            stroke="var(--vx-bg-darker)"
                            stroke-width="9"
                            fill="none"
                            stroke-linecap="round"
                        />
                        {{-- Arco preenchido — rotacionado -90° para começar no topo --}}
                        <circle
                            class="vx-risk-gauge-arc"
                            cx="60" cy="60" r="{{ $gaugeR }}"
                            stroke="{{ $gaugeColor }}"
                            stroke-width="9"
                            fill="none"
                            stroke-linecap="round"
                            stroke-dasharray="{{ $gaugeDash }} {{ $gaugeCirc }}"
                            stroke-dashoffset="0"
                            transform="rotate(-90 60 60)"
                            style="--gauge-full: {{ $gaugeCirc }}; --gauge-fill: {{ $gaugeDash }};"
                        />
                    </svg>
                    {{-- Conteúdo central do gauge --}}
                    <div class="vx-risk-gauge-inner">
                        <span class="vx-risk-gauge-score {{ $riskTone }}">{{ number_format($riskScore, 1) }}</span>
                        <span class="vx-risk-gauge-label">/ 10</span>
                        <span class="vx-risk-gauge-cvss">CVSS</span>
                    </div>
                </div>

                {{-- Coluna direita: nível + barra + descrição --}}
                <div class="vx-risk-info-col">
                    <div class="vx-risk-info-header">
                        <span class="vx-risk-level-badge {{ $riskTone }}">
                            {{ $riskLevelText }}
                        </span>
                        <span class="vx-risk-standard-badge" title="Common Vulnerability Scoring System v3.1">CVSSv3.1</span>
                    </div>

                    {{-- Barra linear com marcas CVSS --}}
                    <div class="vx-risk-bar-wrap">
                        <div class="vx-risk-bar-track"
                             role="progressbar"
                             aria-label="Score CVSS de risco"
                             aria-valuemin="0"
                             aria-valuemax="10"
                             aria-valuenow="{{ $riskScore }}"
                             aria-valuetext="{{ $riskLevelText }} — CVSS {{ number_format($riskScore, 1) }}">
                            <div class="vx-risk-bar-fill {{ $riskTone }}"
                                 style="--bar-pct: {{ $riskPercent }}%;"></div>
                        </div>
                        {{-- Marcadores CVSS v3.1 --}}
                        <div class="vx-risk-bar-ticks" aria-hidden="true">
                            <span class="vx-risk-bar-tick">0</span>
                            <span class="vx-risk-bar-tick" style="position:absolute; left:40%;">4</span>
                            <span class="vx-risk-bar-tick" style="position:absolute; left:70%;">7</span>
                            <span class="vx-risk-bar-tick" style="position:absolute; left:90%;">9</span>
                            <span class="vx-risk-bar-tick">10</span>
                        </div>
                        {{-- Threshold zones CVSS --}}
                        <div class="vx-risk-bar-zones" aria-hidden="true">
                            <span class="vx-risk-zone-label" style="left:0%;">Baixo</span>
                            <span class="vx-risk-zone-label" style="left:40%;">Médio</span>
                            <span class="vx-risk-zone-label" style="left:70%;">Alto</span>
                            <span class="vx-risk-zone-label" style="left:90%;">Crítico</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Linhas de severidade --}}
            @php
                $actionMaxSev  = max($severidades['critical'] ?? 0, $severidades['high'] ?? 0, $severidades['medium'] ?? 0, 1);
                $monitorMaxSev = max($severidades['low'] ?? 0, $severidades['info'] ?? 0, 1);
            @endphp
            <div class="vx-sev-rows">
                <div class="vx-sev-group-label">
                    <i class="bi bi-lightning-charge-fill" aria-hidden="true"></i>
                    Precisa de ação
                </div>
                @foreach([
                    ['critical', 'Críticos',   'var(--sev-critical)', $actionMaxSev],
                    ['high',     'Altos',       'var(--sev-high)',     $actionMaxSev],
                    ['medium',   'Médios',      'var(--sev-medium)',   $actionMaxSev],
                ] as [$key, $label, $color, $max])
                    @php $count = $severidades[$key] ?? 0; @endphp
                    <div class="vx-sev-row">
                        <span class="vx-sev-row-label">
                            <span class="vx-sev-row-dot" style="background: {{ $color }};"></span>
                            {{ $label }}
                        </span>
                        <div class="vx-sev-row-bar-track">
                            <div class="vx-sev-row-bar-fill"
                                 style="width: {{ min(100, round($count / $max * 100)) }}%; background: {{ $color }};"></div>
                        </div>
                        <span class="vx-sev-row-count">{{ $count }}</span>
                    </div>
                @endforeach
                <div class="vx-sev-group-label">
                    <i class="bi bi-eye-fill" aria-hidden="true"></i>
                    Monitoramento
                </div>
                @foreach([
                    ['low',  'Baixos',       'var(--sev-low)',  $monitorMaxSev],
                    ['info', 'Informativos', 'var(--sev-info)', $monitorMaxSev],
                ] as [$key, $label, $color, $max])
                    @php $count = $severidades[$key] ?? 0; @endphp
                    <div class="vx-sev-row">
                        <span class="vx-sev-row-label">
                            <span class="vx-sev-row-dot" style="background: {{ $color }};"></span>
                            {{ $label }}
                        </span>
                        <div class="vx-sev-row-bar-track">
                            <div class="vx-sev-row-bar-fill"
                                 style="width: {{ min(100, round($count / $max * 100)) }}%; background: {{ $color }};"></div>
                        </div>
                        <span class="vx-sev-row-count">{{ $count }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Alvos prioritários --}}
    <div id="vx-priority-targets" class="vx-panel vx-priority-targets-panel">
        <div class="vx-panel-header">
            <div>
                <h2 class="vx-panel-title">
                    Alvos prioritários
                    <span class="vx-hint" tabindex="0" aria-label="Como os alvos prioritários são ordenados?" aria-describedby="hint-priority-targets">
                        ?<span class="vx-hint-bubble vx-hint-bubble-bottom" role="tooltip" id="hint-priority-targets" style="width: 300px;">
                            Exibe os alvos com <strong>maior risco acumulado</strong>.<br><br>
                            A prioridade considera a quantidade e a severidade dos achados: vulnerabilidades <strong>Críticas</strong> e <strong>Altas</strong> aparecem primeiro.
                        </span>
                    </span>
                </h2>
                <p class="vx-panel-subtitle">Ordenados pelo nível de risco acumulado.</p>
            </div>
            <a wire:navigate href="{{ route('targets.index') }}" style="font-size: 12px; font-weight: 700; color: var(--vx-primary); display: inline-flex; align-items: center; gap: 4px; text-transform: uppercase; letter-spacing: 0.03em;">
                Ver todos <i class="bi bi-arrow-right" aria-hidden="true" style="font-size: 11px;"></i>
            </a>
        </div>
        <div class="vx-panel-body vx-priority-body">
            @if($topTargets->isEmpty())
                <div class="ax-empty">
                    <i class="bi bi-check2-circle" aria-hidden="true"></i>
                    Nenhum alvo com vulnerabilidade registrada.
                </div>
            @else
                <div class="vx-target-list">
                    @foreach($topTargets as $row)
                        @php
                            $c = (int)($row->critical ?? 0);
                            $h = (int)($row->high ?? 0);
                            $m = (int)($row->medium ?? 0);
                            $l = (int)($row->low ?? 0);
                            $tone = $c > 0 ? 'is-critical' : ($h > 0 ? 'is-high' : ($m > 0 ? 'is-medium' : 'is-low'));
                            $borderTone = $c > 0 ? 'critical' : ($h > 0 ? 'high' : ($m > 0 ? 'medium' : 'low'));
                        @endphp
                        <div class="vx-target-row {{ $tone }}" style="border-left: 4px solid var(--sev-{{ $borderTone }}); border-top-left-radius: 0; border-bottom-left-radius: 0; padding-left: 12px; margin-bottom: 8px;">
                            <div class="vx-priority-target-main">
                                <a wire:navigate href="{{ route('targets.index') }}" class="vx-target-title">
                                    {{ $row->target->url ?? 'Alvo removido' }}
                                </a>
                            </div>
                            <div class="vx-priority-target-severities">
                                <x-severity-indicators class="vx-priority-severity-indicators" :critical="$c" :high="$h" :medium="$m" :low="$l" />
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</section>

{{-- ═══════════════════════════════════════════════════════════
     GRADE INFERIOR — histórico + em execução
     ════════════════════════════════════════════════════════ --}}
<section class="vx-dashboard-lower-grid">

    {{-- Varreduras recentes (timeline) --}}
    <div id="vx-recent-scans" class="vx-panel vx-table-card vx-recent-scans-panel">
        <div class="vx-panel-header">
            <div>
                <h2 class="vx-panel-title">
                    Varreduras recentes
                    <span class="vx-hint" tabindex="0" aria-label="O que aparece nas varreduras recentes?" aria-describedby="hint-recent-scans">
                        ?<span class="vx-hint-bubble vx-hint-bubble-bottom" role="tooltip" id="hint-recent-scans">
                            Mostra uma prévia das últimas varreduras, com alvo, perfil, achados, status e duração. Use <strong>Ver todas</strong> para abrir o histórico completo.
                        </span>
                    </span>
                </h2>
                <p class="vx-panel-subtitle">Histórico das últimas análises</p>
            </div>
            <a wire:navigate href="{{ route('scans.index') }}" style="font-size: 12px; font-weight: 700; color: var(--vx-primary); display: inline-flex; align-items: center; gap: 4px; text-transform: uppercase; letter-spacing: 0.03em;">
                Ver todas <i class="bi bi-arrow-right" aria-hidden="true" style="font-size: 11px;"></i>
            </a>
        </div>
        <div class="vx-panel-body vx-panel-body-flush" style="padding: 0;">
            @if($scansRecentes->isEmpty())
                <div class="ax-empty">
                    <i class="bi bi-broadcast" aria-hidden="true"></i>
                    Nenhuma varredura realizada ainda.
                </div>
            @else
                @php
                    $recentScansCount = $scansRecentes->count();
                @endphp

                {{-- Vista ampla: tabela completa quando o painel tem largura confortável --}}
                <div class="vx-recent-scans-wide ax-table-wrap vx-scale-guard vx-recent-scans-scroll" tabindex="0" aria-label="Histórico das últimas varreduras">
                    <table class="ax-table vx-recent-scans-table">
                        <thead>
                            <tr>
                                <th class="vx-col-target">Alvo</th>
                                <th class="vx-col-profile">Perfil</th>
                                <th class="vx-col-findings">Achados</th>
                                <th class="vx-col-status">Status</th>
                                <th class="vx-col-duration">Duração</th>
                            </tr>
                        </thead>
                        <tbody>
                             @foreach($scansRecentes as $scan)
                                @php
                                    $duration = $scan->duracao;
                                    $urlHost = parse_url($scan->target->url ?? '', PHP_URL_HOST) ?: ($scan->target->url ?? 'Alvo removido');
                                    $vulnsGrouped = $scan->vulnerabilidades->groupBy('severidade')->map->count();
                                    $cCount = $vulnsGrouped->get('critical', 0);
                                    $hCount = $vulnsGrouped->get('high', 0);
                                    $mCount = $vulnsGrouped->get('medium', 0);
                                    $lCount = $vulnsGrouped->get('low', 0);
                                    $iCount = $vulnsGrouped->get('info', 0);
                                @endphp
                                <tr style="cursor: pointer;" onclick="window.Livewire?.navigate ? window.Livewire.navigate('{{ route('scans.show', $scan) }}') : window.location.href='{{ route('scans.show', $scan) }}'">
                                    <td>
                                        <div class="vx-recent-target">
                                            {{ $urlHost }}
                                        </div>
                                    </td>
                                    <td>
                                        <span class="vx-recent-profile">{{ $scan->tipo_label }}</span>
                                    </td>
                                    <td>
                                        @if($scan->status === 'em_progresso')
                                            <span style="color: var(--vx-text-muted); font-size: 13px;">—</span>
                                        @else
                                            <x-severity-indicators class="vx-table-sevs" :critical="$cCount" :high="$hCount" :medium="$mCount" :low="$lCount" :info="$iCount" />
                                        @endif
                                    </td>
                                    <td>
                                        <x-status-badge :status="$scan->status" :error="$scan->getLastError()" />
                                    </td>
                                    <td style="font-size: 13px; color: var(--vx-text-dim);">
                                        {{ $duration ?? '—' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Vista compacta: lista legível quando o painel fica estreito --}}
                <div class="vx-recent-scans-compact vx-scale-guard" tabindex="0" aria-label="Histórico das últimas varreduras">
                    <div class="vx-recent-scans-list">
                        @foreach($scansRecentes as $scan)
                            @php
                                $duration = $scan->duracao;
                                $urlHost = parse_url($scan->target->url ?? '', PHP_URL_HOST) ?: ($scan->target->url ?? 'Alvo removido');
                                $vulnsGrouped = $scan->vulnerabilidades->groupBy('severidade')->map->count();
                                $cCount = $vulnsGrouped->get('critical', 0);
                                $hCount = $vulnsGrouped->get('high', 0);
                                $mCount = $vulnsGrouped->get('medium', 0);
                                $lCount = $vulnsGrouped->get('low', 0);
                                $iCount = $vulnsGrouped->get('info', 0);
                            @endphp
                            <a wire:navigate href="{{ route('scans.show', $scan) }}" class="vx-recent-scan-row">
                                <div class="vx-recent-scan-main">
                                    <span class="vx-recent-scan-target">{{ $urlHost }}</span>
                                    <span class="vx-recent-scan-meta">
                                        <span>{{ $scan->tipo_label }}</span>
                                        <span aria-hidden="true">·</span>
                                        <span>{{ $duration ?? '—' }}</span>
                                    </span>
                                </div>
                                <div class="vx-recent-scan-aside">
                                    @if($scan->status !== 'em_progresso')
                                        <x-severity-indicators class="vx-recent-scan-sevs" :critical="$cCount" :high="$hCount" :medium="$mCount" :low="$lCount" :info="$iCount" />
                                    @endif
                                    <x-status-badge :status="$scan->status" :error="$scan->getLastError()" />
                                </div>
                            </a>
                        @endforeach
                    </div>
                </div>
                <div class="vx-scale-footer">
                    <span>
                        Mostrando {{ $recentScansCount }} {{ $recentScansCount === 1 ? 'varredura recente' : 'varreduras recentes' }}
                        @if($totalScans > $recentScansCount)
                            de {{ number_format($totalScans, 0, ',', '.') }} no histórico
                        @endif
                    </span>
                    <span>Use “Ver todas” para filtrar e navegar sem inflar o painel.</span>
                </div>
            @endif
        </div>
    </div>

    {{-- Varreduras em execução agora --}}
    <div class="vx-panel">
        <div class="vx-panel-header">
            <div>
                <h2 class="vx-panel-title">
                    Analisando agora
                    <span class="vx-hint" tabindex="0" aria-label="O que aparece em analisando agora?" aria-describedby="hint-active-scans">
                        ?<span class="vx-hint-bubble vx-hint-bubble-bottom" role="tooltip" id="hint-active-scans">
                            Mostra somente as varreduras que ainda estão em execução, incluindo o alvo, o perfil utilizado e quando a análise foi iniciada.
                        </span>
                    </span>
                </h2>
                <p class="vx-panel-subtitle">Varreduras em execução neste momento.</p>
            </div>
        </div>
        <div class="vx-panel-body">
            @if($activeScans->isEmpty())
                <div class="ax-empty">
                    <i class="bi bi-hourglass-split" aria-hidden="true"></i>
                    Nenhuma varredura em execução agora.
                </div>
            @else
                <div class="vx-live-list">
                    @foreach($activeScans as $scan)
                        @php $start = $scan->iniciado_em ?: $scan->created_at; @endphp
                        <div class="vx-live-row">
                            <div style="min-width: 0;">
                                <a wire:navigate href="{{ route('scans.show', $scan) }}" class="vx-live-title">
                                    {{ $scan->target->url ?? '—' }}
                                </a>
                                <div class="vx-live-meta">
                                    <span>{{ $scan->tipo_label }}</span>
                                    <span>·</span>
                                    <span>iniciada {{ $start ? $start->diffForHumans() : '—' }}</span>
                                </div>
                            </div>
                            <x-status-badge :status="$scan->status" />
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</section>

@endif {{-- fim do @else --}}

</div>
