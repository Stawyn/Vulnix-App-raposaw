<?php

namespace App\Http\Controllers;

use App\Models\Relatorio;
use App\Models\Scan;
use App\Services\Audit\AuditLogService;
use App\Services\Reports\ReportArchiveService;
use App\Services\Reports\ScanReportService;
use App\Services\Scans\ScanDisplayService;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ScanReportController extends Controller
{
    private const TYPED_REPORTS = ['technical', 'affected', 'executive'];

    public function show(Scan $scan, ScanReportService $reports, ScanDisplayService $display): Response
    {
        $type = request()->route('type');

        if ($type !== null && $type !== '') {
            abort_unless(in_array($type, self::TYPED_REPORTS, true), 404);

            return response()->view("reports.scan-{$type}", $reports->typedDataFor($scan, $display));
        }

        return response()->view('reports.scan', $reports->dataFor($scan));
    }

    public function download(Scan $scan, ReportArchiveService $archive): BinaryFileResponse
    {
        $artifact = $archive->createHtmlArchive($scan);

        return response()->download($artifact['absolute_path'], $artifact['filename'], [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function viewArchive(Relatorio $relatorio, ReportArchiveService $archive): Response
    {
        $path = $archive->absolutePath($relatorio);
        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function downloadArchive(
        Relatorio $relatorio,
        ReportArchiveService $archive,
        AuditLogService $audit,
    ): BinaryFileResponse {
        $path = $archive->absolutePath($relatorio);
        abort_unless(is_file($path), 404);

        $audit->record(
            'report',
            'relatorio',
            (int) $relatorio->id,
            'report.archive_download',
            sprintf('Relatorio arquivado #%d baixado.', $relatorio->id)
        );

        return response()->download($path, $archive->downloadName($relatorio), [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }
}
