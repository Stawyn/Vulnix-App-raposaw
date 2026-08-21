        {{-- Tab Navigation (estilo Acunetix: texto + sublinhado na aba ativa) --}}
        <nav class="vx-scan-detail-tabs owasp-tabs-container @if($showsCoverage) vx-coverage-tabs @endif" aria-label="Seções da varredura">
            <ul class="owasp-nav-tabs" role="tablist">
                <li class="owasp-nav-item" role="presentation">
                    <a href="#"
                       id="scan-tab-summary"
                       role="tab"
                       wire:click.prevent="setTab('summary')"
                       class="owasp-nav-link @if($activeTab === 'summary') active @endif {{ $tabCovClass('summary') }}"
                       @if($showsCoverage) title="Cobertura: resumo" @endif
                       aria-selected="{{ $activeTab === 'summary' ? 'true' : 'false' }}">
                        @if($showsCoverage)<span class="vx-coverage-dot" aria-hidden="true"></span>@endif
                        <span class="vx-scan-tab-label">Resumo</span>
                    </a>
                </li>
                <li class="owasp-nav-item" role="presentation">
                    <a href="#"
                       id="scan-tab-vulnerabilities"
                       role="tab"
                       wire:click.prevent="setTab('vulnerabilities')"
                       class="owasp-nav-link @if($activeTab === 'vulnerabilities') active @endif {{ $tabCovClass('vulnerabilities') }}"
                       @if($showsCoverage) title="Cobertura: vulnerabilidades" @endif
                       aria-selected="{{ $activeTab === 'vulnerabilities' ? 'true' : 'false' }}">
                        @if($showsCoverage)<span class="vx-coverage-dot" aria-hidden="true"></span>@endif
                        <span class="vx-scan-tab-label">Vulnerabilidades ({{ $vulnTabCount }})</span>
                    </a>
                </li>
                <li class="owasp-nav-item" role="presentation">
                    <a href="#"
                       id="scan-tab-structure"
                       role="tab"
                       wire:click.prevent="setTab('site_structure')"
                       class="owasp-nav-link @if($activeTab === 'site_structure') active @endif {{ $tabCovClass('site_structure') }}"
                       @if($showsCoverage) title="Cobertura: estrutura" @endif
                       aria-selected="{{ $activeTab === 'site_structure' ? 'true' : 'false' }}">
                        @if($showsCoverage)<span class="vx-coverage-dot" aria-hidden="true"></span>@endif
                        <span class="vx-scan-tab-label">{{ $structureTabLabel }} ({{ $identifiedCount > 0 ? $identifiedCount : '—' }})</span>
                    </a>
                </li>
                <li class="owasp-nav-item" role="presentation">
                    <a href="#"
                       id="scan-tab-statistics"
                       role="tab"
                       wire:click.prevent="setTab('statistics')"
                       class="owasp-nav-link @if($activeTab === 'statistics') active @endif {{ $tabCovClass('statistics') }}"
                       @if($showsCoverage) title="Cobertura: estatísticas" @endif
                       aria-selected="{{ $activeTab === 'statistics' ? 'true' : 'false' }}">
                        @if($showsCoverage)<span class="vx-coverage-dot" aria-hidden="true"></span>@endif
                        <span class="vx-scan-tab-label">Estatísticas</span>
                    </a>
                </li>
                <li class="owasp-nav-item" role="presentation">
                    <a href="#"
                       id="scan-tab-activity"
                       role="tab"
                       wire:click.prevent="setTab('activity')"
                       class="owasp-nav-link @if($activeTab === 'activity') active @endif {{ $tabCovClass('activity') }}"
                       @if($showsCoverage) title="Cobertura: atividade" @endif
                       aria-selected="{{ $activeTab === 'activity' ? 'true' : 'false' }}">
                        @if($showsCoverage)<span class="vx-coverage-dot" aria-hidden="true"></span>@endif
                        <span class="vx-scan-tab-label">Atividade</span>
                    </a>
                </li>
            </ul>
        </nav>
