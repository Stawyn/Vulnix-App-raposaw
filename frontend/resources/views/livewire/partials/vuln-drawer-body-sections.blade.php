@php
    use App\Support\OpenPortDisplay;
    use App\Support\RelevantOpenPort;

    $isOpenPort = RelevantOpenPort::isOpenPortFinding($selectedVuln);
    $portFacts = $isOpenPort ? OpenPortDisplay::portFacts($selectedVuln) : null;
    $impactSummary = $isOpenPort ? OpenPortDisplay::impactSummary($selectedVuln) : null;
    $hasStructuredEvidence = filled($selectedVuln->evidencia) || $selectedVuln->evidences?->isNotEmpty();
    $verificationLabel = $hasStructuredEvidence ? 'Evidência coletada' : 'Requer validação manual';
    $evidenceCount = $selectedVuln->evidences?->count() ?? 0;
    $fonteCount = is_array($selectedVuln->fontes) ? count(array_filter($selectedVuln->fontes)) : 0;
    $showSourceConfirmations = max($evidenceCount, $fonteCount) > 1;
    $categoryLabel = $selectedVuln->cwe_id ?: ($selectedVuln->cve_id ?: null);
    $occurrences = $selectedVuln->ocorrencias ?? max(1, $evidenceCount ?: 1);

    $secClass = ($drawerStyle ?? 'owasp') === 'vx' ? 'vx-drawer-section' : 'owasp-vuln-drawer-section';
    $labelClass = ($drawerStyle ?? 'owasp') === 'vx' ? 'vx-drawer-section-label' : 'owasp-vuln-drawer-section-label';
    $valueClass = ($drawerStyle ?? 'owasp') === 'vx' ? 'vx-drawer-text' : 'owasp-vuln-drawer-section-value';
    $codeClass = ($drawerStyle ?? 'owasp') === 'vx' ? 'vx-drawer-pre' : 'owasp-vuln-drawer-code';
    $urlClass = ($drawerStyle ?? 'owasp') === 'vx' ? 'vx-drawer-code' : 'owasp-vuln-drawer-code is-url';

    $fontes = is_array($selectedVuln->fontes) ? array_values(array_filter($selectedVuln->fontes)) : [];
    $sourceLine = $fontes !== []
        ? implode(' + ', array_map(fn ($f) => OpenPortDisplay::sourceLabel((string) $f), $fontes))
        : ($scan?->tipo_label ?? OpenPortDisplay::defaultSourceLabel());
@endphp

@if($isOpenPort && $portFacts)
    <div class="{{ $secClass }}">
        <div class="{{ $labelClass }}">Detalhes da porta</div>
        <div class="vx-vuln-port-facts" role="list">
            @if($portFacts['port'] !== null)
                <span class="vx-vuln-port-fact" role="listitem">
                    <span class="vx-vuln-port-fact-label">Porta</span>
                    <strong>{{ $portFacts['port'] }}/{{ $portFacts['protocol'] }}</strong>
                </span>
            @endif
            <span class="vx-vuln-port-fact" role="listitem">
                <span class="vx-vuln-port-fact-label">Serviço</span>
                <strong>{{ $portFacts['service'] }}</strong>
            </span>
            <span class="vx-vuln-port-fact" role="listitem">
                <span class="vx-vuln-port-fact-label">Endereço</span>
                <strong class="vx-vuln-port-fact-mono">{{ $portFacts['endpoint'] }}</strong>
            </span>
            @if($portFacts['product'])
                <span class="vx-vuln-port-fact" role="listitem">
                    <span class="vx-vuln-port-fact-label">Produto</span>
                    <strong>{{ $portFacts['product'] }}</strong>
                </span>
            @endif
            @if($portFacts['http'])
                <span class="vx-vuln-port-fact vx-vuln-port-fact--wide" role="listitem">
                    <span class="vx-vuln-port-fact-label">HTTP</span>
                    <strong>{{ $portFacts['http'] }}</strong>
                </span>
            @endif
            @if(!empty($portFacts['mismatch']))
                <span class="vx-vuln-port-fact vx-vuln-port-fact--wide vx-vuln-port-fact--warn" role="listitem">
                    <span class="vx-vuln-port-fact-label">Porta atípica</span>
                    <strong>{{ $portFacts['mismatch'] }}</strong>
                </span>
            @endif
        </div>
    </div>

    @if($impactSummary)
        <div class="{{ $secClass }}">
            <div class="{{ $labelClass }}">O que foi encontrado</div>
            <p class="{{ $valueClass }}">{{ $impactSummary }}</p>
        </div>
    @endif
