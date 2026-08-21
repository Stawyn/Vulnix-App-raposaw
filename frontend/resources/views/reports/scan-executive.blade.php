<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Relat&oacute;rio Executivo de Seguran&ccedil;a Vulnix - Scan #{{ $scan->id }}</title>
    <style>
        :root { --ink:#111827; --muted:#5f6b7a; --line:#d9e0ea; --soft:#f5f7fb; --brand:#0f62fe; --critical:#b91c1c; --high:#dc2626; --medium:#d97706; --low:#2563eb; --info:#64748b; }
        * { box-sizing:border-box; }
        body { margin:0; background:#eef2f7; color:var(--ink); font:13px/1.45 Arial, Helvetica, sans-serif; }
        .report-actions { position:sticky; top:0; z-index:10; display:flex; justify-content:flex-end; gap:10px; padding:12px 18px; background:rgba(255,255,255,.94); border-bottom:1px solid var(--line); }
        .btn { min-height:36px; padding:0 14px; border:1px solid var(--line); border-radius:6px; background:#fff; color:var(--ink); font-weight:700; cursor:pointer; }
        .btn-primary { border-color:var(--brand); background:var(--brand); color:#fff; }
        .page { width:min(100%, 980px); margin:24px auto; padding:42px; background:#fff; box-shadow:0 18px 50px rgba(15,23,42,.12); }
        .topline { display:flex; justify-content:space-between; gap:24px; border-bottom:3px solid var(--ink); padding-bottom:18px; }
        .brand { font-size:22px; font-weight:900; color:#ef4444; }
        h1 { margin:18px 0 6px; font-size:28px; line-height:1.12; }
        .subtitle { margin:0; color:var(--muted); font-size:14px; }
        .meta-grid, .severity-grid { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:10px; margin:24px 0; }
        .meta-card, .severity-box { border:1px solid var(--line); border-radius:8px; padding:12px; background:var(--soft); }
        .label { display:block; margin-bottom:4px; color:var(--muted); font-size:11px; font-weight:800; text-transform:uppercase; }
        .value { font-weight:800; word-break:break-word; }
        section { margin-top:28px; break-inside:avoid; }
        h2 { display:flex; gap:10px; align-items:baseline; margin:0 0 12px; padding-bottom:8px; border-bottom:1px solid var(--line); font-size:17px; text-transform:uppercase; }
        h2 span { color:var(--brand); font-size:14px; }
        table { width:100%; border-collapse:collapse; margin-top:8px; }
        th, td { border:1px solid var(--line); padding:9px 10px; text-align:left; vertical-align:top; }
        th { background:var(--soft); font-size:11px; text-transform:uppercase; }
        .decision { padding:18px; border:1px solid #bfdbfe; border-left:5px solid var(--brand); border-radius:8px; background:#eff6ff; color:#1e3a8a; font-size:15px; font-weight:700; }
        .severity-grid { grid-template-columns:repeat(5,minmax(0,1fr)); }
        .severity-box { border-left-width:4px; background:#fff; }
        .severity-box strong { display:block; font-size:24px; line-height:1; }
        .critical { border-left-color:var(--critical); color:var(--critical); }
        .high { border-left-color:var(--high); color:var(--high); }
        .medium { border-left-color:var(--medium); color:var(--medium); }
        .low { border-left-color:var(--low); color:var(--low); }
        .info { border-left-color:var(--info); color:var(--info); }
        @page { size:A4; margin:14mm; }
        @media print { body{background:#fff;font-size:11px}.report-actions{display:none}.page{width:auto;margin:0;padding:0;box-shadow:none}section{break-inside:avoid} }
    </style>
</head>
<body>
    <div class="report-actions">
        <button class="btn" type="button" onclick="window.close()">Fechar relat&oacute;rio</button>
        <button class="btn btn-primary" type="button" onclick="window.print()">Baixar PDF</button>
    </div>

    <main class="page">
        <div class="topline">
            <div>
                <div class="brand">VULNIX</div>
                <h1>Relat&oacute;rio Executivo de Seguran&ccedil;a Vulnix</h1>
                <p class="subtitle">Resumo de risco para prioridade e decis&atilde;o de neg&oacute;cio.</p>
            </div>
            <div><span class="label">Scan</span><div class="value">#{{ $scan->id }}</div></div>
        </div>

        <div class="meta-grid">
            <div class="meta-card"><span class="label">Alvo</span><div class="value">{{ $scan->target?->url ?? 'Alvo removido' }}</div></div>
            <div class="meta-card"><span class="label">Perfil</span><div class="value">{{ $scan->tipo_label }}</div></div>
            <div class="meta-card"><span class="label">Gerado em</span><div class="value">{{ $generatedAt->format('d/m/Y H:i:s') }}</div></div>
            <div class="meta-card"><span class="label">Risco</span><div class="value">{{ $risk }}</div></div>
        </div>

        <section>
            <h2><span>1</span> Resumo de Decis&atilde;o</h2>
            <p class="decision">
                Risco geral: {{ $risk }}. Foram identificados {{ $vulnerabilities->count() }} achados em {{ $identifiedCount }} itens de escopo/cobertura.
                A confian&ccedil;a de cobertura foi classificada como {{ $coverageQuality['label'] }}.
            </p>
        </section>

        <section>
            <h2><span>2</span> Risco de Neg&oacute;cio</h2>
            <p>{{ $businessRisk }}</p>
            <table><tbody>
                <tr><th>Impacto estimado</th><td>{{ $governance['impact'] }}</td></tr>
                <tr><th>Probabilidade</th><td>{{ $governance['probability'] }}</td></tr>
                <tr><th>Prazo recomendado</th><td>{{ $governance['deadline'] }}</td></tr>
                <tr><th>Status da a&ccedil;&atilde;o corretiva</th><td>{{ $governance['corrective_status'] }}</td></tr>
            </tbody></table>
        </section>

        <section>
            <h2><span>3</span> Plano de A&ccedil;&atilde;o Priorit&aacute;rio</h2>
            <ol>
                @foreach($actionPlan as $item)
                    <li>{{ $item }}</li>
                @endforeach
            </ol>
        </section>

        <section>
            <h2><span>4</span> Distribui&ccedil;&atilde;o por Severidade</h2>
            <div class="severity-grid">
                @foreach(['critical' => 'Cr&iacute;tica', 'high' => 'Alta', 'medium' => 'M&eacute;dia', 'low' => 'Baixa', 'info' => 'Info'] as $key => $label)
                    <div class="severity-box {{ $key }}">
                        <strong>{{ $severityCounts[$key] ?? 0 }}</strong>
                        <span>{{ $label }}</span>
                    </div>
                @endforeach
            </div>
        </section>

        <section>
            <h2><span>5</span> Confian&ccedil;a de Cobertura</h2>
            <table><tbody>
                <tr><th>Classifica&ccedil;&atilde;o</th><td>{{ $coverageQuality['label'] }}</td></tr>
                <tr><th>Pontua&ccedil;&atilde;o</th><td>{{ $coverageQuality['score'] }}%</td></tr>
                <tr><th>Resumo</th><td>{{ $coverageQuality['summary'] }}</td></tr>
                <tr><th>URLs mapeadas</th><td>{{ count($mappedUrls) }}</td></tr>
                <tr><th>Servi&ccedil;os identificados</th><td>{{ count($networkServices) }}</td></tr>
            </tbody></table>
        </section>

        <section>
            <h2><span>6</span> Limita&ccedil;&otilde;es de Escopo</h2>
            <ul>
                @foreach($limitations as $limitation)
                    <li>{{ $limitation }}</li>
                @endforeach
            </ul>
        </section>
    </main>
</body>
</html>
