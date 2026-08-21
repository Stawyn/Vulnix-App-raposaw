<?php

namespace App\Services\Reports;

use App\Models\Scan;
use App\Support\UserFacingSanitizer;
use App\Support\VulnContentLocalizer;
use App\Models\Vulnerabilidade;
use App\Services\Scans\ScanDisplayService;
use Illuminate\Support\Collection;

class ScanReportService
{
    private const SEVERITY_RANK = [
        'critical' => 1,
        'high' => 2,
        'medium' => 3,
        'low' => 4,
        'info' => 5,
    ];

    public function dataFor(Scan $scan): array
    {
        $scan->loadMissing([
            'target',
            'vulnerabilidades.evidences',
            'vulnerabilidades.vulnerabilityType',
        ]);

        $vulnerabilities = $scan->vulnerabilidades
            ->sortBy(fn (Vulnerabilidade $vulnerability) => self::SEVERITY_RANK[$vulnerability->severidade] ?? 99)
            ->values();

        $severityCounts = array_merge([
            'critical' => 0,
            'high' => 0,
            'medium' => 0,
            'low' => 0,
            'info' => 0,
        ], $vulnerabilities->countBy('severidade')->toArray());

        $rows = $vulnerabilities
            ->map(fn (Vulnerabilidade $vulnerability) => $this->vulnerabilityRow($vulnerability))
            ->values();

        $readyEvidence = $rows->where('has_evidence', true)->count();
        $affectedUrls = $vulnerabilities
            ->pluck('url_afetada')
            ->filter(fn ($url) => is_string($url) && trim($url) !== '')
            ->unique()
            ->count();

        return [
            'scan' => $scan,
            'target' => $scan->target,
            'generatedAt' => now(),
            'severityCounts' => $severityCounts,
            'risk' => $this->riskSummary($severityCounts),
            'vulnerabilityRows' => $rows,
            'topPriorities' => $rows
                ->filter(fn (array $row) => in_array($row['severity'], ['critical', 'high'], true))
                ->take(5)
                ->values(),
            'summary' => [
                'total' => $vulnerabilities->count(),
                'open' => $vulnerabilities->where('status', 'aberto')->count(),
                'corrected' => $vulnerabilities->where('status', 'corrigido')->count(),
                'falsePositive' => $vulnerabilities->where('status', 'falso_positivo')->count(),
                'ignored' => $vulnerabilities->where('status', 'ignorado')->count(),
                'readyEvidence' => $readyEvidence,
                'pendingEvidence' => max(0, $vulnerabilities->count() - $readyEvidence),
                'affectedUrls' => $affectedUrls,
            ],
        ];
    }

    private function vulnerabilityRow(Vulnerabilidade $vulnerability): array
    {
        $hasEvidence = $this->hasEvidence($vulnerability);

        return [
            'model' => $vulnerability,
            'severity' => $vulnerability->severidade,
            'severity_label' => $vulnerability->severidade_label,
            'severity_color' => $vulnerability->severidade_cor,
            'status_label' => Vulnerabilidade::STATUS_LABELS[$vulnerability->status ?? 'aberto'] ?? 'Aberto',
            'has_evidence' => $hasEvidence,
            'validation_label' => $hasEvidence ? 'Evidencia coletada' : 'Pendente de validacao',
            'confidence_label' => ($confidence = VulnContentLocalizer::displayConfidence($vulnerability)) !== null
                ? $confidence . '%'
                : 'Nao informado',
            'classification' => $this->classification($vulnerability),
            'source_label' => $this->sourceLabel($vulnerability),
            'display_name' => VulnContentLocalizer::localize($vulnerability->nome, $vulnerability, 'name'),
            'description' => VulnContentLocalizer::localize($vulnerability->descricao, $vulnerability, 'description'),
            'evidence_text' => $this->evidenceText($vulnerability),
            'remediation' => $this->remediationFor($vulnerability),
        ];
    }

