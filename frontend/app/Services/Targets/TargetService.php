<?php

// Documentação leiga: documentacao-leiga/laravel/04_SERVICES.md

namespace App\Services\Targets;

use App\Models\Target;
use App\Repositories\DiscoveredAssetRepository;
use App\Repositories\ScanRepository;
use App\Support\DomainNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Servico de manutencao de alvos.
 *
 * Explicacao leiga: cuida de operacoes que envolvem alvo e efeitos colaterais.
 * Exemplo: ao apagar um alvo que veio da Descoberta, o asset relacionado volta
 * a aparecer como "descoberto" em vez de "promovido".
 */
class TargetService
{
    public function __construct(
        private DiscoveredAssetRepository $assets,
        private ScanRepository $scans,
        private DomainNormalizer $domains,
    ) {
    }

    public function deleteTarget(int $id): void
    {
        $target = Target::find($id);
        if (!$target) {
            return;
        }

        DB::transaction(function () use ($target): void {
            $this->resetPromotedAssetStatus($target->url);
            $this->scans->deleteForTargetIds([$target->id]);
            $target->delete();
        });

        Log::channel('vulnix_actions')->info('target.delete', [
            'target_id' => $target->id,
            'url' => $target->url,
        ]);
    }

    public function deleteTargets(array $ids): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            fn (int $id): bool => $id > 0
        )));
        if ($ids === []) {
            return;
        }

        $targets = Target::whereIn('id', $ids)->get();

        DB::transaction(function () use ($ids, $targets): void {
            foreach ($targets as $target) {
                $this->resetPromotedAssetStatus($target->url);
            }

            $this->scans->deleteForTargetIds($ids);
            Target::whereIn('id', $ids)->delete();
        });

        Log::channel('vulnix_actions')->info('target.delete_many', [
            'target_ids' => $ids,
            'targets_deleted' => $targets->count(),
            'urls' => $targets->pluck('url')->values()->all(),
        ]);
    }

    public function lastScansForTargets($targetIds)
    {
        return $this->scans->lastScansForTargets($targetIds);
    }

    private function resetPromotedAssetStatus(string $url): void
    {
        $host = $this->domains->hostFromUrl($url);
        $this->assets->resetPromotedByHost($host);
    }
}
