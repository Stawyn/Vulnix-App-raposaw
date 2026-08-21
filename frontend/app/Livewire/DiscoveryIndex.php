<?php

// Documentação leiga: documentacao-leiga/laravel/telas/discovery-index.md

namespace App\Livewire;

use App\Services\Discovery\DiscoveryService;
use App\Support\NetworkUi;
use Illuminate\Support\Facades\Cache;
use Livewire\Component;

/**
 * Tela de Descoberta.
 *
 * Explicacao leiga: guarda o que esta acontecendo visualmente na tela
 * (campo digitado, modal aberto, progresso, selecoes e mensagens). A descoberta
 * de verdade fica no DiscoveryService.
 */
class DiscoveryIndex extends Component
{
    public $domainInput = '';
    public $useSubdomainDiscovery = false;
    public $isScanning = false;
    public $scanError = '';
    public $scanNotice = '';
    public $activeJobId = null;
    public $scanProgress = 0;
    public $scanMessage = '';
    public $scanTargetsTotal = 0;
    public $scanTargetsDone = 0;
    public $scanCurrentTarget = '';
    public $scanResultCount = 0;
    public $scanLogs = [];
    /** @var list<string> */
    public array $scanTargetHosts = [];
    public $maxScanTargets = 50;

    public $expandedDomains = [];
    public $domainHostLimits = [];
    public $domainFilters = [];
    public $domainServiceFilters = [];
    public $hostPortLimits = [];

    public $timingTemplate = 'T4';
    public $portsRange = 'top1000';
    public string $discoveryRawInput = '';
    public bool $authorizationAccepted = false;

    public $showSubdomainModal = false;
    public $subdomainLoading = false;
    public $subdomainResults = [];
    public $subdomainSelected = [];
    public $subdomainDomain = '';
    public $existingSubdomainsList = [];
    public $subdomainFilter = '';
    public $subdomainVisibleLimit = 200;
    public $subdomainJobId = null;
    public $subdomainStartedAt = null;

    public $showPromoteModal = false;
    public $promoteAssetId = null;
    public $promoteUrl = '';
    public $promoteDescription = '';
    public $promoteHostInfo = null;

    public $showDeleteModal = false;
    public $deleteDomainName = '';

    public $showProbeDetailsModal = false;
    public $probeDetailsAsset = null;

    public $showIpIntelModal = false;
    public $ipIntelData = null;
    public $ipIntelLoading = false;
    public $ipIntelError = '';
    public $ipIntelIp = '';

    protected DiscoveryService $discovery;

    public function boot(DiscoveryService $discovery): void
    {
        $this->discovery = $discovery;
    }

    public function mount(): void
    {
        $activeJob = Cache::get('discovery_active_job');
        if (!$activeJob) {
            return;
        }

        $this->activeJobId = $activeJob['job_id'];
        $this->isScanning = true;
        $this->domainInput = $activeJob['domain'] ?? '';
        $this->scanProgress = $activeJob['progress'] ?? 0;
        $this->scanMessage = $activeJob['message'] ?? 'Retomando varredura...';
        $this->scanTargetsTotal = $activeJob['targets_total'] ?? 0;
        $this->scanTargetsDone = $activeJob['targets_done'] ?? 0;
        $this->scanCurrentTarget = $activeJob['current_target'] ?? '';
        $this->scanResultCount = $activeJob['results_count'] ?? 0;
        $this->scanTargetHosts = $activeJob['scan_targets'] ?? [];
    }

    public function toggleDomain($domain): void
    {
        if (in_array($domain, $this->expandedDomains, true)) {
            $this->expandedDomains = array_values(array_diff($this->expandedDomains, [$domain]));
            return;
        }

        $this->expandedDomains[] = $domain;
        $this->domainHostLimits[$domain] = $this->domainHostLimits[$domain] ?? 50;
    }