    private function hasEvidence(Vulnerabilidade $vulnerability): bool
    {
        if (is_string($vulnerability->evidencia) && trim($vulnerability->evidencia) !== '') {
            return true;
        }

        return $vulnerability->evidences instanceof Collection && $vulnerability->evidences->isNotEmpty();
    }

    private function classification(Vulnerabilidade $vulnerability): string
    {
        $parts = array_filter([
            $vulnerability->cve_id ?: null,
            $vulnerability->cwe_id ?: null,
            $vulnerability->vulnerabilityType?->nome ?: null,
        ]);

        return $parts ? implode(' / ', $parts) : 'Nao classificada pelo motor';
    }

    private function sourceLabel(Vulnerabilidade $vulnerability): string
    {
        $sources = is_array($vulnerability->fontes) ? array_filter($vulnerability->fontes) : [];
        if ($sources) {
            return implode(' + ', array_map(
                fn ($source) => UserFacingSanitizer::sourceLabel((string) $source),
                $sources
            ));
        }

        return $vulnerability->scan?->tipo_label ?? 'Motor Vulnix';
    }

    private function evidenceText(Vulnerabilidade $vulnerability): string
    {
        if ($vulnerability->evidences instanceof Collection && $vulnerability->evidences->isNotEmpty()) {
            return $vulnerability->evidences
                ->map(function ($evidence): string {
                    $lines = array_filter([
                        UserFacingSanitizer::sourceLabel((string) ($evidence->source_key ?? ''))
                            . ': ' . ($evidence->external_name ?: $evidence->external_id ?: 'Achado tecnico'),
                        $evidence->affected_url ? 'URL: ' . $evidence->affected_url : null,
                        $evidence->parameter_key ? 'Parametro: ' . $evidence->parameter_key : null,
                        $evidence->evidence ? 'Evidencia: ' . (UserFacingSanitizer::sanitize((string) $evidence->evidence) ?? '[detalhe técnico]') : null,
                    ]);

                    $metadataLines = method_exists($evidence, 'technicalMetadataLines')
                        ? $evidence->technicalMetadataLines(12)
                        : [];

                    $lines = array_merge($lines, $metadataLines);

                    return implode("\n", $lines);
                })
                ->filter()
                ->implode("\n\n");
        }

        if (is_string($vulnerability->evidencia) && trim($vulnerability->evidencia) !== '') {
            return UserFacingSanitizer::sanitize(trim($vulnerability->evidencia))
                ?? 'Evidência técnica disponível no painel de detalhes.';
        }

        return 'O motor ainda nao forneceu request/response, payload ou prova estruturada. Validar manualmente antes de reportar como confirmado.';
    }

    private function remediationFor(Vulnerabilidade $vulnerability): string
    {
        $raw = '';
        if (is_string($vulnerability->sugestao_ia) && trim($vulnerability->sugestao_ia) !== '') {
            $raw = trim($vulnerability->sugestao_ia);
        } elseif ($vulnerability->evidences instanceof Collection) {
            $evidenceRemediation = $vulnerability->evidences->pluck('remediation')->filter()->first();
            if (is_string($evidenceRemediation) && trim($evidenceRemediation) !== '') {
                $raw = trim($evidenceRemediation);
            }
        }

        if ($raw === '' && is_string($vulnerability->vulnerabilityType?->remediacao) && trim($vulnerability->vulnerabilityType->remediacao) !== '') {
            $raw = trim($vulnerability->vulnerabilityType->remediacao);
        }

        if ($raw !== '') {
            return VulnContentLocalizer::localize($raw, $vulnerability, 'remediation');
        }

        return match ($vulnerability->severidade) {
            'critical', 'high' => 'Priorize correcao imediata, valide o endpoint afetado, aplique mitigacao temporaria e execute reteste apos o ajuste.',
            'medium' => 'Avalie impacto no contexto do negocio, corrija a configuracao ou codigo afetado e reteste para confirmar a remediacao.',
            'low' => 'Planeje correcao em ciclo regular e confirme se a exposicao nao aumenta o risco combinado com outros achados.',
            default => 'Revise o achado, confirme relevancia operacional e mantenha evidencia para historico de seguranca.',
        };
    }

