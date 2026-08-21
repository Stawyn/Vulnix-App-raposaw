<?php

// Documentação leiga: documentacao-leiga/laravel/telas/scan-detail.md

namespace App\Livewire;

use App\Models\Scan;
use App\Repositories\VulnerabilityRepository;
use App\Services\Scans\ScanDisplayService;
use App\Services\Scans\ScanService;
use App\Services\Vulnerabilities\VulnerabilityTriageService;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Tela de detalhe da varredura.
 *
 * Explicacao leiga: mostra progresso, logs, resumo, arvore de URLs e lista de
 * vulnerabilidades de um scan. Ela tambem encaminha acoes como cancelar,
 * retestar e mudar status para os servicos corretos.
 */
class ScanDetail extends Component
{
    use WithPagination;

    public int $scanId;
    public ?int $selectedVulnId = null;
    public array $scanProgress = [];
    public array $logs = [];
    public bool $showTerminal = true;
    public string $vulnSearch = '';
    public string $vulnSeverityFilter = '';
    public int $vulnPerPage = 100;

    public float $reqRate = 0.0;
    public float $effectiveReqRate = 0.0;
    public bool $reqRateIsDerived = false;
    public int $respTime = 0;
    public array $mappedUrls = [];
    public int $reqCount = 0;
    public int $identifiedCount = 0;
    public string $scanDuration = '-';
    public string $activeTab = 'summary';
    public string $pathMetricLabel = 'Caminhos identificados';
    public string $lastError = '';
    public array $networkServices = [];
    public array $dataCoverage = [];
    public bool $showsCoverage = false;
    public array $motorResults = [];

    private ?int $prevReqCount = null;

    private ?float $prevPollAt = null;

    protected ScanService $scanService;
    protected ScanDisplayService $displayService;
    protected VulnerabilityRepository $vulnerabilities;
    protected VulnerabilityTriageService $triage;

    public function boot(
        ScanService $scanService,
        ScanDisplayService $displayService,
        VulnerabilityRepository $vulnerabilities,
        VulnerabilityTriageService $triage,
    ): void {
        $this->scanService = $scanService;
        $this->displayService = $displayService;
        $this->vulnerabilities = $vulnerabilities;
        $this->triage = $triage;
    }

    public function mount(int $scan): void
    {
        $this->scanId = $scan;

        if (request()->boolean('autostart')) {
            $model = Scan::find($this->scanId);
            if ($model && $model->status === 'aguardando') {
                $this->runScan();
                return;
            }
        }

        $this->pollProgress();
    }

    public function setTab(string $tab): void
    {
        $this->activeTab = $tab;

        if ($tab === 'statistics') {
            $this->dispatch('vulnix-scan-statistics-tab');
        }
    }

    public function updatedVulnSearch(): void
    {
        $this->resetPage();
    }

    public function updatedVulnSeverityFilter(): void
    {
        $this->resetPage();
    }

    public function pollProgress(): void
    {
        $scan = Scan::find($this->scanId);
        if (!$scan) {
            $this->redirect(route('scans.index'));
            return;
        }

        $backendData = $this->scanService->backendStatus($this->scanId);
        if ($backendData) {
            $this->scanProgress = $backendData['progress'] ?? [];
            $this->extractProgressMetrics($scan);
            $this->scanService->syncFromBackend($scan, $backendData, [
                'req_count' => $this->reqCount,
                'req_rate' => $this->effectiveReqRate > 0 ? $this->effectiveReqRate : $this->reqRate,
                'resp_time' => $this->respTime,
                'mapped_urls' => $this->mappedUrls,
            ]);
            $scan->refresh();
        } else {
            $this->scanProgress = $this->scanService->localProgress($scan);
            $this->extractProgressMetrics($scan);
        }

        $this->scanDuration = $this->displayService->duration($scan);
        $this->updateDerivedDisplayMetrics($scan);
        $this->appendProgressLog($scan);
    }

    public function runScan(): void
    {
        $result = $this->scanService->run($this->scanId);
        session()->flash($result['ok'] ? 'success' : 'warning', $result['message']);
        $this->dispatch('toast', message: $result['message'], type: $result['ok'] ? 'success' : 'warning');
        $this->pollProgress();
    }

    public function cancelScan(): void
    {
        $result = $this->scanService->cancel($this->scanId);
        session()->flash($result['ok'] ? 'success' : 'warning', $result['message']);
        $this->dispatch('toast', message: $result['message'], type: $result['ok'] ? 'success' : 'warning');
        $this->pollProgress();
    }

