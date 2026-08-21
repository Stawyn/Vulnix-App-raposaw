@php
    use App\Support\VulnDrawerNarrative;

    $narrative = VulnDrawerNarrative::for($selectedVuln);
    $classification = $narrative['classification'];
    $textClass = ($drawerStyle ?? 'owasp') === 'vx' ? 'vx-drawer-text vx-vuln-acu-text' : 'owasp-vuln-drawer-section-value vx-vuln-acu-text';
    $codeClass = ($drawerStyle ?? 'owasp') === 'vx' ? 'vx-drawer-pre' : 'owasp-vuln-drawer-code';
    $emptyEvidence = 'O motor ainda não forneceu request/response, payload ou prova estruturada. Trate este achado como pendente de validação técnica antes de reportar como confirmado.';
    $classificationRows = array_values(array_filter([
        ['label' => 'CWE', 'value' => $classification['cwe'], 'mono' => true],
        ['label' => 'CVE', 'value' => $classification['cve'], 'mono' => true],
        ['label' => 'Pontuação CVSS v3.1', 'value' => $classification['cvss_score'], 'mono' => false],
        ['label' => 'Vetor CVSS v3.1', 'value' => $classification['cvss_metrics'], 'mono' => true, 'wide' => true],
    ], fn ($row) => ($row['value'] ?? '') !== VulnDrawerNarrative::EMPTY_LABEL));
@endphp

<section class="vx-vuln-acu-section" aria-labelledby="vx-vuln-acu-attack-heading">
    <h4 id="vx-vuln-acu-attack-heading" class="vx-vuln-acu-heading">Resumo do ataque</h4>
    <div class="vx-vuln-acu-attack-card">
        @foreach($narrative['attack_rows'] as $row)
            <div class="vx-vuln-acu-attack-item">
                <span class="vx-vuln-acu-attack-label">{{ $row['label'] }}</span>
                <span @class([
                    'vx-vuln-acu-attack-value',
                    'vx-vuln-acu-mono' => in_array($row['label'], ['Alvo', 'URL afetada', 'URL casada', 'Caminho', 'Host', 'Porta / serviço'], true),
                ])>{{ $row['value'] }}</span>
            </div>
        @endforeach
    </div>
</section>

<section class="vx-vuln-acu-section" aria-labelledby="vx-vuln-acu-description-heading">
    <h4 id="vx-vuln-acu-description-heading" class="vx-vuln-acu-heading">Descrição</h4>
    <p class="{{ $textClass }}">{{ $narrative['description'] }}</p>
</section>

<section class="vx-vuln-acu-section" aria-labelledby="vx-vuln-acu-impact-heading">
    <h4 id="vx-vuln-acu-impact-heading" class="vx-vuln-acu-heading">Impacto</h4>
    <p class="{{ $textClass }}">{{ $narrative['impact'] }}</p>
</section>

<section class="vx-vuln-acu-section" aria-labelledby="vx-vuln-acu-remediation-heading">
    <h4 id="vx-vuln-acu-remediation-heading" class="vx-vuln-acu-heading">Correção</h4>
    @if(($drawerStyle ?? 'owasp') === 'vx')
        <p class="{{ $textClass }}">{{ $narrative['remediation'] }}</p>
    @else
        <div class="{{ $textClass }}" style="white-space: pre-wrap;">{{ $narrative['remediation'] }}</div>
    @endif
</section>

@if($classificationRows !== [])
    <section class="vx-vuln-acu-section" aria-labelledby="vx-vuln-acu-classification-heading">
        <h4 id="vx-vuln-acu-classification-heading" class="vx-vuln-acu-heading">Classificação</h4>
        <div class="vx-vuln-acu-class-card">
            @foreach($classificationRows as $row)
                <div @class(['vx-vuln-acu-class-item', 'vx-vuln-acu-class-item--wide' => !empty($row['wide'])])>
                    <span class="vx-vuln-acu-class-label">{{ $row['label'] }}</span>
                    <span @class(['vx-vuln-acu-class-value', 'vx-vuln-acu-mono' => !empty($row['mono'])])>{{ $row['value'] }}</span>
                </div>
            @endforeach
        </div>
    </section>
@endif

<details class="vx-vuln-tech-details vx-vuln-acu-evidence">
    <summary class="vx-vuln-tech-details-summary">Evidência técnica</summary>
    <pre class="{{ $codeClass }}">{{ $narrative['has_technical_evidence'] ? $narrative['technical_evidence'] : $emptyEvidence }}</pre>
</details>

@if(($drawerStyle ?? '') === 'vx' && $selectedVuln->scan)
    @include('livewire.partials.vuln-drawer-scan-origin', [
        'selectedVuln' => $selectedVuln,
        'drawerDetectedLabel' => $drawerDetectedLabel ?? ($selectedVuln->created_at?->format('d/m/Y H:i') ?? '—'),
    ])
@endif
