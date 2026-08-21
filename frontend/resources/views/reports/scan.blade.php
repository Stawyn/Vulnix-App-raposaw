@php
    $downloadMode = $downloadMode ?? false;
    $statusLabel = \App\Models\Scan::STATUS_LABELS[$scan->status] ?? $scan->status;
    $targetUrl = $target?->url ?? 'Alvo removido';
    $targetType = $target?->tipo ? strtoupper((string) $target->tipo) : 'N/A';
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Relatório Vulnix - Varredura #{{ $scan->id }}</title>
    <style>
        :root {
            --ink: #0f172a;
            --muted: #475569;
            --line: #cbd5e1;
            --soft: #f8fafc;
            --panel: #ffffff;
            --brand: #0284c7;
            --critical: #ef4444;
            --high: #f97316;
            --medium: #ca8a04;
            --low: #10b981;
            --info: #3b82f6;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            background: #eef2f7;
            color: var(--ink);
            font-family: Inter, Arial, sans-serif;
            font-size: 13px;
            line-height: 1.55;
        }

        .report-shell {
            width: min(1120px, calc(100% - 32px));
            margin: 24px auto;
            background: var(--panel);
            border: 1px solid var(--line);
            box-shadow: 0 18px 50px rgba(15, 23, 42, 0.12);
        }

        .report-toolbar {
            position: sticky;
            top: 0;
            z-index: 10;
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            padding: 12px 18px;
            border-bottom: 1px solid var(--line);
            background: rgba(255, 255, 255, 0.94);
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 34px;
            padding: 8px 12px;
            border: 1px solid var(--line);
            border-radius: 6px;
            background: #fff;
            color: var(--ink);
            font: inherit;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
        }

        .btn-primary {
            border-color: var(--brand);
            background: var(--brand);
            color: #fff;
        }

        .report-page { padding: 34px 42px 42px; }

        .report-header {
            display: flex;
            justify-content: space-between;
            gap: 24px;
            padding-bottom: 22px;
            border-bottom: 2px solid var(--brand);
        }

        .brand-mark {
            color: var(--brand);
            font-size: 12px;
            font-weight: 900;
            letter-spacing: 0.12em;
            text-transform: uppercase;
        }

        h1 {
            margin: 8px 0 8px;
            color: var(--ink);
            font-size: 30px;
            line-height: 1.16;
        }

        .subtitle {
            max-width: 680px;
            margin: 0;
            color: var(--muted);
            font-size: 14px;
        }

        .report-meta {
            min-width: 220px;
            display: grid;
            gap: 7px;
            align-content: start;
            color: var(--muted);
            font-size: 12px;
            text-align: right;
        }

        .report-meta strong {
            color: var(--ink);
        }

        .risk-band {
            display: grid;
            grid-template-columns: minmax(220px, 0.32fr) minmax(0, 1fr);
            gap: 0;
            margin-top: 24px;
            border: 1px solid var(--line);
        }

        .risk-score {
            padding: 22px;
            border-right: 1px solid var(--line);
            background: var(--soft);
        }

        .risk-label {
            display: inline-flex;
            margin-bottom: 10px;
            padding: 5px 10px;
            border-radius: 6px;
            color: #fff;
            font-size: 11px;
            font-weight: 900;
            text-transform: uppercase;
        }

        .risk-label.critical { background: var(--critical); }
        .risk-label.high { background: var(--high); }
        .risk-label.medium { background: var(--medium); }
        .risk-label.low { background: var(--low); }
        .risk-label.clean { background: var(--brand); }

        .risk-score h2 {
            margin: 0 0 8px;
            font-size: 22px;
        }

        .risk-score p {
            margin: 0;
            color: var(--muted);
        }

        .severity-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
        }

        .severity-item {
            padding: 18px 16px;
            border-left: 1px solid var(--line);
        }

        .severity-item:first-child { border-left: 0; }

        .severity-item span {
            display: block;
            color: var(--muted);
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
        }

        .severity-item strong {
            display: block;
            margin-top: 5px;
            font-size: 27px;
            line-height: 1;
        }

        .critical strong { color: var(--critical); }
        .high strong { color: var(--high); }
        .medium strong { color: var(--medium); }
        .low strong { color: var(--low); }
        .info strong { color: var(--info); }

        .metric-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            margin-top: 18px;
        }

        .metric {
            padding: 14px 16px;
            border: 1px solid var(--line);
            background: var(--panel);
        }

        .metric span {
            display: block;
            color: var(--muted);
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
        }

        .metric strong {
            display: block;
            margin-top: 5px;
            font-size: 20px;
        }

        .section {
            margin-top: 30px;
            break-inside: avoid;
        }

        .section h2 {
            margin: 0 0 12px;
            padding-bottom: 8px;
            border-bottom: 1px solid var(--line);
            font-size: 18px;
        }

        .scope-table,
        .findings-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid var(--line);
        }

        .scope-table th,
        .scope-table td,
        .findings-table th,
        .findings-table td {
            padding: 10px 12px;
            border-bottom: 1px solid var(--line);
            vertical-align: top;
            text-align: left;
        }

        .scope-table th {
            width: 190px;
            background: var(--soft);
            color: var(--muted);
            font-size: 11px;
            text-transform: uppercase;
        }

        .findings-table th {
            background: var(--soft);
            color: var(--muted);
            font-size: 11px;
            text-transform: uppercase;
        }

        .priority-list {
            display: grid;
            gap: 10px;
        }

        .priority-item {
            padding: 12px 14px;
            border: 1px solid var(--line);
            border-left: 4px solid var(--high);
            background: #fff;
        }

        .priority-item.critical { border-left-color: var(--critical); }

        .priority-item strong {
            display: block;
            margin-bottom: 4px;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            min-height: 20px;
            padding: 3px 7px;
            border-radius: 5px;
            color: #fff;
            font-size: 10px;
            font-weight: 900;
            text-transform: uppercase;
        }

        .badge.critical { background: var(--critical); }
        .badge.high { background: var(--high); }
        .badge.medium { background: var(--medium); }
        .badge.low { background: var(--low); }
        .badge.info { background: var(--info); }

        .finding {
            margin-top: 18px;
            border: 1px solid var(--line);
            break-inside: avoid;
        }

        .finding-header {
            display: flex;
            justify-content: space-between;
            gap: 16px;
            padding: 14px 16px;
            border-bottom: 1px solid var(--line);
            background: var(--soft);
        }

        .finding-header h3 {
            margin: 0 0 6px;
            font-size: 16px;
        }

        .finding-body {
            display: grid;
            gap: 16px;
            padding: 16px;
        }

        .finding-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 10px;
        }

        .mini {
            padding: 10px;
            border: 1px solid var(--line);
            background: #fff;
        }

        .mini span {
            display: block;
            color: var(--muted);
            font-size: 10px;
            font-weight: 900;
            text-transform: uppercase;
        }

        .mini strong {
            display: block;
            margin-top: 4px;
            overflow-wrap: anywhere;
        }

        pre {
            margin: 0;
            padding: 12px;
            overflow: auto;
            border: 1px solid var(--line);
            background: #090d16;
            color: #38bdf8;
            font: 12px/1.55 'JetBrains Mono', Consolas, Monaco, monospace;
            white-space: pre-wrap;
        }

        .muted { color: var(--muted); }
        .mono { font-family: 'JetBrains Mono', Consolas, Monaco, monospace; }

        @media (max-width: 820px) {
            .report-shell { width: 100%; margin: 0; border: 0; }
            .report-page { padding: 24px 18px; }
            .report-header, .risk-band { grid-template-columns: 1fr; }
            .report-header { flex-direction: column; }
            .report-meta { text-align: left; }
            .risk-score { border-right: 0; border-bottom: 1px solid var(--line); }
            .severity-grid, .metric-grid, .finding-grid { grid-template-columns: 1fr; }
            .severity-item { border-left: 0; border-top: 1px solid var(--line); }
            .severity-item:first-child { border-top: 0; }
        }

        @media print {
            body { background: #fff; }
            .report-shell { width: 100%; margin: 0; border: 0; box-shadow: none; }
            .report-toolbar { display: none; }
            .report-page { padding: 0; }
            a { color: inherit; text-decoration: none; }
        }
    </style>
</head>
<body>
    <div class="report-shell">
        @unless($downloadMode)
            @php $reportLinks = app(\App\Services\Reports\ReportLinkService::class); @endphp
            <div class="report-toolbar">
                <a class="btn" href="{{ route('scans.show', $scan) }}">Voltar ao scan</a>
                <a class="btn" href="{{ $reportLinks->scanDownloadUrl($scan) }}">Baixar HTML</a>
                <button class="btn btn-primary" type="button" onclick="window.print()">Imprimir / PDF</button>
            </div>
        @endunless

        <main class="report-page">
            <header class="report-header">
                <div>
                    <div class="brand-mark">Vulnix Security Report</div>
                    <h1>Relatório de Varredura #{{ $scan->id }}</h1>
                    <p class="subtitle">
                        Resumo executivo e técnico dos achados registrados para o alvo
                        <strong class="mono">{{ $targetUrl }}</strong>.
                    </p>
                </div>
                <div class="report-meta">
                    <div><strong>Gerado em:</strong> {{ $generatedAt->format('d/m/Y H:i') }}</div>
                    <div><strong>Status:</strong> {{ $statusLabel }}</div>
                    <div><strong>Perfil:</strong> {{ $scan->tipo_label }}</div>
                    <div><strong>Duração:</strong> {{ $scan->duracao ?? 'Não finalizada' }}</div>
                </div>
            </header>

            <section class="risk-band" aria-label="Resumo de risco">
                <div class="risk-score">
                    <span class="risk-label {{ $risk['class'] }}">{{ $risk['label'] }}</span>
                    <h2>Risco geral da varredura</h2>
                    <p>{{ $risk['description'] }}</p>
                </div>
                <div class="severity-grid">
                    @foreach(['critical' => 'Crítico', 'high' => 'Alto', 'medium' => 'Médio', 'low' => 'Baixo', 'info' => 'Info'] as $key => $label)
                        <div class="severity-item {{ $key }}">
                            <span>{{ $label }}</span>
                            <strong>{{ $severityCounts[$key] ?? 0 }}</strong>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="metric-grid" aria-label="Indicadores">
                <div class="metric"><span>Total de achados</span><strong>{{ $summary['total'] }}</strong></div>
                <div class="metric"><span>Achados abertos</span><strong>{{ $summary['open'] }}</strong></div>
                <div class="metric"><span>Com evidência</span><strong>{{ $summary['readyEvidence'] }}</strong></div>
                <div class="metric"><span>URLs afetadas</span><strong>{{ $summary['affectedUrls'] }}</strong></div>
            </section>

            <section class="section">
                <h2>Escopo</h2>
                <table class="scope-table">
                    <tbody>
                        <tr><th>Alvo</th><td class="mono">{{ $targetUrl }}</td></tr>
                        <tr><th>Tipo do alvo</th><td>{{ $targetType }}</td></tr>
                        <tr><th>Descrição</th><td>{{ $target?->descricao ?: 'Não informada' }}</td></tr>
                        <tr><th>Perfil executado</th><td>{{ $scan->tipo_label }}</td></tr>
                        <tr><th>Início</th><td>{{ $scan->iniciado_em?->format('d/m/Y H:i:s') ?? 'Não informado' }}</td></tr>
                        <tr><th>Fim</th><td>{{ $scan->finalizado_em?->format('d/m/Y H:i:s') ?? 'Não informado' }}</td></tr>
                        <tr><th>Autorização</th><td>Este relatório assume que o alvo foi cadastrado e executado dentro do fluxo de autorização e escopo do Vulnix.</td></tr>
                    </tbody>
                </table>
            </section>

            <section class="section">
                <h2>Prioridades de Correção</h2>
                @if($topPriorities->isEmpty())
                    <p class="muted">Nenhum achado crítico ou alto foi registrado nesta varredura.</p>
                @else
                    <div class="priority-list">
                        @foreach($topPriorities as $row)
                            @php $vulnerability = $row['model']; @endphp
                            <div class="priority-item {{ $row['severity'] }}">
                                <strong>
                                    <span class="badge {{ $row['severity'] }}">{{ $row['severity_label'] }}</span>
                                    {{ $row['display_name'] }}
                                </strong>
                                <span class="muted">{{ $vulnerability->url_afetada ?: 'URL não informada' }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            <section class="section">
                <h2>Resumo dos Achados</h2>
                <table class="findings-table">
                    <thead>
                        <tr>
                            <th>Severidade</th>
                            <th>Achado</th>
                            <th>Status</th>
                            <th>Validação</th>
                            <th>URL afetada</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($vulnerabilityRows as $row)
                            @php $vulnerability = $row['model']; @endphp
                            <tr>
                                <td><span class="badge {{ $row['severity'] }}">{{ $row['severity_label'] }}</span></td>
                                <td>{{ $row['display_name'] }}</td>
                                <td>{{ $row['status_label'] }}</td>
                                <td>{{ $row['validation_label'] }}</td>
                                <td class="mono">{{ $vulnerability->url_afetada ?: 'N/A' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="muted">Nenhum achado registrado para esta varredura.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </section>

            <section class="section">
                <h2>Detalhes Técnicos</h2>
                @forelse($vulnerabilityRows as $row)
                    @php $vulnerability = $row['model']; @endphp
                    <article class="finding {{ $row['severity'] }}" style="border-left: 4px solid var(--{{ $row['severity'] }});">
                        <div class="finding-header">
                            <div>
                                <h3>{{ $row['display_name'] }}</h3>
                                <span class="badge {{ $row['severity'] }}">{{ $row['severity_label'] }}</span>
                            </div>
                            <div class="muted mono">{{ $vulnerability->url_afetada ?: 'URL não informada' }}</div>
                        </div>
                        <div class="finding-body">
                            <div class="finding-grid">
                                <div class="mini"><span>Status</span><strong>{{ $row['status_label'] }}</strong></div>
                                <div class="mini"><span>Confiança</span><strong>{{ $row['confidence_label'] }}</strong></div>
                                <div class="mini"><span>Classificação</span><strong>{{ $row['classification'] }}</strong></div>
                                <div class="mini"><span>Origem</span><strong>{{ $row['source_label'] }}</strong></div>
                                <div class="mini"><span>Validação</span><strong>{{ $row['validation_label'] }}</strong></div>
                                <div class="mini"><span>Ocorrências</span><strong>{{ $vulnerability->ocorrencias ?? 1 }}</strong></div>
                            </div>

                            <div>
                                <strong>Descrição</strong>
                                <p>{{ $row['description'] ?: 'Sem descrição fornecida pelo motor.' }}</p>
                            </div>

                            <div>
                                <strong>Evidência técnica</strong>
                                <pre>{{ $row['evidence_text'] }}</pre>
                            </div>

                            <div>
                                <strong>Recomendação</strong>
                                <p>{{ $row['remediation'] }}</p>
                            </div>
                        </div>
                    </article>
                @empty
                    <p class="muted">Não há detalhes técnicos disponíveis.</p>
                @endforelse
            </section>

            <section class="section">
                <h2>Notas de Interpretação</h2>
                <p>
                    Achados marcados como pendentes de validação não possuem evidência técnica estruturada suficiente
                    para serem tratados como confirmação final. Antes de envio externo, valide manualmente, colete
                    request/response e execute reteste após a correção.
                </p>
            </section>
        </main>
    </div>
</body>
</html>