    public function showVulnerability(int $id): void
    {
        $this->selectedVulnId = $id;
        $this->dispatch('vulnix-overlay', open: true);
    }

    public function closeVulnerability(): void
    {
        $this->selectedVulnId = null;
        $this->dispatch('vulnix-overlay', open: false);
    }

    public function updateVulnStatus(int $id, string $status): void
    {
        $this->triage->updateStatus($id, $status, $this->scanId);
        $this->dispatch('toast', message: 'Status da vulnerabilidade atualizado com sucesso.', type: 'success');
    }

    public function retestVulnerability(int $id)
    {
        $scan = $this->triage->createRetestScan($id, $this->scanId);
        if (!$scan) {
            return;
        }

        session()->flash('success', 'Nova varredura de reteste criada com o mesmo perfil.');

        return $this->redirect(
            route('scans.show', ['scan' => $scan->id, 'autostart' => 1]),
            navigate: true
        );
    }

    public function navigateVulnerability(string $direction): void
    {
        if (!$this->selectedVulnId) {
            return;
        }

        $ids = $this->visibleVulnIdsForNavigation();
        if (count($ids) <= 1) {
            return;
        }

        $currentIndex = array_search((int) $this->selectedVulnId, $ids, true);
        if ($currentIndex === false) {
            $currentIndex = 0;
        } elseif ($direction === 'next') {
            $currentIndex = ($currentIndex + 1) % count($ids);
        } else {
            $currentIndex = $currentIndex === 0 ? count($ids) - 1 : $currentIndex - 1;
        }

        $this->selectedVulnId = $ids[$currentIndex];
        $this->syncVulnListPageForIndex($currentIndex);
        $this->dispatch('vulnix-vuln-navigated', id: $this->selectedVulnId);
    }

    public function toggleTerminal(): void
    {
        $this->showTerminal = !$this->showTerminal;
    }

    public function render()
    {
        $scan = Scan::with([
            'target',
            'relatorios' => fn ($query) => $query->latest(),
        ])->findOrFail($this->scanId);

        $isNetworkScan = $this->displayService->isNetworkScan($scan);

        $vulnerabilities = $this->vulnerabilities->paginateForScan(
            $this->scanId,
            $this->vulnSearch,
            $this->vulnSeverityFilter,
            $this->vulnPerPage,
            $this->getPage(),
            $isNetworkScan,
        );

        $relevantVulnCount = $isNetworkScan
            ? $this->vulnerabilities->countRelevantForScan($this->scanId)
            : null;

        $sevs = array_merge([
            'critical' => 0,
            'high' => 0,
            'medium' => 0,
            'low' => 0,
            'info' => 0,
        ], $this->vulnerabilities->severityCounts($this->scanId));

        if ($this->showsCoverage) {
            $status = $this->scanProgress['status'] ?? $scan->status;
            $displayStart = $scan->iniciado_em ?: ($scan->finalizado_em ? $scan->created_at : null);
            $this->dataCoverage = $this->displayService->dataCoverage($scan, [
                'status' => $status,
                'totalVulns' => array_sum($sevs),
                'reqCount' => $this->reqCount,
                'effectiveReqRate' => $this->effectiveReqRate,
                'respTime' => $this->respTime,
                'identifiedCount' => $this->identifiedCount,
                'logs' => $this->logs,
                'sevs' => $sevs,
                'duration' => $this->scanDuration,
                'displayStart' => $displayStart,
            ]);
        }

        $selectedVuln = $this->vulnerabilities->selectedWithRelations($this->selectedVulnId);
        $urlTree = $this->displayService->buildUrlTree($this->mappedUrls);
        $vulnNavigation = $this->vulnNavigationState();
        $portScanStats = $isNetworkScan
            ? $this->displayService->portScanStatistics(
                $scan,
                $this->networkServices,
                $sevs,
                $this->respTime,
                $this->scanDuration,
                array_sum($sevs),
            )
            : null;

        return view('livewire.scan-detail', compact(
            'scan',
            'vulnerabilities',
            'sevs',
            'selectedVuln',
            'urlTree',
            'isNetworkScan',
            'relevantVulnCount',
            'vulnNavigation',
            'portScanStats',
        ))->layout('layouts.app');
    }

    /** @return list<int> */
    private function visibleVulnIdsForNavigation(): array
    {
        $scan = Scan::find($this->scanId);
        $relevantOnly = $scan && $this->displayService->isNetworkScan($scan);

        return $this->vulnerabilities->visibleIdsForScan(
            $this->scanId,
            $this->vulnSearch,
            $this->vulnSeverityFilter,
            $relevantOnly,
        );
    }