    private function riskSummary(array $counts): array
    {
        if (($counts['critical'] ?? 0) > 0) {
            return ['label' => 'Critico', 'class' => 'critical', 'description' => 'Ha achados criticos que podem permitir comprometimento direto ou impacto severo.'];
        }

        if (($counts['high'] ?? 0) > 0) {
            return ['label' => 'Alto', 'class' => 'high', 'description' => 'Ha achados de alta prioridade que exigem correcao rapida e reteste.'];
        }

        if (($counts['medium'] ?? 0) > 0) {
            return ['label' => 'Medio', 'class' => 'medium', 'description' => 'Ha riscos relevantes que devem entrar no proximo ciclo de correcao.'];
        }

        if (($counts['low'] ?? 0) > 0 || ($counts['info'] ?? 0) > 0) {
            return ['label' => 'Baixo', 'class' => 'low', 'description' => 'Foram encontrados pontos de baixa severidade ou informativos.'];
        }

        return ['label' => 'Sem achados', 'class' => 'clean', 'description' => 'Nenhuma vulnerabilidade foi registrada nesta varredura.'];
    }

    public function typedDataFor(Scan $scan, ScanDisplayService $display): array
    {
        $scan->loadMissing(['target', 'vulnerabilidades.evidences', 'vulnerabilidades.vulnerabilityType']);

        $vulnerabilities = $scan->vulnerabilidades
            ->sortBy(fn (Vulnerabilidade $vulnerability) => self::SEVERITY_RANK[$vulnerability->severidade] ?? 99)
            ->values();

        $severityCounts = array_merge([
            'critical' => 0,
            'high' => 0,
            'medium' => 0,
            'low' => 0,
            'info' => 0,
        ], $vulnerabilities->countBy('severidade')->toArray());

        $riskLabel = $this->riskLabelFromSeverity($severityCounts, $scan);
        $metrics = $scan->configuracoes['progress_metrics'] ?? [];
        $mappedUrls = $display->mappedUrlsFallback($scan, (array) ($metrics['mapped_urls'] ?? []));
        $networkServices = $display->isNetworkScan($scan) ? $display->networkServices($scan->id) : [];
        $identifiedCount = $display->identifiedCount($scan, $mappedUrls, $networkServices);
        $findingsCount = $vulnerabilities->count();

        return [
            'scan' => $scan,
            'vulnerabilities' => $vulnerabilities,
            'severityCounts' => $severityCounts,
            'risk' => $riskLabel,
            'metrics' => $metrics,
            'mappedUrls' => $mappedUrls,
            'networkServices' => $networkServices,
            'identifiedCount' => $identifiedCount,
            'duration' => $display->duration($scan),
            'requestResponseEvidence' => $this->requestResponseEvidence($vulnerabilities),
            'timeline' => $this->timeline($scan),
            'governance' => $this->governanceContext($riskLabel, $findingsCount),
            'limitations' => $this->scopeLimitations($scan, $metrics, $mappedUrls, $networkServices),
            'httpDistribution' => $this->httpDistribution($mappedUrls, $vulnerabilities),
            'coverageQuality' => $this->coverageQuality($scan, $identifiedCount, $findingsCount),
            'businessRisk' => $this->businessRisk($riskLabel, $findingsCount, $identifiedCount),
            'actionPlan' => $this->actionPlan($severityCounts, $riskLabel),
            'generatedAt' => now(),
        ];
    }

    private function riskLabelFromSeverity(array $counts, Scan $scan): string
    {
        if (($counts['critical'] ?? 0) > 0) {
            return 'Critico';
        }

        if (($counts['high'] ?? 0) > 0) {
            return 'Alto';
        }

        if (($counts['medium'] ?? 0) > 0) {
            return 'Medio';
        }

        if (($counts['low'] ?? 0) > 0) {
            return 'Baixo';
        }

        if (($counts['info'] ?? 0) > 0) {
            return 'Informativo';
        }

        return $scan->status === 'concluido' ? 'Sem achados' : 'Indefinido';
    }

