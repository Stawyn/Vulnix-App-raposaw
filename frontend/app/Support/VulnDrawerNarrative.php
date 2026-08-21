<?php

namespace App\Support;

use App\Models\Vulnerabilidade;
use App\Models\VulnerabilityEvidence;

/**
 * Aggregates Acunetix-style narrative sections for the vulnerability drawer.
 */
class VulnDrawerNarrative
{
    public const EMPTY_LABEL = 'Não informado';

    /** @var list<string> */
    private const DESCRIPTION_PATHS = [
        'info.description',
        'issue.issue_background',
        'issue.description',
        'description',
        'long_description',
        'vt_description',
    ];

    /** @var list<string> */
    private const IMPACT_PATHS = [
        'info.impact',
        'issue.issue_background_detail',
        'issue.impact',
        'impact',
    ];

    /** @var list<string> */
    private const REMEDIATION_PATHS = [
        'info.remediation',
        'issue.remediation_background',
        'issue.remediation_detail',
        'remediation_background',
        'remediation_detail',
        'recommendation',
        'remediation',
    ];

    /** @var list<string> */
    private const CVSS_SCORE_PATHS = [
        'info.classification.cvss-score',
        'classification.cvss-score',
    ];

    /** @var list<string> */
    private const CVSS_METRICS_PATHS = [
        'info.classification.cvss-metrics',
        'classification.cvss-metrics',
    ];

    /** @var list<string> */
    private const CWE_PATHS = [
        'info.classification.cwe-id',
        'issue.cwe_id',
        'issue.cwe',
        'cwe_id',
        'cwe-id',
        'cwe',
    ];

    /** @var list<string> */
    private const CVE_PATHS = [
        'info.classification.cve-id',
        'cve_id',
        'cve-id',
        'cve',
    ];