    /**
     * @return array{total: int, position: int, can_navigate: bool}
     */
    private function vulnNavigationState(): array
    {
        if (!$this->selectedVulnId) {
            return ['total' => 0, 'position' => 0, 'can_navigate' => false];
        }

        $ids = $this->visibleVulnIdsForNavigation();
        $total = count($ids);
        $index = array_search((int) $this->selectedVulnId, $ids, true);

        return [
            'total' => $total,
            'position' => $index === false ? 0 : $index + 1,
            'can_navigate' => $total > 1,
        ];
    }

    private function syncVulnListPageForIndex(int $index): void
    {
        $page = intdiv($index, max(1, $this->vulnPerPage)) + 1;
        if ($this->getPage() !== $page) {
            $this->setPage($page);
        }
    }

    private function extractProgressMetrics(Scan $scan): void
    {
        $this->reqRate = (float) ($this->scanProgress['req_rate'] ?? 0.0);
        $this->respTime = (int) ($this->scanProgress['resp_time'] ?? 0);
        $this->mappedUrls = (array) ($this->scanProgress['mapped_urls'] ?? []);
        $this->reqCount = (int) ($this->scanProgress['req_count'] ?? 0);
        $this->lastError = (string) ($this->scanProgress['last_error'] ?? ($scan->configuracoes['last_error'] ?? ''));

        $rateState = $this->displayService->effectiveReqRate(
            $this->reqRate,
            $this->reqCount,
            $this->prevReqCount,
            $this->prevPollAt,
        );
        $this->effectiveReqRate = $rateState['rate'];
        $this->reqRateIsDerived = $this->reqRate <= 0 && $this->effectiveReqRate > 0;
        $this->prevReqCount = $rateState['previous_req_count'];
        $this->prevPollAt = $rateState['previous_poll_at'];
    }

    private function updateDerivedDisplayMetrics(Scan $scan): void
    {
        $this->networkServices = $this->displayService->isNetworkScan($scan)
            ? $this->displayService->networkServices($scan->id)
            : [];

        $this->pathMetricLabel = $this->displayService->pathMetricLabel($scan);
        $this->mappedUrls = $this->displayService->mappedUrlsFallback($scan, $this->mappedUrls);
        $this->identifiedCount = $this->displayService->identifiedCount($scan, $this->mappedUrls, $this->networkServices);
        $this->showsCoverage = $this->displayService->showsCoverageIndicators($scan);
        $this->motorResults = $this->displayService->motorResults($scan);

        if ($this->showsCoverage) {
            $status = $this->scanProgress['status'] ?? $scan->status;
            $displayStart = $scan->iniciado_em ?: ($scan->finalizado_em ? $scan->created_at : null);
            $this->dataCoverage = $this->displayService->dataCoverage($scan, [
                'status' => $status,
                'totalVulns' => (int) $scan->total_vulnerabilidades,
                'reqCount' => $this->reqCount,
                'effectiveReqRate' => $this->effectiveReqRate,
                'respTime' => $this->respTime,
                'identifiedCount' => $this->identifiedCount,
                'logs' => $this->logs,
                'sevs' => [],
                'duration' => $this->scanDuration,
                'displayStart' => $displayStart,
            ]);
        } else {
            $this->dataCoverage = [];
        }
    }

    private function appendProgressLog(Scan $scan): void
    {
        $message = trim((string) ($this->scanProgress['message'] ?? ''));
        if ($message === '') {
            return;
        }

        $sanitized = \App\Support\UserFacingSanitizer::sanitize($message) ?? $message;
        if ($this->logsContainMessage($sanitized)) {
            return;
        }

        $logTime = in_array($scan->status, ['concluido', 'falhou', 'cancelado'], true) && $scan->finalizado_em
            ? \Carbon\Carbon::parse($scan->finalizado_em)->format('H:i:s')
            : now()->format('H:i:s');

        $this->logs[] = "[{$logTime}] {$sanitized}";
        if (count($this->logs) > 80) {
            array_shift($this->logs);
        }
    }

    private function logsContainMessage(string $message): bool
    {
        if ($message === '') {
            return true;
        }

        foreach (array_reverse($this->logs) as $line) {
            $body = $this->extractLogMessageBody((string) $line);
            if ($body === $message) {
                return true;
            }
        }

        return false;
    }

    private function extractLogMessageBody(string $line): string
    {
        if (preg_match('/^\[\d{2}:\d{2}:\d{2}\]\s*(.*)$/u', $line, $matches) === 1) {
            return trim($matches[1]);
        }

        return trim($line);
    }
}
