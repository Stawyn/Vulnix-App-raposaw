<?php

namespace App\Support;

use App\Models\Vulnerabilidade;
use App\Models\VulnerabilityEvidence;

/**
 * Extract HTTP request/response text for the vulnerability drawer tab.
 */
class VulnHttpExchange
{
    /** @var list<string> */
    private const REQUEST_PATHS = [
        'request',
        'http_request',
        'issue.request',
        'curl-command',
        'curl_command',
    ];

    /** @var list<string> */
    private const RESPONSE_PATHS = [
        'response',
        'http_response',
        'issue.response',
    ];

    /**
     * @return array{request: string|null, response: string|null, has_content: bool}
     */
    public static function for(Vulnerabilidade $vuln): array
    {
        $request = null;
        $response = null;

        foreach ($vuln->evidences ?? [] as $evidence) {
            if (!$evidence instanceof VulnerabilityEvidence) {
                continue;
            }

            [$req, $res] = self::fromMetadata(is_array($evidence->raw_metadata) ? $evidence->raw_metadata : []);
            $request ??= $req;
            $response ??= $res;

            if ($request !== null && $response !== null) {
                break;
            }
        }

        if ($request === null && $response === null) {
            foreach (is_array($vuln->evidencias_fontes) ? $vuln->evidencias_fontes : [] as $payload) {
                if (!is_array($payload)) {
                    continue;
                }

                [$req, $res] = self::fromMetadata($payload);
                $request ??= $req;
                $response ??= $res;

                if ($request !== null && $response !== null) {
                    break;
                }
            }
        }

        if ($request === null && $response === null) {
            [$request, $response] = self::fromEvidenceText((string) ($vuln->evidencia ?? ''));
        }

        if ($request === null && $response === null) {
            foreach ($vuln->evidences ?? [] as $evidence) {
                if (!$evidence instanceof VulnerabilityEvidence) {
                    continue;
                }

                [$req, $res] = self::fromHttpProbe(
                    is_array($evidence->raw_metadata) ? ($evidence->raw_metadata['http_probe'] ?? null) : null,
                    (string) ($vuln->url_afetada ?? ''),
                    (string) ($evidence->evidence ?? ''),
                );
                $request ??= $req;
                $response ??= $res;

                if ($request !== null || $response !== null) {
                    break;
                }
            }
        }

        return [
            'request' => $request,
            'response' => $response,
            'has_content' => filled($request) || filled($response),
            'highlight' => self::detectHighlight($request, $response, $vuln),
        ];
    }

    /**
     * Snippet to highlight in the HTTP response (payload reflection / marker).
     */
    public static function detectHighlight(?string $request, ?string $response, Vulnerabilidade $vuln): ?string
    {
        if (!filled($response)) {
            return null;
        }

        $candidates = [];

        $param = trim((string) ($vuln->parameter_key ?? ''));
        if ($param !== '' && !str_starts_with(strtolower($param), 'tcp:') && !str_starts_with(strtolower($param), 'udp:')) {
            $candidates[] = $param;
        }

        if (preg_match('/(?:payload|attack|injection|xss|marker)["\'\s:=]+([^\n\r"\']{4,80})/i', (string) ($vuln->evidencia ?? ''), $match)) {
            $candidates[] = trim($match[1]);
        }

        foreach ($vuln->evidences ?? [] as $evidence) {
            if (!$evidence instanceof VulnerabilityEvidence) {
                continue;
            }
            $meta = is_array($evidence->raw_metadata) ? $evidence->raw_metadata : [];
            foreach (['highlight', 'matched_at', 'matched', 'proof', 'payload'] as $key) {
                $val = $meta[$key] ?? null;
                if (is_string($val) && strlen(trim($val)) >= 3) {
                    $candidates[] = trim($val);
                }
            }
        }

        foreach ($candidates as $needle) {
            if ($needle !== '' && mb_stripos($response, $needle) !== false) {
                return mb_substr($needle, 0, 120);
            }
        }

        return null;
    }

