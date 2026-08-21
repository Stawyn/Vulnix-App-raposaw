<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use App\Models\Scan;
use Carbon\Carbon;

class DispatchRecurrentScans extends Command
{
    protected $signature = 'scans:dispatch-recurrent';
    protected $description = 'Dispatches recurrent scans whose proxima_execucao is due.';

    public function handle(): int
    {
        $due = Scan::whereNotNull('recorrencia')
            ->whereNotNull('proxima_execucao')
            ->where('proxima_execucao', '<=', now())
            ->whereNotIn('status', ['em_progresso'])
            ->get();

        if ($due->isEmpty()) {
            $this->line('No recurrent scans due.');
            return 0;
        }

        $apiUrl = rtrim(config('vulnix.api_url', 'http://localhost:8001'), '/');

        foreach ($due as $scan) {
            $proxima = $this->calcularProxima($scan->recorrencia, $scan->proxima_execucao->copy());

            if ($scan->status === 'aguardando') {
                $runScan = $scan;
                $runScan->update(['proxima_execucao' => $proxima]);
            } else {
                $runScan = Scan::create([
                    'target_id'        => $scan->target_id,
                    'tipo_scan'        => $scan->tipo_scan,
                    'status'           => 'aguardando',
                    'recorrencia'      => $scan->recorrencia,
                    'proxima_execucao' => $proxima,
                ]);

                $scan->update(['proxima_execucao' => null]);
            }

            try {
                Http::timeout(5)->post("{$apiUrl}/api/v1/scans/{$runScan->id}/run");
                $runScan->update(['status' => 'em_progresso']);
                $this->info("Dispatched scan #{$runScan->id} for target #{$scan->target_id} ({$scan->recorrencia})");
            } catch (\Throwable $e) {
                $this->warn("Failed to dispatch scan #{$runScan->id}: " . $e->getMessage());
            }
        }

        return 0;
    }

    private function calcularProxima(string $recorrencia, Carbon $base): Carbon
    {
        return match($recorrencia) {
            'diario'     => $base->addDay(),
            'semanal'    => $base->addWeek(),
            'mensal'     => $base->addMonth(),
            'trimestral' => $base->addMonths(3),
            'anual'      => $base->addYear(),
            default      => $base->addDay(),
        };
    }
}
