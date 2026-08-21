@php
    $httpExchange = \App\Support\VulnHttpExchange::for($selectedVuln);
    $codeClass = ($drawerStyle ?? 'owasp') === 'vx' ? 'vx-drawer-pre' : 'owasp-vuln-drawer-code';
    $secClass = ($drawerStyle ?? 'owasp') === 'vx' ? 'vx-drawer-section' : 'owasp-vuln-drawer-section';
    $labelClass = ($drawerStyle ?? 'owasp') === 'vx' ? 'vx-drawer-section-label' : 'owasp-vuln-drawer-section-label';
    $highlight = $httpExchange['highlight'] ?? null;
@endphp

@if(!$httpExchange['has_content'])
    <div class="vx-vuln-http-empty">
        <i class="bi bi-arrow-left-right" aria-hidden="true"></i>
        <p class="vx-vuln-http-empty-title">Sem requisição e resposta capturadas</p>
        <p class="vx-vuln-http-empty-text">
            Este achado não inclui o tráfego HTTP completo. Varreduras web e assinaturas costumam registrar
            requisição e resposta aqui; em portas abertas use a aba <strong>Vulnerabilidade</strong>
            e a evidência técnica.
        </p>
    </div>
@else
    @if($httpExchange['request'])
        <div class="{{ $secClass }}">
            <div class="{{ $labelClass }}">Requisição</div>
            <pre class="{{ $codeClass }} vx-vuln-http-block">{{ $httpExchange['request'] }}</pre>
        </div>
    @endif

    @if($httpExchange['response'])
        <div class="{{ $secClass }}">
            <div class="{{ $labelClass }}">Resposta</div>
            @if($highlight)
                <pre class="{{ $codeClass }} vx-vuln-http-block">{!! \App\Support\VulnHttpExchange::highlightedHtml($httpExchange['response'], $highlight) !!}</pre>
            @else
                <pre class="{{ $codeClass }} vx-vuln-http-block">{{ $httpExchange['response'] }}</pre>
            @endif
        </div>
    @endif
@endif
