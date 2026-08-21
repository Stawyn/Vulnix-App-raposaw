<?php

namespace App\Services\Reports;

use App\Models\Relatorio;
use App\Models\Scan;
use App\Services\Audit\AuditLogService;
use Illuminate\Support\Facades\File;

class ReportArchiveService
{
    public function __construct(
        private readonly ScanReportService $reports,
        private readonly AuditLogService $audit,
    ) {
    }

    public function createHtmlArchive(Scan $scan): array
    {
        $data = $this->reports->dataFor($scan);
        $html = view('reports.scan', array_merge($data, [
            'downloadMode' => true,
        ]))->render();

        $directory = "reports/scans/{$scan->id}";
        $filename = sprintf(
            'vulnix-scan-%d-report-%s.html',
            $scan->id,
            now()->format('Ymd-His')
        );
        $relativePath = "{$directory}/{$filename}";
        $absoluteDirectory = storage_path("app/{$directory}");
        $absolutePath = storage_path("app/{$relativePath}");

        File::ensureDirectoryExists($absoluteDirectory);
        File::put($absolutePath, $html);

        $report = Relatorio::create([
            'scan_id' => $scan->id,
            'titulo' => 'Relatorio Vulnix - Varredura #' . $scan->id,
            'formato' => 'html',
            'caminho_arquivo' => $relativePath,
        ]);

        $this->audit->record(
            'report',
            'scan',
            (int) $scan->id,
            'report.download',
            sprintf(
                'Relatorio HTML #%d gerado para a varredura #%d em %s.',
                $report->id,
                $scan->id,
                $this->displayPath($relativePath)
            )
        );

        return [
            'report' => $report,
            'absolute_path' => $absolutePath,
            'filename' => $filename,
        ];
    }

    public function absolutePath(Relatorio $report): string
    {
        return storage_path('app/' . ltrim(str_replace('\\', '/', $report->caminho_arquivo), '/'));
    }

    public function downloadName(Relatorio $report): string
    {
        return app(ReportLinkService::class)->archiveFilename($report);
    }

    private function displayPath(string $path): string
    {
        return str_replace('/', DIRECTORY_SEPARATOR, $path);
    }
}
