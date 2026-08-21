        <section class="vx-scan-detail-hero" aria-label="Resumo da varredura">
            <nav class="vx-scan-detail-hero__crumb" aria-label="Navegação da varredura">
                <a href="{{ route('scans.index') }}" wire:navigate.hover>Varreduras</a>
                <span class="vx-scan-detail-hero__crumb-sep" aria-hidden="true">›</span>
                <span class="vx-scan-detail-hero__crumb-target" title="{{ $targetUrl }}">{{ Str::limit($targetHost, 48) }}</span>
            </nav>

            <div class="vx-scan-detail-hero__main">
                <h1 class="vx-scan-detail-hero__title" title="{{ $targetUrl }}">{{ $targetHost }}</h1>
                <div class="vx-scan-detail-hero__actions">
                    <div class="vx-scan-detail-hero__report-group">
                        @if($status === 'em_progresso')
                            <button type="button"
                                    wire:click="cancelScan"
                                    class="ax-btn ax-btn-red"
                                    wire:loading.attr="disabled"
                                    wire:target="cancelScan"
                                    aria-label="Parar varredura">
                                <i class="bi bi-stop-fill" aria-hidden="true"></i>
                                Parar varredura
                            </button>
                        @elseif(in_array($status, ['aguardando', 'falhou', 'cancelado']))
                            <button type="button"
                                    wire:click="runScan"
                                    class="ax-btn ax-btn-green"
                                    wire:loading.attr="disabled"
                                    wire:target="runScan"
                                    aria-label="Iniciar varredura">
                                <i class="bi bi-play-fill" aria-hidden="true"></i>
                                Iniciar varredura
                            </button>
                        @endif
                        <a href="{{ route('reports.scan', $scan) }}"
                           wire:navigate
                           class="ax-btn ax-btn-purple"
                           aria-label="Escolher relatório desta varredura">
                            <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                            Relatórios
                        </a>
                    </div>
                </div>
            </div>

            <div class="vx-scan-detail-hero__meta" aria-label="Identificação da varredura">
                <span class="vx-scan-detail-hero__meta-item">
                    <i class="bi {{ $profileIcon }}" aria-hidden="true"></i>
                    <span>{{ $scan->tipo_label }}</span>
                </span>
                <span class="vx-scan-detail-hero__meta-sep" aria-hidden="true">·</span>
                <span class="vx-scan-detail-hero__meta-item vx-scan-detail-hero__meta-id" title="Identificador da varredura">
                    <span class="mono">#{{ $scan->id }}</span>
                </span>
            </div>

            @if($showHeaderContext)
                <div class="vx-scan-detail-hero__context">
                    <p class="vx-scan-detail-hero__subtitle">{{ $headerContext }}</p>
                </div>
            @endif
        </section>

        @if($status === 'falhou' && $lastErrorText)
            <div class="owasp-alert owasp-alert-error">
                <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
                <span>{{ $lastErrorText }}</span>
            </div>
        @endif
