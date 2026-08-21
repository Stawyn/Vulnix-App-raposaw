@props([
    'scan',
    'compact' => false,
])

@php
    $links = app(\App\Services\Reports\ReportLinkService::class);
    $gridClass = $compact
        ? 'vx-report-option-grid vx-report-option-grid--compact'
        : 'vx-report-option-grid';
@endphp

<div {{ $attributes->class([$gridClass]) }} role="list" aria-label="Tipos de relatório disponíveis">
    <article class="vx-report-option-card" role="listitem">
        <div class="vx-report-option-icon" aria-hidden="true"><i class="bi bi-file-earmark-code"></i></div>
        <h3>Relatório Técnico</h3>
        @if($compact)
            <p>Evidências, reprodução e orientação de correção.</p>
        @else
            <p>Evidência, contexto de reprodução, orientação de correção e campos de apoio a ISO/IEC 27001.</p>
        @endif
        <a href="{{ $links->typedReportUrl($scan, 'technical') }}"
           target="_blank"
           rel="noopener"
           class="ax-btn ax-btn-blue-outline"
           aria-label="Visualizar ou baixar relatório técnico em PDF">
            Visualizar / Baixar PDF
        </a>
    </article>

    <article class="vx-report-option-card" role="listitem">
        <div class="vx-report-option-icon" aria-hidden="true"><i class="bi bi-briefcase"></i></div>
        <h3>Relatório Executivo de Segurança</h3>
        @if($compact)
            <p>Risco de negócio, prioridade e plano de ação.</p>
        @else
            <p>Resumo executivo de risco, prioridade, impacto de negócio, plano de ação e confiança da cobertura.</p>
        @endif
        <a href="{{ $links->typedReportUrl($scan, 'executive') }}"
           target="_blank"
           rel="noopener"
           class="ax-btn ax-btn-blue-outline"
           aria-label="Visualizar ou baixar relatório executivo em PDF">
            Visualizar / Baixar PDF
        </a>
    </article>
</div>
