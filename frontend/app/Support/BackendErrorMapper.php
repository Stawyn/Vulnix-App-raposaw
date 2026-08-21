<?php

namespace App\Support;

/**
 * Tradutor de erros tecnicos para mensagens seguras.
 *
 * Explicacao leiga: o backend pode devolver detalhes internos, portas, nomes
 * tecnicos ou excecoes. Esta classe transforma isso em uma frase curta que o
 * usuario entende e que nao vaza informacao sensivel.
 */
class BackendErrorMapper
{
    public function scanStartFailure(int $status, mixed $detail): string
    {
        $detailText = is_scalar($detail) ? (string) $detail : 'Erro no serviço local';

        if ($status === 404 && str_contains(strtolower($detailText), 'scan')) {
            return 'Sistema online, mas conectado a outro banco de dados. Reinicie o app para usar o mesmo banco da interface.';
        }

        return 'Não foi possível iniciar a varredura: ' . $detailText;
    }

    public function scanOffline(): string
    {
        return 'Serviços internos offline. Inicie o serviço antes de varrer.';
    }

    public function scanCancelFailure(mixed $detail = null): string
    {
        $detailText = is_scalar($detail) ? (string) $detail : 'Erro no serviço local';
        return 'Não foi possível cancelar a varredura: ' . $detailText;
    }

    public function discoveryBackendOffline(): string
    {
        return 'Não foi possível conectar ao serviço de descoberta. Verifique se os serviços internos estão ativos e tente novamente.';
    }

    public function discoveryStartFailure(mixed $detail = null): string
    {
        return 'Falha ao iniciar descoberta. Tente novamente em alguns instantes.';
    }
}
