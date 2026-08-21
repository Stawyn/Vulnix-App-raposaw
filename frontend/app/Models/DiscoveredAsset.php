<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Asset descoberto pelo modulo de Descoberta.
 *
 * Explicacao leiga: representa algo que o Vulnix encontrou antes de virar alvo
 * monitorado, por exemplo um dominio, subdominio, IP, porta e servico aberto.
 * Esses registros alimentam a arvore da tela Descoberta.
 */
class DiscoveredAsset extends Model
{
    protected $fillable = [
        'domain',
        'subdomain',
        'ip',
        'port',
        'service',
        'status',
        'metadata',
        'host_info',
        'last_seen',
    ];

    protected $casts = [
        'last_seen' => 'datetime',
        'metadata' => 'array',
        'host_info' => 'array',
    ];
}
