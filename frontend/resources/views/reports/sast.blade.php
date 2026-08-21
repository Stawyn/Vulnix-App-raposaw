@php
    $downloadMode = $downloadMode ?? false;
    $counts = array_merge(['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0], $severityCounts ?? []);
    $total = (int) ($summary['total_vulnerabilities'] ?? array_sum($counts));
    $riskKey = $counts['critical'] > 0 ? 'critical' : ($counts['high'] > 0 ? 'high' : ($counts['medium'] > 0 ? 'medium' : ($total > 0 ? 'low' : 'clean')));
    $riskLabel = ['critical' => 'Crítico', 'high' => 'Alto', 'medium' => 'Médio', 'low' => 'Baixo', 'clean' => 'Sem achados'][$riskKey];
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Relatório SAST Vulnix - {{ $scan->project_name }}</title>
    <style>
        :root {
            --ink: #101828;
            --muted: #5d6b82;
            --line: #d8e0ea;
            --soft: #f6f8fb;
            --panel: #fff;
            --brand: #8c52ff;
            --critical: #ef4444;
            --high: #f97316;
            --medium: #eab308;
            --low: #0ea5e9;
            --clean: #10b981;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: #eef2f8;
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
            z-index: 2;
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
            border-radius: 8px;
            background: #fff;
            color: var(--ink);
            font: inherit;
            font-weight: 800;
            text-decoration: none;
        }
        .btn-primary { border-color: var(--brand); background: var(--brand); color: #fff; }
        .report-page { padding: 34px 42px 42px; }
        .report-header {
            display: flex;
            justify-content: space-between;
            gap: 24px;
            padding-bottom: 24px;
            border-bottom: 2px solid var(--brand);
        }
        .brand-mark {
            color: var(--brand);
            font-size: 12px;
            font-weight: 900;
            letter-spacing: 0.12em;
            text-transform: uppercase;
        }
        h1 { margin: 8px 0; font-size: 30px; line-height: 1.15; }
        h2 { margin: 28px 0 12px; font-size: 18px; }
        h3 { margin: 20px 0 8px; font-size: 15px; }
        p { margin: 0 0 10px; }
        .subtitle { max-width: 700px; color: var(--muted); font-size: 14px; }
        .report-meta {
            min-width: 240px;
            display: grid;
            gap: 7px;
            align-content: start;
            color: var(--muted);
            font-size: 12px;
            text-align: right;
        }
        .report-meta strong { color: var(--ink); }
        .risk-band {
            display: grid;
            grid-template-columns: minmax(220px, 0.32fr) minmax(0, 1fr);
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
            border-radius: 999px;
            color: #fff;
            font-size: 11px;
            font-weight: 900;
            text-transform: uppercase;
        }
        .risk-label.critical { background: var(--critical); }
        .risk-label.high { background: var(--high); }
        .risk-label.medium { background: var(--medium); color: #3f2f00; }
        .risk-label.low { background: var(--low); }
        .risk-label.clean { background: var(--clean); }
        .risk-score strong { display: block; font-size: 36px; line-height: 1; }
        .risk-score span { color: var(--muted); font-weight: 800; }
        .severity-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            padding: 18px;
        }
        .severity-card {
            border: 1px solid var(--line);
            border-radius: 12px;
            padding: 14px;
            background: #fff;
        }
        .severity-card span { display: block; color: var(--muted); font-size: 11px; font-weight: 900; text-transform: uppercase; }
        .severity-card strong { display: block; margin-top: 4px; font-size: 24px; }
        .metric-table, .finding-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid var(--line);
        }
        .metric-table th, .metric-table td, .finding-table th, .finding-table td {
            padding: 9px 10px;
            border-bottom: 1px solid var(--line);
            text-align: left;
            vertical-align: top;
        }
        .metric-table th, .finding-table th {
            background: var(--soft);
            color: var(--muted);
            font-size: 11px;
            text-transform: uppercase;
        }
        .finding {
            margin-top: 16px;
            border: 1px solid var(--line);
            border-radius: 14px;
            overflow: hidden;
        }
        .finding-head {
            display: flex;
            justify-content: space-between;
            gap: 16px;
            padding: 14px 16px;
            background: var(--soft);
            border-bottom: 1px solid var(--line);
        }
        .finding-title { margin: 0; font-size: 15px; }
        .sev {
            display: inline-flex;
            align-items: center;
            padding: 4px 9px;
            border-radius: 999px;
            color: #fff;
            font-size: 11px;
            font-weight: 900;
            text-transform: uppercase;
            white-space: nowrap;
        }
        .sev.critical { background: var(--critical); }
        .sev.high { background: var(--high); }
        .sev.medium { background: var(--medium); color: #3f2f00; }
        .sev.low { background: var(--low); }
        .sev.info { background: #64748b; }
        .finding-body { padding: 16px; }
        .file-list {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin: 8px 0 12px;
        }
        .file-list code, code {
            border-radius: 6px;
            background: #eef2ff;
            color: #4338ca;
            padding: 2px 6px;
            font-size: 12px;
        }
        pre {
            overflow: auto;
            padding: 12px;
            border: 1px solid var(--line);
            border-radius: 10px;
            background: #0f172a;
            color: #e2e8f0;
            font-size: 12px;
            white-space: pre-wrap;
        }
        .muted { color: var(--muted); }
        @media print {
            body { background: #fff; }
            .report-shell { width: 100%; margin: 0; border: 0; box-shadow: none; }
            .report-toolbar { display: none; }
        }
        @media (max-width: 760px) {
            .report-page { padding: 24px; }
            .report-header, .risk-band { grid-template-columns: 1fr; display: grid; }
            .report-meta { text-align: left; }
            .risk-score { border-right: 0; border-bottom: 1px solid var(--line); }
            .severity-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
    </style>
</head>
<body>
    <div class="report-shell">
        @unless($downloadMode)
            <div class="report-toolbar">
                <a class="btn" href="{{ route('sast.index') }}">Voltar ao SAST</a>
                <a class="btn" href="{{ route('sast.report.download.json', $scan) }}">Baixar JSON</a>
                @if($scan->sarif_path)
                    <a class="btn" href="{{ route('sast.report.download.sarif', $scan) }}">Baixar SARIF</a>
                @endif
                <a class="btn btn-primary" href="{{ route('sast.report.download.html', $scan) }}">Baixar HTML</a>
            </div>
        @endunless

        <main class="report-page">
            <header class="report-header">
                <div>
                    <div class="brand-mark">Vulnix SAST</div>
                    <h1>Relatório Técnico - Motor SAST Vulnix</h1>
                    <p class="subtitle">Análise estática de código-fonte com correlação de evidências, perfis de cobertura e relatório técnico para priorização de correções.</p>
                </div>
                <div class="report-meta">
                    <div><strong>Projeto:</strong> {{ $scan->project_name }}</div>
                    <div><strong>Perfil:</strong> {{ $scan->profile_label }}</div>
                    <div><strong>Status:</strong> {{ $scan->status_label }}</div>
                    <div><strong>Gerado em:</strong> {{ ($scan->finished_at ?: $generatedAt)->format('d/m/Y H:i') }}</div>
                    <div><strong>Duração:</strong> {{ $scan->duration_label }}</div>
                </div>
            </header>

            <section class="risk-band">
                <div class="risk-score">
                    <span class="risk-label {{ $riskKey }}">{{ $riskLabel }}</span>
                    <strong>{{ $total }}</strong>
                    <span>achados confirmados</span>
                    <p class="muted" style="margin-top:10px">Risco principal: {{ $summary['top_risk'] ?? $scan->topRisk() }}</p>
                </div>
                <div class="severity-grid">
                    @foreach(['critical' => 'Críticos', 'high' => 'Altos', 'medium' => 'Médios', 'low' => 'Baixos'] as $key => $label)
                        <div class="severity-card">
                            <span>{{ $label }}</span>
                            <strong>{{ $counts[$key] }}</strong>
                        </div>
                    @endforeach
                </div>
            </section>

            <h2>1. Resumo Executivo</h2>
            <p>O Motor SAST Vulnix analisou o projeto <strong>{{ $scan->project_name }}</strong> olhando o código-fonte disponível em uma pasta local autorizada. O relatório separa achados confirmados, itens para revisão e evidências técnicas úteis para correção.</p>
            <p>A recomendação é priorizar achados Critical e High, principalmente quando houver fluxo claro entre entrada de usuário e operação perigosa.</p>

            <h2>2. Escopo da Análise</h2>
            <table class="metric-table">
                <tbody>
                    <tr><th>Projeto</th><td>{{ $scan->project_name }}</td></tr>
                    <tr><th>Caminho analisado</th><td><code>{{ $scan->target_path }}</code></td></tr>
                    <tr><th>Perfil</th><td>{{ $scan->profile_label }}</td></tr>
                    <tr><th>Arquivos analisados</th><td>{{ $summary['files_scanned'] ?? 'N/A' }}</td></tr>
                    <tr><th>Dependências mapeadas</th><td>{{ $summary['dependencies_mapped'] ?? 'N/A' }}</td></tr>
                    <tr><th>Pacotes de fluxo analisados</th><td>{{ $summary['bundles_analyzed'] ?? 'N/A' }}</td></tr>
                    <tr><th>Motor</th><td>{{ $summary['scanner'] ?? 'Motor SAST Vulnix' }}</td></tr>
                    <tr><th>Modelo IA</th><td>{{ $summary['model'] ?? 'Não usado ou não informado' }}</td></tr>
                </tbody>
            </table>

            <h2>3. Metodologia SAST</h2>
            <p>O processo combina análise local de padrões inseguros, dependências, segredos/configurações e, quando habilitado, uma camada de IA controlada para explicar fluxos e consolidar evidências. Achados sem evidência suficiente devem ficar em revisão, não como vulnerabilidade confirmada.</p>

            @if($topPriorities->isNotEmpty())
                <h2>4. Prioridades Imediatas</h2>
                <table class="finding-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Achado</th>
                            <th>Severidade</th>
                            <th>Categoria</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($topPriorities as $finding)
                            <tr>
                                <td>{{ $finding['id'] }}</td>
                                <td>{{ $finding['title'] }}</td>
                                <td><span class="sev {{ $finding['severity_key'] }}">{{ $finding['severity'] }}</span></td>
                                <td>{{ $finding['category'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            <h2>5. Achados Confirmados</h2>
            @forelse($vulnerabilities as $finding)
                <article class="finding">
                    <div class="finding-head">
                        <div>
                            <h3 class="finding-title">{{ $finding['id'] }} - {{ $finding['title'] }}</h3>
                            <div class="muted">{{ $finding['category'] }} @if($finding['cwe']) · {{ $finding['cwe'] }} @endif · confiança {{ $finding['confidence'] }}</div>
                        </div>
                        <span class="sev {{ $finding['severity_key'] }}">{{ $finding['severity'] }}</span>
                    </div>
                    <div class="finding-body">
                        @if($finding['affected_files'])
                            <strong>Arquivos afetados</strong>
                            <div class="file-list">
                                @foreach($finding['affected_files'] as $file)
                                    <code>{{ $file }}</code>
                                @endforeach
                            </div>
                        @endif

                        <strong>Descrição</strong>
                        <p>{!! nl2br(e($finding['description'])) !!}</p>

                        @if($finding['attack_vector'])
                            <strong>Vetor de ataque</strong>
                            <p>{!! nl2br(e($finding['attack_vector'])) !!}</p>
                        @endif

                        @if($finding['code_snippet'])
                            <strong>Trecho relevante</strong>
                            <pre>{{ $finding['code_snippet'] }}</pre>
                        @endif

                        @if($finding['evidence'])
                            <strong>Evidências</strong>
                            <ul>
                                @foreach($finding['evidence'] as $evidence)
                                    <li>{{ $evidence }}</li>
                                @endforeach
                            </ul>
                        @endif

                        @if($finding['fix_suggestion'])
                            <strong>Recomendação</strong>
                            <p>{!! nl2br(e($finding['fix_suggestion'])) !!}</p>
                        @endif
                    </div>
                </article>
            @empty
                <p class="muted">Nenhum achado confirmado foi registrado pelo motor.</p>
            @endforelse

            @if($needsReview->isNotEmpty())
                <h2>6. Achados Para Revisão</h2>
                <table class="finding-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Achado</th>
                            <th>Severidade</th>
                            <th>Categoria</th>
                            <th>Arquivos</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($needsReview as $finding)
                            <tr>
                                <td>{{ $finding['id'] }}</td>
                                <td>{{ $finding['title'] }}</td>
                                <td>{{ $finding['severity'] }}</td>
                                <td>{{ $finding['category'] }}</td>
                                <td>{{ implode(', ', array_slice($finding['affected_files'], 0, 3)) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            <h2>7. Limitações</h2>
            <p>Esta análise foi feita sobre o código disponível no momento da execução. Alguns riscos dependem de runtime, estado real da aplicação, credenciais, dados de banco, navegador ou validação manual. O relatório deve ser tratado como insumo técnico para triagem e correção, não como garantia de cobertura total.</p>
        </main>
    </div>
</body>
</html>
