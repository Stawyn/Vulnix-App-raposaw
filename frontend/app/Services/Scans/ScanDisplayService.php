<?php

namespace App\Services\Scans;

use App\Models\Scan;
use App\Models\Vulnerabilidade;
use App\Repositories\VulnerabilityRepository;

/**
 * Montador de dados visuais do Scan Detail.
 *
 * Explicacao leiga: prepara informacoes que existem so para a tela ficar clara,
 * como duracao, arvore de URLs, contagem de servicos identificados e fallback
 * quando o backend ainda nao mandou tudo pronto.
 */
class ScanDisplayService
{
    public function __construct(private VulnerabilityRepository $vulnerabilities)
    {
    }

    public function duration(Scan $scan): string
    {
        $durationStart = $scan->iniciado_em ?: ($scan->finalizado_em ? $scan->created_at : null);
        if (!$durationStart) {
            return '-';
        }

        $start = \Carbon\Carbon::parse($durationStart);
        $end = $scan->finalizado_em ? \Carbon\Carbon::parse($scan->finalizado_em) : \Carbon\Carbon::now();
        $diff = $start->diff($end);

        $parts = [];
        if ($diff->h > 0) {
            $parts[] = "{$diff->h}h";
        }
        if ($diff->i > 0) {
            $parts[] = "{$diff->i}m";
        }
        $parts[] = "{$diff->s}s";

        return implode(' ', $parts);
    }

    /**
     * @return array{rate: float, previous_req_count: int, previous_poll_at: float}
     */
    public function effectiveReqRate(
        float $reportedRate,
        int $reqCount,
        ?int $previousReqCount,
        ?float $previousPollAt,
        ?float $pollAt = null,
    ): array {
        $pollAt ??= microtime(true);

        if ($reportedRate > 0) {
            return [
                'rate' => $reportedRate,
                'previous_req_count' => $reqCount,
                'previous_poll_at' => $pollAt,
            ];
        }

        $derived = 0.0;
        if ($previousReqCount !== null && $previousPollAt !== null && $reqCount > $previousReqCount) {
            $elapsed = $pollAt - $previousPollAt;
            if ($elapsed >= 1.0) {
                $derived = round(($reqCount - $previousReqCount) / $elapsed, 1);
            }
        }

        return [
            'rate' => $derived,
            'previous_req_count' => $reqCount,
            'previous_poll_at' => $pollAt,
        ];
    }

    public function formatReqRateDisplay(float $effectiveRate, int $reqCount, bool $isDerived = false): string
    {
        if ($effectiveRate > 0) {
            $label = number_format($effectiveRate, 1) . ' req/s';
            return $isDerived ? "~{$label}" : $label;
        }

        if ($reqCount > 0) {
            return 'Aguardando amostra';
        }

        return 'Não reportado';
    }

    public function isNetworkScan(Scan $scan): bool
    {
        return in_array($scan->tipo_scan, ['nmap', 'rapido', 'full'], true);
    }

    public function isWebAuditScan(Scan $scan): bool
    {
        return in_array($scan->tipo_scan, ['owasp', 'owaspr', 'owasp_owaspr'], true);
    }

    public function pathMetricLabel(Scan $scan): string
    {
        return match (true) {
            $scan->tipo_scan === 'subdomain' => 'Subdomínios identificados',
            $this->isNetworkScan($scan) => 'Serviços abertos',
            default => 'Caminhos identificados',
        };
    }

    public function networkServices(int $scanId): array
    {
        return Vulnerabilidade::where('scan_id', $scanId)
            ->orderBy('id')
            ->get()
            ->map(fn (Vulnerabilidade $vuln) => $this->networkServiceFromVulnerability($vuln))
            ->filter()
            ->unique(fn (array $item) => $item['host'] . ':' . $item['port'] . '/' . $item['protocol'])
            ->values()
            ->all();
    }

    /**
     * User-facing label for the port range used in a network scan.
     * Prefers explicit configuracoes.ports_range; otherwise infers from tipo_scan.
     */
    public function portsProfileLabel(Scan $scan): string
    {
        $config = is_array($scan->configuracoes) ? $scan->configuracoes : [];
        $portsRange = trim((string) ($config['ports_range'] ?? ''));

        if ($portsRange !== '') {
            return $this->labelForPortsRangeValue($portsRange);
        }

        return match ($scan->tipo_scan) {
            'full' => '1–65535 portas todas',
            'nmap' => 'Top 1000',
            'rapido' => 'Portas comuns',
            default => '—',
        };
    }

