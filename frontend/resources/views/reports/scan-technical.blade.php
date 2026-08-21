<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Relatório Técnico Vulnix - Scan #{{ $scan->id }}</title>
    <style>
        :root {
            --ink: #111827;
            --muted: #5f6b7a;
            --line: #d9e0ea;
            --soft: #f5f7fb;
            --brand: #0f62fe;
            --critical: #b91c1c;
            --high: #dc2626;
            --medium: #d97706;
            --low: #2563eb;
            --info: #64748b;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            background: #eef2f7;
            color: var(--ink);
            font: 13px/1.45 Arial, Helvetica, sans-serif;
        }

        .report-actions {
            position: sticky;
            top: 0;
            z-index: 10;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            padding: 12px 18px;
            background: rgba(255, 255, 255, 0.94);
            border-bottom: 1px solid var(--line);
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 36px;
            padding: 0 14px;
            border: 1px solid var(--line);
            border-radius: 6px;
            background: #fff;
            color: var(--ink);
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
        }

        .btn-primary {
            border-color: var(--brand);
            background: var(--brand);
            color: #fff;
        }

        .page {
            width: min(100%, 980px);
            margin: 24px auto;
            padding: 42px;
            background: #fff;
            box-shadow: 0 18px 50px rgba(15, 23, 42, 0.12);
        }

        .topline {
            display: flex;
            justify-content: space-between;
            gap: 24px;
            border-bottom: 3px solid var(--ink);
            padding-bottom: 18px;
        }

        .brand {
            font-size: 22px;
            font-weight: 900;
            letter-spacing: 0;
            color: #ef4444;
        }

        h1 {
            margin: 18px 0 6px;
            font-size: 28px;
            line-height: 1.12;
        }

        .subtitle {
            margin: 0;
            color: var(--muted);
            font-size: 14px;
        }

        .meta-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 10px;
            margin: 24px 0;
        }

        .meta-card {
            border: 1px solid var(--line);
            border-radius: 8px;
            padding: 12px;
            background: var(--soft);
        }

        .label {
            display: block;
            margin-bottom: 4px;
            color: var(--muted);
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
        }

        .value {
            font-weight: 800;
            word-break: break-word;
        }

        section {
            margin-top: 28px;
            break-inside: avoid;
        }

        h2 {
            display: flex;
            gap: 10px;
            align-items: baseline;
            margin: 0 0 12px;
            padding-bottom: 8px;
            border-bottom: 1px solid var(--line);
            font-size: 17px;
            text-transform: uppercase;
        }

        h2 span {
            color: var(--brand);
            font-size: 14px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
        }

        th, td {
            border: 1px solid var(--line);
            padding: 9px 10px;
            text-align: left;
            vertical-align: top;
        }

        th {
            background: var(--soft);
            font-size: 11px;
            text-transform: uppercase;
        }

        .severity-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 8px;
        }

        .severity-box {
            border: 1px solid var(--line);
            border-left-width: 4px;
            border-radius: 8px;
            padding: 12px;
            background: #fff;
        }

        .severity-box strong {
            display: block;
            font-size: 24px;
            line-height: 1;
        }

        .critical { border-left-color: var(--critical); color: var(--critical); }
        .high { border-left-color: var(--high); color: var(--high); }
        .medium { border-left-color: var(--medium); color: var(--medium); }
        .low { border-left-color: var(--low); color: var(--low); }
        .info { border-left-color: var(--info); color: var(--info); }

        .finding {
            margin-top: 14px;
            border: 1px solid var(--line);
            border-radius: 8px;
            overflow: hidden;
            break-inside: avoid;
        }

        .finding-head {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            padding: 12px;
            background: var(--soft);
            border-bottom: 1px solid var(--line);
        }

        .finding-title {
            margin: 0;
            font-size: 15px;
        }

        .badge {
            display: inline-block;
            white-space: nowrap;
            border-radius: 999px;
            padding: 3px 9px;
            background: #e5e7eb;
            color: #111827;
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
        }

        .finding-body {
            padding: 12px;
        }

        pre {
            max-width: 100%;
            margin: 8px 0 0;
            padding: 10px;
            overflow-wrap: anywhere;
            white-space: pre-wrap;
            border: 1px solid var(--line);
            border-radius: 6px;
            background: #f3f4f6;
            color: #111827;
            font: 11px/1.45 Consolas, Monaco, monospace;
        }

        .empty {
            padding: 14px;
            border: 1px dashed var(--line);
            border-radius: 8px;
            color: var(--muted);
            background: var(--soft);
        }

        .timeline {
            margin: 0;
            padding-left: 18px;
        }

        .timeline li {
            margin: 0 0 10px;
        }

        .notice {
            padding: 12px;
            border: 1px solid #bfdbfe;
            border-left: 4px solid var(--brand);
            border-radius: 8px;
            background: #eff6ff;
            color: #1e3a8a;
        }

        @page {
            size: A4;
            margin: 14mm;
        }

        @media print {
            body {
                background: #fff;
                color: #000;
                font-size: 11px;
            }

            .report-actions {
                display: none;
            }

            .page {
                width: auto;
                margin: 0;
                padding: 0;
                box-shadow: none;
            }

            a {
                color: #000;
                text-decoration: none;
            }

            section {
                break-inside: avoid;
            }
        }
    </style>
