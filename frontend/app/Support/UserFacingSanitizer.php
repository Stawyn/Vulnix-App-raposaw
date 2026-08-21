<?php

namespace App\Support;

/**
 * Redacts internal implementation details from user-visible strings.
 */
final class UserFacingSanitizer
{
    /** @var list<string> */
    private const VENDOR_TOKENS = [
        'nmap',
        'nuclei',
        'owasp',
        'owaspr',
        'zap',
        'burp',
        'burpsuite',
        'acunetix',
        'sqlite',
        'npcap',
        'xposedornot',
        'haveibeenpwned',
        'tools_bin',
        'nativephp',
    ];

    /** @var array<string, string> */
    private const KNOWN_CAPABILITY_MESSAGES = [
        'nmap nao encontrado.' => 'Motor de rede indisponível no pacote.',
        'nuclei nao encontrado.' => 'Verificador de exposições indisponível no pacote.',
        'owasp nao configurado. informe o launcher ou deixe a api local ativa.' => 'Módulo de auditoria web não configurado.',
        'owaspr nao configurado. informe o launcher ou deixe a api local ativa.' => 'Módulo de rastreamento HTTP não configurado.',
        'nenhum motor web configurado.' => 'Nenhum módulo web disponível no pacote.',
        'motor de rede indisponível no pacote.' => 'Motor de rede indisponível no pacote.',
        'verificador de exposições indisponível no pacote.' => 'Verificador de exposições indisponível no pacote.',
        'módulo de auditoria web não configurado.' => 'Módulo de auditoria web não configurado.',
        'módulo de rastreamento http não configurado.' => 'Módulo de rastreamento HTTP não configurado.',
        'nenhum módulo web disponível no pacote.' => 'Nenhum módulo web disponível no pacote.',
    ];

    public static function sanitize(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $trimmed = trim(self::normalizeTechnicalEncoding($text));
        if ($trimmed === '') {
            return null;
        }

        $normalized = strtolower($trimmed);
        foreach (self::KNOWN_CAPABILITY_MESSAGES as $knownInput => $knownOutput) {
            if (self::normalizeTechnicalEncoding(strtolower($knownInput)) === $normalized) {
                return self::normalizeTechnicalEncoding($knownOutput);
            }
        }

        if (self::containsVendorToken($normalized)) {
            return self::genericUnavailableMessage($normalized);
        }

        $redacted = self::redactPaths($trimmed);
        $redacted = self::redactLocalUrls($redacted);
        $redacted = self::redactExecutables($redacted);
        $redacted = self::redactVendorTokens($redacted);

        $redacted = trim($redacted);
        if ($redacted === '') {
            return 'Detalhe técnico indisponível.';
        }

        return self::normalizeTechnicalEncoding($redacted);
    }

    public static function sanitizeCapabilityMessage(?string $message): ?string
    {
        return self::sanitize($message);
    }

    /**
     * Redact vendor tokens and internal paths without replacing the whole fragment.
     */
    public static function sanitizeInline(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $trimmed = trim(self::normalizeTechnicalEncoding($text));
        if ($trimmed === '') {
            return null;
        }

        $redacted = self::redactPaths($trimmed);
        $redacted = self::redactLocalUrls($redacted);
        $redacted = self::redactExecutables($redacted);
        $redacted = self::redactVendorTokens($redacted);
        $redacted = trim($redacted);

        if ($redacted === '') {
            return null;
        }

        return self::normalizeTechnicalEncoding($redacted);
    }

  /**
     * User-facing motor progress/status lines (reports, logs).
     */
    public static function sanitizeMotorMessage(?string $message): ?string
    {
        if ($message === null) {
            return null;
        }

        $trimmed = trim(self::normalizeTechnicalEncoding($message));
        if ($trimmed === '') {
            return null;
        }

        $normalized = strtolower($trimmed);
        if (self::containsVendorToken($normalized)) {
            if (str_contains($normalized, 'finalizado') || str_contains($normalized, 'conclu')) {
                return 'Varredura finalizada.';
            }

            if (str_contains($normalized, 'iniciad') || str_contains($normalized, 'execut')) {
                return 'Varredura em execução.';
            }

            if (preg_match('/\b\d+(\.\d+)?\s*(req\/s|rps|reqs)\b/u', $normalized)) {
                return 'Varredura em execução.';
            }

            return self::sanitizeCapabilityMessage($trimmed) ?? 'Atualização do motor.';
        }

        return self::sanitizeInline($trimmed);
    }

