<?php

// Documentação leiga: documentacao-leiga/laravel/03_MODELS.md

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Model: Scan (Varredura)
 *
 * Representa uma varredura de segurança executada contra um target.
 * Cada scan usa um perfil tecnico de varredura.
 * Explicacao leiga: cada linha desta tabela e uma execucao ou agendamento de
 * analise contra um alvo.
 *
 * ┌──────────────────────────────────────────────────────┐
 * │ Relacionamentos:                                     │
 * │ - belongsTo Target  (cada scan pertence a 1 target)  │
 * │ - hasMany Vulnerabilidade (1 scan = N vulns)         │
 * └──────────────────────────────────────────────────────┘
 *
 * @property int      $id
 * @property int      $target_id
 * @property string   $tipo_scan       (full|rapido|nuclei|nmap|subdomain)
 * @property string   $status          (aguardando|em_progresso|concluido|falhou|cancelado)
 * @property array    $configuracoes
 * @property DateTime $agendamento
 * @property DateTime $iniciado_em
 * @property DateTime $finalizado_em
 * @property int      $total_vulnerabilidades
 * @property string   $resultado_bruto
 */
class Scan extends Model
{
    use SoftDeletes;

    /**
     * O banco operacional compartilhado com o backend usa BIGINT sem
     * autoincremento no SQLite. Reserve o proximo identificador antes do
     * INSERT para manter o contrato numerico dos scans.
     */
    protected static function booted(): void
    {
        static::creating(static function (self $scan): void {
            if ($scan->getKey() !== null) {
                return;
            }

            $scan->setAttribute(
                $scan->getKeyName(),
                ((int) static::query()->max($scan->getKeyName())) + 1
            );
        });
    }

    protected $fillable = [
        'target_id',
        'tipo_scan',
        'status',
        'configuracoes',
        'agendamento',
        'recorrencia',
        'proxima_execucao',
        'iniciado_em',
        'finalizado_em',
        'total_vulnerabilidades',
        'resultado_bruto',
    ];

    protected $casts = [
        'configuracoes'    => 'array',
        'agendamento'      => 'datetime',
        'proxima_execucao' => 'datetime',
        'iniciado_em'      => 'datetime',
        'finalizado_em'    => 'datetime',
    ];

    public const RECORRENCIA_LABELS = [
        'diario'      => 'Diário',
        'semanal'     => 'Semanal',
        'mensal'      => 'Mensal',
        'trimestral'  => 'Trimestral',
        'anual'       => 'Anual',
    ];

    public function markFailedWithReason(string $message): void
    {
        $config = $this->configuracoes ?: [];
        $config['last_error'] = $message;
        $config['last_message'] = $message;

        $this->forceFill([
            'status' => 'falhou',
            'finalizado_em' => now(),
            'configuracoes' => $config,
        ])->save();
    }

    // ══════════════════════════════════════════
    // CONSTANTES — Mapeamento de status → cor CSS
    // ══════════════════════════════════════════

    /**
     * Cores para cada status (usadas nos badges da UI).
     * Mapeia status → classe CSS Bootstrap.
     */
    public const STATUS_CORES = [
        'aguardando'   => 'warning',    // amarelo
        'em_progresso' => 'primary',    // azul
        'concluido'    => 'success',    // verde
        'falhou'       => 'danger',     // vermelho
        'cancelado'    => 'secondary',  // cinza
    ];

    /**
     * Labels legíveis para cada status.
     */
    public const STATUS_LABELS = [
        'aguardando'   => 'Na fila',
        'em_progresso' => 'Analisando',
        'concluido'    => 'Concluída',
        'falhou'       => 'Erro',
        'cancelado'    => 'Interrompida',
    ];

    /**
     * Labels legíveis para tipos de scan, ordenados do mais recomendado ao mais específico.
     */
    public const PRIMARY_PROFILE_KEYS = [
        'nmap',
        'nuclei',
        'owaspr',
        'owasp_owaspr',
    ];

    public const TIPO_LABELS = [
        'nmap'         => 'Port Scan',
        'subdomain'    => 'Discovery',
        'nuclei'       => 'CVE Scan',
        'owaspr'       => 'Auditoria web',
        'owasp_owaspr' => 'Full',
        // Compatibilidade com registros antigos: ambos usam o fluxo web atual.
        'owasp'        => 'Auditoria web',
        'rapido' => 'Superfície de rede — Rápida (Legado)',
        'full' => 'Varredura de rede completa (Legado)',
    ];

    /**
     * Nomes curtos de capacidade (diagnóstico e configurações).
     */
    public const CAPABILITY_LABELS = [
        'nmap'         => 'Port Scan',
        'subdomain'    => 'Discovery',
        'nuclei'       => 'CVE Scan',
        'owaspr'       => 'Auditoria web',
        'owasp_owaspr' => 'Full',
        'owasp'        => 'Auditoria web',
    ];

