<?php

namespace App\Support;

/**
 * Helpers pequenos para exibicao de rede.
 *
 * Explicacao leiga: guarda regrinhas visuais que nao merecem ficar espalhadas
 * no Blade, como saber se um servico parece web ou montar a bandeira do pais.
 */
class NetworkUi
{
    public static function isWebService(string $service): bool
    {
        $webServices = ['http', 'https', 'https-alt', 'ssl/http', 'ssl/https', 'http-proxy', 'http-alt'];
        return in_array(strtolower($service), $webServices, true);
    }

    public static function countryFlag(string $code): string
    {
        if (strlen($code) !== 2) {
            return '';
        }

        $code = strtolower($code);
        if ($code === 'lo') {
            return '<i class="bi bi-hdd-network" style="color:var(--vx-text-muted); margin-right:4px;"></i>';
        }

        return "<img src=\"https://flagcdn.com/w20/{$code}.png\" width=\"16\" alt=\"{$code}\" style=\"vertical-align: middle; margin-right: 4px; border-radius: 2px; margin-bottom: 2px;\">";
    }
}