    public static function sourceLabel(string $source): string
    {
        $key = strtolower(trim($source));

        $label = match ($key) {
            'nmap' => 'Varredura de portas',
            'nuclei' => 'Assinaturas conhecidas',
            'owasp' => 'Análise web',
            'owaspr', 'crawler' => 'Rastreamento HTTP',
            'dast' => 'Auditoria web',
            'network' => 'Varredura de portas',
            default => self::isVendorKey($key)
                ? 'Motor Vulnix'
                : ($source !== '' ? $source : 'Motor Vulnix'),
        };

        return self::normalizeTechnicalEncoding($label);
    }

    private static function isVendorKey(string $key): bool
    {
        foreach (self::VENDOR_TOKENS as $token) {
            if ($key === $token || str_contains($key, $token)) {
                return true;
            }
        }

        return false;
    }

    private static function containsVendorToken(string $normalized): bool
    {
        foreach (self::VENDOR_TOKENS as $token) {
            if (str_contains($normalized, $token)) {
                return true;
            }
        }

        return false;
    }

    private static function genericUnavailableMessage(string $normalized): string
    {
        if (str_contains($normalized, 'nao encontrado') || str_contains($normalized, 'não encontrado')) {
            return 'Capacidade indisponível no pacote.';
        }

        if (str_contains($normalized, 'nao configurado') || str_contains($normalized, 'não configurado')) {
            return 'Módulo não configurado.';
        }

        return 'Capacidade indisponível no pacote.';
    }

    private static function redactPaths(string $text): string
    {
        $patterns = [
            '/[A-Za-z]:\\\\[^\s<>"\'|]+/u',
            '/\/(?:var|tmp|home|users|opt|usr|program files|programdata)[^\s<>"\'|]*/iu',
            '/Tools_bin[^\s<>"\'|]*/iu',
        ];

        foreach ($patterns as $pattern) {
            $text = preg_replace($pattern, '[caminho interno]', $text) ?? $text;
        }

        return $text;
    }

    private static function redactLocalUrls(string $text): string
    {
        $patterns = [
            '/https?:\/\/(?:127\.0\.0\.1|localhost)(?::\d+)?[^\s<>"\'|]*/iu',
            '/\b(?:127\.0\.0\.1|localhost):\d{2,5}\b/iu',
            '/\bporta\s+\d{4,5}\b/iu',
        ];

        foreach ($patterns as $pattern) {
            $text = preg_replace($pattern, '[serviço local]', $text) ?? $text;
        }

        return $text;
    }

    private static function redactExecutables(string $text): string
    {
        return preg_replace('/\b[^\s<>"\'|]+\.exe\b/iu', '[executável interno]', $text) ?? $text;
    }

    private static function redactVendorTokens(string $text): string
    {
        foreach (self::VENDOR_TOKENS as $token) {
            $text = preg_replace('/\b' . preg_quote($token, '/') . '\b/iu', '', $text) ?? $text;
        }

        $text = preg_replace('/\s{2,}/', ' ', $text) ?? $text;

        return $text;
    }

    /**
     * Normalize legacy mojibake and escaped UTF-8 bytes from scanner output.
     * This is intentionally applied only at the user-facing boundary.
     */
    private static function normalizeTechnicalEncoding(string $text): string
    {
        $text = preg_replace_callback(
            '/(?:\\\\x[0-9a-fA-F]{2})+/',
            static function (array $match): string {
                preg_match_all('/\\\\x([0-9a-fA-F]{2})/', $match[0], $bytes);

                return pack('C*', ...array_map('hexdec', $bytes[1] ?? []));
            },
            $text
        ) ?? $text;

        if (preg_match('/[ÃÂâð]/u', $text) === 1 && function_exists('mb_convert_encoding')) {
            $candidate = mb_convert_encoding($text, 'ISO-8859-1', 'UTF-8');
            if (preg_match('//u', $candidate) === 1) {
                $text = $candidate;
            }
        }

        return $text;
    }
}