    /**
     * Descrições curtas de cada perfil, usadas no modal de Quick Scan.
     */
    public const TIPO_DESCRICOES = [
        'nmap'         => 'Mapeia portas abertas, serviços em execução e versões expostas na rede. Use como primeiro passo para entender o que está acessível antes de testes mais profundos.',
        'subdomain'    => 'Descobre subdomínios relacionados ao domínio principal para ampliar o escopo autorizado da análise.',
        'nuclei'       => 'Procura CVEs conhecidas, painéis expostos, arquivos sensíveis e configurações inseguras com verificações rápidas e objetivas.',
        'owaspr'       => 'Executa auditoria web em páginas, formulários, rotas e entradas da aplicação, com evidências detalhadas.',
        'owasp_owaspr' => 'Combina Port Scan, CVE Scan e auditoria web em uma única análise.',
        'owasp'        => 'Executa auditoria web em páginas, formulários, rotas e entradas da aplicação, com evidências detalhadas.',
        'rapido'       => 'Perfil legado: varredura rápida de portas comuns.',
        'full'         => 'Perfil legado: varredura ampla de portas na rede.',
    ];

    /**
     * Texto curto para tooltip (?) em cada cartão de perfil — sem nomes de motor interno.
     */
    public const TIPO_HINTS = [
        'nmap'         => 'Foco em rede: portas, serviços e versões. Duração típica: 1–5 min.',
        'subdomain'    => 'Foco em descoberta de subdomínios. Duração típica: 30 s–2 min.',
        'nuclei'       => 'Foco em CVEs, exposições e falhas conhecidas. Duração típica: 3–10 min.',
        'owaspr'       => 'Foco em auditoria web e entradas da aplicação. Duração típica: 10–30 min.',
        'owasp_owaspr' => 'Combina rede, CVEs e auditoria web. Duração típica: 20–60+ min.',
        'owasp'        => 'Foco em auditoria web e entradas da aplicação. Duração típica: 10–30 min.',
        'rapido'       => 'Compatibilidade com varreduras antigas de portas comuns.',
        'full'         => 'Compatibilidade com varreduras antigas de faixa ampla de portas.',
    ];

    /**
     * Metadados exibidos na selecao de perfil.
     */
    public const TIPO_META = [
        'nmap' => [
            'engine' => 'Motor de Rede',
            'speed' => 'Quick',
            'depth' => 'Low / Medium',
            'duration' => '~1-5 min',
            'quality' => 'Reconhecimento de rede',
            'best_for' => 'Portas abertas, serviços, versões e exposição de rede.',
            'finds' => 'Portas abertas, identificações de serviços, serviços inseguros e superfície inicial.',
            'icon' => 'bi-hdd-network',
        ],
        'nuclei' => [
            'engine' => 'Motor de CVEs',
            'speed' => 'Quick',
            'depth' => 'Medium',
            'duration' => '~3-10 min',
            'quality' => 'CVEs conhecidas',
            'best_for' => 'CVEs conhecidas, configurações incorretas e arquivos ou painéis expostos.',
            'finds' => 'CVEs, exposições, arquivos padrão e verificações de alta confiança.',
            'icon' => 'bi-crosshair',
        ],
        'owaspr' => [
            'engine' => 'Motor de auditoria web',
            'speed' => 'Medium',
            'depth' => 'High',
            'duration' => '~10-30 min',
            'quality' => 'Cobertura web',
            'best_for' => 'Páginas, formulários, rotas, parâmetros e entradas da aplicação.',
            'finds' => 'Vulnerabilidades web, entradas, cabeçalhos, cookies e comportamento inseguro.',
            'icon' => 'bi-shield-check',
        ],
        'owasp' => [
            'engine' => 'Motor de auditoria web',
            'speed' => 'Slow',
            'depth' => 'High',
            'duration' => '~15-45 min',
            'quality' => 'Cobertura Profunda',
            'best_for' => 'Auditoria web profunda em aplicações, páginas, formulários e rotas.',
            'finds' => 'Vulnerabilidades web dinâmicas, validações ativas e evidências detalhadas.',
            'icon' => 'bi-shield-check',
        ],
        'owasp_owaspr' => [
            'engine' => 'Motores web combinados',
            'speed' => 'Slow',
            'depth' => 'Very High',
            'duration' => '~20-60+ min',
            'quality' => 'Cobertura web máxima',
            'best_for' => 'Maior cobertura de rede, descoberta, CVEs e auditoria web em um único perfil.',
            'finds' => 'Portas, CVEs, exposições, formulários, cabeçalhos e achados correlacionados.',
            'icon' => 'bi-layers',
        ],
        'rapido' => [
            'engine' => 'Motor de Rede',
            'speed' => 'Fast',
            'depth' => 'Low',
            'duration' => '<1 min',
            'quality' => 'Legacy Recon',
            'best_for' => 'Compatibilidade com scans antigos.',
            'finds' => 'Portas comuns.',
            'icon' => 'bi-clock-history',
        ],
        'full' => [
            'engine' => 'Motor de Rede',
            'speed' => 'Slow',
            'depth' => 'High',
            'duration' => '~15-30 min',
            'quality' => 'Legacy Network',
            'best_for' => 'Compatibilidade com scans antigos.',
            'finds' => 'Portas 1-65535 e versões.',
            'icon' => 'bi-clock-history',
        ],
        'subdomain' => [
            'engine' => 'Motor de Descoberta',
            'speed' => 'Quick',
            'depth' => 'Recon',
            'duration' => '~30s-2 min',
            'quality' => 'Discovery',
            'best_for' => 'Subdomínios relacionados ao domínio principal.',
            'finds' => 'Subdomínios descobertos.',
            'icon' => 'bi-diagram-3',
        ],
    ];