    private function labelForPortsRangeValue(string $portsRange): string
    {
        if (str_starts_with($portsRange, 'p:')) {
            $port = trim(substr($portsRange, 2));

            return $port !== '' ? 'Porta ' . $port : 'Porta do alvo';
        }

        return match ($portsRange) {
            'all', '1-65535', '1–65535' => '1–65535 portas todas',
            'top1000' => 'Top 1000',
            'none' => 'Porta do alvo',
            default => $portsRange,
        };
    }

    /**
     * @param  array<int, array{host: string, port: string, protocol: string, service: string, severity: string, name: string, evidence: string|null}>  $networkServices
     * @param  array<string, int>  $severityCounts
     * @return array{
     *     open_ports: int,
     *     hosts: int,
     *     http_confirmed: int,
     *     relevant_findings: int,
     *     total_findings: int,
     *     latency_ms: int|null,
     *     latency_label: string,
     *     duration: string,
     *     ports_profile: string,
     *     timing_label: string,
     *     port_rows: list<array{port: string, protocol: string, service: string, severity: string, host: string}>,
     *     severity_rows: list<array{key: string, label: string, count: int}>
     * }
     */
    public function portScanStatistics(
        Scan $scan,
        array $networkServices,
        array $severityCounts,
        int $respTimeMs,
        string $duration,
        int $totalFindings,
    ): array {
        $config = is_array($scan->configuracoes) ? $scan->configuracoes : [];
        $timing = (string) ($config['timing_template'] ?? '');

        $portsProfile = $this->portsProfileLabel($scan);

        $timingLabel = match ($timing) {
            'T4' => 'Rápida',
            'T5' => 'Agressiva',
            default => 'Normal',
        };

        $portRows = collect($networkServices)
            ->map(fn (array $svc) => [
                'port' => (string) ($svc['port'] ?? '—'),
                'protocol' => (string) ($svc['protocol'] ?? 'tcp'),
                'service' => (string) ($svc['service'] ?? '—'),
                'severity' => (string) ($svc['severity'] ?? 'Info'),
                'severity_key' => (string) ($svc['severity_key'] ?? 'info'),
                'host' => (string) ($svc['host'] ?? '—'),
            ])
            ->sortBy(fn (array $row) => ctype_digit($row['port']) ? (int) $row['port'] : 99999)
            ->values()
            ->all();

        $severityRows = [];
        foreach (['critical' => 'Crítico', 'high' => 'Alto', 'medium' => 'Médio', 'low' => 'Baixo', 'info' => 'Info'] as $key => $label) {
            $count = (int) ($severityCounts[$key] ?? 0);
            if ($count > 0) {
                $severityRows[] = ['key' => $key, 'label' => $label, 'count' => $count];
            }
        }

        $httpConfirmed = Vulnerabilidade::query()
            ->where('scan_id', $scan->id)
            ->where(function ($query) {
                $query->where('evidencia', 'like', '%HTTP confirmado%')
                    ->orWhere('descricao', 'like', '%HTTP confirmado%');
            })
            ->count();

        $latencyLabel = $respTimeMs > 0 ? $respTimeMs . ' ms' : 'Não medido';

        return [
            'open_ports' => count($networkServices),
            'hosts' => collect($networkServices)->pluck('host')->unique()->count(),
            'http_confirmed' => $httpConfirmed,
            'relevant_findings' => $this->vulnerabilities->countRelevantForScan($scan->id),
            'total_findings' => $totalFindings,
            'latency_ms' => $respTimeMs > 0 ? $respTimeMs : null,
            'latency_label' => $latencyLabel,
            'duration' => $duration,
            'ports_profile' => $portsProfile,
            'timing_label' => $timingLabel,
            'port_rows' => $portRows,
            'severity_rows' => $severityRows,
        ];
    }