    public function loadMoreHosts($domain): void
    {
        $this->domainHostLimits[$domain] = ($this->domainHostLimits[$domain] ?? 50) + 50;
    }

    public function loadMorePorts(string $domain, string $hostName): void
    {
        $key = md5($domain . '|' . $hostName);
        $this->hostPortLimits[$key] = min(($this->hostPortLimits[$key] ?? 10) + 25, 1000);
    }

    public function startDiscovery(): void
    {
        $this->validate([
            'domainInput' => 'required|string|min:3',
            'authorizationAccepted' => 'accepted',
        ], [
            'authorizationAccepted.accepted' => 'Confirme que você tem autorização para executar descoberta e varredura de portas neste alvo.',
        ]);

        $this->discoveryRawInput = trim($this->domainInput);
        $domain = $this->discovery->cleanDomain($this->discoveryRawInput);
        if (strlen($domain) < 3) {
            $this->addError('domainInput', 'O domínio não pode estar vazio ou ser muito curto.');
            return;
        }

        if (!$this->discovery->isValidHost($domain)) {
            $this->addError('domainInput', 'Informe um dominio ou IP valido.');
            return;
        }

        $this->domainInput = $domain;
        $this->resetScanFeedback();

        if ($this->useSubdomainDiscovery) {
            $this->runSubdomainDiscovery($domain);
            $this->dispatch('discovery-done');
            return;
        }

        $this->launchScan($domain, []);
    }

    public function runSubdomainDiscovery(string $domain): void
    {
        $this->subdomainLoading = true;
        $this->subdomainDomain = $domain;
        $this->subdomainResults = [];
        $this->subdomainSelected = [];
        $this->existingSubdomainsList = [];
        $this->subdomainFilter = '';
        $this->subdomainVisibleLimit = 200;
        $this->showSubdomainModal = true;
        $this->subdomainJobId = null;
        $this->subdomainStartedAt = time();

        $result = $this->discovery->startSubdomainDiscovery($domain);
        if (!$result['ok']) {
            $this->scanError = $result['message'];
            $this->showSubdomainModal = false;
            $this->subdomainLoading = false;
            return;
        }

        $this->subdomainJobId = $result['job_id'];
    }

    public function pollSubdomainProgress(): void
    {
        if (!$this->subdomainJobId || !$this->subdomainLoading) {
            return;
        }

        if ($this->subdomainStartedAt && (time() - $this->subdomainStartedAt) > 120) {
            $this->discovery->cancelSubdomainDiscovery($this->subdomainJobId);
            $this->showSubdomainModal = false;
            $this->subdomainLoading = false;
            $this->subdomainJobId = null;
            $this->subdomainStartedAt = null;
            $this->scanError = 'A busca de subdomínios passou do tempo esperado. Tente novamente ou continue sem subdomínios.';
            $this->dispatch('discovery-done');
            return;
        }

        $result = $this->discovery->pollSubdomainDiscovery($this->subdomainJobId, $this->subdomainDomain, $this->maxScanTargets);
        $status = $result['status'] ?? 'running';

        if ($status === 'done') {
            $this->subdomainResults = $result['subdomains'] ?? [];
            $this->existingSubdomainsList = $result['existing'] ?? [];
            $this->subdomainSelected = $result['selected'] ?? [];
            $this->subdomainLoading = false;
            $this->subdomainJobId = null;
            $this->subdomainStartedAt = null;
            $this->scanNotice = count($this->subdomainResults) . ' subdomínio(s) encontrados. Revise a seleção antes de iniciar a varredura.';
            return;
        }

        if ($status === 'failed' || $status === 'cancelled') {
            $this->scanError = $result['message'] ?? 'A enumeração de subdomínios falhou ou foi cancelada.';
            $this->showSubdomainModal = false;
            $this->subdomainLoading = false;
            $this->subdomainJobId = null;
            $this->subdomainStartedAt = null;
        }
    }

