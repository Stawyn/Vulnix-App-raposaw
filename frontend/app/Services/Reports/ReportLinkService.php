<?php

namespace App\Services\Reports;

use App\Models\Relatorio;
use App\Models\SastScan;
use App\Models\Scan;
use Illuminate\Support\Str;

class ReportLinkService
{
    public function scanViewUrl(Scan $scan): string
    {
        return route('reports.scan', $scan);
    }

    public function scanLegacyReportUrl(Scan $scan): string
    {
        return route('scans.report', $scan);
    }

    public function scanDownloadUrl(Scan $scan): string
    {
        return route('scans.report.download', $scan);
    }

    public function archiveDownloadUrl(Relatorio $report): string
    {
        return route('reports.download', $report);
    }

    public function archiveViewUrl(Relatorio $report): ?string
    {
        return route('reports.view', $report);
    }

    public function typedReportUrl(Scan $scan, string $type): string
    {
        return route('scans.report', ['scan' => $scan, 'type' => $type]);
    }

    public function archiveFilename(Relatorio $report): string
    {
        $name = basename(str_replace('\\', '/', (string) $report->caminho_arquivo));

        if ($name !== '') {
            return $name;
        }

        return sprintf(
            'vulnix-scan-%d-report-%s.%s',
            (int) ($report->scan_id ?? 0),
            $report->created_at?->format('Ymd-His') ?? now()->format('Ymd-His'),
            $report->formato ?: 'html',
        );
    }

    public function formatLabel(?string $format): string
    {
        return match (strtolower((string) $format)) {
            'html' => 'HTML',
            'json' => 'JSON',
            'sarif' => 'SARIF',
            'pdf' => 'PDF',
            default => strtoupper((string) $format) ?: 'HTML',
        };
    }

    public function sastViewUrl(SastScan $scan): string
    {
        return route('sast.report', $scan);
    }

    public function sastDownloadHtmlUrl(SastScan $scan): string
    {
        return route('sast.report.download.html', $scan);
    }

    public function sastDownloadJsonUrl(SastScan $scan): ?string
    {
        return $scan->report_path ? route('sast.report.download.json', $scan) : null;
    }

    public function sastDownloadSarifUrl(SastScan $scan): ?string
    {
        return $scan->sarif_path ? route('sast.report.download.sarif', $scan) : null;
    }

    public function sastDownloadName(SastScan $scan, string $format): string
    {
        $slug = Str::slug($scan->project_name ?: 'projeto');

        return sprintf('vulnix-sast-%d-%s-%s.%s', $scan->id, $slug, now()->format('Ymd-His'), $format);
    }
}