</head>
<body>
    <div class="report-actions">
        <button class="btn" type="button" onclick="window.close()">Fechar relatório</button>
        <button class="btn btn-primary" type="button" onclick="window.print()">Baixar PDF</button>
    </div>

    <main class="page">
        <div class="topline">
            <div>
                <div class="brand">VULNIX</div>
                <h1>Relat&oacute;rio T&eacute;cnico de Achados Vulnix</h1>
                <p class="subtitle">Evid&ecirc;ncia, contexto de reprodu&ccedil;&atilde;o e orienta&ccedil;&atilde;o de corre&ccedil;&atilde;o para times t&eacute;cnicos.</p>
            </div>
            <div>
                <span class="label">Scan</span>
                <div class="value">#{{ $scan->id }}</div>
            </div>
        </div>

        <div class="meta-grid">
            <div class="meta-card">
                <span class="label">Alvo</span>
                <div class="value">{{ $scan->target?->url ?? 'Alvo removido' }}</div>
            </div>
            <div class="meta-card">
                <span class="label">Perfil</span>
                <div class="value">{{ $scan->tipo_label }}</div>
            </div>
            <div class="meta-card">
                <span class="label">Gerado em</span>
                <div class="value">{{ $generatedAt->format('d/m/Y H:i:s') }}</div>
            </div>
            <div class="meta-card">
                <span class="label">Risco</span>
                <div class="value">{{ $risk }}</div>
            </div>
        </div>

        <section>
            <h2><span>1</span> Resumo T&eacute;cnico</h2>
            <p>Contagens, severidade e sa&uacute;de do scan antes da triagem.</p>
            <div class="severity-grid">
                @foreach(['critical' => 'Crítica', 'high' => 'Alta', 'medium' => 'Média', 'low' => 'Baixa', 'info' => 'Info'] as $key => $label)
                    <div class="severity-box {{ $key }}">
                        <strong>{{ $severityCounts[$key] ?? 0 }}</strong>
                        <span>{{ $label }}</span>
                    </div>
                @endforeach
            </div>
        </section>

        <section>
            <h2><span>2</span> Contexto ISO/IEC 27001 e Tratamento do Risco</h2>
            <p class="notice">
                Este relatório apoia atividades de gestão de vulnerabilidades, registro de evidências e tratamento de riscos.
                Ele não substitui, por si só, a documentação completa de um SGSI nem declara conformidade/certificação ISO/IEC 27001.
            </p>
            <table>
                <tbody>
                    <tr><th>Responsável pela análise</th><td>{{ $governance['analyst'] }}</td></tr>
                    <tr><th>Classificação do ativo</th><td>{{ $governance['asset_classification'] }}</td></tr>
                    <tr><th>Impacto</th><td>{{ $governance['impact'] }}</td></tr>
                    <tr><th>Probabilidade</th><td>{{ $governance['probability'] }}</td></tr>
                    <tr><th>Risco antes da correção</th><td>{{ $governance['risk_before'] }}</td></tr>
                    <tr><th>Risco após correção</th><td>{{ $governance['risk_after'] }}</td></tr>
                    <tr><th>Plano de tratamento</th><td>{{ $governance['treatment_plan'] }}</td></tr>
                    <tr><th>Prazo recomendado</th><td>{{ $governance['deadline'] }}</td></tr>
                    <tr><th>Status da ação corretiva</th><td>{{ $governance['corrective_status'] }}</td></tr>
                    <tr><th>Evidência de reteste</th><td>{{ $governance['retest_evidence'] }}</td></tr>
                    <tr>
                        <th>Referências ISO/IEC 27001</th>
                        <td>{{ implode('; ', $governance['iso_references']) }}</td>
                    </tr>
                </tbody>
            </table>
        </section>

        <section>
            <h2><span>3</span> Execu&ccedil;&atilde;o do Scan</h2>
            <table>
                <tbody>
                    <tr><th>Status</th><td>{{ $scan->status_label }}</td></tr>
                    <tr><th>Início</th><td>{{ $scan->iniciado_em ? $scan->iniciado_em->format('d/m/Y H:i:s') : '-' }}</td></tr>
                    <tr><th>Fim</th><td>{{ $scan->finalizado_em ? $scan->finalizado_em->format('d/m/Y H:i:s') : '-' }}</td></tr>
                    <tr><th>Duração</th><td>{{ $duration }}</td></tr>
                    <tr><th>Total de achados</th><td>{{ $vulnerabilities->count() }}</td></tr>
                </tbody>
            </table>
        </section>

        <section>
            <h2><span>4</span> Estat&iacute;sticas do Scan</h2>
            <table>
                <tbody>
                    <tr><th>Requisições enviadas</th><td>{{ number_format((int) ($metrics['req_count'] ?? 0)) }}</td></tr>
                    <tr><th>Taxa de requisições</th><td>{{ (float) ($metrics['req_rate'] ?? 0) }} req/s</td></tr>
                    <tr><th>Resposta média</th><td>{{ (int) ($metrics['resp_time'] ?? 0) }} ms</td></tr>
                    <tr><th>Itens identificados</th><td>{{ $identifiedCount }}</td></tr>
                    <tr><th>Serviços de rede</th><td>{{ count($networkServices) }}</td></tr>
                    <tr><th>URLs mapeadas</th><td>{{ count($mappedUrls) }}</td></tr>
                </tbody>
            </table>
        </section>

        <section>
            <h2><span>5</span> Achados com Evid&ecirc;ncia</h2>
            @forelse($vulnerabilities as $vuln)
                <article class="finding">
                    <div class="finding-head">
                        <div>
                            <h3 class="finding-title">{{ $vuln->nome }}</h3>
                            <div>{{ $vuln->url_afetada ?: 'URL não informada' }}</div>
                        </div>
                        <div>
                            <span class="badge">{{ $vuln->severidade_label }}</span>
                            @if($vuln->cve_id)
                                <span class="badge">{{ $vuln->cve_id }}</span>
                            @endif
                        </div>
                    </div>
                    <div class="finding-body">
                        <span class="label">Descrição</span>
                        <p>{{ \App\Support\VulnContentLocalizer::localize($vuln->descricao, $vuln, 'description') ?: 'Sem descrição fornecida pelo motor.' }}</p>

                        <span class="label">Evidência técnica</span>
                        <pre>{{ $vuln->evidencia ?: 'Sem evidência técnica estruturada.' }}</pre>

                        <span class="label">Orientação de correção</span>
                        <p>{{ \App\Support\VulnContentLocalizer::localize($vuln->sugestao_ia, $vuln, 'remediation') ?: 'Sem recomendação estruturada fornecida pelo motor.' }}</p>

                        <table>
                            <tbody>
                                <tr><th>Impacto</th><td>{{ $governance['impact'] }}</td></tr>
                                <tr><th>Probabilidade</th><td>{{ $governance['probability'] }}</td></tr>
                                <tr><th>Plano de tratamento</th><td>Corrigir este achado conforme a recomendação técnica e validar por reteste.</td></tr>
                                <tr><th>Prazo recomendado</th><td>{{ $governance['deadline'] }}</td></tr>
                                <tr><th>Status da ação corretiva</th><td>{{ $vuln->status ? \App\Models\Vulnerabilidade::STATUS_LABELS[$vuln->status] ?? $vuln->status : 'Aberto' }}</td></tr>
                                <tr><th>Evidência de reteste</th><td>{{ $vuln->status === 'corrigido' ? 'Marcado como corrigido; anexar evidência técnica do reteste.' : 'Pendente de reteste.' }}</td></tr>
                            </tbody>
                        </table>
                    </div>
                </article>
            @empty
                <div class="empty">Nenhum achado registrado para esta varredura.</div>
            @endforelse
        </section>

        <section>
            <h2><span>6</span> Evid&ecirc;ncias de Request e Response</h2>
            <p>Pares request/response representativos ligados a achados ou cobertura.</p>
            @forelse($requestResponseEvidence as $item)
                <article class="finding">
                    <div class="finding-head">
                        <div>
                            <h3 class="finding-title">{{ $item['title'] }}</h3>
                            <div>{{ $item['url'] ?: 'URL não informada' }}</div>
                        </div>
                        <span class="badge">{{ $item['severity'] }}</span>
                    </div>
                    <div class="finding-body">
                        <pre>{{ $item['evidence'] }}</pre>
                    </div>
                </article>
            @empty
                <div class="empty">Nenhum par request/response estruturado foi registrado pelo motor para este scan.</div>
            @endforelse
        </section>

        <section>
            <h2><span>7</span> Timeline de Atividade</h2>
            <ol class="timeline">
                @foreach($timeline as $item)
                    <li>
                        <strong>{{ $item['when'] ? $item['when']->format('d/m/Y H:i:s') : '-' }} - {{ $item['title'] }}</strong><br>
                        {{ $item['description'] }}
                    </li>
                @endforeach
            </ol>
        </section>
    </main>
</body>
</html>