    private function timeline(Scan $scan): array
    {
        $items = [];

        $items[] = [
            'when' => $scan->created_at,
            'title' => 'Varredura registrada',
            'description' => 'Scan criado no Vulnix com o perfil ' . $scan->tipo_label . '.',
        ];

        if ($scan->iniciado_em) {
            $items[] = [
                'when' => $scan->iniciado_em,
                'title' => 'Execucao iniciada',
                'description' => 'O motor de varredura recebeu o job e iniciou a coleta tecnica.',
            ];
        }

        if (!empty($scan->configuracoes['last_message'])) {
            $items[] = [
                'when' => $scan->updated_at,
                'title' => 'Ultima mensagem do motor',
                'description' => (string) (UserFacingSanitizer::sanitizeMotorMessage((string) $scan->configuracoes['last_message']) ?? 'Atualização do motor.'),
            ];
        }

        if (!empty($scan->configuracoes['last_error'])) {
            $items[] = [
                'when' => $scan->updated_at,
                'title' => 'Erro registrado',
                'description' => (string) (UserFacingSanitizer::sanitizeCapabilityMessage((string) $scan->configuracoes['last_error']) ?? 'Falha na varredura.'),
            ];
        }

        if ($scan->finalizado_em) {
            $items[] = [
                'when' => $scan->finalizado_em,
                'title' => 'Execucao finalizada',
                'description' => 'Status final: ' . $scan->status_label . '.',
            ];
        }

        usort($items, fn (array $a, array $b) => ($a['when']?->timestamp ?? 0) <=> ($b['when']?->timestamp ?? 0));

        return $items;
    }

    private function requestResponseEvidence(Collection $vulnerabilities): array
    {
        return $vulnerabilities
            ->filter(fn (Vulnerabilidade $vuln) => trim($this->evidenceText($vuln)) !== '')
            ->take(12)
            ->map(fn (Vulnerabilidade $vuln) => [
                'title' => $vuln->nome,
                'url' => $vuln->url_afetada,
                'severity' => $vuln->severidade_label,
                'evidence' => $this->evidenceText($vuln),
            ])
            ->values()
            ->all();
    }

    private function governanceContext(string $risk, int $findingsCount): array
    {
        $impact = match ($risk) {
            'Critico' => 'Muito alto',
            'Alto' => 'Alto',
            'Medio' => 'Medio',
            'Baixo' => 'Baixo',
            default => 'Informativo',
        };

        $probability = match ($risk) {
            'Critico', 'Alto' => 'Alta',
            'Medio' => 'Media',
            'Baixo' => 'Baixa',
            default => 'Nao aplicavel',
        };

        $deadline = match ($risk) {
            'Critico' => 'Ate 7 dias',
            'Alto' => 'Ate 15 dias',
            'Medio' => 'Ate 30 dias',
            'Baixo' => 'Ate 60 dias',
            default => 'Conforme revisao tecnica',
        };

        return [
            'analyst' => 'Equipe tecnica Vulnix',
            'asset_classification' => 'Nao classificado no sistema',
            'impact' => $impact,
            'probability' => $probability,
            'risk_before' => $risk,
            'risk_after' => 'A definir apos correcao e reteste',
            'treatment_plan' => $findingsCount > 0
                ? 'Tratar os achados por prioridade de severidade, aplicar as correcoes recomendadas e executar reteste tecnico para confirmar mitigacao.'
                : 'Manter monitoramento periodico e reexecutar varreduras conforme politica interna.',
            'deadline' => $deadline,
            'corrective_status' => $findingsCount > 0 ? 'Pendente de tratamento' : 'Sem acao corretiva pendente',
            'retest_evidence' => 'Nao registrada neste relatorio. Deve ser anexada apos nova varredura de validacao.',
            'iso_references' => [
                'Gestao de vulnerabilidades tecnicas',
                'Inventario e classificacao de ativos',
                'Avaliacao e tratamento de riscos de seguranca da informacao',
                'Registro de evidencias e melhoria continua do SGSI',
            ],
        ];
    }