    private function networkServiceFromVulnerability(Vulnerabilidade $vuln): ?array
    {
        $nameData = $this->parseServiceName((string) $vuln->nome);
        $locationData = $this->parseServiceLocation((string) ($vuln->url_afetada ?? ''));
        $isNetworkFinding = $this->isNetworkEvidenceFinding((string) $vuln->nome);

        $port = $nameData['port'] ?? ($locationData['explicitPort'] ? $locationData['port'] : null);
        $protocol = $nameData['protocol'] ?? $locationData['protocol'] ?? 'tcp';
        $service = $nameData['service'] ?? $this->inferService($port, $protocol, (string) $vuln->nome);

        if (!$port && $isNetworkFinding && $locationData['defaultPort']) {
            $port = $locationData['defaultPort'];
            $protocol = 'tcp';
            $service = $service ?: $this->inferService($port, $protocol, (string) $vuln->nome);
        }

        if (!$port && str_contains(strtolower((string) $vuln->nome), 'icmp')) {
            $port = '-';
            $protocol = 'icmp';
            $service = 'icmp';
        }

        if (!$port || !$isNetworkFinding) {
            return null;
        }

        return [
            'host' => $locationData['host'] ?: 'Não informado',
            'port' => (string) $port,
            'protocol' => $protocol,
            'service' => $service ?: 'Não informado',
            'severity' => $vuln->severidade_label,
            'severity_key' => $vuln->severidade ?? 'info',
            'name' => $vuln->nome,
            'evidence' => $vuln->evidencia,
        ];
    }

    private function parseServiceName(string $name): array
    {
        if (!preg_match('/(?:Porta Aberta|Open Port):?\s*(\d+)(?:\/([a-z]+))?\s*(?:\(([^)]*)\))?/i', $name, $match)) {
            return [];
        }

        return [
            'port' => $match[1] ?? null,
            'protocol' => strtolower($match[2] ?? 'tcp'),
            'service' => isset($match[3]) && trim($match[3]) !== '' ? trim($match[3]) : null,
        ];
    }