    // ══════════════════════════════════════════
    // CAPACIDADES (UI sem expor ferramentas)
    // ══════════════════════════════════════════

    public static function capabilityLabel(string $key): string
    {
        return self::CAPABILITY_LABELS[$key]
            ?? self::TIPO_LABELS[$key]
            ?? $key;
    }

    public static function sanitizeCapabilityMessage(?string $message): ?string
    {
        return \App\Support\UserFacingSanitizer::sanitizeCapabilityMessage($message);
    }

    public static function profileHint(string $key): string
    {
        return self::TIPO_HINTS[$key]
            ?? self::TIPO_DESCRICOES[$key]
            ?? (self::TIPO_META[$key]['best_for'] ?? 'Perfil de varredura do Vulnix.');
    }

    /**
     * @param array<string, mixed> $state
     */
    public static function capabilitySummary(string $key, array $state): ?string
    {
        $raw = $state['message'] ?? $state['reason'] ?? null;
        $sanitized = self::sanitizeCapabilityMessage(is_string($raw) ? $raw : null);

        if ($sanitized !== null) {
            return $sanitized;
        }

        $available = (bool) ($state['available'] ?? false);
        $online = (bool) ($state['online'] ?? $available);
        $launchable = (bool) ($state['launchable'] ?? false);

        if ($available && $online) {
            return null;
        }

        if ($key === 'owaspr') {
            if ($available || $launchable) {
                return 'Módulo de auditoria web desligado.';
            }
        }

        if ($available && $launchable) {
            return 'Inicia sob demanda ao executar uma varredura.';
        }

        return match ($key) {
            'nmap' => 'Motor de rede indisponível no pacote.',
            'subdomain' => 'Módulo de discovery indisponível no pacote.',
            'nuclei' => 'Verificador de CVEs indisponível no pacote.',
            'owaspr' => 'Módulo de auditoria web não configurado.',
            'owasp' => 'Módulo de auditoria web não configurado.',
            'owasp_owaspr' => 'Nenhum módulo web disponível no pacote.',
            default => 'Capacidade indisponível no pacote.',
        };
    }

    /**
     * @return list<array{key: string, label: string, state: string, statusLabel: string, hint: ?string}>
     */
    public static function capabilitiesForDiagnostic(?array $scannerProfiles): array
    {
        $scannerProfiles = is_array($scannerProfiles) ? $scannerProfiles : [];
        $capabilities = [];

        foreach (self::PRIMARY_PROFILE_KEYS as $key) {
            $state = is_array($scannerProfiles[$key] ?? null) ? $scannerProfiles[$key] : [];
            $available = (bool) ($state['available'] ?? false);
            $online = (bool) ($state['online'] ?? $available);
            $launchable = (bool) ($state['launchable'] ?? false);

            if ($key === 'owaspr') {
                if ($online) {
                    $uiState = 'online';
                    $statusLabel = 'Pronto';
                } elseif ($available || $launchable) {
                    $uiState = 'offline';
                    $statusLabel = 'Offline';
                } else {
                    $uiState = 'offline';
                    $statusLabel = 'Indisponível';
                }
            } elseif ($available && $online) {
                $uiState = 'online';
                $statusLabel = 'Pronto';
            } elseif ($available && $launchable) {
                $uiState = 'warning';
                $statusLabel = 'Manual';
            } else {
                $uiState = 'offline';
                $statusLabel = 'Indisponível';
            }

            $capabilities[] = [
                'key' => $key,
                'label' => self::capabilityLabel($key),
                'state' => $uiState,
                'statusLabel' => $statusLabel,
                'hint' => null,
            ];
        }

        return $capabilities;
    }

