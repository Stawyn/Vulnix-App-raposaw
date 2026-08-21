<?php

namespace App\Services\Sast;

use App\Models\SastScan;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SastReportService
{
    private const SEVERITY_RANK = [
        'critical' => 1,
        'high' => 2,
        'medium' => 3,
        'low' => 4,
        'info' => 5,
    ];

    public function dataFor(SastScan $scan): array
    {
        $report = $this->readReport($scan);
        $consolidated = $report['consolidated_report'] ?? [];
        $summary = is_array($consolidated['summary'] ?? null)
            ? $consolidated['summary']
            : ($scan->summary ?: []);

        $vulnerabilities = collect($consolidated['vulnerabilities'] ?? [])
            ->filter(fn ($item) => is_array($item))
            ->sortBy(fn (array $item) => self::SEVERITY_RANK[Str::lower((string) ($item['severity'] ?? 'info'))] ?? 99)
            ->values()
            ->map(fn (array $item, int $index) => $this->findingRow($item, $index + 1));

        $needsReview = collect($consolidated['needs_review'] ?? [])
            ->filter(fn ($item) => is_array($item))
            ->take(25)
            ->values()
            ->map(fn (array $item, int $index) => $this->findingRow($item, $index + 1, 'REVIEW'));

        return [
            'scan' => $scan,
            'report' => $report,
            'generatedAt' => now(),
            'summary' => $summary,
            'severityCounts' => $scan->normalizedSeverityCounts(),
            'vulnerabilities' => $vulnerabilities,
            'needsReview' => $needsReview,
            'topPriorities' => $vulnerabilities
                ->filter(fn (array $row) => in_array($row['severity_key'], ['critical', 'high'], true))
                ->take(5)
                ->values(),
            'phases' => $report['phases'] ?? [],
            'toolsUsed' => $report['tools_used'] ?? ($scan->tools_used ?: []),
        ];
    }

    public function readReport(SastScan $scan): array
    {
        if (!$scan->report_path || !Storage::disk('local')->exists($scan->report_path)) {
            return [];
        }

        $decoded = json_decode(Storage::disk('local')->get($scan->report_path), true);

        return is_array($decoded) ? $decoded : [];
    }

    public function downloadName(SastScan $scan, string $extension = 'json'): string
    {
        return sprintf(
            'vulnix-sast-%d-%s.%s',
            $scan->id,
            Str::slug($scan->project_name ?: 'projeto'),
            $extension
        );
    }

    private function findingRow(array $item, int $index, string $prefix = 'VULN'): array
    {
        $severity = Str::lower((string) ($item['severity'] ?? 'info'));
        $files = collect(Arr::wrap($item['affected_files'] ?? $item['files'] ?? []))
            ->filter(fn ($file) => is_scalar($file))
            ->map(fn ($file) => (string) $file)
            ->values()
            ->all();

        $evidence = collect(Arr::wrap($item['evidence'] ?? []))
            ->map(fn ($value) => is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
            ->filter()
            ->values()
            ->all();

        return [
            'id' => $item['id'] ?? sprintf('%s-%03d', $prefix, $index),
            'title' => $item['vulnerability'] ?? $item['title'] ?? 'Achado SAST',
            'severity' => Str::headline($severity),
            'severity_key' => $severity,
            'category' => $item['category'] ?? 'sem categoria',
            'confidence' => $item['confidence'] ?? 'não informado',
            'confidence_score' => $item['confidence_score'] ?? null,
            'cwe' => $item['cwe'] ?? null,
            'description' => $item['description'] ?? $item['summary'] ?? 'Sem descrição no relatório bruto.',
            'attack_vector' => $item['attack_vector'] ?? null,
            'fix_suggestion' => $item['fix_suggestion'] ?? $item['recommendation'] ?? null,
            'code_snippet' => $item['code_snippet'] ?? null,
            'evidence' => $evidence,
            'affected_files' => $files,
            'bundle' => $item['bundle'] ?? null,
            'source' => $item['source'] ?? 'motor',
        ];
    }
}
