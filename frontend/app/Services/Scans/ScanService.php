<?php

// Documentação leiga: documentacao-leiga/laravel/04_SERVICES.md

namespace App\Services\Scans;

use App\Models\Scan;
use App\Repositories\ScanRepository;
use App\Services\Backend\ScanBackendClient;
use App\Support\BackendErrorMapper;
use Illuminate\Support\Carbon;

/**
 * Servico principal de varreduras.
 *
 * Explicacao leiga: centraliza tudo que significa "mexer numa varredura":
 * criar, iniciar, cancelar, sincronizar progresso vindo do backend, calcular
 * recorrencia e disparar varias varreduras em lote.
 */
class ScanService
{
    public function __construct(
        private ScanBackendClient $backend,
        private BackendErrorMapper $errors,
        private ScanRepository $scans,
    ) {
    }

    public function create(array $data): Scan
    {
        return Scan::create($data);
    }

    public function createQueued(int|string $targetId, string $profile, array $extra = []): Scan
    {
        return $this->scans->createQueued($targetId, $profile, $extra);
    }

    public function run(int $scanId): array
    {
        $scan = Scan::find($scanId);
        if (!$scan) {
            return ['ok' => false, 'message' => 'Varredura não encontrada.'];
        }

        try {
            $result = $this->backend->run($scanId);

            if ($result['ok']) {
                $scan->update(['status' => 'em_progresso']);
                return ['ok' => true, 'message' => 'Varredura iniciada com sucesso.', 'scan' => $scan->fresh()];
            }

            $message = $this->errors->scanStartFailure((int) $result['status'], $result['detail']);
            $scan->markFailedWithReason($message);

            return ['ok' => false, 'message' => $message, 'scan' => $scan->fresh()];
        } catch (\Throwable) {
            $message = $this->errors->scanOffline();
            $scan->markFailedWithReason($message);

            return ['ok' => false, 'message' => $message, 'scan' => $scan->fresh()];
        }
    }

    public function cancel(int $scanId): array
    {
        $scan = Scan::find($scanId);
        if (!$scan) {
            return ['ok' => false, 'message' => 'Varredura não encontrada.'];
        }

        try {
            $result = $this->backend->cancel($scanId);
            if ($result['ok']) {
                $scan->update(['status' => 'cancelado']);
                return ['ok' => true, 'message' => 'Varredura cancelada.', 'scan' => $scan->fresh()];
            }

            return [
                'ok' => false,
                'message' => $this->errors->scanCancelFailure($result['detail']),
                'scan' => $scan,
            ];
        } catch (\Throwable) {
            return ['ok' => false, 'message' => 'Erro ao conectar ao motor de varredura.', 'scan' => $scan];
        }
    }

    public function backendStatus(int $scanId): ?array
    {
        try {
            $result = $this->backend->status($scanId);
            return $result['ok'] ? $result['data'] : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function syncFromBackend(Scan $scan, array $data, array $progressMetrics): void
    {
        $updates = [];

        if (isset($data['status']) && $data['status'] !== $scan->status) {
            $updates['status'] = $data['status'];
        }

        if (isset($data['vulns']) && (int) $data['vulns'] !== (int) $scan->total_vulnerabilidades) {
            $updates['total_vulnerabilidades'] = (int) $data['vulns'];
        }

        foreach (['iniciado_em', 'finalizado_em'] as $field) {
            if (array_key_exists($field, $data)) {
                $nextDate = $data[$field] ? Carbon::parse($data[$field]) : null;
                $currentDate = $scan->{$field};

                if (($nextDate && !$currentDate) || (!$nextDate && $currentDate) || ($nextDate && $currentDate && !$currentDate->equalTo($nextDate))) {
                    $updates[$field] = $nextDate;
                }
            }
        }

        $progress = $data['progress'] ?? [];
        $config = $scan->configuracoes ?: [];
        $currentMetrics = $config['progress_metrics'] ?? [];
        unset($currentMetrics['updated_at']);

        if ($currentMetrics != $progressMetrics) {
            $config['progress_metrics'] = [
                ...$progressMetrics,
                'updated_at' => now()->toIso8601String(),
            ];
            $updates['configuracoes'] = $config;
        }

        if (!empty($progress['last_error']) && ($config['last_error'] ?? null) !== $progress['last_error']) {
            $config['last_error'] = (string) $progress['last_error'];
            $updates['configuracoes'] = $config;
        }

        if (!empty($progress['message']) && ($config['last_message'] ?? null) !== $progress['message']) {
            $config['last_message'] = (string) $progress['message'];
            $updates['configuracoes'] = $config;
        }

        if ($updates) {
            $scan->forceFill($updates)->save();
        }
    }

    public function localProgress(Scan $scan): array
    {
        $metrics = $scan->configuracoes['progress_metrics'] ?? [];

        return [
            'scan_id' => $scan->id,
            'status' => $scan->status,
            'vulns' => $scan->total_vulnerabilidades,
            'percent' => $scan->status === 'concluido' ? 100 : ($scan->status === 'aguardando' ? 0 : 50),
            'phase' => $scan->status,
            'message' => 'Status local recuperado do banco de dados.',
            'req_rate' => (float) ($metrics['req_rate'] ?? 0.0),
            'resp_time' => (int) ($metrics['resp_time'] ?? 0),
            'mapped_urls' => (array) ($metrics['mapped_urls'] ?? []),
            'req_count' => (int) ($metrics['req_count'] ?? 0),
            'last_error' => (string) ($scan->configuracoes['last_error'] ?? ''),
        ];
    }

    public function nextExecution(string $recurrence): string
    {
        return match ($recurrence) {
            'diario' => now()->addDay()->format('Y-m-d\TH:i'),
            'semanal' => now()->addWeek()->format('Y-m-d\TH:i'),
            'mensal' => now()->addMonth()->format('Y-m-d\TH:i'),
            'trimestral' => now()->addMonths(3)->format('Y-m-d\TH:i'),
            'anual' => now()->addYear()->format('Y-m-d\TH:i'),
            default => now()->addDay()->format('Y-m-d\TH:i'),
        };
    }

    public function startBatch(array $targetIds, string $profile): int
    {
        $count = 0;

        foreach ($targetIds as $targetId) {
            $scan = $this->scans->createQueued((int) $targetId, $profile);
            $this->run($scan->id);
            $count++;
        }

        return $count;
    }
}
