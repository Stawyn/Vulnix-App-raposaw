<?php

namespace App\Support;

use App\Models\Vulnerabilidade;

/**
 * Reads vulnerability narrative fields stored in Portuguese in the database.
 */
final class VulnContentLocalizer
{
    public static function localize(?string $text, ?Vulnerabilidade $vuln, string $section): string
    {
        $text = trim((string) $text);

        if ($text === '' || $text === VulnDrawerNarrative::EMPTY_LABEL) {
            return VulnDrawerNarrative::EMPTY_LABEL;
        }

        return $text;
    }

    public static function displayConfidence(?Vulnerabilidade $vuln): ?int
    {
        if ($vuln !== null && RelevantOpenPort::isOpenPortFinding($vuln)) {
            return 100;
        }

        return $vuln?->confianca;
    }
}
