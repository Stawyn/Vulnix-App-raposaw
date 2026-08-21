<?php

namespace App\Repositories;

use App\Models\Scan;
use App\Models\Vulnerabilidade;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Repositorio de varreduras.
 *
 * Explicacao leiga: concentra buscas e operacoes comuns da tabela de scans,
 * como listar com filtro, criar uma varredura na fila, remover varias e montar
 * contagens de vulnerabilidades por severidade.
 */
class ScanRepository
{
    /**
     * @param array<int, string> $statuses
     * @param array<int, string> $profiles
     * @param array<int, string> $risks
     */
    public function queryForIndex(
        string $search = '',
        array $statuses = [],
        array $profiles = [],
        array $risks = [],
        string $sortBy = 'executed_at',
        string $sortDir = 'desc'
    ): Builder
    {
        $query = Scan::with('target')
            ->whereHas('target')
            ->when($search, function (Builder $query) use ($search) {
                $query->whereHas('target', function (Builder $targetQuery) use ($search) {
                    $targetQuery->where('url', 'like', "%{$search}%")
                        ->orWhere('descricao', 'like', "%{$search}%");
                });
            })
            ->when($statuses !== [], fn (Builder $q) => $q->whereIn('status', $statuses))
            ->when($profiles !== [], fn (Builder $q) => $q->whereIn('tipo_scan', $profiles))
            ->when($risks !== [], fn (Builder $q) => $q->whereHas(
                'vulnerabilidades',
                fn (Builder $vq) => $vq->whereIn('severidade', $risks)
            ));

        return $this->applyIndexSort($query, $sortBy, $sortDir);
    }

    private function applyIndexSort(Builder $query, string $sortBy, string $sortDir): Builder
    {
        $direction = strtolower($sortDir) === 'asc' ? 'asc' : 'desc';

        return match ($sortBy) {
            'target' => $query
                ->orderBy(
                    \App\Models\Target::query()
                        ->select('url')
                        ->whereColumn('targets.id', 'scans.target_id')
                        ->getQuery(),
                    $direction
                )
                ->orderByDesc('id'),
            'status' => $query->orderBy('status', $direction)->orderByDesc('id'),
            'risk' => $query
                ->orderBy(
                    Vulnerabilidade::query()
                        ->selectRaw(
                            "COALESCE(SUM(CASE severidade"
                            . " WHEN 'critical' THEN 10000"
                            . " WHEN 'high' THEN 1000"
                            . " WHEN 'medium' THEN 100"
                            . " WHEN 'low' THEN 10"
                            . " ELSE 1 END), 0)"
                        )
                        ->whereColumn('vulnerabilidades.scan_id', 'scans.id')
                        ->getQuery(),
                    $direction
                )
                ->orderByDesc('id'),
            default => $query->orderByRaw(
                'COALESCE(finalizado_em, iniciado_em, created_at) ' . strtoupper($direction)
            ),
        };
    }

    public function createQueued(int|string $targetId, string $profile, array $extra = []): Scan
    {
        return Scan::create([
            'target_id' => $targetId,
            'tipo_scan' => $profile,
            'status' => 'aguardando',
            ...$extra,
        ]);
    }

    public function deleteById(int $id): void
    {
        $vulnerabilitiesDeleted = Vulnerabilidade::query()->where('scan_id', $id)->delete();
        $scansDeleted = Scan::query()->whereKey($id)->delete();

        Log::channel('vulnix_actions')->info('scan.delete', [
            'scan_id' => $id,
            'scans_deleted' => $scansDeleted,
            'vulnerabilities_deleted' => $vulnerabilitiesDeleted,
        ]);
    }

    public function deleteMany(array $ids): void
    {
        $ids = $this->validIds($ids);
        if ($ids === []) {
            return;
        }

        $vulnerabilitiesDeleted = Vulnerabilidade::query()->whereIn('scan_id', $ids)->delete();
        $scansDeleted = Scan::query()->whereIn('id', $ids)->delete();

        Log::channel('vulnix_actions')->info('scan.delete_many', [
            'scan_ids' => $ids,
            'scans_deleted' => $scansDeleted,
            'vulnerabilities_deleted' => $vulnerabilitiesDeleted,
        ]);
    }

    public function deleteForTargetIds(array $targetIds): void
    {
        $targetIds = $this->validIds($targetIds);
        if ($targetIds === []) {
            return;
        }

        $scanIds = Scan::query()->whereIn('target_id', $targetIds)->pluck('id');
        $vulnerabilitiesDeleted = Vulnerabilidade::query()
            ->where(function (Builder $query) use ($targetIds, $scanIds): void {
                $query->whereIn('target_id', $targetIds);

                if ($scanIds->isNotEmpty()) {
                    $query->orWhereIn('scan_id', $scanIds->all());
                }
            })
            ->delete();
        $scansDeleted = Scan::query()->whereIn('target_id', $targetIds)->delete();

        Log::channel('vulnix_actions')->info('target.scan_children_deleted', [
            'target_ids' => $targetIds,
            'scan_ids_count' => $scanIds->count(),
            'scans_deleted' => $scansDeleted,
            'vulnerabilities_deleted' => $vulnerabilitiesDeleted,
        ]);
    }

    public function severityCountsForScans(Collection $scanIds): array
    {
        return Vulnerabilidade::whereIn('scan_id', $scanIds)
            ->selectRaw('scan_id, severidade, COUNT(*) as total')
            ->groupBy('scan_id', 'severidade')
            ->get()
            ->groupBy('scan_id')
            ->map(fn ($items) => $items->pluck('total', 'severidade')->toArray())
            ->toArray();
    }

    public function lastScansForTargets(Collection $targetIds): Collection
    {
        return Scan::whereIn('target_id', $targetIds)
            ->whereNull('deleted_at')
            ->whereIn('id', function ($query) use ($targetIds) {
                $query->selectRaw('MAX(id)')
                    ->from('scans')
                    ->whereIn('target_id', $targetIds)
                    ->whereNull('deleted_at')
                    ->groupBy('target_id');
            })
            ->get()
            ->keyBy('target_id');
    }

    private function validIds(array $ids): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', $ids),
            fn (int $id): bool => $id > 0
        )));
    }
}
