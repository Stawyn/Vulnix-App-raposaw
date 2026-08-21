    {{-- ───── VULNERABILITY DRAWER (slide-in right) ───── --}}
    <div class="owasp-vuln-drawer-overlay {{ $selectedVuln ? 'is-open' : '' }}" wire:click="closeVulnerability" aria-hidden="true"></div>

    <aside class="owasp-vuln-drawer {{ $selectedVuln ? 'is-open' : '' }}"
           @if($selectedVuln) role="dialog" aria-modal="true" aria-labelledby="vuln-drawer-title" tabindex="-1" @else aria-hidden="true" @endif>
        @if($selectedVuln)
            @php
                $fallbackRecommendation = match($selectedVuln->severidade) {
                    'critical', 'high' => 'Priorize correção imediata, valide o endpoint afetado, aplique mitigação temporária e execute reteste após o ajuste.',
                    'medium' => 'Avalie impacto no contexto do negócio, corrija a configuração ou código afetado e reteste para confirmar a remediação.',
                    'low' => 'Planeje correção em ciclo regular e confirme se a exposição não aumenta o risco combinado com outros achados.',
                    default => 'Revise o achado, confirme relevância operacional e mantenha evidência para histórico de segurança.',
                };
                $drawerSubtitle = $selectedVuln->subtitulo_exibicao;
            @endphp
            <div class="owasp-vuln-drawer-header">
                <div class="owasp-vuln-drawer-topbar">
                    <div class="nav-arrows">
                        <button type="button"
                                wire:click="navigateVulnerability('prev')"
                                wire:loading.attr="disabled"
                                wire:target="navigateVulnerability"
                                @disabled(!($vulnNavigation['can_navigate'] ?? false))
                                title="Vulnerabilidade anterior"
                                aria-label="Vulnerabilidade anterior">
                            <i class="bi bi-chevron-up" aria-hidden="true"></i>
                        </button>
                        <button type="button"
                                wire:click="navigateVulnerability('next')"
                                wire:loading.attr="disabled"
                                wire:target="navigateVulnerability"
                                @disabled(!($vulnNavigation['can_navigate'] ?? false))
                                title="Próxima vulnerabilidade"
                                aria-label="Próxima vulnerabilidade">
                            <i class="bi bi-chevron-down" aria-hidden="true"></i>
                        </button>
                        @if(($vulnNavigation['total'] ?? 0) > 0)
                            <span class="owasp-vuln-drawer-nav-count" aria-live="polite">
                                {{ $vulnNavigation['position'] }}/{{ $vulnNavigation['total'] }}
                            </span>
                        @endif
                    </div>
                    <button type="button" wire:click="closeVulnerability" class="owasp-vuln-drawer-close" aria-label="Fechar"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                </div>

                <h3 class="owasp-vuln-drawer-title" id="vuln-drawer-title">{{ $selectedVuln->nome_exibicao }}</h3>

                @if($drawerSubtitle)
                    <p class="owasp-vuln-drawer-lead">{{ $drawerSubtitle }}</p>
                @endif

                <div class="owasp-vuln-drawer-subtitle">
                    <x-vx-sev-inline :severity="$selectedVuln->severidade ?? 'info'" :label="$selectedVuln->severidade_label" />
                    @if($selectedVuln->cve_id)
                        <span class="owasp-cve-badge">{{ $selectedVuln->cve_id }}</span>
                    @endif
                    <span>Varredura #{{ $scan->id }}</span>
                </div>

                <div class="owasp-vuln-drawer-meta-grid">
                    <div class="owasp-vuln-drawer-meta-grid__status">
                        @include('livewire.partials.vuln-drawer-status-picker', ['selectedVuln' => $selectedVuln])
                    </div>
                    <div>
                        <div class="owasp-vuln-drawer-section-label">Confiança</div>
                        <div class="owasp-vuln-drawer-section-value">{{ ($displayConfianca = \App\Support\VulnContentLocalizer::displayConfidence($selectedVuln)) !== null ? $displayConfianca . '%' : 'Não informado' }}</div>
                    </div>
                    <div>
                        <div class="owasp-vuln-drawer-section-label">Visto em</div>
                        <div class="owasp-vuln-drawer-section-value">{{ $selectedVuln->last_seen ? $selectedVuln->last_seen->format('d/m/Y H:i') : ($selectedVuln->created_at?->format('d/m/Y H:i') ?? '—') }}</div>
                    </div>
                </div>
            </div>

            @include('livewire.partials.vuln-drawer-tabbed-body', [
                'selectedVuln' => $selectedVuln,
                'scan' => $scan,
                'drawerStyle' => 'owasp',
                'fallbackRecommendation' => $fallbackRecommendation,
            ])

            <div class="owasp-vuln-drawer-footer">
                <button
                    type="button"
                    wire:click="retestVulnerability({{ (int) $selectedVuln->id }})"
                    wire:loading.attr="disabled"
                    wire:target="retestVulnerability"
                    class="ax-btn"
                    aria-label="Criar varredura de reteste para este achado"
                >Retestar</button>
                <button type="button" wire:click="closeVulnerability" class="ax-btn">Fechar</button>
            </div>
        @endif
    </aside>
