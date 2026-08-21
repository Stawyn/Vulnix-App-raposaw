<?php

namespace App\Services\Targets;

use App\Models\Target;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Servico do formulario de alvos.
 *
 * Explicacao leiga: recebe dados ja validados pela tela e cria ou atualiza
 * alvos no banco. A tela nao precisa saber como o model Target e salvo.
 */
class TargetFormService
{
    public function formRowsForEdit(int $targetId): array
    {
        $target = Target::findOrFail($targetId);

        return [[
            'url' => $target->url,
            'descricao' => $target->descricao ?? '',
            'tipo' => $target->tipo,
        ]];
    }

    public function update(int $targetId, array $data): void
    {
        $this->withSqliteRetry(function () use ($targetId, $data): void {
            Target::findOrFail($targetId)->update($data);
        });
    }

    public function createMany(array $targets): int
    {
        return $this->withSqliteRetry(function () use ($targets): int {
            foreach ($targets as $data) {
                Target::create([
                    'url' => $data['url'],
                    'descricao' => $data['descricao'] ?: null,
                    'tipo' => $data['tipo'],
                    'ativo' => true,
                ]);
            }

            return count($targets);
        });
    }

    /**
     * O banco operacional e compartilhado com o motor de varredura Python.
     * SQLite pode recusar uma escrita curta enquanto o motor consolida os
     * resultados; repetir a transacao evita perder o cadastro nesse intervalo.
     */
    private function withSqliteRetry(callable $callback): mixed
    {
        $maxAttempts = 4;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                return DB::transaction($callback);
            } catch (QueryException $exception) {
                $message = strtolower($exception->getMessage());
                $isLocked = str_contains($message, 'database is locked')
                    || str_contains($message, 'database table is locked');

                if (!$isLocked || $attempt === $maxAttempts) {
                    throw $exception;
                }

                Log::warning('[TargetFormService] SQLite bloqueado; repetindo cadastro', [
                    'attempt' => $attempt,
                ]);
                usleep(min(250000 * $attempt, 1000000));
            }
        }

        throw new \RuntimeException('Não foi possível salvar o alvo agora.');
    }
}
