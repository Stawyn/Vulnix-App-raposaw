<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Http;
use App\Models\Scan;

Schedule::call(function () {
    $apiUrl = rtrim(config('vulnix.api_url', 'http://localhost:8001'), '/');
    $now = now();
    $due = Scan::where('status', 'aguardando')
        ->whereNull('recorrencia')
        ->whereNotNull('agendamento')
        ->where('agendamento', '<=', $now)
        ->get();
    foreach ($due as $scan) {
        try {
            Http::timeout(5)->post("{$apiUrl}/api/v1/scans/{$scan->id}/run");
            $scan->update(['status' => 'em_progresso']);
        } catch (\Throwable $e) {
            \Log::warning("Scheduler: não disparou scan {$scan->id}: {$e->getMessage()}");
        }
    }
})->everyMinute()->name('vulnix-scheduled-scans')->withoutOverlapping();

Schedule::command('scans:dispatch-recurrent')
    ->everyMinute()
    ->name('vulnix-recurrent-scans')
    ->withoutOverlapping();
