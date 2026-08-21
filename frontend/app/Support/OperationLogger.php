<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Log;
use Throwable;

class OperationLogger
{
    public static function run(
        string $channel,
        string $operation,
        array $context,
        Closure $callback
    ) {
        Log::channel($channel)->info("Iniciando operação: {$operation}", $context);

        try {
            $result = $callback();

            $logStatus = is_array($result)
                ? ($result['_log_status'] ?? null)
                : null;

            $resultForLog = is_array($result)
                ? self::removeInternalLogKeys($result)
                : $result;

            if ($logStatus === 'failure') {
                Log::channel($channel)->error("Operação finalizada com falha: {$operation}", array_merge($context, [
                    'result' => $resultForLog,
                ]));

                return $resultForLog;
            }

            if ($logStatus === 'negative') {
                Log::channel($channel)->warning("Operação finalizada com retorno negativo: {$operation}", array_merge($context, [
                    'result' => $resultForLog,
                ]));

                return $resultForLog;
            }

            Log::channel($channel)->info("Operação finalizada com sucesso: {$operation}", array_merge($context, [
                'result' => $resultForLog,
            ]));

            return $resultForLog;
        } catch (Throwable $e) {
            Log::channel($channel)->error("Operação finalizada com erro inesperado: {$operation}", array_merge($context, [
                'error_message' => $e->getMessage(),
                'error_class' => get_class($e),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]));

            throw $e;
        }
    }

    private static function removeInternalLogKeys(array $result): array
    {
        unset($result['_log_status']);

        return $result;
    }

    public static function negative(array $result): array
    {
        return array_merge($result, [
            '_log_status' => 'negative',
        ]);
    }

    public static function failure(array $result): array
    {
        return array_merge($result, [
            '_log_status' => 'failure',
        ]);
    }
}