@else
    <div class="{{ $secClass }}">
        <div class="{{ $labelClass }}">Resumo técnico</div>
        <div class="vx-vuln-proof-grid">
            <div>
                <span>Validação</span>
                <strong>{{ $verificationLabel }}</strong>
            </div>
            <div>
                <span>Ocorrências</span>
                <strong>{{ $occurrences }}</strong>
            </div>
            @if($categoryLabel)
                <div>
                    <span>Categoria</span>
                    <strong>{{ $categoryLabel }}</strong>
                </div>
            @endif
        </div>
    </div>

    <div class="{{ $secClass }}">
        <div class="{{ $labelClass }}">{{ ($drawerStyle ?? 'owasp') === 'vx' ? 'URL afetada' : 'URL Afetada' }}</div>
        <div class="{{ $urlClass }}">{{ $selectedVuln->url_afetada ?: '—' }}</div>
    </div>

    <div class="{{ $secClass }}">
        <div class="{{ $labelClass }}">Descrição</div>
        <p class="{{ $valueClass }}">{{ \App\Support\VulnContentLocalizer::localize($selectedVuln->descricao, $selectedVuln, 'description') ?: 'Sem descrição fornecida.' }}</p>
    </div>
@endif

@if($isOpenPort)
    <div class="{{ $secClass }}">
        <div class="{{ $labelClass }}">Origem</div>
        <p class="{{ $valueClass }}">
            {{ $sourceLine }}
            @if($fonteCount > 0)
                <span class="vx-vuln-muted">({{ $fonteCount }} {{ $fonteCount === 1 ? 'confirmação' : 'confirmações' }})</span>
            @endif
        </p>
    </div>
@else
    <div class="{{ $secClass }}">
        <div class="{{ $labelClass }}">{{ ($drawerStyle ?? 'owasp') === 'vx' ? 'Origem do achado' : 'Origem do Achado' }}</div>
        <p class="{{ $valueClass }}">
            {{ $sourceLine }}
            @if($fonteCount > 1)
                <span class="vx-vuln-muted">({{ $fonteCount }} confirmações)</span>
            @endif
            @if($selectedVuln->cve_id)
                — {{ $selectedVuln->cve_id }}
            @endif
            @if($selectedVuln->cwe_id)
                — {{ $selectedVuln->cwe_id }}
            @endif
        </p>
    </div>
@endif

<details class="vx-vuln-tech-details">
    <summary class="vx-vuln-tech-details-summary">Evidência técnica</summary>
    <pre class="{{ $codeClass }}">{{ $selectedVuln->evidencia ?: 'O motor ainda não forneceu request/response, payload ou prova estruturada. Trate este achado como pendente de validação técnica antes de reportar como confirmado.' }}</pre>
</details>

@if($showSourceConfirmations && $selectedVuln->evidences?->isNotEmpty())
    <div class="{{ $secClass }}">
        <div class="{{ $labelClass }}">Confirmações por fonte</div>
        <div class="vx-vuln-evidence-list">
            @foreach($selectedVuln->evidences as $evidence)
                @php
                    $evSev = $evidence->severity ?? 'info';
                    $evSourceLabel = OpenPortDisplay::sourceLabel((string) ($evidence->source_key ?? ''));
                @endphp
                <div class="vx-vuln-evidence-card">
                    <div class="vx-vuln-evidence-head">
                        <strong>{{ $evSourceLabel }}</strong>
                        <x-vx-sev-inline :severity="$evSev" />
                        @if($evidence->confidence !== null)
                            <span class="vx-vuln-muted">{{ $evidence->confidence }}% confiança</span>
                        @endif
                    </div>
                    @if($evidence->external_name)
                        <div>{{ $evidence->external_name }}</div>
                    @endif
                    @if($evidence->affected_url)
                        <div class="vx-vuln-muted vx-vuln-evidence-url">{{ $evidence->affected_url }}</div>
                    @endif
                    @if($evidence->evidence)
                        <pre class="{{ $codeClass }}">{{ $evidence->evidence }}</pre>
                    @endif
                    @foreach($evidence->technicalMetadataLines(6) as $metadataLine)
                        <pre class="{{ $codeClass }}">{{ $metadataLine }}</pre>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>
@endif
