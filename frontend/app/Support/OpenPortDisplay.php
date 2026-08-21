<?php

namespace App\Support;

use App\Models\Vulnerabilidade;

/**
 * Display title/subtitle for open-port findings in the vuln tab.
 */
class OpenPortDisplay
{
    /** @var array<string, string> */
    private const SERVICE_LABELS = [
        'http' => 'HTTP',
        'https' => 'HTTPS',
        'ssh' => 'SSH',
        'ftp' => 'FTP',
        'smtp' => 'SMTP',
        'pop3' => 'POP3',
        'imap' => 'IMAP',
        'dns' => 'DNS',
        'smb' => 'SMB',
        'mysql' => 'MySQL',
        'postgresql' => 'PostgreSQL',
        'redis' => 'Redis',
        'rdp' => 'RDP',
        'telnet' => 'Telnet',
        'mongodb' => 'MongoDB',
        'ms-sql-s' => 'MS SQL',
        'vnc' => 'VNC',
    ];

    /**
     * @return array{title: string, subtitle: string|null}
     */
    public static function for(Vulnerabilidade $vuln): array
    {
        if (!RelevantOpenPort::isOpenPortFinding($vuln)) {
            return [
                'title' => (string) $vuln->nome,
                'subtitle' => null,
            ];
        }

        $port = RelevantOpenPort::parsePort($vuln);
        $service = RelevantOpenPort::parseServiceName($vuln);
        $serviceLabel = self::serviceLabel($service, $port);

        $title = $port !== null
            ? "Porta {$port} — {$serviceLabel}"
            : (string) $vuln->nome;

        return [
            'title' => $title,
            'subtitle' => self::subtitle($vuln),
        ];
    }

    public static function title(Vulnerabilidade $vuln): string
    {
        return self::for($vuln)['title'];
    }

    public static function endpointLabel(Vulnerabilidade $vuln, ?int $port = null): string
    {
        $port ??= RelevantOpenPort::parsePort($vuln);
        if ($port === null) {
            return (string) ($vuln->url_afetada ?: '—');
        }

        $host = self::resolveHost($vuln);
        if ($host !== null && $host !== '') {
            return $host . ':' . $port;
        }

        return (string) $port;
    }

    private static function resolveHost(Vulnerabilidade $vuln): ?string
    {
        $url = trim((string) ($vuln->url_afetada ?? ''));

        if (preg_match('#^([a-z][a-z0-9+\-.]*://)([^/:]+)(?::\d+)?#i', $url, $match)) {
            return $match[2];
        }

        if (preg_match('#^([^/:]+)(?::\d+)?$#', $url, $match)) {
            return $match[1];
        }

        $evidence = (string) ($vuln->evidencia ?? '');
        if (preg_match('/\bHost:\s*([^\s,]+)/i', $evidence, $match)) {
            return trim($match[1]);
        }

        $vuln->loadMissing('scan.target');
        $targetUrl = trim((string) ($vuln->scan?->target?->url ?? ''));
        if ($targetUrl === '') {
            return null;
        }

        $host = parse_url($targetUrl, PHP_URL_HOST);
        if (is_string($host) && $host !== '') {
            return $host;
        }

        if (preg_match('#^[\d.]+$#', $targetUrl) || preg_match('#^[^/:]+$#', $targetUrl)) {
            return preg_replace('#:\d+$#', '', $targetUrl) ?: null;
        }

        return null;
    }

    public static function subtitle(Vulnerabilidade $vuln): ?string
    {
        if (!RelevantOpenPort::isOpenPortFinding($vuln)) {
            return null;
        }

        $candidates = array_values(array_filter([
            self::nmapServiceDetails((string) ($vuln->descricao ?? '')),
            self::extractServerHeader((string) ($vuln->evidencia ?? '')),
            self::extractHttpTitle((string) ($vuln->evidencia ?? '')),
            self::evidenciasFontesSubtitle($vuln->evidencias_fontes),
        ], fn ($value) => is_string($value) && trim($value) !== ''));

        if ($candidates === []) {
            return null;
        }

        return UserFacingSanitizer::sanitizeInline($candidates[0]);
    }

    /**
     * Structured facts for open-port drawer (null for other finding types).
     *
     * @return array{port: int|null, protocol: string, service: string, endpoint: string, product: string|null, http: string|null, mismatch: string|null}|null
     */
    public static function portFacts(Vulnerabilidade $vuln): ?array
    {
        if (!RelevantOpenPort::isOpenPortFinding($vuln)) {
            return null;
        }

        $port = RelevantOpenPort::parsePort($vuln);
        $serviceName = RelevantOpenPort::parseServiceName($vuln);
        $evidence = (string) ($vuln->evidencia ?? '');
        $product = self::nmapServiceDetails((string) ($vuln->descricao ?? ''));
        if ($product === null) {
            $product = self::rawServerProduct($evidence);
        }
        $http = self::httpSummary($evidence);

        return [
            'port' => $port,
            'protocol' => self::parseProtocol($vuln),
            'service' => self::serviceLabel($serviceName, $port),
            'endpoint' => self::endpointLabel($vuln, $port),
            'product' => $product,
            'http' => $http,
            'mismatch' => self::mismatchWarning($vuln, $port, $serviceName),
        ];
    }

