<?php

namespace App\Services\Scans;

use App\Models\Scan;
use App\Services\Backend\BackendHealthClient;

/**
 * Servico de disponibilidade de perfis.
 *
 * Explicacao leiga: pergunta ao motor quais tipos de varredura podem ser usados
 * agora e ajuda a escolher um perfil valido quando o preferido nao estiver
 * disponivel.
 */
class ScanProfileService
{
    public function __construct(private BackendHealthClient $healthClient)
    {
    }

    public function availability(): array
    {
        $health = $this->healthClient->health();

        return Scan::profileAvailabilityFromHealth($health['scanner_profiles'] ?? []);
    }

    public function firstAvailable(array $availability, string $preferred = 'nmap'): string
    {
        return Scan::firstAvailableProfile($availability, $preferred);
    }
}