    private function parseServiceLocation(string $raw): array
    {
        $result = [
            'host' => '',
            'port' => null,
            'protocol' => null,
            'defaultPort' => null,
            'explicitPort' => false,
        ];

        if ($raw === '') {
            return $result;
        }

        if (preg_match('/^([^\/\s:]+):(\d+)$/', $raw, $match)) {
            $result['host'] = $match[1];
            $result['port'] = $match[2];
            $result['protocol'] = 'tcp';
            $result['explicitPort'] = true;
            return $result;
        }

        $parsed = @parse_url($raw);
        if (!is_array($parsed)) {
            return $result;
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $result['host'] = (string) ($parsed['host'] ?? $raw);

        if (!empty($parsed['port'])) {
            $result['port'] = (string) $parsed['port'];
            $result['protocol'] = 'tcp';
            $result['explicitPort'] = true;
            return $result;
        }

        if ($scheme === 'https') {
            $result['defaultPort'] = '443';
            $result['protocol'] = 'tcp';
        } elseif ($scheme === 'http') {
            $result['defaultPort'] = '80';
            $result['protocol'] = 'tcp';
        }

        return $result;
    }

    private function inferService(?string $port, string $protocol, string $name): ?string
    {
        $lowerName = strtolower($name);
        if (str_contains($lowerName, 'ssh')) {
            return 'ssh';
        }
        if (str_contains($lowerName, 'ftp')) {
            return 'ftp';
        }
        if (str_contains($lowerName, 'mysql')) {
            return 'mysql';
        }
        if (str_contains($lowerName, 'http')) {
            return 'http';
        }
        if ($protocol === 'icmp') {
            return 'icmp';
        }

        return match ((string) $port) {
            '21' => 'ftp',
            '22' => 'ssh',
            '25' => 'smtp',
            '53' => 'dns',
            '80' => 'http',
            '110' => 'pop3',
            '143' => 'imap',
            '443' => 'https',
            '445' => 'smb',
            '3306' => 'mysql',
            '5432' => 'postgresql',
            '6379' => 'redis',
            '8080' => 'http',
            default => null,
        };
    }

    private function isNetworkEvidenceFinding(string $name): bool
    {
        $lower = strtolower($name);

        foreach ([
            'porta aberta',
            'open port',
            'ssh',
            'ftp',
            'tls',
            'ssl',
            'cipher',
            'icmp',
            'server version',
            'service version',
            'http methods',
            'anonymous login',
            'mysql',
            'postgres',
            'redis',
            'rdp',
            'smb',
            'mongodb',
            'telnet',
            'smtp',
            'dns',
        ] as $term) {
            if (str_contains($lower, $term)) {
                return true;
            }
        }

        return false;
    }

    public function identifiedCount(Scan $scan, array $mappedUrls, array $networkServices): int
    {
        if ($this->isNetworkScan($scan)) {
            return count($networkServices);
        }

        if (count($mappedUrls) > 0 || !in_array($scan->status, ['concluido', 'falhou', 'cancelado'], true)) {
            return count($mappedUrls);
        }

        if ($scan->tipo_scan === 'subdomain' && (int) $scan->total_vulnerabilidades > 0) {
            return (int) $scan->total_vulnerabilidades;
        }

        if ((int) $scan->total_vulnerabilidades > 0) {
            return count($this->vulnerabilities->distinctAffectedUrlsForScan($scan->id));
        }

        return count($mappedUrls);
    }

    public function mappedUrlsFallback(Scan $scan, array $mappedUrls): array
    {
        if (count($mappedUrls) > 0 || (int) $scan->total_vulnerabilidades <= 0) {
            return $mappedUrls;
        }

        return $this->vulnerabilities->distinctAffectedUrlsForScan($scan->id);
    }

    public function buildUrlTree(array $urls): array
    {
        $tree = [];
        foreach ($urls as $url) {
            if (!is_string($url) || $url === '') {
                continue;
            }

            $parsed = @parse_url($url);
            if (!is_array($parsed)) {
                continue;
            }

            $host = $parsed['host'] ?? 'unknown';
            $scheme = $parsed['scheme'] ?? 'http';
            $hostKey = $scheme . '://' . $host;
            $path = trim($parsed['path'] ?? '/', '/');

            $tree[$hostKey] ??= [
                'name' => $host,
                'children' => [],
                'isLeaf' => false,
                'url' => null,
                'method' => null,
            ];

            if ($path === '') {
                $tree[$hostKey]['children']['/'] ??= [
                    'name' => '/',
                    'children' => [],
                    'isLeaf' => true,
                    'url' => $url,
                    'method' => 'GET',
                ];
                continue;
            }

            $segments = explode('/', $path);
            $cursor = &$tree[$hostKey]['children'];

            foreach ($segments as $index => $segment) {
                $isLast = ($index === count($segments) - 1);
                if (!isset($cursor[$segment])) {
                    $cursor[$segment] = [
                        'name' => $segment,
                        'children' => [],
                        'isLeaf' => $isLast,
                        'url' => $isLast ? $url : null,
                        'method' => $isLast ? 'GET' : null,
                    ];
                } elseif ($isLast) {
                    $cursor[$segment]['isLeaf'] = true;
                    $cursor[$segment]['url'] = $url;
                    $cursor[$segment]['method'] = 'GET';
                }
                $cursor = &$cursor[$segment]['children'];
            }
            unset($cursor);
        }

        $sort = function (array &$nodes) use (&$sort): void {
            uasort($nodes, function ($a, $b) {
                if ($a['isLeaf'] === $b['isLeaf']) {
                    return strcmp($a['name'], $b['name']);
                }
                return $a['isLeaf'] ? 1 : -1;
            });

            foreach ($nodes as &$node) {
                if (!empty($node['children'])) {
                    $sort($node['children']);
                }
            }
        };

        $sort($tree);

        return $tree;
    }

    public function showsCoverageIndicators(Scan $scan): bool
    {
        $config = is_array($scan->configuracoes) ? $scan->configuracoes : [];

        return !empty($config['reference_scan']) || !empty($config['test_run']);
    }

    /**
     * @return array<string, string> widget_key => ok|missing|unsupported
     */
    public function dataCoverage(Scan $scan, array $ctx): array
    {
        $status = (string) ($ctx['status'] ?? $scan->status);
        $isFinal = in_array($status, ['concluido', 'falhou', 'cancelado'], true);
        $isNetwork = $this->isNetworkScan($scan);
        $isWeb = !$isNetwork && $scan->tipo_scan !== 'subdomain';
        $isSubdomain = $scan->tipo_scan === 'subdomain';
        $isFull = $scan->tipo_scan === 'owasp_owaspr';

        $totalVulns = (int) ($ctx['totalVulns'] ?? 0);
        $reqCount = (int) ($ctx['reqCount'] ?? 0);
        $effectiveReqRate = (float) ($ctx['effectiveReqRate'] ?? 0);
        $respTime = (int) ($ctx['respTime'] ?? 0);
        $identifiedCount = (int) ($ctx['identifiedCount'] ?? 0);
        $logs = (array) ($ctx['logs'] ?? []);
        $sevs = (array) ($ctx['sevs'] ?? []);
        $duration = (string) ($ctx['duration'] ?? '-');
        $hasStart = !empty($ctx['displayStart']);

        $findingsState = match (true) {
            $status === 'concluido' => 'ok',
            $status === 'falhou' && $totalVulns > 0 => 'ok',
            $status === 'falhou' => 'missing',
            $status === 'em_progresso' => 'ok',
            default => 'missing',
        };

        $structureOk = $identifiedCount > 0 ? 'ok' : ($isFinal ? 'missing' : 'missing');
        if ($isNetwork && $identifiedCount === 0 && $isFinal && $totalVulns === 0) {
            $structureOk = 'missing';
        }

        $primaryMetric = match (true) {
            $isNetwork => $identifiedCount > 0 ? 'ok' : ($isFinal ? 'missing' : 'missing'),
            $isSubdomain => $identifiedCount > 0 ? 'ok' : ($isFinal ? 'missing' : 'missing'),
            default => $reqCount > 0 ? 'ok' : ($isFinal ? 'missing' : 'missing'),
        };

        $reqRateState = match (true) {
            $isNetwork, $isSubdomain => 'unsupported',
            default => $effectiveReqRate > 0 ? 'ok' : ($isFinal ? 'missing' : 'missing'),
        };

        $respTimeState = match (true) {
            $isSubdomain, $scan->tipo_scan === 'owaspr' => 'unsupported',
            $isNetwork => $respTime > 0 ? 'ok' : ($isFinal && $identifiedCount > 0 ? 'ok' : ($isFinal ? 'missing' : 'missing')),
            default => $respTime > 0 ? 'ok' : ($isFinal ? 'missing' : 'missing'),
        };

        $statsChart = match (true) {
            $isNetwork => $identifiedCount > 0 ? 'ok' : ($isFinal ? 'missing' : 'missing'),
            $isSubdomain => 'unsupported',
            default => $reqRateState === 'ok' ? 'ok' : ($isFinal ? 'missing' : 'missing'),
        };

        $motorBreakdown = 'unsupported';
        if ($isFull) {
            $motors = $this->motorResults($scan);
            $motorBreakdown = empty($motors) ? 'missing' : (
                collect($motors)->every(fn ($m) => !empty($m['ok'])) ? 'ok' : 'missing'
            );
        }

        return [
            'risk_overview' => $findingsState,
            'severity_matrix' => $findingsState,
            'target_details' => $hasStart ? 'ok' : ($isFinal ? 'missing' : 'missing'),
            'scan_stats_progress' => $isFinal ? 'ok' : ($status === 'em_progresso' ? 'ok' : 'missing'),
            'scan_stats_duration' => $duration !== '-' ? 'ok' : 'missing',
            'scan_stats_primary_metric' => $primaryMetric,
            'scan_stats_paths' => $structureOk,
            'scan_stats_req_rate' => $reqRateState,
            'scan_stats_resp_time' => $respTimeState,
            'timeline_connection' => $hasStart ? 'ok' : 'missing',
            'timeline_scan' => in_array($status, ['em_progresso', 'concluido', 'falhou'], true) ? 'ok' : 'missing',
            'timeline_compile' => $status === 'concluido' ? 'ok' : ($status === 'falhou' && $totalVulns > 0 ? 'ok' : 'missing'),
            'vulnerabilities_tab' => $findingsState,
            'structure_tab' => $structureOk,
            'statistics_tab' => $statsChart,
            'activity_tab' => count($logs) > 0 ? 'ok' : 'missing',
            'motor_breakdown' => $motorBreakdown,
        ];
    }

    /**
     * @return array<string, array{ok: bool, count: int, label: string}>
     */
    public function motorResults(Scan $scan): array
    {
        $config = is_array($scan->configuracoes) ? $scan->configuracoes : [];
        $raw = $config['motor_results'] ?? null;
        if (!is_array($raw)) {
            $decoded = json_decode((string) ($scan->resultado_bruto ?? ''), true);
            if (is_array($decoded['scanners'] ?? null)) {
                $raw = [];
                foreach ($decoded['scanners'] as $key => $item) {
                    $raw[$key] = [
                        'ok' => (bool) ($item['ok'] ?? false),
                        'count' => (int) ($item['vulns'] ?? $item['count'] ?? 0),
                    ];
                }
            }
        }
        if (!is_array($raw)) {
            return [];
        }

        $labels = [
            'nmap' => 'Port Scan',
            'subdomain' => 'Discovery',
            'nuclei' => 'CVE Scan',
            'owaspr' => 'Auditoria web',
            'owasp' => 'Auditoria web',
        ];

        $out = [];
        foreach ($labels as $key => $label) {
            if (!isset($raw[$key]) || !is_array($raw[$key])) {
                continue;
            }
            $out[$key] = [
                'ok' => (bool) ($raw[$key]['ok'] ?? false),
                'count' => (int) ($raw[$key]['count'] ?? 0),
                'label' => $label,
            ];
        }

        return $out;
    }

    public function tabCoverageStatus(array $dataCoverage, string $tab): string
    {
        $keys = match ($tab) {
            'summary' => [
                'risk_overview', 'severity_matrix', 'target_details', 'scan_stats_progress',
                'scan_stats_duration', 'scan_stats_primary_metric', 'scan_stats_paths',
                'timeline_connection', 'timeline_scan', 'timeline_compile', 'motor_breakdown',
            ],
            'vulnerabilities' => ['vulnerabilities_tab'],
            'site_structure' => ['structure_tab'],
            'statistics' => ['statistics_tab', 'scan_stats_req_rate', 'scan_stats_resp_time'],
            'activity' => ['activity_tab'],
            default => [],
        };

        if ($keys === []) {
            return 'missing';
        }

        $states = array_map(fn ($k) => $dataCoverage[$k] ?? 'missing', $keys);
        $states = array_filter($states, fn ($s) => $s !== 'unsupported');
        if ($states === []) {
            return 'unsupported';
        }
        if (in_array('missing', $states, true)) {
            return 'missing';
        }

        return 'ok';
    }

    public function coverageCssClass(?string $state): string
    {
        return match ($state) {
            'ok' => 'vx-coverage--ok',
            'unsupported' => 'vx-coverage--unsupported',
            default => 'vx-coverage--missing',
        };
    }

    public function targetHost(string $targetUrl): string
    {
        $host = parse_url($targetUrl, PHP_URL_HOST);
        if (is_string($host) && $host !== '') {
            return $host;
        }

        return rtrim($targetUrl, '/');
    }

    public function scanPhaseDescription(Scan $scan): string
    {
        return match ($scan->tipo_scan) {
            'nmap', 'rapido', 'full' => 'Enumerando portas TCP, serviços e superfície de rede alcançável.',
            'nuclei' => 'Verificando CVEs conhecidas, exposições e modelos de alta confiança.',
            'owaspr' => 'Executando auditoria web em páginas, rotas e entradas descobertas.',
            'owasp' => 'Executando auditoria web em páginas, rotas e entradas descobertas.',
            'owasp_owaspr' => 'Varredura completa: rede, discovery, CVEs e auditoria web.',
            'subdomain' => 'Enumerando subdomínios e hosts alcançáveis.',
            default => 'Executando verificações de segurança e coletando achados.',
        };
    }

    public function profileIcon(Scan $scan): string
    {
        return match ($scan->tipo_scan) {
            'nmap', 'rapido', 'full' => 'bi-hdd-network',
            'nuclei' => 'bi-bug',
            'subdomain' => 'bi-diagram-3',
            'owaspr' => 'bi-signpost-split',
            'owasp' => 'bi-shield-check',
            'owasp_owaspr' => 'bi-layers',
            default => 'bi-radar',
        };
    }

    /**
     * @return array{host: string, context: string, show_progress: bool, show_context: bool}
     */
    public function headerHero(
        string $targetUrl,
        string $status,
        string $phaseDescription,
        string $scanDuration,
        int $totalVulns,
        string $progressMessage,
    ): array {
        $context = match ($status) {
            'aguardando' => $phaseDescription,
            'em_progresso' => $phaseDescription,
            'concluido' => '',
            'falhou' => 'A varredura terminou com falha. Veja os detalhes abaixo.',
            'cancelado' => 'Varredura cancelada antes da conclusão.',
            default => $phaseDescription,
        };

        return [
            'host' => $this->targetHost($targetUrl),
            'context' => $context,
            'show_progress' => $status === 'em_progresso',
            'show_context' => $status !== 'concluido',
        ];
    }

    public function findingsChipLabel(int $totalVulns): string
    {
        if ($totalVulns === 0) {
            return '0 achados';
        }

        return $totalVulns === 1 ? '1 achado' : "{$totalVulns} achados";
    }

    public function threatTone(string $threatClass): string
    {
        return match ($threatClass) {
            'critical' => 'is-critical',
            'high' => 'is-high',
            'medium' => 'is-medium',
            'low' => 'is-low',
            'info' => 'is-info',
            default => 'is-empty',
        };
    }

    public function threatRingPercent(string $threatClass): int
    {
        // Arco decorativo (estilo Acunetix) — não representa percentual real.
        return match ($threatClass) {
            'critical' => 38,
            'high' => 34,
            'medium' => 30,
            'low' => 26,
            'info', 'clean' => 22,
            default => 22,
        };
    }

    public function threatTitleIcon(string $threatClass): string
    {
        return match ($threatClass) {
            'critical', 'high', 'medium', 'low' => 'bi-exclamation-triangle-fill',
            'info' => 'bi-info-circle-fill',
            default => 'bi-shield-check',
        };
    }

    public function threatIcon(string $threatClass): string
    {
        return match ($threatClass) {
            'critical' => 'bi-exclamation-triangle-fill',
            'high' => 'bi-chevron-double-up',
            'medium' => 'bi-chevron-up',
            'low' => 'bi-chevron-down',
            'info' => 'bi-info-circle-fill',
            default => 'bi-shield-check',
        };
    }

    public function threatHeadline(string $threatClass, string $threatText): string
    {
        return match ($threatClass) {
            'clean' => 'Sem ameaças identificadas',
            'info' => $threatText === 'Sem achados'
                ? 'Ainda sem achados registrados'
                : 'Nível informativo',
            'critical', 'high', 'medium', 'low' => 'Nível de ameaça ' . mb_strtolower($threatText),
            default => 'Risco atual',
        };
    }

    public function threatDescription(string $threatClass, int $totalVulns, string $status): string
    {
        if ($threatClass === 'clean') {
            return $status === 'concluido'
                ? 'Nenhum achado foi registrado nesta varredura. O alvo parece limpo com base no escopo analisado.'
                : 'Nenhum achado até o momento. A varredura ainda pode revelar novos resultados.';
        }

        if ($threatClass === 'info' && $totalVulns === 0) {
            return 'A varredura ainda não registrou achados. Aguarde a conclusão ou consulte a aba Atividade para acompanhar o progresso.';
        }

        $countPhrase = $totalVulns === 1
            ? '1 achado aberto'
            : "{$totalVulns} achados abertos";

        return match ($threatClass) {
            'critical' => "Foram encontradas falhas críticas ({$countPhrase}). Priorize correção imediata e valide o impacto no ambiente.",
            'high' => "Existem falhas de alta severidade ({$countPhrase}). Revise os achados e trate os mais expostos primeiro.",
            'medium' => "Há alertas de severidade média ({$countPhrase}). Planeje correções e acompanhe reincidências.",
            'low' => "Foram registrados alertas de baixa severidade ({$countPhrase}). Avalie se há endurecimento preventivo a fazer.",
            'info' => "Há achados informativos ({$countPhrase}). Úteis para contexto, mas sem impacto imediato conhecido.",
            default => "Resumo com {$countPhrase}. Consulte a aba Vulnerabilidades para detalhes.",
        };
    }

    public function threatOpenFindingsLabel(int $totalVulns, string $status): string
    {
        if ($totalVulns > 0) {
            return $totalVulns === 1 ? '1 achado aberto' : "{$totalVulns} achados abertos";
        }

        return $status === 'concluido'
            ? 'Nenhum achado registrado'
            : 'Nenhum achado registrado até agora';
    }

    public function severityPillIcon(string $severity): string
    {
        return match ($severity) {
            'critical' => 'bi-exclamation-triangle-fill',
            'high' => 'bi-chevron-double-up',
            'medium' => 'bi-chevron-up',
            'low' => 'bi-chevron-down',
            default => 'bi-info-circle-fill',
        };
    }
}
