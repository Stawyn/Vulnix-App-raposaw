{{-- Documentação leiga: documentacao-leiga/laravel/telas/scan-detail.md --}}
<div>
    @section('title', 'Vulnix - Detalhes da Varredura')

    @php
        $status = $scanProgress['status'] ?? $scan->status;
        $targetUrl = $scan->target?->url ?? 'Alvo removido';
        $targetHref = $scan->target?->url;
        $cls = match($status) {
            'concluido' => 'completed',
            'em_progresso' => 'running',
            'falhou' => 'failed',
            'aguardando' => 'pending',
            'cancelado' => 'cancelled',
            'interrompido', 'interrompida' => 'cancelled',
            default => 'pending'
        };
        $statusLabel = \App\Models\Scan::STATUS_LABELS[$status] ?? $status;
        $percentValue = max(0, min(100, (float) ($scanProgress['percent'] ?? ($status === 'concluido' ? 100 : 0))));
        $totalVulns = array_sum($sevs);
        $vulnTabCount = isset($relevantVulnCount) ? (int) $relevantVulnCount : $totalVulns;
        $displayStart = $scan->iniciado_em ?: ($scan->finalizado_em ? $scan->created_at : null);
        $displayService = app(\App\Services\Scans\ScanDisplayService::class);
        $isNetworkScan = $displayService->isNetworkScan($scan);
        $isWebAuditScan = $displayService->isWebAuditScan($scan);
        $lastErrorText = $lastError ?: ($scanProgress['last_error'] ?? ($scan->configuracoes['last_error'] ?? ''));
        $structureTabLabel = $scan->tipo_scan === 'subdomain'
            ? 'Subdomínios'
            : ($isNetworkScan ? 'Serviços de Rede' : 'Estrutura do Site');
        $primaryMetricLabel = $isNetworkScan ? 'Serviços abertos' : 'Requisições enviadas';
        $primaryMetricValue = $isNetworkScan ? count($networkServices) : $reqCount;
        $progressMessage = (string) ($scanProgress['message'] ?? '');
        $reqRateDisplay = $displayService
            ->formatReqRateDisplay($effectiveReqRate, $reqCount, $reqRateIsDerived);
        $respTimeDisplay = $isNetworkScan
            ? ($respTime > 0 ? $respTime . ' ms' : 'Não medido')
            : ($respTime > 0 ? $respTime . ' ms' : 'Não reportado');
        $scanPhaseDescription = $displayService->scanPhaseDescription($scan);
        $profileIcon = $displayService->profileIcon($scan);
        $headerHero = $displayService->headerHero(
            $targetUrl,
            $status,
            $scanPhaseDescription,
            $scanDuration,
            $totalVulns,
            $progressMessage,
        );
        $targetHost = $headerHero['host'];
        $headerContext = $status === 'em_progresso' ? '' : $headerHero['context'];
        $showHeaderContext = $headerContext !== '' && in_array($status, ['aguardando', 'falhou', 'cancelado'], true);
        $compileDescription = $isNetworkScan
            ? 'Normalizando portas abertas e evidências de serviços em achados e cobertura.'
            : 'Normalizando resultados, gerando relatórios e registrando alertas no banco de dados.';
        if (!$lastErrorText && $status === 'falhou' && $progressMessage && $progressMessage !== 'Varredura falhou') {
            $lastErrorText = $progressMessage;
        }
        if (!$lastErrorText && $status === 'falhou' && $scan->resultado_bruto) {
            $lastErrorText = Str::limit(strip_tags((string) $scan->resultado_bruto), 500);
        }
        $lastErrorText = \App\Support\UserFacingSanitizer::sanitize($lastErrorText) ?? '';

        $threatText = 'Sem risco';
        $threatClass = 'clean';

        if ($totalVulns === 0 && $status !== 'concluido') {
            $threatText = 'Sem achados'; $threatClass = 'info';
        } elseif ($sevs['critical'] > 0) {
            $threatText = 'Crítico'; $threatClass = 'critical';
        } elseif ($sevs['high'] > 0) {
            $threatText = 'Alto'; $threatClass = 'high';
        } elseif ($sevs['medium'] > 0) {
            $threatText = 'Médio'; $threatClass = 'medium';
        } elseif ($sevs['low'] > 0) {
            $threatText = 'Baixo'; $threatClass = 'low';
        } elseif ($sevs['info'] > 0) {
            $threatText = 'Info'; $threatClass = 'info';
        }

        $threatTone = $displayService->threatTone($threatClass);
        $threatRingPct = $displayService->threatRingPercent($threatClass);
        $threatIcon = $displayService->threatIcon($threatClass);
        $threatTitleIcon = $displayService->threatTitleIcon($threatClass);
        $threatHeadline = $displayService->threatHeadline($threatClass, $threatText);
        $threatDescription = $displayService->threatDescription($threatClass, $totalVulns, $status);
        $threatOpenLabel = $displayService->threatOpenFindingsLabel($totalVulns, $status);
        $respTimeStripLabel = $isNetworkScan ? 'Latência de rede' : 'Tempo de resposta médio';
        $respTimeStrip = $respTime > 0 ? $respTime . ' ms' : '—';
        $respTimeStripHint = $isNetworkScan
            ? 'RTT médio dos probes TCP até o host (não é tempo de resposta HTTP).'
            : null;

        // Parse logs into structured records (best-effort)
        $structuredLogs = collect($logs)
            ->map(function ($line) {
            $iconClass = 'info';
            $lc = strtolower($line);
            if (str_contains($lc, 'erro') || str_contains($lc, 'fail') || str_contains($lc, 'error')) {
                $iconClass = 'error';
            } elseif (str_contains($lc, 'warn') || str_contains($lc, 'cancel')) {
                $iconClass = 'warn';
            } elseif (str_contains($lc, 'conclu') || str_contains($lc, 'finaliz') || str_contains($lc, 'success') || str_contains($lc, '100%')) {
                $iconClass = 'success';
            }

            $timestamp = '';
            $message = $line;
            if (preg_match('/^\[(\d{2}:\d{2}:\d{2})\]\s*(.*)$/', $line, $m)) {
                $timestamp = $m[1];
                $message = $m[2];
            }
            return [
                'icon' => $iconClass,
                'timestamp' => $timestamp,
                'message' => \App\Support\UserFacingSanitizer::sanitize($message) ?? $message,
            ];
        })
            ->unique(fn (array $log) => $log['message'])
            ->values();

        if ($lastErrorText && !$structuredLogs->contains(fn ($log) => $log['message'] === $lastErrorText)) {
            $structuredLogs->prepend([
                'icon' => 'error',
                'timestamp' => '',
                'message' => $lastErrorText,
            ]);
        }

        if ($scan->iniciado_em && !$structuredLogs->contains(fn ($log) => str_contains($log['message'], 'Varredura iniciada'))) {
            $structuredLogs->prepend([
                'icon' => 'info',
                'timestamp' => \Carbon\Carbon::parse($scan->iniciado_em)->format('H:i:s'),
                'message' => 'Varredura iniciada: ' . $scan->tipo_label,
            ]);
        }

        if ($scan->finalizado_em && !$structuredLogs->contains(fn ($log) => str_contains($log['message'], 'Varredura finalizada'))) {
            $structuredLogs->push([
                'icon' => $status === 'falhou' ? 'error' : ($status === 'cancelado' ? 'warn' : 'success'),
                'timestamp' => \Carbon\Carbon::parse($scan->finalizado_em)->format('H:i:s'),
                'message' => 'Varredura finalizada com status: ' . $statusLabel,
            ]);
        }

        $covClass = function (string $key) use ($showsCoverage, $dataCoverage, $displayService) {
            if (!$showsCoverage) {
                return '';
            }
            return $displayService->coverageCssClass($dataCoverage[$key] ?? 'missing');
        };
        $covTitle = function (string $key) use ($showsCoverage, $dataCoverage) {
            if (!$showsCoverage) {
                return '';
            }
            return match ($dataCoverage[$key] ?? 'missing') {
                'ok' => 'Dado real do scan disponível',
                'unsupported' => 'Este motor não reporta este dado',
                default => 'Dado esperado mas não preenchido',
            };
        };
        $tabCovClass = function (string $tab) use ($showsCoverage, $dataCoverage, $displayService) {
            if (!$showsCoverage) {
                return '';
            }
            return $displayService->coverageCssClass($displayService->tabCoverageStatus($dataCoverage, $tab));
        };
    @endphp

    @if(!in_array($status, ['concluido', 'falhou', 'cancelado'], true))
        <div wire:poll.2s="pollProgress"></div>
    @endif

    <div class="owasp-container">
        @include('livewire.partials.scan-detail.header')

        @include('livewire.partials.scan-detail.tabs-nav')

        @include('livewire.partials.scan-detail.tab-summary')

        @include('livewire.partials.scan-detail.tab-vulnerabilities')

        @include('livewire.partials.scan-detail.tab-structure')

        @include('livewire.partials.scan-detail.tab-statistics')

        @include('livewire.partials.scan-detail.tab-activity')
    </div>

    @include('livewire.partials.scan-detail.vuln-drawer')

    {{-- Embedded Styles --}}
    @include('livewire.partials.owasp-styles')

    @push('scripts')
    <script>
    (function () {
        let reqRateData = [];
        let reqRateLabels = [];
        let reqRateChart = null;
        let chartRefreshTimer = null;

        function normalizeReqRate(value) {
            const rate = Number.parseFloat(value);
            return Number.isFinite(rate) && rate > 0 ? rate : 0;
        }

        function currentReqRate() {
            const tracker = document.getElementById('reqRateTracker');
            return normalizeReqRate(tracker?.dataset?.rate ?? 0);
        }

        function isStatisticsChartVisible() {
            const canvas = document.getElementById('chartReqRate');
            if (!canvas) return false;

            const rect = canvas.getBoundingClientRect();
            return rect.width > 0 && rect.height > 0;
        }

        function scaleCeiling(values) {
            const maxRate = Math.max(1, ...values.map((value) => normalizeReqRate(value)));
            return Math.ceil(maxRate * 1.25);
        }

        function destroyReqRateChart() {
            if (!reqRateChart) return;
            reqRateChart.destroy();
            reqRateChart = null;
        }

        function initReqRateChart() {
            if (typeof window.Chart === 'undefined') return false;

            const canvas = document.getElementById('chartReqRate');
            if (!canvas || !isStatisticsChartVisible()) return false;

            if (reqRateChart && reqRateChart.canvas !== canvas) {
                destroyReqRateChart();
            }

            if (reqRateChart) {
                reqRateChart.resize();
                return true;
            }

            const initialRate = currentReqRate();
            reqRateLabels = Array.from({ length: 12 }, () => '');
            reqRateData = Array.from({ length: 12 }, () => initialRate);

            reqRateChart = new window.Chart(canvas, {
                type: 'line',
                data: {
                    labels: reqRateLabels,
                    datasets: [{
                        label: 'Velocidade',
                        data: reqRateData,
                        borderColor: '#7c3aed',
                        backgroundColor: 'rgba(124, 58, 237, 0.10)',
                        borderWidth: 2,
                        fill: true,
                        tension: 0.35,
                        pointRadius: 0,
                        pointHoverRadius: 4,
                        pointBackgroundColor: '#7c3aed'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: '#ffffff',
                            titleColor: '#111827',
                            bodyColor: '#374151',
                            borderColor: '#e5e7eb',
                            borderWidth: 1,
                            padding: 10,
                            displayColors: false,
                            callbacks: {
                                title: () => '',
                                label: (ctx) => `${ctx.parsed.y.toFixed(1)} req/s`
                            }
                        }
                    },
                    scales: {
                        x: {
                            grid: { display: false },
                            ticks: { display: false }
                        },
                        y: {
                            grid: { color: 'rgba(0, 0, 0, 0.06)', drawBorder: false },
                            ticks: { color: '#6b7280', font: { size: 11 } },
                            min: 0,
                            suggestedMax: scaleCeiling(reqRateData),
                            beginAtZero: true
                        }
                    }
                }
            });

            return true;
        }

        function pushReqRateSample(rate) {
            const normalized = normalizeReqRate(rate);
            if (!reqRateChart) return;

            reqRateData.push(normalized);
            if (reqRateData.length > 12) reqRateData.shift();

            reqRateChart.data.datasets[0].data = reqRateData;
            reqRateChart.options.scales.y.suggestedMax = scaleCeiling(reqRateData);
            reqRateChart.update('none');
        }

        window.vulnixRefreshReqRateChart = function () {
            const rate = currentReqRate();
            const tracker = document.getElementById('reqRateTracker');
            if (tracker) tracker.dataset.rate = rate;

            clearTimeout(chartRefreshTimer);
            chartRefreshTimer = setTimeout(() => {
                if (!document.getElementById('chartReqRate')) {
                    destroyReqRateChart();
                    return;
                }

                if (!initReqRateChart()) return;
                pushReqRateSample(rate);
            }, 50);
        };

        function waitForChartJs(callback, attempts = 0) {
            if (typeof window.Chart !== 'undefined') {
                callback();
                return;
            }

            if (attempts >= 60) return;

            window.setTimeout(() => waitForChartJs(callback, attempts + 1), 100);
        }

        function bindChartLifecycle() {
            waitForChartJs(() => window.vulnixRefreshReqRateChart());

            document.addEventListener('livewire:navigated', () => {
                destroyReqRateChart();
                waitForChartJs(() => window.vulnixRefreshReqRateChart());
            });

            document.addEventListener('livewire:updated', () => {
                if (!document.getElementById('chartReqRate')) {
                    destroyReqRateChart();
                    return;
                }

                waitForChartJs(() => window.vulnixRefreshReqRateChart());
            });

            document.addEventListener('livewire:init', () => {
                Livewire.on('vulnix-scan-statistics-tab', () => {
                    waitForChartJs(() => window.vulnixRefreshReqRateChart());
                });
            });
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', bindChartLifecycle, { once: true });
        } else {
            bindChartLifecycle();
        }

        if (!window.__vulnixDrawerA11yBound) {
            window.__vulnixDrawerA11yBound = true;
            document.addEventListener('keydown', function (event) {
                const drawer = document.querySelector('.owasp-vuln-drawer.is-open');
                if (!drawer) return;

                if (event.key === 'Escape') {
                    event.preventDefault();
                    drawer.querySelector('.owasp-vuln-drawer-close')?.click();
                    return;
                }

                if (event.key === 'ArrowUp' || event.key === 'ArrowDown') {
                    const navButtons = drawer.querySelectorAll('.nav-arrows button');
                    const targetButton = event.key === 'ArrowUp' ? navButtons[0] : navButtons[1];
                    if (targetButton && !targetButton.disabled) {
                        event.preventDefault();
                        targetButton.click();
                    }
                    return;
                }

                if (event.key !== 'Tab') return;

                const focusables = Array.from(drawer.querySelectorAll(
                    'a[href], button:not([disabled]), textarea, input, select, [tabindex]:not([tabindex="-1"])'
                )).filter((el) => el.offsetParent !== null);

                if (!focusables.length) return;

                const first = focusables[0];
                const last = focusables[focusables.length - 1];

                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus();
                }
            });

            document.addEventListener('livewire:updated', function () {
                const drawer = document.querySelector('.owasp-vuln-drawer.is-open');
                if (!drawer || drawer.contains(document.activeElement)) return;
                drawer.querySelector('.owasp-vuln-drawer-close')?.focus();
            });

            document.addEventListener('livewire:init', () => {
                Livewire.on('vulnix-vuln-navigated', ({ id }) => {
                    if (!id) return;
                    const row = document.querySelector(`.vx-vuln-row[data-vuln-id="${id}"]`);
                    row?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                });
            });
        }
    })();
    </script>
    @endpush
</div>