    private static function rawServerProduct(string $evidence): ?string
    {
        if (preg_match('/(?:\bServer|http-server-header):\s*([^\n\r]+)/i', $evidence, $match)) {
            $value = trim($match[1]);

            return $value !== '' ? $value : null;
        }

        if (preg_match('/\bProduct:\s*([^\n\r]+)/i', $evidence, $match)) {
            $value = trim($match[1]);

            return $value !== '' ? $value : null;
        }

        return null;
    }

    /**
     * User-facing warning when the open port's usual service differs from what was detected.
     */
    public static function mismatchWarning(Vulnerabilidade $vuln, ?int $port = null, ?string $serviceName = null): ?string
    {
        if (!RelevantOpenPort::isOpenPortFinding($vuln)) {
            return null;
        }

        $evidence = (string) ($vuln->evidencia ?? '');
        if (preg_match('/Divergencia:\s*([^\n\r]+)/iu', $evidence, $match)) {
            $message = trim($match[1]);
            if ($message !== '') {
                return UserFacingSanitizer::sanitizeInline($message);
            }
        }

        $description = (string) ($vuln->descricao ?? '');
        if (preg_match('/Porta tipicamente associada a\s+([^;]+);\s*servi[cç]o detectado:\s*([^.]+)/iu', $description, $match)) {
            return UserFacingSanitizer::sanitizeInline(
                'Porta tipicamente associada a '.trim($match[1]).'; serviço detectado: '.trim($match[2]).'.'
            );
        }

        $port ??= RelevantOpenPort::parsePort($vuln);
        $serviceName ??= RelevantOpenPort::parseServiceName($vuln);
        $expected = self::expectedServiceForPort($port);
        $detectedFamily = self::serviceFamily($serviceName);
        $expectedFamily = self::serviceFamily($expected);

        if ($expected === null || $expectedFamily === null) {
            return null;
        }

        $httpConfirmed = self::httpSummary((string) ($vuln->evidencia ?? '')) !== null;
        if ($httpConfirmed) {
            $detectedFamily = 'http';
            $serviceName = $serviceName ?: 'http';
        }

        if ($detectedFamily === null || $detectedFamily === $expectedFamily) {
            return null;
        }

        return UserFacingSanitizer::sanitizeInline(
            'Porta tipicamente associada a '.self::serviceLabel($expected, $port)
            .'; serviço detectado: '.self::serviceLabel($serviceName, $port).'.'
        );
    }

    private static function expectedServiceForPort(?int $port): ?string
    {
        return match ($port) {
            21 => 'ftp',
            22 => 'ssh',
            23 => 'telnet',
            25 => 'smtp',
            53 => 'dns',
            80, 8080, 8000, 8888 => 'http',
            110 => 'pop3',
            143 => 'imap',
            443, 8443, 9443 => 'https',
            445 => 'smb',
            3306 => 'mysql',
            3389 => 'rdp',
            5432 => 'postgresql',
            5900 => 'vnc',
            6379 => 'redis',
            9200 => 'elasticsearch',
            27017 => 'mongodb',
            default => null,
        };
    }

    private static function serviceFamily(?string $service): ?string
    {
        if ($service === null) {
            return null;
        }

        $normalized = strtolower(trim($service));
        if ($normalized === '' || in_array($normalized, ['desconhecido', 'unknown', 'tcpwrapped'], true)) {
            return null;
        }

        if (str_contains($normalized, '/')) {
            [, $normalized] = explode('/', $normalized, 2);
        }

        $families = [
            'http' => ['http', 'https', 'http-proxy', 'http-alt', 'https-alt', 'www', 'http2'],
            'mysql' => ['mysql', 'mysql-proxy', 'mariadb'],
            'postgresql' => ['postgresql', 'postgres', 'pgsql'],
            'ssh' => ['ssh', 'openssh'],
            'smb' => ['smb', 'microsoft-ds', 'netbios-ssn'],
            'rdp' => ['rdp', 'ms-wbt-server'],
            'dns' => ['dns', 'domain'],
        ];

        foreach ($families as $family => $members) {
            if ($normalized === $family || in_array($normalized, $members, true)) {
                return $family;
            }
        }

        return $normalized;
    }

    public static function impactSummary(Vulnerabilidade $vuln): ?string
    {
        if (!RelevantOpenPort::isOpenPortFinding($vuln)) {
            return null;
        }

        $description = trim((string) ($vuln->descricao ?? ''));
        if ($description === '') {
            return null;
        }

        $summary = preg_replace('/Servi[cç]o detectado (?:pelo )?Nmap:\s*/iu', '', $description) ?? $description;
        $summary = preg_replace('/\bNmap\b/iu', 'varredura de portas', $summary) ?? $summary;

        return trim($summary) !== '' ? trim($summary) : null;
    }