    /**
     * Escape and wrap highlight occurrences for safe HTML rendering.
     */
    public static function highlightedHtml(?string $text, ?string $highlight): string
    {
        $escaped = e((string) ($text ?? ''));
        if (!filled($highlight)) {
            return $escaped;
        }

        $escapedNeedle = e((string) $highlight);
        if ($escapedNeedle === '') {
            return $escaped;
        }

        return str_ireplace(
            $escapedNeedle,
            '<mark class="vx-vuln-http-highlight">'.$escapedNeedle.'</mark>',
            $escaped
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array{0: string|null, 1: string|null}
     */
    public static function fromMetadata(array $metadata): array
    {
        if ($metadata === []) {
            return [null, null];
        }

        $request = self::metadataValue($metadata, self::REQUEST_PATHS);
        $response = self::metadataValue($metadata, self::RESPONSE_PATHS);

        if ($request === null && $response === null && isset($metadata['http_probe']) && is_array($metadata['http_probe'])) {
            return self::fromHttpProbe(
                $metadata['http_probe'],
                (string) ($metadata['http_probe']['url'] ?? $metadata['matched-at'] ?? ''),
                (string) ($metadata['http_probe']['evidence'] ?? ''),
            );
        }

        return [$request, $response];
    }

    /**
     * @param  array<string, mixed>|null  $probe
     * @return array{0: string|null, 1: string|null}
     */
    public static function fromHttpProbe(?array $probe, string $url, string $evidenceLine = ''): array
    {
        if (!is_array($probe) || empty($probe['confirmed'])) {
            return [null, null];
        }

        $url = trim((string) ($probe['url'] ?? $url));
        if ($url === '') {
            return [null, null];
        }

        $parsed = parse_url($url);
        $host = $parsed['host'] ?? '';
        $path = ($parsed['path'] ?? '/') . (isset($parsed['query']) ? '?' . $parsed['query'] : '');
        $status = (int) ($probe['status_code'] ?? 0);

        $request = "GET {$path} HTTP/1.1\nHost: {$host}\nUser-Agent: Vulnix-Scanner/1.0\nAccept: */*\n";

        $responseLines = ["HTTP/1.1 {$status} " . self::statusPhrase($status)];

        $server = null;
        if (preg_match('/\bServer:\s*([^\n,]+)/i', $evidenceLine, $match)) {
            $server = trim($match[1]);
        }
        if ($server) {
            $responseLines[] = 'Server: ' . $server;
        }

        if (preg_match('/\bhttp-title:\s*([^\n\r]+)/i', $evidenceLine, $match)) {
            $responseLines[] = 'X-Page-Title: ' . trim($match[1]);
        }

        $responseLines[] = '';
        $responseLines[] = '(corpo não armazenado na varredura de portas)';

        return [$request, implode("\n", $responseLines)];
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    public static function fromEvidenceText(string $evidence): array
    {
        $evidence = trim($evidence);
        if ($evidence === '') {
            return [null, null];
        }

        if (preg_match('/^(GET|POST|PUT|PATCH|DELETE|HEAD|OPTIONS)\s+/mi', $evidence)) {
            if (preg_match('/\n(?:HTTP\/|\r\nHTTP\/)/', $evidence)) {
                [$request, $response] = preg_split('/\n(?=HTTP\/)/', $evidence, 2) ?: [$evidence, null];

                return [trim((string) $request), $response !== null ? trim($response) : null];
            }

            return [trim($evidence), null];
        }

        return [null, null];
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @param  list<string>  $paths
     */
    private static function metadataValue(array $metadata, array $paths): ?string
    {
        foreach ($paths as $path) {
            $value = self::dotGet($metadata, $path);
            $normalized = self::normalizeText($value);
            if ($normalized !== null) {
                return $normalized;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function dotGet(array $data, string $path): mixed
    {
        $cursor = $data;
        foreach (explode('.', $path) as $segment) {
            if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
                return null;
            }
            $cursor = $cursor[$segment];
        }

        return $cursor;
    }

    private static function normalizeText(mixed $value): ?string
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_scalar($value)) {
            $text = trim((string) $value);
        } else {
            $text = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) ?: '';
        }

        if ($text === '') {
            return null;
        }

        $text = str_replace(["\r\n", "\r"], "\n", $text);

        if (mb_strlen($text) > 12000) {
            return mb_substr($text, 0, 12000) . "\n…";
        }

        return $text;
    }

    private static function statusPhrase(int $status): string
    {
        return match ($status) {
            200 => 'OK',
            301, 302, 303, 307, 308 => 'Redirect',
            400 => 'Bad Request',
            401 => 'Unauthorized',
            403 => 'Forbidden',
            404 => 'Not Found',
            500 => 'Internal Server Error',
            502 => 'Bad Gateway',
            503 => 'Service Unavailable',
            default => 'Response',
        };
    }
}