    public function selectAllSubdomains(): void
    {
        $allTargets = array_merge([$this->subdomainDomain], $this->subdomainResults);
        $this->subdomainSelected = array_slice($allTargets, 0, $this->maxScanTargets);
    }

    public function deselectAllSubdomains(): void
    {
        $this->subdomainSelected = [$this->subdomainDomain];
    }

    public function scanSelectedSubdomains(): void
    {
        if (empty($this->subdomainSelected)) {
            $this->scanError = 'Selecione ao menos um alvo para escanear.';
            return;
        }

        $this->subdomainSelected = array_slice(array_values(array_unique($this->subdomainSelected)), 0, $this->maxScanTargets);
        $this->showSubdomainModal = false;
        $this->existingSubdomainsList = [];
        $this->launchScan($this->subdomainDomain, $this->subdomainSelected);
    }

    public function cancelSubdomainDiscovery(): void
    {
        $this->discovery->cancelSubdomainDiscovery($this->subdomainJobId);
        $this->showSubdomainModal = false;
        $this->subdomainLoading = false;
        $this->subdomainJobId = null;
        $this->subdomainStartedAt = null;
        $this->subdomainResults = [];
        $this->subdomainSelected = [];
        $this->existingSubdomainsList = [];
        $this->subdomainFilter = '';
        $this->subdomainVisibleLimit = 200;
        $this->scanNotice = 'Busca de subdomínios cancelada.';
        $this->dispatch('toast', message: 'Busca de subdomínios cancelada.', type: 'info');
        $this->dispatch('discovery-done');
    }

    public function updatedSubdomainFilter(): void
    {
        $this->subdomainVisibleLimit = 200;
    }

    public function loadMoreSubdomains(): void
    {
        $this->subdomainVisibleLimit += 200;
    }

    public function cancelScan(): void
    {
        if (!$this->activeJobId || !$this->isScanning) {
            return;
        }

        $this->discovery->cancelPortScan($this->activeJobId);
        $this->isScanning = false;
        $this->scanMessage = '';
        $this->scanProgress = 100;
        $this->scanError = '';
        $this->scanNotice = 'Varredura cancelada manualmente.';
        $this->activeJobId = null;
        Cache::forget('discovery_active_job');
        $this->dispatch('discovery-done');
    }

    public function pollProgress(): void
    {
        if (!$this->activeJobId || !$this->isScanning) {
            return;
        }

        $data = $this->discovery->pollPortScan($this->activeJobId, $this->scanTargetHosts);
        $this->scanProgress = max((float) $this->scanProgress, (float) ($data['progress'] ?? $this->scanProgress));
        $this->scanMessage = $data['message'] ?? '';
        $this->scanLogs = $data['logs'] ?? [];

        Cache::put('discovery_active_job', [
            'job_id' => $this->activeJobId,
            'domain' => $this->domainInput,
            'progress' => $this->scanProgress,
            'message' => $this->scanMessage,
        ], now()->addMinutes(60));

        $status = $data['status'] ?? 'running';
        if ($status === 'cancelled') {
            $this->isScanning = false;
            $this->scanMessage = '';
            $this->scanError = '';
            $this->scanNotice = 'Varredura cancelada manualmente.';
            $this->activeJobId = null;
            Cache::forget('discovery_active_job');
            $this->dispatch('discovery-done');
            return;
        }

        if ($status === 'completed') {
            $domain = $data['domain'] ?? $this->domainInput;
            $results = $data['results'] ?? [];

            if (!empty($results)) {
                if (!in_array($domain, $this->expandedDomains, true)) {
                    $this->expandedDomains[] = $domain;
                }
            $this->finishScan(count($results) . ' serviço(s) descoberto(s).');
            } else {
                $this->finishScan('Nenhuma porta aberta encontrada.');
            }
            return;
        }

        if ($status === 'failed') {
            $this->finishScan($data['message'] ?? 'A varredura falhou. Tente novamente.', true);
        }
    }

