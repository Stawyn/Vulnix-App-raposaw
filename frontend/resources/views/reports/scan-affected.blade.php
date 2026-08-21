<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Relat&oacute;rio de Superf&iacute;cie Afetada Vulnix - Scan #{{ $scan->id }}</title>
    <style>
        :root { --ink:#111827; --muted:#5f6b7a; --line:#d9e0ea; --soft:#f5f7fb; --brand:#0f62fe; }
        * { box-sizing: border-box; }
        body { margin:0; background:#eef2f7; color:var(--ink); font:13px/1.45 Arial, Helvetica, sans-serif; }
        .report-actions { position:sticky; top:0; z-index:10; display:flex; justify-content:flex-end; gap:10px; padding:12px 18px; background:rgba(255,255,255,.94); border-bottom:1px solid var(--line); }
        .btn { min-height:36px; padding:0 14px; border:1px solid var(--line); border-radius:6px; background:#fff; color:var(--ink); font-weight:700; cursor:pointer; }
        .btn-primary { border-color:var(--brand); background:var(--brand); color:#fff; }
        .page { width:min(100%, 980px); margin:24px auto; padding:42px; background:#fff; box-shadow:0 18px 50px rgba(15,23,42,.12); }
        .topline { display:flex; justify-content:space-between; gap:24px; border-bottom:3px solid var(--ink); padding-bottom:18px; }
        .brand { font-size:22px; font-weight:900; color:#ef4444; }
        h1 { margin:18px 0 6px; font-size:28px; line-height:1.12; }
        .subtitle { margin:0; color:var(--muted); font-size:14px; }
        .meta-grid, .metric-grid { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:10px; margin:24px 0; }
        .meta-card, .metric-card { border:1px solid var(--line); border-radius:8px; padding:12px; background:var(--soft); }
        .label { display:block; margin-bottom:4px; color:var(--muted); font-size:11px; font-weight:800; text-transform:uppercase; }
        .value { font-weight:800; word-break:break-word; }
        section { margin-top:28px; break-inside:avoid; }
        h2 { display:flex; gap:10px; align-items:baseline; margin:0 0 12px; padding-bottom:8px; border-bottom:1px solid var(--line); font-size:17px; text-transform:uppercase; }
        h2 span { color:var(--brand); font-size:14px; }
        table { width:100%; border-collapse:collapse; margin-top:8px; }
        th, td { border:1px solid var(--line); padding:9px 10px; text-align:left; vertical-align:top; }
        th { background:var(--soft); font-size:11px; text-transform:uppercase; }
        .empty { padding:14px; border:1px dashed var(--line); border-radius:8px; color:var(--muted); background:var(--soft); }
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
                <h1>Relat&oacute;rio de Superf&iacute;cie Afetada Vulnix</h1>
                <p class="subtitle">O que foi alcan&ccedil;ado, como respondeu e onde existe risco.</p>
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
            <h2><span>1</span> Resumo da Superf&iacute;cie</h2>
            <p>Cobertura e itens afetados sem depender do detalhe de cada achado.</p>
            <div class="metric-grid">
                <div class="metric-card"><span class="label">Itens identificados</span><div class="value">{{ $identifiedCount }}</div></div>
                <div class="metric-card"><span class="label">URLs mapeadas</span><div class="value">{{ count($mappedUrls) }}</div></div>
                <div class="metric-card"><span class="label">Servi&ccedil;os</span><div class="value">{{ count($networkServices) }}</div></div>
                <div class="metric-card"><span class="label">Itens afetados</span><div class="value">{{ $vulnerabilities->count() }}</div></div>
            </div>
        </section>

        <section>
            <h2><span>2</span> Estat&iacute;sticas do Scan</h2>
            <table><tbody>
                <tr><th>Status</th><td>{{ $scan->status_label }}</td></tr>
                <tr><th>Dura&ccedil;&atilde;o</th><td>{{ $duration }}</td></tr>
                <tr><th>Requisi&ccedil;&otilde;es</th><td>{{ number_format((int) ($metrics['req_count'] ?? 0)) }}</td></tr>
                <tr><th>Taxa</th><td>{{ (float) ($metrics['req_rate'] ?? 0) }} req/s</td></tr>
                <tr><th>Resposta m&eacute;dia</th><td>{{ (int) ($metrics['resp_time'] ?? 0) }} ms</td></tr>
            </tbody></table>
        </section>

        <section>
            <h2><span>3</span> Distribui&ccedil;&atilde;o HTTP</h2>
            <table><tbody>
                <tr><th>HTTPS</th><td>{{ $httpDistribution['https'] }}</td></tr>
                <tr><th>HTTP</th><td>{{ $httpDistribution['http'] }}</td></tr>
                <tr><th>Outros formatos</th><td>{{ $httpDistribution['other'] }}</td></tr>
                <tr><th>Total observado</th><td>{{ $httpDistribution['total'] }}</td></tr>
            </tbody></table>
        </section>

        <section>
            <h2><span>4</span> Qualidade da Cobertura</h2>
            <table><tbody>
                <tr><th>Confian&ccedil;a</th><td>{{ $coverageQuality['label'] }}</td></tr>
                <tr><th>Pontua&ccedil;&atilde;o</th><td>{{ $coverageQuality['score'] }}%</td></tr>
                <tr><th>Leitura t&eacute;cnica</th><td>{{ $coverageQuality['summary'] }}</td></tr>
            </tbody></table>
        </section>

        <section>
            <h2><span>5</span> Superf&iacute;cie Alcan&ccedil;ada</h2>
            <p>Hosts, paths, servi&ccedil;os, m&eacute;todos e respostas observadas.</p>
            @if(count($networkServices) > 0)
                <table>
                    <thead><tr><th>Host</th><th>Porta</th><th>Protocolo</th><th>Servi&ccedil;o</th><th>Evid&ecirc;ncia</th></tr></thead>
                    <tbody>
                        @foreach($networkServices as $service)
                            <tr><td>{{ $service['host'] }}</td><td>{{ $service['port'] }}</td><td>{{ $service['protocol'] }}</td><td>{{ $service['service'] }}</td><td>{{ $service['name'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @elseif(count($mappedUrls) > 0)
                <table>
                    <thead><tr><th>M&eacute;todo</th><th>URL/path observado</th><th>Resposta</th></tr></thead>
                    <tbody>
                        @foreach($mappedUrls as $url)
                            <tr><td>GET</td><td>{{ $url }}</td><td>N&atilde;o detalhada</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="empty">Nenhuma superf&iacute;cie detalhada foi registrada para este scan.</div>
            @endif
        </section>

        <section>
            <h2><span>6</span> Itens Afetados</h2>
            @forelse($vulnerabilities as $vuln)
                <table>
                    <tbody>
                        <tr><th>Nome</th><td>{{ $vuln->nome }}</td></tr>
                        <tr><th>Severidade</th><td>{{ $vuln->severidade_label }}</td></tr>
                        <tr><th>URL/servi&ccedil;o</th><td>{{ $vuln->url_afetada ?: 'N&atilde;o informado' }}</td></tr>
                        <tr><th>Status</th><td>{{ \App\Models\Vulnerabilidade::STATUS_LABELS[$vuln->status ?? 'aberto'] ?? 'Aberto' }}</td></tr>
                    </tbody>
                </table>
            @empty
                <div class="empty">Nenhum item afetado foi registrado.</div>
            @endforelse
        </section>

        <section>
            <h2><span>7</span> Limita&ccedil;&otilde;es de Escopo</h2>
            <ul>
                @foreach($limitations as $limitation)
                    <li>{{ $limitation }}</li>
                @endforeach
            </ul>
        </section>
    </main>
</body>
</html>