    public static function defaultSourceLabel(): string
    {
        return UserFacingSanitizer::sourceLabel('network');
    }

    public static function sourceLabel(string $source): string
    {
        return UserFacingSanitizer::sourceLabel($source);
    }

    public static function httpSummary(string $evidence): ?string
    {
        $parts = [];

        if (preg_match('/HTTP confirmado[^:]*status\s+(\d+)/iu', $evidence, $match)) {
            $parts[] = 'HTTP ' . $match[1];
        } elseif (preg_match('/\bstatus\s+(\d{3})\b/i', $evidence, $match)) {
            $parts[] = 'HTTP ' . $match[1];
        }

        if (preg_match('/(?:\bServer|http-server-header):\s*([^\n\r]+)/i', $evidence, $match)) {
            $parts[] = trim($match[1]);
        }

        if (preg_match('/\bhttp-title:\s*([^\n\r]+)/i', $evidence, $match)) {
            $parts[] = trim($match[1]);
        }

        if ($parts === []) {
            return null;
        }

        return implode(' · ', $parts);
    }

    private static function parseProtocol(Vulnerabilidade $vuln): string
    {
        $parameterKey = (string) ($vuln->parameter_key ?? '');
        if (preg_match('/^(tcp|udp)[:_]/i', $parameterKey, $match)) {
            return strtolower($match[1]);
        }

        $evidence = (string) ($vuln->evidencia ?? '');
        if (preg_match('/\bProtocol:\s*(tcp|udp)\b/i', $evidence, $match)) {
            return strtolower($match[1]);
        }

        return 'tcp';
    }

    private static function serviceLabel(?string $service, ?int $port): string
    {
        if ($service !== null && !in_array(strtolower($service), ['desconhecido', 'unknown', 'tcpwrapped'], true)) {
            $normalized = strtolower($service);
            if (isset(self::SERVICE_LABELS[$normalized])) {
                return self::SERVICE_LABELS[$normalized];
            }

            if (str_contains($normalized, '/')) {
                [$tunnel, $name] = explode('/', $normalized, 2);
                if ($tunnel === 'ssl' || $tunnel === 'tls') {
                    return self::SERVICE_LABELS[$name] ?? strtoupper($name);
                }
            }

            return function_exists('mb_strtoupper')
                ? mb_strtoupper($service, 'UTF-8')
                : strtoupper($service);
        }

        return match ($port) {
            21 => 'FTP',
            22 => 'SSH',
            23 => 'Telnet',
            25 => 'SMTP',
            53 => 'DNS',
            80 => 'HTTP',
            110 => 'POP3',
            143 => 'IMAP',
            443 => 'HTTPS',
            445 => 'SMB',
            3306 => 'MySQL',
            3389 => 'RDP',
            5432 => 'PostgreSQL',
            5900 => 'VNC',
            6379 => 'Redis',
            8080 => 'HTTP',
            8443 => 'HTTPS',
            9200 => 'Elasticsearch',
            27017 => 'MongoDB',
            default => $service !== null && $service !== '' ? strtoupper($service) : 'Serviço',
        };
    }

    private static function nmapServiceDetails(string $description): ?string
    {
        if (!preg_match('/Servi[cç]o detectado pelo Nmap:\s*(.+?)(?:\.\s*HTTP|$)/iu', $description, $match)) {
            return null;
        }

        $details = trim(rtrim($match[1], '.'));
        if ($details === '' || in_array(strtolower($details), ['desconhecido', 'unknown', 'tcpwrapped'], true)) {
            return null;
        }

        $genericOnly = preg_match('/^(http|https|tcp|udp)$/i', $details);
        if ($genericOnly) {
            return null;
        }

        return $details;
    }

    private static function extractServerHeader(string $evidence): ?string
    {
        if (preg_match('/(?:\bServer|http-server-header):\s*([^\n\r]+)/i', $evidence, $match)) {
            return UserFacingSanitizer::sanitizeInline('Server: ' . trim($match[1]));
        }

        return null;
    }

    private static function extractHttpTitle(string $evidence): ?string
    {
        if (preg_match('/\bhttp-title:\s*([^\n\r]+)/i', $evidence, $match)) {
            return trim($match[1]);
        }

        if (preg_match('/\btitle:\s*([^\n\r]+)/i', $evidence, $match)) {
            return trim($match[1]);
        }

        return null;
    }

    /**
     * @param  mixed  $evidenciasFontes
     */
    private static function evidenciasFontesSubtitle($evidenciasFontes): ?string
    {
        if (!is_array($evidenciasFontes)) {
            return null;
        }

        $encoded = json_encode($evidenciasFontes, JSON_UNESCAPED_UNICODE);
        if (!is_string($encoded)) {
            return null;
        }

        return self::extractServerHeader($encoded) ?? self::extractHttpTitle($encoded);
    }
}
