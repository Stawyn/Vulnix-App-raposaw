<?php

namespace App\Support;

/**
 * Limpador e validador de dominio.
 *
 * Explicacao leiga: o usuario pode digitar URL completa, dominio com caminho,
 * IP ou porta. Esta classe tenta transformar isso em um host limpo antes de
 * mandar para descoberta/varredura.
 */
class DomainNormalizer
{
    public function clean(string $input): string
    {
        $input = trim($input);

        if (preg_match('#^https?://#i', $input)) {
            $parsed = parse_url($input);
            return $parsed['host'] ?? $input;
        }

        $input = explode('/', $input)[0];
        $input = explode('?', $input)[0];
        $input = explode('#', $input)[0];

        if (preg_match('/^(.+):(\d+)$/', $input, $match)) {
            return $match[1];
        }

        return $input;
    }

    /**
     * Porta explícita no alvo (ex.: 127.0.0.1:1111, https://host:4242/). Null se ausente.
     */
    public function extractExplicitPort(string $input): ?int
    {
        $input = trim($input);

        if ($input === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $input)) {
            $parsed = parse_url($input);
            if (!is_array($parsed) || !isset($parsed['port'])) {
                return null;
            }

            $port = (int) $parsed['port'];

            return ($port >= 1 && $port <= 65535) ? $port : null;
        }

        $hostPart = explode('/', $input)[0];
        $hostPart = explode('?', $hostPart)[0];
        $hostPart = explode('#', $hostPart)[0];

        if (preg_match('/^\[([^\]]+)\]:(\d+)$/', $hostPart, $match)) {
            $port = (int) $match[2];

            return ($port >= 1 && $port <= 65535) ? $port : null;
        }

        if (preg_match('/^(.+):(\d+)$/', $hostPart, $match)) {
            $port = (int) $match[2];

            return ($port >= 1 && $port <= 65535) ? $port : null;
        }

        return null;
    }

    /** Porta única para modo "nenhuma faixa": explícita no alvo ou 80. */
    public function resolveImplicitScanPort(string $input): int
    {
        return $this->extractExplicitPort($input) ?? 80;
    }

    public function isValidDiscoveryHost(string $host): bool
    {
        $host = strtolower(trim($host, " \t\n\r\0\x0B[]"));

        if ($host === '') {
            return false;
        }

        if ($host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP)) {
            return true;
        }

        if (strlen($host) > 253 || !str_contains($host, '.')) {
            return false;
        }

        foreach (explode('.', $host) as $label) {
            if ($label === '' || strlen($label) > 63) {
                return false;
            }

            if (!preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $label)) {
                return false;
            }
        }

        $parts = explode('.', $host);
        $tld = end($parts);

        return preg_match('/^[a-z]{2,63}$/', (string) $tld) === 1;
    }

    public function hostFromUrl(string $url): string
    {
        $parsed = parse_url($url);
        return is_array($parsed) ? (string) ($parsed['host'] ?? '') : '';
    }
}
