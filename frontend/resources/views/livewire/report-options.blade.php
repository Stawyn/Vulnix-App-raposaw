<div class="vx-crud vx-reports-flow">
    @section('title', 'Vulnix - Escolher Relatório')

    <div class="ax-toolbar vx-crud-header">
        <div class="vx-crud-heading">
            <a wire:navigate href="{{ route('reports.target', $scan->target_id) }}" class="ax-toolbar-back" aria-label="Voltar às varreduras do alvo"><i class="bi bi-chevron-left"></i></a>
            <div>
                <h1 class="ax-toolbar-title">Escolher relatório</h1>
                <p>Técnico ou Executivo — visualizar no navegador ou baixar em PDF.</p>
            </div>
        </div>
    </div>

    <x-vx-report-context-bar :scan="$scan" />

    <div class="owasp-card vx-reports-flow__panel">
        <div class="owasp-card-header">Opções de relatório</div>
        <div class="owasp-card-body">
            <x-vx-report-type-cards :scan="$scan" />
        </div>
    </div>
</div>
