<?php

// Documentação leiga: documentacao-leiga/laravel/01_ROTAS.md

use Illuminate\Support\Facades\Route;
use App\Livewire\Dashboard;
use App\Livewire\TargetIndex;
use App\Livewire\TargetForm;
use App\Livewire\ScanIndex;
use App\Livewire\ScanForm;
use App\Livewire\DiscoveryIndex;
use App\Livewire\Settings;
use App\Livewire\SastIndex;
use App\Livewire\ReportTargetIndex;
use App\Livewire\ReportScanIndex;
use App\Livewire\ReportOptions;
use App\Livewire\EmailBreachIndex;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ScanReportController;
use App\Http\Controllers\SastReportController;
use Illuminate\Http\Request;
use Native\Desktop\Facades\Window;

/*
|--------------------------------------------------------------------------
| Vulnix — Rotas Web
|--------------------------------------------------------------------------
|
| Dashboard (Overview): /
| Targets CRUD:         /targets, /targets/create, /targets/{id}/edit
| Scans CRUD:           /scans, /scans/create, /scans/{id}/edit
|
*/

// ══ Dashboard ══
Route::post('/_native/window/minimize', function () {
    try {
        Window::minimize('main');
    } catch (\Throwable $exception) {
        report($exception);
    }

    return response()->noContent();
})->name('native.window.minimize');

Route::post('/_native/window/maximize', function () {
    try {
        Window::maximize('main');
    } catch (\Throwable $exception) {
        report($exception);
    }

    return response()->noContent();
})->name('native.window.maximize');

Route::post('/_native/window/close', function () {
    try {
        Window::close('main');
    } catch (\Throwable $exception) {
        report($exception);
    }

    return response()->noContent();
})->name('native.window.close');

Route::match(['GET', 'POST'], '/setup', fn () => redirect()->route('auth.login'))->name('auth.setup');
Route::get('/login', [AuthController::class, 'showLogin'])->name('auth.login');
Route::post('/login', [AuthController::class, 'login'])->name('auth.login.store');
Route::post('/logout', [AuthController::class, 'logout'])->name('auth.logout');

Route::get('/', Dashboard::class)->name('dashboard');
Route::redirect('/dashboard', '/');
Route::view('/assistant', 'assistant')->name('assistant');

// ══ Targets ══
Route::get('/targets', TargetIndex::class)->name('targets.index');
Route::get('/targets/create', TargetForm::class)->name('targets.create');
Route::get('/targets/{target}/edit', TargetForm::class)->name('targets.edit');

// ══ Scans ══
Route::get('/scans', ScanIndex::class)->name('scans.index');
Route::get('/scans/create', ScanForm::class)->name('scans.create');
Route::get('/scans/{scan}/edit', ScanForm::class)->name('scans.edit');
Route::get('/scans/{scan}/report/download', [ScanReportController::class, 'download'])->name('scans.report.download');
Route::get('/scans/{scan}/report/{type?}', [ScanReportController::class, 'show'])->name('scans.report');
Route::get('/sast', SastIndex::class)->name('sast.index');
Route::get('/sast/{sastScan}/report', [SastReportController::class, 'show'])->name('sast.report');
Route::get('/sast/{sastScan}/report/download/html', [SastReportController::class, 'downloadHtml'])->name('sast.report.download.html');
Route::get('/sast/{sastScan}/report/download/json', [SastReportController::class, 'downloadJson'])->name('sast.report.download.json');
Route::get('/sast/{sastScan}/report/download/sarif', [SastReportController::class, 'downloadSarif'])->name('sast.report.download.sarif');
Route::get('/reports', ReportTargetIndex::class)->name('reports.index');
Route::redirect('/reports/generate', '/reports')->name('reports.generate');
Route::get('/reports/targets/{target}', ReportScanIndex::class)->name('reports.target');
Route::get('/reports/scans/{scan}', ReportOptions::class)->name('reports.scan');
Route::get('/reports/{relatorio}/view', [ScanReportController::class, 'viewArchive'])->name('reports.view');
Route::get('/reports/{relatorio}/download', [ScanReportController::class, 'downloadArchive'])->name('reports.download');
Route::get('/scans/{scan}', \App\Livewire\ScanDetail::class)->name('scans.show');

// ══ Vulnerabilities ══
Route::get('/vulnerabilities', \App\Livewire\VulnerabilityIndex::class)->name('vulnerabilities.index');

// ══ Discovery ══
Route::get('/discovery', DiscoveryIndex::class)->name('discovery');

// ══ Email breach exposure ══
Route::get('/email-exposure', EmailBreachIndex::class)->name('email-breach.index');

// ══ Settings ══
Route::get('/settings', Settings::class)->name('settings');

Route::get('/opcache-reset', function(Request $request) {
    abort_unless(
        app()->environment('local') && in_array($request->ip(), ['127.0.0.1', '::1'], true),
        404
    );

    if (function_exists('opcache_reset')) {
        opcache_reset();
    }
    return 'OPCache Reset OK';
});