    /**
     * @return array{
     *     attack_rows: list<array{label: string, value: string}>,
     *     description: string,
     *     impact: string,
     *     remediation: string,
     *     classification: array{cwe: string, cve: string, cvss_score: string, cvss_metrics: string},
     *     technical_evidence: string,
     *     has_technical_evidence: bool
     * }
     */
    public static function for(Vulnerabilidade $vuln): array
    {
        $metadataList = self::metadataList($vuln);

        return [
            'attack_rows' => self::attackRows($vuln, $metadataList),
            'description' => VulnContentLocalizer::localize(self::description($vuln, $metadataList), $vuln, 'description'),
            'impact' => VulnContentLocalizer::localize(self::impact($vuln, $metadataList), $vuln, 'impact'),
            'remediation' => VulnContentLocalizer::localize(self::remediation($vuln, $metadataList), $vuln, 'remediation'),
            'classification' => self::classification($vuln, $metadataList),
            'technical_evidence' => self::technicalEvidence($vuln),
            'has_technical_evidence' => self::hasTechnicalEvidence($vuln),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $metadataList
     * @return list<array{label: string, value: string}>
     */
    private static function attackRows(Vulnerabilidade $vuln, array $metadataList): array
    {
        if (RelevantOpenPort::isOpenPortFinding($vuln)) {
            return self::openPortAttackRows($vuln, $metadataList);
        }

        $rows = [];

        $url = trim((string) ($vuln->url_afetada ?? ''));
        if ($url !== '') {
            $rows[] = ['label' => 'URL afetada', 'value' => $url];
        }

        $attackFieldMap = [
            'URL casada' => ['matched-at', 'matched_at', 'issue.url', 'url', 'affects_url'],
            'Método' => ['method', 'request.method', 'issue.request.method'],
            'Caminho' => ['path', 'issue.path'],
            'Parâmetro' => ['parameter', 'param', 'affects_detail', 'issue.parameter', 'issue.insertion_point'],
            'Host' => ['host', 'issue.origin.host'],
            'Porta' => ['port'],
            'Payload' => ['payload', 'attack', 'issue.payload'],
            'Tipo' => ['type', 'issue.type', 'issue.issue_type'],
            'Template' => ['template-id', 'template', 'id'],
        ];

        foreach ($attackFieldMap as $label => $paths) {
            $value = self::firstMetadataValue($metadataList, $paths);
            if ($value === null) {
                continue;
            }

            $rows[] = ['label' => $label, 'value' => $value];
        }

        if ($rows === []) {
            $rows[] = ['label' => 'Detalhes', 'value' => self::EMPTY_LABEL];
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $metadataList
     * @return list<array{label: string, value: string}>
     */
    private static function openPortAttackRows(Vulnerabilidade $vuln, array $metadataList): array
    {
        $rows = [];
        $facts = OpenPortDisplay::portFacts($vuln);

        if (is_array($facts)) {
            $rows[] = ['label' => 'Alvo', 'value' => $facts['endpoint']];

            $portService = $facts['port'] !== null
                ? $facts['port'] . '/' . $facts['protocol'] . ' · ' . $facts['service']
                : $facts['service'];
            $rows[] = ['label' => 'Porta / serviço', 'value' => $portService];
        }

        foreach (['Parâmetro' => ['parameter', 'param', 'issue.parameter', 'issue.insertion_point'], 'Template' => ['template-id', 'template', 'id']] as $label => $paths) {
            $value = self::firstMetadataValue($metadataList, $paths);
            if ($value !== null) {
                $rows[] = ['label' => $label, 'value' => $value];
            }
        }

        if ($rows === []) {
            $rows[] = ['label' => 'Detalhes', 'value' => self::EMPTY_LABEL];
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $metadataList
     */
    private static function description(Vulnerabilidade $vuln, array $metadataList): string
    {
        $typeDescription = trim((string) ($vuln->vulnerabilityType?->descricao ?? ''));
        if ($typeDescription !== '') {
            return $typeDescription;
        }

        $modelDescription = trim((string) ($vuln->descricao ?? ''));
        if ($modelDescription !== '') {
            if (RelevantOpenPort::isOpenPortFinding($vuln)) {
                $summary = OpenPortDisplay::impactSummary($vuln);

                return $summary ?? $modelDescription;
            }

            return $modelDescription;
        }

        $fromMetadata = self::firstMetadataText($metadataList, self::DESCRIPTION_PATHS);
        if ($fromMetadata !== null) {
            return $fromMetadata;
        }

        return self::EMPTY_LABEL;
    }

    /**
     * @param  list<array<string, mixed>>  $metadataList
     */
    private static function impact(Vulnerabilidade $vuln, array $metadataList): string
    {
        $typeImpact = trim((string) ($vuln->vulnerabilityType?->impacto ?? ''));
        if ($typeImpact !== '') {
            return $typeImpact;
        }

        if (RelevantOpenPort::isOpenPortFinding($vuln)) {
            $summary = OpenPortDisplay::impactSummary($vuln);
            if ($summary !== null) {
                return $summary;
            }
        }

        $fromMetadata = self::firstMetadataText($metadataList, self::IMPACT_PATHS);
        if ($fromMetadata !== null) {
            return $fromMetadata;
        }

        return self::EMPTY_LABEL;
    }

    /**
     * @param  list<array<string, mixed>>  $metadataList
     */
    private static function remediation(Vulnerabilidade $vuln, array $metadataList): string
    {
        $typeRemediation = trim((string) ($vuln->vulnerabilityType?->remediacao ?? ''));
        if ($typeRemediation !== '') {
            return $typeRemediation;
        }

        $suggestion = trim((string) ($vuln->sugestao_ia ?? ''));
        if ($suggestion !== '') {
            return $suggestion;
        }

        foreach ($vuln->evidences ?? [] as $evidence) {
            if (!$evidence instanceof VulnerabilityEvidence) {
                continue;
            }

            $evidenceRemediation = trim((string) ($evidence->remediation ?? ''));
            if ($evidenceRemediation !== '') {
                return $evidenceRemediation;
            }
        }

        $fromMetadata = self::firstMetadataText($metadataList, self::REMEDIATION_PATHS);
        if ($fromMetadata !== null) {
            return $fromMetadata;
        }

        return self::EMPTY_LABEL;
    }

    /**
     * @param  list<array<string, mixed>>  $metadataList
     * @return array{cwe: string, cve: string, cvss_score: string, cvss_metrics: string}
     */
    private static function classification(Vulnerabilidade $vuln, array $metadataList): array
    {
        $cwe = self::normalizeCwe(
            (string) (
                $vuln->vulnerabilityType?->cwe_id
                ?: $vuln->cwe_id
                ?: self::firstMetadataValue($metadataList, self::CWE_PATHS)
                ?? ''
            )
        );
        $cve = self::normalizeCve(
            (string) (
                $vuln->vulnerabilityType?->cve_id
                ?: $vuln->cve_id
                ?: self::firstMetadataValue($metadataList, self::CVE_PATHS)
                ?? ''
            )
        );
        $cvssScore = trim((string) (
            $vuln->vulnerabilityType?->cvss_score
            ?: self::firstMetadataValue($metadataList, self::CVSS_SCORE_PATHS)
            ?? ''
        ));
        $cvssMetrics = trim((string) (
            $vuln->vulnerabilityType?->cvss_metrics
            ?: self::firstMetadataValue($metadataList, self::CVSS_METRICS_PATHS)
            ?? ''
        ));

        return [
            'cwe' => $cwe !== '' ? $cwe : self::EMPTY_LABEL,
            'cve' => $cve !== '' ? $cve : self::EMPTY_LABEL,
            'cvss_score' => $cvssScore !== '' ? $cvssScore : self::EMPTY_LABEL,
            'cvss_metrics' => $cvssMetrics !== '' ? $cvssMetrics : self::EMPTY_LABEL,
        ];
    }

    private static function technicalEvidence(Vulnerabilidade $vuln): string
    {
        $primary = trim((string) ($vuln->evidencia ?? ''));
        if ($primary !== '') {
            return UserFacingSanitizer::sanitize($primary) ?? 'Evidência técnica disponível.';
        }

        $chunks = [];
        foreach ($vuln->evidences ?? [] as $evidence) {
            if (!$evidence instanceof VulnerabilityEvidence) {
                continue;
            }

            $lines = array_filter([
                $evidence->external_name ? OpenPortDisplay::sourceLabel((string) ($evidence->source_key ?? '')) . ': ' . $evidence->external_name : null,
                $evidence->affected_url ? 'URL: ' . $evidence->affected_url : null,
                $evidence->parameter_key ? 'Parâmetro: ' . $evidence->parameter_key : null,
                $evidence->evidence ? (UserFacingSanitizer::sanitize(trim((string) $evidence->evidence)) ?? '[detalhe técnico]') : null,
            ]);

            foreach ($evidence->technicalMetadataLines(8) as $line) {
                $lines[] = $line;
            }

            if ($lines !== []) {
                $chunks[] = implode("\n", $lines);
            }
        }

        return $chunks !== [] ? implode("\n\n", $chunks) : '';
    }

    private static function hasTechnicalEvidence(Vulnerabilidade $vuln): bool
    {
        if (trim((string) ($vuln->evidencia ?? '')) !== '') {
            return true;
        }

        foreach ($vuln->evidences ?? [] as $evidence) {
            if (!$evidence instanceof VulnerabilityEvidence) {
                continue;
            }

            if (trim((string) ($evidence->evidence ?? '')) !== '') {
                return true;
            }

            $metadata = is_array($evidence->raw_metadata) ? $evidence->raw_metadata : [];
            if ($metadata !== []) {
                return true;
            }
        }

        return false;
    }

    private static function sourceLine(Vulnerabilidade $vuln): string
    {
        $fontes = is_array($vuln->fontes) ? array_values(array_filter($vuln->fontes)) : [];
        if ($fontes !== []) {
            return implode(' + ', array_map(
                fn ($source) => OpenPortDisplay::sourceLabel((string) $source),
                $fontes,
            ));
        }

        return (string) ($vuln->scan?->tipo_label ?? OpenPortDisplay::defaultSourceLabel());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function metadataList(Vulnerabilidade $vuln): array
    {
        $list = [];

        foreach ($vuln->evidences ?? [] as $evidence) {
            if ($evidence instanceof VulnerabilityEvidence && is_array($evidence->raw_metadata) && $evidence->raw_metadata !== []) {
                $list[] = $evidence->raw_metadata;
            }
        }

        foreach (is_array($vuln->evidencias_fontes) ? $vuln->evidencias_fontes : [] as $payload) {
            if (is_array($payload) && $payload !== []) {
                $list[] = $payload;
            }
        }

        return $list;
    }

    /**
     * @param  list<array<string, mixed>>  $metadataList
     * @param  list<string>  $paths
     */
    private static function firstMetadataText(array $metadataList, array $paths): ?string
    {
        $value = self::firstMetadataValue($metadataList, $paths);

        return $value !== null ? self::stripHtml($value) : null;
    }

    /**
     * @param  list<array<string, mixed>>  $metadataList
     * @param  list<string>  $paths
     */
    private static function firstMetadataValue(array $metadataList, array $paths): ?string
    {
        foreach ($metadataList as $metadata) {
            foreach ($paths as $path) {
                $value = self::normalizeScalar(self::dotGet($metadata, $path));
                if ($value !== null) {
                    return $value;
                }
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

    private static function normalizeScalar(mixed $value): ?string
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }

        if (is_array($value)) {
            $flat = array_values(array_filter(array_map(
                fn ($item) => is_scalar($item) ? trim((string) $item) : null,
                $value,
            )));

            if ($flat === []) {
                return null;
            }

            $value = implode(', ', $flat);
        }

        if (!is_scalar($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text !== '' ? $text : null;
    }

    private static function stripHtml(string $text): string
    {
        $text = preg_replace('/<br\s*\/?>/i', "\n", $text) ?? $text;
        $text = preg_replace('/<\/p\s*>/i', "\n", $text) ?? $text;
        $text = strip_tags($text);
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    private static function normalizeCwe(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        if (preg_match('/^CWE-\d+/i', $value)) {
            return strtoupper($value);
        }

        if (ctype_digit($value)) {
            return 'CWE-' . $value;
        }

        return $value;
    }

    private static function normalizeCve(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        return strtoupper($value);
    }
}