    private function httpDistribution(array $mappedUrls, Collection $vulnerabilities): array
    {
        $urls = collect($mappedUrls)
            ->merge($vulnerabilities->pluck('url_afetada'))
            ->filter()
            ->unique()
            ->values();

        return [
            'http' => $urls->filter(fn (string $url) => str_starts_with(strtolower($url), 'http://'))->count(),
            'https' => $urls->filter(fn (string $url) => str_starts_with(strtolower($url), 'https://'))->count(),
            'other' => $urls->filter(fn (string $url) => !str_starts_with(strtolower($url), 'http://') && !str_starts_with(strtolower($url), 'https://'))->count(),
            'total' => $urls->count(),
        ];
    }

    private function coverageQuality(Scan $scan, int $identifiedCount, int $findingsCount): array
    {
        $statusScore = $scan->status === 'concluido' ? 40 : 15;
        $coverageScore = min(40, $identifiedCount * 4);
        $evidenceScore = $findingsCount > 0 ? 20 : 10;
        $score = min(100, $statusScore + $coverageScore + $evidenceScore);

        return [
            'score' => $score,
            'label' => match (true) {
                $score >= 80 => 'Alta',
                $score >= 55 => 'Media',
                default => 'Baixa',
            },
            'summary' => $score >= 80
                ? 'Boa quantidade de sinais tecnicos coletados para apoiar priorizacao.'
                : 'Cobertura deve ser complementada com novas varreduras, autenticacao ou escopo ampliado.',
        ];
    }

    private function businessRisk(string $risk, int $findingsCount, int $identifiedCount): string
    {
        if (in_array($risk, ['Critico', 'Alto'], true)) {
            return "Ha risco relevante para continuidade, exposicao de dados ou exploracao externa. Priorizar tratamento dos {$findingsCount} achados sobre os {$identifiedCount} itens identificados.";
        }

        if ($risk === 'Medio') {
            return 'Existem sinais que justificam correcao planejada e acompanhamento por responsavel tecnico.';
        }

        if ($risk === 'Baixo' || $risk === 'Informativo') {
            return 'O scan indica risco reduzido ou informativo, mas recomenda-se manter monitoramento e retestes periodicos.';
        }

        return 'Nao foram encontrados sinais suficientes para classificacao executiva conclusiva.';
    }

    private function actionPlan(array $severityCounts, string $risk): array
    {
        if ($risk === 'Sem achados') {
            return ['Manter varreduras recorrentes e revisar escopo antes de mudancas significativas.'];
        }

        $items = [];

        if (($severityCounts['critical'] ?? 0) > 0 || ($severityCounts['high'] ?? 0) > 0) {
            $items[] = 'Tratar achados criticos e altos antes de novas entregas ou exposicoes publicas.';
        }

        if (($severityCounts['medium'] ?? 0) > 0) {
            $items[] = 'Planejar correcao dos achados medios no ciclo atual de manutencao.';
        }

        if (($severityCounts['low'] ?? 0) > 0 || ($severityCounts['info'] ?? 0) > 0) {
            $items[] = 'Registrar achados baixos/informativos para hardening e melhoria continua.';
        }

        $items[] = 'Executar reteste apos correcoes e anexar evidencia ao historico do scan.';

        return $items;
    }

    private function scopeLimitations(Scan $scan, array $metrics, array $mappedUrls, array $networkServices): array
    {
        $limitations = [
            'O relatorio representa o estado observado no momento da varredura.',
            'Resultados dependem da disponibilidade do alvo, rede, permissao e perfil escolhido.',
        ];

        if ((int) ($metrics['req_count'] ?? 0) === 0 && count($mappedUrls) === 0 && count($networkServices) === 0) {
            $limitations[] = 'Nao ha telemetria detalhada de requisicoes/caminhos para este scan.';
        }

        if ($scan->status !== 'concluido') {
            $limitations[] = 'A varredura nao terminou como concluida; resultados podem estar incompletos.';
        }

        return $limitations;
    }
}
