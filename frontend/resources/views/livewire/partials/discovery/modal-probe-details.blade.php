    {{-- PROBE DETAILS MODAL --}}
    @if($showProbeDetailsModal && $probeDetailsAsset)
    @php
        $meta = \App\Support\JsonField::object($probeDetailsAsset->metadata);
        $host = $probeDetailsAsset->subdomain ?: $probeDetailsAsset->domain;
        $svc = strtolower($probeDetailsAsset->service ?? '');
        $proto = in_array($svc, ['https','https-alt','ssl','ssl/http','ssl/https']) ? 'https' : 'http';
        $isStd = ($proto==='http' && $probeDetailsAsset->port==80) || ($proto==='https' && $probeDetailsAsset->port==443);
        $url = $isStd ? "{$proto}://{$host}/" : "{$proto}://{$host}:{$probeDetailsAsset->port}/";
        $statusVal = (int) ($meta->http_status ?? 0);
        $badgeColor = ($statusVal >= 200 && $statusVal < 400) ? 'var(--status-completed-text)' : 'var(--sev-medium-text)';
        $hasScreenshot = !empty($meta->screenshot_b64);
        $hasScreenshotError = !empty($meta->screenshot_error);
        $hasProbePreview = $hasScreenshot || $hasScreenshotError;
        $probeTarget = 'probeAsset(' . $probeDetailsAsset->id . ')';
    @endphp
    <div class="disc-modal-overlay" wire:click.self="closeProbeDetails">
        <div class="disc-modal disc-modal-lg disc-probe-modal" role="dialog" aria-modal="true" aria-labelledby="probe-details-title" tabindex="-1" wire:click.stop>
            <div class="disc-modal-header">
                <div class="disc-probe-modal-heading">
                    <h3 id="probe-details-title"><i class="bi bi-browser-chrome disc-probe-modal-icon"></i> Snapshot</h3>
                </div>
                <button wire:click="closeProbeDetails" class="disc-modal-close" aria-label="Fechar detalhes"><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="disc-modal-body disc-probe-modal-body">
                <div class="mock-browser-window">
                    <div class="mock-browser-header">
                        <div class="mock-browser-dots">
                            <span class="dot red"></span>
                            <span class="dot yellow"></span>
                            <span class="dot green"></span>
                        </div>
                        <div class="mock-browser-address-bar">
                            <i class="bi bi-lock-fill mock-browser-lock-icon"></i>
                            <span class="address-text">{{ $url }}</span>
                        </div>
                        <div class="mock-browser-status">
                            <span wire:loading.remove
                                  wire:target="{{ $probeTarget }}"
                                  class="mock-browser-status-code"
                                  style="color: {{ $badgeColor }};">
                                HTTP {{ $meta->http_status ?? '—' }}@if(!empty($meta->http_response_time))<span class="mock-browser-status-latency" aria-hidden="true"> · </span><span class="mock-browser-status-latency">{{ $meta->http_response_time }}ms</span>@endif
                            </span>
                            <span wire:loading
                                  wire:target="{{ $probeTarget }}"
                                  class="mock-browser-status-code is-pending"
                                  aria-hidden="true">…</span>
                        </div>
                    </div>
                    <div class="mock-browser-content{{ $hasProbePreview ? '' : ' mock-browser-content--probe-empty' }}">
                        @if($hasScreenshot)
                            <div class="mock-browser-screenshot-wrap">
                                <img src="data:image/png;base64,{{ $meta->screenshot_b64 }}"
                                     alt="Screenshot de {{ $url }}"
                                     class="mock-browser-screenshot"
                                     loading="lazy">
                            </div>
                        @elseif($hasScreenshotError)
                            <div class="disc-probe-fallback" role="status">
                                <i class="bi bi-camera-video-off disc-probe-fallback-icon" aria-hidden="true"></i>
                                <p class="disc-probe-fallback-text">{{ $meta->screenshot_error }}</p>
                            </div>
                        @else
                            <div class="disc-probe-summary">
                                @if($statusVal >= 200 && $statusVal < 400)
                                    <h4 class="disc-probe-summary-title">{{ $meta->http_title ?? 'Sem título' }}</h4>
                                    <p class="disc-probe-summary-meta">
                                        Conexão bem-sucedida · {{ $meta->http_response_time ?? 0 }}ms
                                    </p>
                                @else
                                    <h4 class="disc-probe-summary-title">{{ $meta->http_title ?? 'Erro / página não encontrada' }}</h4>
                                    <p class="disc-probe-summary-meta">
                                        Status {{ $meta->http_status ?? '—' }} · {{ $meta->http_server ?? 'Servidor desconhecido' }}
                                    </p>
                                @endif
                            </div>
                        @endif
                        <div wire:loading.flex
                             wire:target="{{ $probeTarget }}"
                             class="disc-probe-loading-overlay"
                             role="status"
                             aria-live="polite"
                             aria-busy="true"
                             aria-label="Capturando snapshot">
                            <div class="disc-probe-loading-bar-wrap">
                                <div class="disc-scan-status__track is-indeterminate" aria-hidden="true">
                                    <div class="disc-scan-status__fill"></div>
                                </div>
                                <p class="disc-probe-loading-caption">Capturando snapshot…</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div wire:loading.remove wire:target="{{ $probeTarget }}" class="headers-panel disc-probe-headers-panel">
                    <div class="disc-modal-label disc-probe-headers-label"><i class="bi bi-list-stars"></i> Cabeçalhos de resposta</div>
                    <div class="headers-content-scroll">
                        @if(!empty($meta->http_headers))
                            <table class="headers-table">
                                <tbody>
                                    @foreach($meta->http_headers as $hKey => $hVal)
                                        <tr>
                                            <td class="header-name">{{ $hKey }}</td>
                                            <td class="header-value">{{ $hVal }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @else
                            <div class="disc-probe-headers-empty">Nenhum cabeçalho disponível</div>
                        @endif
                    </div>
                </div>
            </div>
            <div class="disc-modal-footer">
                <button type="button"
                        wire:click="probeAsset({{ $probeDetailsAsset->id }})"
                        class="disc-confirm-btn disc-probe-footer-retry"
                        wire:loading.attr="disabled"
                        wire:target="{{ $probeTarget }}">
                    <span wire:loading.remove wire:target="{{ $probeTarget }}">
                        <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
                    </span>
                    <span wire:loading wire:target="{{ $probeTarget }}" class="disc-spinner disc-spinner--on-primary" aria-hidden="true"></span>
                    Testar novamente
                </button>
                <button type="button" wire:click="closeProbeDetails" class="disc-modal-cancel-btn">Fechar</button>
            </div>
        </div>
    </div>
    @endif
