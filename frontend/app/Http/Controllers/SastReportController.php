<?php

namespace App\Http\Controllers;

use App\Models\SastScan;
use App\Services\Sast\SastReportService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SastReportController extends Controller
{
    public function show(SastScan $sastScan, SastReportService $reports): Response
    {
        abort_unless($sastScan->report_path, 404);

        return response()->view('reports.sast', $reports->dataFor($sastScan));
    }

    public function downloadJson(SastScan $sastScan, SastReportService $reports): BinaryFileResponse
    {
        abort_unless($sastScan->report_path && Storage::disk('local')->exists($sastScan->report_path), 404);

        return response()->download(
            Storage::disk('local')->path($sastScan->report_path),
            $reports->downloadName($sastScan, 'json'),
            [
                'Content-Type' => 'application/json; charset=UTF-8',
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
            ]
        );
    }

    public function downloadSarif(SastScan $sastScan, SastReportService $reports): BinaryFileResponse
    {
        abort_unless($sastScan->sarif_path && Storage::disk('local')->exists($sastScan->sarif_path), 404);

        return response()->download(
            Storage::disk('local')->path($sastScan->sarif_path),
            $reports->downloadName($sastScan, 'sarif'),
            [
                'Content-Type' => 'application/sarif+json; charset=UTF-8',
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
            ]
        );
    }

    public function downloadHtml(SastScan $sastScan, SastReportService $reports): StreamedResponse
    {
        abort_unless($sastScan->report_path, 404);

        $html = view('reports.sast', array_merge($reports->dataFor($sastScan), [
            'downloadMode' => true,
        ]))->render();

        return response()->streamDownload(
            fn () => print($html),
            $reports->downloadName($sastScan, 'html'),
            [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
            ]
        );
    }
}