    public function openPromoteModal($id): void
    {
        $result = $this->discovery->preparePromotion((int) $id);
        if (!$result['ok']) {
            $this->scanError = $result['message'];
            return;
        }

        $this->promoteUrl = $result['url'];
        $this->promoteAssetId = (int) $id;
        $this->promoteDescription = '';
        $this->promoteHostInfo = $result['host_info'];
        $this->showPromoteModal = true;
    }

    public function confirmPromotion(): void
    {
        if (!$this->promoteAssetId) {
            return;
        }

        $result = $this->discovery->promoteAsset($this->promoteAssetId, $this->promoteUrl, $this->promoteDescription);
        if (!$result['ok']) {
            $this->scanError = $result['message'];
            $this->showPromoteModal = false;
            return;
        }

        $this->showPromoteModal = false;
        $this->promoteAssetId = null;
        $this->promoteHostInfo = null;
        $this->scanMessage = $result['message'];
    }

    public function cancelPromotion(): void
    {
        $this->showPromoteModal = false;
        $this->promoteAssetId = null;
        $this->promoteHostInfo = null;
    }

    public function openDeleteModal($domain): void
    {
        $this->deleteDomainName = $domain;
        $this->showDeleteModal = true;
    }

    public function confirmDelete(): void
    {
        if (!$this->deleteDomainName) {
            return;
        }

        $domain = $this->deleteDomainName;

        $this->discovery->deleteDomain($domain);
        $this->expandedDomains = array_values(array_diff($this->expandedDomains, [$domain]));

        $domainKey = md5($domain);
        unset($this->domainFilters[$domainKey], $this->domainServiceFilters[$domainKey], $this->domainHostLimits[$domain]);

        $this->showDeleteModal = false;
        $this->deleteDomainName = '';
        $this->scanMessage = 'Resultados da descoberta excluídos.';
    }

    public function cancelDelete(): void
    {
        $this->showDeleteModal = false;
        $this->deleteDomainName = '';
    }

    public function deleteAsset($id): void
    {
        $this->discovery->deleteAsset((int) $id);
        $this->scanMessage = 'Serviço removido da descoberta.';
        $this->scanError = '';
        $this->scanNotice = '';
    }

    public function deleteHost(string $domain, string $hostName): void
    {
        $domain = $this->discovery->cleanDomain($domain);
        $hostName = trim($hostName);

        if ($domain === '' || $hostName === '') {
            return;
        }

        $this->discovery->deleteHost($domain, $hostName);

        $hostKey = md5($domain.'|'.$hostName);
        unset($this->hostPortLimits[$hostKey]);

        $this->scanMessage = "Host {$hostName} removido da descoberta.";
        $this->scanError = '';
        $this->scanNotice = '';
    }

    public function probeAsset($assetId): void
    {
        $assetId = (int) $assetId;
        $message = $this->discovery->probeAsset($assetId);

        if ($this->showProbeDetailsModal && $this->probeDetailsAsset && (int) $this->probeDetailsAsset->id === $assetId) {
            $this->probeDetailsAsset = $this->discovery->findAsset($assetId);
        } elseif ($message !== null) {
            $this->openProbeDetails($assetId);
        }

        if ($message) {
            $this->scanMessage = $message;
        }
    }

    public function openProbeDetails($id): void
    {
        $asset = $this->discovery->findAsset((int) $id);
        if (!$asset) {
            $this->scanError = 'Ativo não encontrado.';
            return;
        }

        $this->probeDetailsAsset = $asset;
        $this->showProbeDetailsModal = true;
    }

    public function closeProbeDetails(): void
    {
        $this->showProbeDetailsModal = false;
        $this->probeDetailsAsset = null;
    }

    public function showIpIntel($ip): void
    {
        if (empty($ip)) {
            $this->ipIntelError = 'IP inválido ou não disponível.';
            $this->ipIntelLoading = false;
            $this->ipIntelIp = '';
            $this->showIpIntelModal = true;
            return;
        }

        $this->ipIntelData = null;
        $this->ipIntelError = '';
        $this->ipIntelLoading = true;
        $this->showIpIntelModal = true;
        $this->ipIntelIp = (string) $ip;
    }

