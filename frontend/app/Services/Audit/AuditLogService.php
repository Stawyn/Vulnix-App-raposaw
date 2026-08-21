<?php

namespace App\Services\Audit;

use App\Models\LogApp;
use Illuminate\Support\Facades\Log;
use Throwable;

class AuditLogService
{
    public function record(
        string $type,
        ?string $entity,
        ?int $entityId,
        string $action,
        ?string $description = null,
        string $severity = 'info',
    ): void {
        try {
            LogApp::create([
                'tipo' => substr($type, 0, 30),
                'entidade' => $entity ? substr($entity, 0, 100) : null,
                'entidade_id' => $entityId,
                'acao' => substr($action, 0, 50),
                'descricao' => $description,
                'criticidade' => substr($severity, 0, 10),
            ]);
        } catch (Throwable $exception) {
            Log::channel('vulnix_actions')->warning('audit.persist_failed', [
                'entity' => $entity,
                'entity_id' => $entityId,
                'action' => $action,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
