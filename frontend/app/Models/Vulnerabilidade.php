<?php

// Documentação leiga: documentacao-leiga/laravel/03_MODELS.md

namespace App\Models;

use App\Support\OpenPortDisplay;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Model: Vulnerabilidade
 *
 * Representa uma vulnerabilidade encontrada durante um scan.
 * Segue o padrão CVSS para classificação de severidade.
 * Explicacao leiga: cada linha desta tabela e um problema, alerta ou informacao
 * encontrada em um alvo durante uma varredura.
 *
 * @property int    $id
 * @property int    $scan_id
 * @property int    $target_id
 * @property string $nome
 * @property string $descricao
 * @property string $severidade   (critical|high|medium|low|info)
 * @property string $cve_id
 * @property string $evidencia
 * @property string $url_afetada
 * @property string $sugestao_ia
 * @property bool   $falso_positivo
 */
class Vulnerabilidade extends Model
{
    protected $fillable = [
        'scan_id',
        'target_id',
        'vulnerability_type_id',
        'canonical_key',
        'dedupe_key',
        'location_key',
        'parameter_key',
        'nome',
        'descricao',
        'severidade',
        'cve_id',
        'cwe_id',
        'evidencia',
        'fontes',
        'evidencias_fontes',
        'ocorrencias',
        'url_afetada',
        'sugestao_ia',
        'i18n_source',
        'falso_positivo',
        'status',
        'confianca',
        'last_seen',
    ];

    protected $casts = [
        'falso_positivo' => 'boolean',
        'confianca'      => 'integer',
        'fontes'         => 'array',
        'evidencias_fontes' => 'array',
        'i18n_source'    => 'array',
        'ocorrencias'    => 'integer',
        'last_seen'      => 'datetime',
    ];

    public const STATUS_LABELS = [
        'aberto'          => 'Aberto',
        'corrigido'       => 'Corrigido',
        'falso_positivo'  => 'Falso Positivo',
        'ignorado'        => 'Ignorado',
    ];

    public const STATUS_CORES = [
        'aberto'          => '#374151',
        'corrigido'       => '#15803d',
        'falso_positivo'  => 'var(--vx-text-muted)',
        'ignorado'        => 'var(--vx-text-dim)',
    ];

    /**
     * Cores para badges de severidade na UI.
     * Seguem o padrão visual do OWASP.
     */
    public const SEVERIDADE_CORES = [
        'critical' => '#c62828', // vermelho escuro
        'high'     => '#e53935', // vermelho
        'medium'   => '#f57c00', // laranja
        'low'      => '#fdd835', // amarelo
        'info'     => '#90a4ae', // cinza azulado
    ];

    public const SEVERIDADE_LABELS = [
        'critical' => 'Crítico',
        'high'     => 'Alto',
        'medium'   => 'Médio',
        'low'      => 'Baixo',
        'info'     => 'Info',
    ];

    // ══════════════════════════════════════════
    // RELACIONAMENTOS
    // ══════════════════════════════════════════

    public function scan(): BelongsTo
    {
        return $this->belongsTo(Scan::class);
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(Target::class);
    }

    public function vulnerabilityType(): BelongsTo
    {
        return $this->belongsTo(VulnerabilityType::class);
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(VulnerabilityEvidence::class, 'vulnerability_id');
    }

    // ══════════════════════════════════════════
    // ACCESSORS
    // ══════════════════════════════════════════

    public function getSeveridadeCorAttribute(): string
    {
        return self::SEVERIDADE_CORES[$this->severidade] ?? '#90a4ae';
    }

    public function getSeveridadeLabelAttribute(): string
    {
        return self::SEVERIDADE_LABELS[$this->severidade] ?? $this->severidade;
    }

    public function getNomeExibicaoAttribute(): string
    {
        return OpenPortDisplay::title($this);
    }

    public function getSubtituloExibicaoAttribute(): ?string
    {
        return OpenPortDisplay::subtitle($this);
    }
}