    public function loadIpIntel(): void
    {
        if (!$this->showIpIntelModal || !$this->ipIntelLoading || $this->ipIntelIp === '') {
            return;
        }

        $result = $this->discovery->ipIntel($this->ipIntelIp);
        if ($result['ok']) {
            $this->ipIntelData = $result['data'];
        } else {
            $this->ipIntelError = $result['message'];
        }

        $this->ipIntelLoading = false;
    }

    public function retryIpIntel(): void
    {
        if ($this->ipIntelIp === '') {
            return;
        }

        $this->ipIntelData = null;
        $this->ipIntelError = '';
        $this->ipIntelLoading = true;
    }

    public function closeIpIntel(): void
    {
        $this->showIpIntelModal = false;
        $this->ipIntelData = null;
        $this->ipIntelError = '';
        $this->ipIntelIp = '';
    }

    public static function isWebService(string $service): bool
    {
        return NetworkUi::isWebService($service);
    }

    public static function countryFlag(string $code): string
    {
        return NetworkUi::countryFlag($code);
    }

    public function render()
    {
        return view('livewire.discovery-index', [
            'tree' => $this->discovery->groupedTree(),
            'targetUrls' => $this->discovery->targetUrls(),
        ])->layout('layouts.app');
    }

    private function resetScanFeedback(): void
    {
        $this->scanError = '';
        $this->scanNotice = '';
        $this->scanProgress = 0;
        $this->scanMessage = '';
        $this->scanTargetsTotal = 0;
        $this->scanTargetsDone = 0;
        $this->scanCurrentTarget = '';
        $this->scanResultCount = 0;
    }

    private function launchScan(string $domain, array $targets): void
    {
        $targetCount = max(count($targets), 1);
        $this->scanTargetsTotal = $targetCount;
        $this->scanTargetsDone = 0;
        $this->scanCurrentTarget = $domain;
        $this->scanResultCount = 0;
        $this->scanProgress = 0;
        $this->scanMessage = 'Preparando varredura...';
        $this->isScanning = true;
        $this->scanTargetHosts = $targets !== [] ? array_values($targets) : [$domain];

        $result = $this->discovery->startPortScan($domain, $targets, $this->timingTemplate, $this->portsRange, $this->discoveryRawInput);
        if (!$result['ok']) {
            $this->isScanning = false;
            $this->scanMessage = '';
            $this->scanProgress = 0;
            $this->scanTargetsTotal = 0;
            $this->scanTargetsDone = 0;
            $this->scanCurrentTarget = '';
            $this->scanResultCount = 0;
            $this->scanNotice = '';
            $this->scanError = $result['message'];
            $this->dispatch('discovery-done');
            return;
        }

        $this->activeJobId = $result['job_id'];
        $this->scanProgress = 0;
        $this->scanTargetsTotal = $result['targets_count'];
        $this->scanMessage = "Varredura iniciada para {$this->scanTargetsTotal} alvo(s)...";

        Cache::put('discovery_active_job', [
            'job_id' => $this->activeJobId,
            'domain' => $this->domainInput,
            'progress' => 0,
            'message' => $this->scanMessage,
            'targets_total' => $this->scanTargetsTotal,
            'targets_done' => 0,
            'current_target' => $this->scanCurrentTarget,
            'results_count' => 0,
            'scan_targets' => $this->scanTargetHosts,
        ], now()->addMinutes(60));
    }

    private function finishScan(string $message, bool $asError = false): void
    {
        $this->isScanning = false;
        $this->scanMessage = $asError ? '' : $message;
        $this->scanError = $asError ? $message : '';
        $this->activeJobId = null;
        Cache::forget('discovery_active_job');
    }
}