    /**
     * @param list<array{state: string}> $capabilities
     * @return array{ready: int, total: int, desc: string, status: string}
     */
    public static function aggregateCapabilityStatus(array $capabilities, bool $motorOnline): array
    {
        $total = count($capabilities);
        $ready = count(array_filter($capabilities, static fn (array $cap): bool => ($cap['state'] ?? '') === 'online'));

        if (! $motorOnline) {
            return [
                'ready' => 0,
                'total' => $total,
                'desc' => 'Recursos locais de varredura indisponíveis',
                'status' => 'offline',
            ];
        }

        if ($ready === $total) {
            return [
                'ready' => $ready,
                'total' => $total,
                'desc' => $total > 0
                    ? "{$ready} de {$total} capacidades prontas"
                    : 'Recursos locais de varredura disponíveis',
                'status' => 'online',
            ];
        }

        if ($ready > 0) {
            return [
                'ready' => $ready,
                'total' => $total,
                'desc' => "{$ready} de {$total} capacidades prontas",
                'status' => 'warning',
            ];
        }

        return [
            'ready' => 0,
            'total' => $total,
            'desc' => 'Capacidades de varredura indisponíveis no pacote',
            'status' => 'warning',
        ];
    }

    // ══════════════════════════════════════════
    // RELACIONAMENTOS
    // ══════════════════════════════════════════

    public static function profileAvailabilityFromHealth(?array $profiles): array
    {
        $profiles = is_array($profiles) ? $profiles : [];
        $availability = [];

        foreach (self::TIPO_LABELS as $profile => $label) {
            $state = $profiles[$profile] ?? null;
            $available = is_array($state) ? (bool) ($state['available'] ?? true) : true;
            $message = is_array($state)
                ? self::sanitizeCapabilityMessage($state['message'] ?? $state['reason'] ?? null)
                : null;

            $availability[$profile] = [
                'available' => $available,
                'online' => is_array($state) ? (bool) ($state['online'] ?? $available) : $available,
                'launchable' => is_array($state) ? (bool) ($state['launchable'] ?? false) : false,
                'message' => $message,
                'reason' => $available ? null : ($message ?: 'Serviços internos indisponíveis agora.'),
            ];
        }

        return $availability;
    }

    public static function visibleProfiles(): array
    {
        return array_intersect_key(self::TIPO_LABELS, array_flip(self::PRIMARY_PROFILE_KEYS));
    }

    public static function firstAvailableProfile(array $availability, string $preferred = 'nmap'): string
    {
        if (($availability[$preferred]['available'] ?? true) === true) {
            return $preferred;
        }

        foreach (self::PRIMARY_PROFILE_KEYS as $profile) {
            if (($availability[$profile]['available'] ?? true) === true) {
                return $profile;
            }
        }

        return $preferred;
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(Target::class);
    }

    public function vulnerabilidades(): HasMany
    {
        return $this->hasMany(Vulnerabilidade::class);
    }

    public function relatorios(): HasMany
    {
        return $this->hasMany(Relatorio::class);
    }

    // ══════════════════════════════════════════
    // ACCESSORS
    // ══════════════════════════════════════════

    /**
     * Retorna a classe CSS Bootstrap para o badge de status.
     * Uso no Blade: <span class="badge bg-{{ $scan->status_cor }}">
     */
    public function getStatusCorAttribute(): string
    {
        return self::STATUS_CORES[$this->status] ?? 'secondary';
    }

    /**
     * Retorna o label legível do status.
     */
    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    /**
     * Retorna o label legível do tipo de scan.
     */
    public function getTipoLabelAttribute(): string
    {
        return self::TIPO_LABELS[$this->tipo_scan] ?? $this->tipo_scan;
    }

    /**
     * Retorna o último erro ocorrido na varredura, se houver.
     */
    public function getLastError(): ?string
    {
        $raw = $this->configuracoes['last_error'] ?? $this->configuracoes['last_message'] ?? null;

        return \App\Support\UserFacingSanitizer::sanitize(is_string($raw) ? $raw : null);
    }

    /**
     * Calcula a duração do scan em formato legível.
     * Retorna null se o scan ainda não terminou.
     */
    public function getDuracaoAttribute(): ?string
    {
        $start = $this->iniciado_em ?: ($this->finalizado_em ? $this->created_at : null);

        if (!$start || !$this->finalizado_em) {
            return null;
        }

        $diff = $start->diff($this->finalizado_em);

        if ($diff->h > 0) {
            return $diff->format('%hh %im %ss');
        }

        return $diff->format('%im %ss');
    }

    // ══════════════════════════════════════════
    // SCOPES
    // ══════════════════════════════════════════

    public function scopeRecentes($query, int $limit = 10)
    {
        return $query->orderByDesc('created_at')->limit($limit);
    }

    public function scopePorStatus($query, string $status)
    {
        return $query->where('status', $status);
    }
}
