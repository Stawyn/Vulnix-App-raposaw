<?php

namespace App\Support;

use App\Models\Vulnerabilidade;

/**
 * Relevance filter for open-port findings on network scans.
 */
class RelevantOpenPort
{
    /** @var list<int> */
    public const TIER_A_PORTS = [
        21, 22, 23, 25, 53, 80, 110, 135, 139, 143, 443, 445, 465, 587,
        993, 995, 1433, 1521, 2049, 3306, 3389, 5432, 5900, 6379, 8080, 8443, 9200, 27017,
    ];

    private const UNKNOWN_SERVICES = ['desconhecido', 'unknown', 'tcpwrapped', ''];

    public static function shouldShowInVulnTab(Vulnerabilidade $vuln): bool
    {
        if (!self::isOpenPortFinding($vuln)) {
            return true;
        }

        return self::isRelevant($vuln);
    }

    public static function isOpenPortFinding(Vulnerabilidade $vuln): bool
    {
        $parameterKey = (string) ($vuln->parameter_key ?? '');
        if ($parameterKey !== '' && preg_match('/^(tcp|udp)[:_]\d+$/i', $parameterKey)) {
            return true;
        }

        return (bool) preg_match('/porta\s+aberta|open\s+port/i', (string) $vuln->nome);
    }

    public static function isRelevant(Vulnerabilidade $vuln): bool
    {
        if (self::isTierAPort($vuln)) {
            return true;
        }

        if (self::hasNamedService($vuln)) {
            return true;
        }

        if (self::hasTechnologySignal($vuln)) {
            return true;
        }

        return false;
    }

    public static function parsePort(Vulnerabilidade $vuln): ?int
    {
        $parameterKey = (string) ($vuln->parameter_key ?? '');
        if (preg_match('/^(?:tcp|udp)[:_](\d+)$/i', $parameterKey, $match)) {
            return (int) $match[1];
        }

        if (preg_match('/(?:Porta\s+aberta(?:\s+detectada)?|Open\s+Port):?\s*(\d+)/i', (string) $vuln->nome, $match)) {
            return (int) $match[1];
        }

        if (preg_match('/(?:Porta\s+aberta(?:\s+detectada)?|Open\s+Port):?\s*(\d+)\s*\/\s*(?:tcp|udp)/i', (string) $vuln->nome, $match)) {
            return (int) $match[1];
        }

        $evidence = (string) ($vuln->evidencia ?? '');
        if (preg_match('/\bPort:\s*(\d+)/i', $evidence, $match)) {
            return (int) $match[1];
        }

        $url = (string) ($vuln->url_afetada ?? '');
        if (preg_match('#://[^/:]+:(\d+)(?:/|$)#', $url, $match)) {
            return (int) $match[1];
        }

        return null;
    }

    public static function parseServiceName(Vulnerabilidade $vuln): ?string
    {
        if (preg_match('/(?:Porta\s+aberta(?:\s+detectada)?|Open\s+Port):?\s*\d+(?:\/[a-z]+)?\s*\(([^)]*)\)/i', (string) $vuln->nome, $match)) {
            $service = trim($match[1]);
            return $service !== '' ? $service : null;
        }

        $evidence = (string) ($vuln->evidencia ?? '');
        if (preg_match('/Service:\s*([^\n,]+)/i', $evidence, $match)) {
            $service = trim($match[1]);
            return $service !== '' ? $service : null;
        }

        $description = (string) ($vuln->descricao ?? '');
        if (preg_match('/Servi[cç]o detectado pelo Nmap:\s*([^\n.]+)/iu', $description, $match)) {
            $details = trim($match[1]);
            if ($details !== '' && !in_array(strtolower($details), self::UNKNOWN_SERVICES, true)) {
                $firstToken = preg_split('/\s+/', $details)[0] ?? '';
                if ($firstToken !== '' && !in_array(strtolower($firstToken), self::UNKNOWN_SERVICES, true)) {
                    return $firstToken;
                }
            }
        }

        return null;
    }

    private static function isTierAPort(Vulnerabilidade $vuln): bool
    {
        $port = self::parsePort($vuln);

        return $port !== null && in_array($port, self::TIER_A_PORTS, true);
    }

    private static function hasNamedService(Vulnerabilidade $vuln): bool
    {
        $service = self::parseServiceName($vuln);
        if ($service === null) {
            return false;
        }

        return !in_array(strtolower($service), self::UNKNOWN_SERVICES, true);
    }

    private static function hasTechnologySignal(Vulnerabilidade $vuln): bool
    {
        $description = (string) ($vuln->descricao ?? '');
        $evidence = (string) ($vuln->evidencia ?? '');

        if (self::hasProductVersionSignal($description)) {
            return true;
        }

        if (stripos($description, 'HTTP confirmado') !== false) {
            return true;
        }

        if (preg_match('/\bServer:\s*\S+/i', $evidence)) {
            return true;
        }

        if (preg_match('/\bhttp-title\b/i', $evidence) || preg_match('/\btitle:\s*\S+/i', $evidence)) {
            return true;
        }

        if (stripos($evidence, 'Scripts NSE:') !== false) {
            return true;
        }

        if (self::evidenciasFontesHaveSignal($vuln->evidencias_fontes)) {
            return true;
        }

        if (self::descriptionHasScriptOutput($description)) {
            return true;
        }

        return false;
    }

    private static function hasProductVersionSignal(string $description): bool
    {
        if (!preg_match('/Servi[cç]o detectado pelo Nmap:\s*(.+)/iu', $description, $match)) {
            return false;
        }

        $details = trim($match[1]);
        if ($details === '' || in_array(strtolower($details), self::UNKNOWN_SERVICES, true)) {
            return false;
        }

        $parts = preg_split('/\s+/', $details) ?: [];
        if (count($parts) >= 2) {
            return true;
        }

        $single = strtolower($parts[0] ?? '');
        $genericOnly = in_array($single, ['http', 'https', 'tcp', 'udp', 'ssl', 'tls'], true);

        return !$genericOnly;
    }

    /**
     * @param  mixed  $evidenciasFontes
     */
    private static function evidenciasFontesHaveSignal($evidenciasFontes): bool
    {
        if (!is_array($evidenciasFontes) || $evidenciasFontes === []) {
            return false;
        }

        $encoded = json_encode($evidenciasFontes, JSON_UNESCAPED_UNICODE);
        if (!is_string($encoded) || $encoded === '' || $encoded === '[]') {
            return false;
        }

        if (preg_match('/\bServer:\s*\S+/i', $encoded)) {
            return true;
        }

        if (preg_match('/\bhttp-title\b/i', $encoded) || preg_match('/\btitle:\s*\S+/i', $encoded)) {
            return true;
        }

        if (stripos($encoded, 'script') !== false || stripos($encoded, 'nse') !== false) {
            return true;
        }

        return false;
    }

    private static function descriptionHasScriptOutput(string $description): bool
    {
        return stripos($description, 'script') !== false
            && stripos($description, 'nmap') === false;
    }
}
