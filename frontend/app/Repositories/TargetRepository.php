<?php

namespace App\Repositories;

use App\Models\Target;
use App\Models\Vulnerabilidade;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Repositorio de alvos.
 *
 * Explicacao leiga: guarda as consultas reutilizadas sobre alvos monitorados.
 * A tela pede "me da os alvos filtrados" ou "me da contagem de risco" e nao
 * precisa saber como a query SQL/Eloquent e montada.
 */
class TargetRepository
{
    /**
     * @param array<int, string> $types
     * @param array<int, string> $lastScanStatuses
     * @param array<int, string> $risks
     */
    public function queryForIndex(
        string $search = '',
        array $types = [],
        array $lastScanStatuses = [],
        array $risks = [],
        string $sortBy = 'created_at',
        string $sortDir = 'desc'
    ): Builder
    {
        $query = Target::query()
            ->when($search, function (Builder $query) use ($search) {
                $query->where('url', 'like', "%{$search}%")
                    ->orWhere('descricao', 'like', "%{$search}%");
            });

        $this->applyIndexSort($query, $sortBy, $sortDir);

        return $this->applyIndexFilters($query, $types, $lastScanStatuses, $risks);
    }

    private function applyIndexSort(Builder $query, string $sortBy, string $sortDir): void
    {
        $direction = strtolower($sortDir) === 'asc' ? 'asc' : 'desc';

        match ($sortBy) {
            'url' => $query->orderBy('url', $direction),
            'risk' => $query
                ->orderBy($this->riskScoreSubquery(), $direction)
                ->orderByDesc('created_at'),
            'last_scan' => $query
                ->orderBy($this->lastScanAtSubquery(), $direction)
                ->orderByDesc('created_at'),
            default => $query->orderBy('created_at', $direction),
        };
    }

    private function riskScoreSubquery(): \Illuminate\Database\Query\Builder
    {
        return Vulnerabilidade::query()
            ->selectRaw(
                "COALESCE(SUM(CASE severidade"
                . " WHEN 'critical' THEN 10000"
                . " WHEN 'high' THEN 1000"
                . " WHEN 'medium' THEN 100"
                . " WHEN 'low' THEN 10"
                . " ELSE 1 END), 0)"
            )
            ->whereColumn('vulnerabilidades.target_id', 'targets.id')
            ->getQuery();
    }

    private function lastScanAtSubquery(): \Illuminate\Database\Query\Builder
    {
        return \App\Models\Scan::query()
            ->selectRaw('COALESCE(MAX(COALESCE(finalizado_em, iniciado_em, created_at)), 0)')
            ->whereColumn('scans.target_id', 'targets.id')
            ->whereNull('scans.deleted_at')
            ->getQuery();
    }

    /** @param array<int, string> $types @param array<int, string> $lastScanStatuses @param array<int, string> $risks */
    public function applyIndexFilters(
        Builder $query,
        array $types = [],
        array $lastScanStatuses = [],
        array $risks = []
    ): Builder {
        return $query
            ->when($types !== [], fn (Builder $q) => $q->whereIn('tipo', $types))
            ->when($risks !== [], fn (Builder $q) => $q->whereHas(
                'vulnerabilidades',
                fn (Builder $vq) => $vq->whereIn('severidade', $risks)
            ))
            ->when($lastScanStatuses !== [], fn (Builder $q) => $q->whereIn('id', function ($sub) use ($lastScanStatuses) {
                $sub->from('scans as latest')
                    ->select('latest.target_id')
                    ->whereNull('latest.deleted_at')
                    ->whereIn('latest.status', $lastScanStatuses)
                    ->whereRaw('latest.id = (select max(s.id) from scans s where s.target_id = latest.target_id and s.deleted_at is null)');
            }));
    }

    public function activeTargets(): Collection
    {
        return Target::where('ativo', true)->orderBy('url')->get();
    }

    public function findById(int $id): ?Target
    {
        return Target::find($id);
    }

    public function urls(): array
    {
        return Target::pluck('url')->toArray();
    }

    public function severityCountsForTargets(Collection $targetIds): array
    {
        return Vulnerabilidade::whereIn('target_id', $targetIds)
            ->selectRaw('target_id, severidade, COUNT(*) as total')
            ->groupBy('target_id', 'severidade')
            ->get()
            ->groupBy('target_id')
            ->map(fn ($items) => $items->pluck('total', 'severidade')->toArray())
            ->toArray();
    }
}
