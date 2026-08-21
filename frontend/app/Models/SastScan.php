<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SastScan extends Model
{
    protected $fillable = [
        'project_name',
        'target_path',
        'profile',
        'status',
        'options',
        'tools_used',
        'summary',
        'severity_counts',
        'report_path',
        'sarif_path',
        'raw_output',
        'error_message',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'options' => 'array',
        'tools_used' => 'array',
        'summary' => 'array',
        'severity_counts' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public const STATUS_LABELS = [
        'aguardando' => 'Na fila',
        'em_progresso' => 'Analisando',
        'concluido' => 'Concluída',
        'falhou' => 'Erro',
        'cancelado' => 'Cancelada',
    ];

    public const PROFILE_LABELS = [
        'ci' => 'Validação rápida',
        'audit' => 'Auditoria completa',
        'research' => 'Investigação ampla',
    ];

    public const PROFILE_DETAILS = [
        'ci' => [
            'eyebrow' => 'Mais rápido',
            'description' => 'Prioriza problemas com evidência forte e reduz alertas incertos. Indicado para validar alterações frequentes.',
            'impact' => 'Menor cobertura, maior objetividade.',
        ],
        'audit' => [
            'eyebrow' => 'Recomendado',
            'description' => 'Equilibra profundidade e precisão para uma revisão de segurança do projeto inteiro.',
            'impact' => 'Boa cobertura sem excesso de alertas.',
        ],
        'research' => [
            'eyebrow' => 'Mais abrangente',
            'description' => 'Explora sinais menos óbvios e inclui mais candidatos para revisão humana.',
            'impact' => 'Demora mais e pode trazer suspeitas não confirmadas.',
        ],
    ];

    public const FAIL_ON_LABELS = [
        'none' => 'Não bloquear',
        'critical' => 'Bloquear com risco crítico',
        'high' => 'Bloquear com risco alto ou crítico',
        'medium' => 'Bloquear com risco médio ou superior',
        'low' => 'Bloquear com qualquer risco',
    ];

    public const FAIL_ON_DESCRIPTIONS = [
        'none' => 'A análise sempre gera o relatório e não sinaliza falha para automações.',
        'critical' => 'Sinaliza falha somente quando existir pelo menos um problema crítico.',
        'high' => 'Sinaliza falha quando existir problema alto ou crítico.',
        'medium' => 'Sinaliza falha quando existir problema médio, alto ou crítico.',
        'low' => 'Sinaliza falha quando qualquer problema de segurança for confirmado.',
    ];

    public const SEVERITY_KEYS = ['critical', 'high', 'medium', 'low'];

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? Str::headline((string) $this->status);
    }

    public function getProfileLabelAttribute(): string
    {
        return self::PROFILE_LABELS[$this->profile] ?? Str::upper((string) $this->profile);
    }

    public function getDurationLabelAttribute(): string
    {
        if (!$this->started_at) {
            return '—';
        }

        $end = $this->finished_at ?: now();
        $seconds = max(0, $this->started_at->diffInSeconds($end));

        if ($seconds >= 3600) {
            return floor($seconds / 3600) . 'h ' . floor(($seconds % 3600) / 60) . 'm';
        }

        if ($seconds >= 60) {
            return floor($seconds / 60) . 'm ' . ($seconds % 60) . 's';
        }

        return $seconds . 's';
    }

    public function normalizedSeverityCounts(): array
    {
        return array_merge([
            'critical' => 0,
            'high' => 0,
            'medium' => 0,
            'low' => 0,
        ], $this->severity_counts ?: []);
    }

    public function totalFindings(): int
    {
        $summaryTotal = Arr::get($this->summary ?: [], 'total_vulnerabilities');

        if (is_numeric($summaryTotal)) {
            return (int) $summaryTotal;
        }

        return array_sum($this->normalizedSeverityCounts());
    }

    public function needsReviewCount(): int
    {
        return (int) Arr::get($this->summary ?: [], 'needs_review', 0);
    }

    public function topRisk(): string
    {
        $risk = Arr::get($this->summary ?: [], 'top_risk');

        return is_string($risk) && trim($risk) !== '' ? $risk : 'Nenhum risco principal registrado';
    }

    public function reportAbsolutePath(): ?string
    {
        return $this->report_path ? Storage::disk('local')->path($this->report_path) : null;
    }

    public function sarifAbsolutePath(): ?string
    {
        return $this->sarif_path ? Storage::disk('local')->path($this->sarif_path) : null;
    }

    public function scopeRecent($query)
    {
        return $query->orderByDesc('created_at');
    }
}
