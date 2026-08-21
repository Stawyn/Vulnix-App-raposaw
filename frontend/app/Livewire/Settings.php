<?php

namespace App\Livewire;

use App\Models\VulnerabilitySourceItem;
use App\Services\Backend\AssistantConfigClient;
use App\Services\Backend\BackendHealthClient;
use App\Services\Backend\BackendMotorStarter;
use App\Support\UserFacingSanitizer;
use Illuminate\Support\Facades\Http;
use Livewire\Component;

class Settings extends Component
{
    private const MAX_START_ATTEMPTS = 45;

    public bool $online = false;
    public string $latency = 'N/A';
    public string $dbEngine = 'Armazenamento local';
    public string $dbPath = '';
    public string $dbSize = 'Desconhecido';
    public string $nmapPath = 'nmap';
    public bool $nmapAvailable = false;
    public bool $captureDriverAvailable = false;
    public string $nucleiVersion = 'Desconhecido';
    public int $catalogChecksCount = 0;
    public array $scannerProfiles = [];
    public array $scanCapabilities = [];
    public array $apiStatuses = [];
    public bool $screenshotAvailable = false;
    public ?string $screenshotMessage = null;
    public string $motorPhase = BackendStatusBadge::MOTOR_PHASE_IDLE;
    public string $motorActionMessage = '';
    public int $motorStartAttempts = 0;
    public int $motorSuccessTicks = 0;
    public bool $diagnosticsLoaded = false;

    public string $assistantApiKey = '';
    public bool $assistantHasKey = false;
    public string $assistantTestState = '';
    public string $assistantTestMessage = '';

    private BackendHealthClient $health;
    private BackendMotorStarter $motor;
    private AssistantConfigClient $assistantConfig;

    public function boot(BackendHealthClient $health, BackendMotorStarter $motor, AssistantConfigClient $assistantConfig): void
    {
        $this->health = $health;
        $this->motor = $motor;
        $this->assistantConfig = $assistantConfig;
    }

    public function mount(): void
    {
        // O diagnóstico é buscado após a primeira pintura para a tela abrir rápido.
    }

    public function loadInitialDiagnostics(): void
    {
        if ($this->diagnosticsLoaded) {
            return;
        }

        $this->loadDiagnostics();
        $this->loadAssistantStatus();
        $this->diagnosticsLoaded = true;
    }

    public function loadDiagnostics(): void
    {
        $apiUrl = rtrim(config('vulnix.api_url', 'http://127.0.0.1:8001'), '/');

        $startTime = microtime(true);
        $backendDatabasePath = '';
        $ipIntel = [];
        $this->online = false;
        try {
            $response = Http::connectTimeout(2)
                ->timeout(10)
                ->get($apiUrl . '/health');

            if ($response->successful()) {
                $this->online = true;
                $this->latency = round((microtime(true) - $startTime) * 1000) . ' ms';
                $data = $response->json();
                $backendDatabasePath = (string) ($data['database_path'] ?? '');
                $ipIntel = (array) ($data['ip_intel'] ?? []);

                $this->nmapPath = $data['nmap_executable'] ?? 'nmap';
                $this->nmapAvailable = (bool) ($data['nmap_available'] ?? false);
                $this->captureDriverAvailable = (bool) ($data['npcap_available'] ?? false);
                $this->scannerProfiles = $data['scanner_profiles'] ?? [];
                $this->screenshotAvailable = (bool) ($data['screenshot']['available'] ?? false);
                $rawScreenshotMessage = $data['screenshot']['message'] ?? null;
                $this->screenshotMessage = is_string($rawScreenshotMessage)
                    ? UserFacingSanitizer::sanitize($rawScreenshotMessage)
                    : null;
            } else {
                $this->online = false;
                $this->latency = 'N/A';
                $this->scannerProfiles = [];
                $this->screenshotAvailable = false;
                $this->screenshotMessage = null;
            }
        } catch (\Throwable) {
            $this->online = false;
            $this->latency = 'N/A';
            $this->scannerProfiles = [];
        }

        $this->dbPath = $this->health->currentSqliteDatabasePath();
        if ($this->dbPath && file_exists($this->dbPath)) {
            $bytes = filesize($this->dbPath);
            $this->dbSize = round($bytes / 1024 / 1024, 2) . ' MB';
        }

        try {
            $this->catalogChecksCount = VulnerabilitySourceItem::where('source_key', 'nuclei')->count();
        } catch (\Throwable) {
            $this->catalogChecksCount = 0;
        }

        $databaseOk = $this->online && $this->health->databaseMatches($backendDatabasePath);
        $this->apiStatuses = $this->health->apiDiagnostics($this->online, $databaseOk, $ipIntel, $this->scannerProfiles);
        $this->scanCapabilities = \App\Models\Scan::capabilitiesForDiagnostic($this->scannerProfiles);
    }

    public function loadAssistantStatus(): void
    {
        if (! $this->online) {
            $this->assistantHasKey = false;
            $this->assistantTestState = 'error';
            $this->assistantTestMessage = 'Ative o motor para configurar a chave da IA.';

            return;
        }

        $status = $this->assistantConfig->status();
        $this->assistantHasKey = (bool) ($status['has_key'] ?? false);
        $this->assistantTestState = $this->assistantHasKey ? 'configured' : 'unset';
        $this->assistantTestMessage = $this->assistantHasKey
            ? 'Chave configurada localmente. Você pode testar a conexão quando quiser.'
            : 'Nenhuma chave da IA foi configurada nesta instalação.';
    }

    public function saveAssistantKey(): void
    {
        $key = trim($this->assistantApiKey);
        if ($key === '') {
            $this->dispatch('toast', message: 'Informe a chave da IA antes de salvar.', type: 'warning');

            return;
        }

        $result = $this->assistantConfig->saveKey($key);
        $this->reset('assistantApiKey');

        $this->assistantHasKey = (bool) ($result['has_key'] ?? false);
        $test = is_array($result['test'] ?? null) ? $result['test'] : [];
        $this->assistantTestState = (string) ($test['state'] ?? 'error');
        $this->assistantTestMessage = (string) ($test['message'] ?? '');

        if ($result['ok'] ?? false) {
            $this->dispatch('assistant-key-updated');
        }

        $this->dispatch(
            'toast',
            message: ($result['ok'] ?? false) ? 'Chave salva nesta instalação.' : 'Não foi possível salvar a chave agora.',
            type: ($result['ok'] ?? false) ? 'success' : 'warning',
        );
    }

    public function testAssistantKey(): void
    {
        $test = $this->assistantConfig->test();
        $this->assistantTestState = (string) ($test['state'] ?? 'error');
        $this->assistantTestMessage = (string) ($test['message'] ?? '');
    }

    public function clearAssistantKey(): void
    {
        $result = $this->assistantConfig->clearKey();
        if (! ($result['ok'] ?? false)) {
            $this->dispatch('toast', message: 'Não foi possível remover a chave agora.', type: 'warning');

            return;
        }

        $this->assistantHasKey = false;
        $this->reset('assistantApiKey');
        $this->assistantTestState = 'unset';
        $this->assistantTestMessage = 'Nenhuma chave da IA foi configurada nesta instalação.';
        $this->dispatch('assistant-key-updated');
        $this->dispatch('toast', message: 'Chave removida desta instalação.', type: 'success');
    }

    public function tickMotorSuccessClear(): void
    {
        if ($this->motorPhase !== BackendStatusBadge::MOTOR_PHASE_SUCCESS) {
            return;
        }

        $this->motorSuccessTicks++;
        if ($this->motorSuccessTicks >= 3) {
            $this->resetMotorUi();
        }
    }

    public function startMotor(): void
    {
        if ($this->motorPhase === BackendStatusBadge::MOTOR_PHASE_WORKING) {
            return;
        }

        if ($this->online) {
            $this->motorPhase = BackendStatusBadge::MOTOR_PHASE_SUCCESS;
            $this->motorActionMessage = 'Motor ativo.';

            return;
        }

        $this->motorActionMessage = '';
        $this->motorSuccessTicks = 0;

        $result = $this->motor->startIfOffline();

        if (! $result['ok']) {
            $this->motorPhase = BackendStatusBadge::MOTOR_PHASE_FAILED;
            $this->motorActionMessage = UserFacingSanitizer::sanitize($result['message']) ?? 'Não foi possível religar o motor.';
            $this->motorStartAttempts = 0;

            return;
        }

        if ($this->online) {
            $this->motorPhase = BackendStatusBadge::MOTOR_PHASE_SUCCESS;
            $this->motorActionMessage = 'Motor ativo.';
            $this->loadDiagnostics();

            return;
        }

        $this->motorPhase = BackendStatusBadge::MOTOR_PHASE_WORKING;
        $this->motorStartAttempts = 0;
        $this->loadDiagnostics();
    }

    public function pollMotorStartup(): void
    {
        if ($this->motorPhase !== BackendStatusBadge::MOTOR_PHASE_WORKING) {
            return;
        }

        $this->motorStartAttempts++;
        $this->loadDiagnostics();

        if ($this->online) {
            $this->motorPhase = BackendStatusBadge::MOTOR_PHASE_SUCCESS;
            $this->motorActionMessage = 'Motor ativo.';
            $this->motorStartAttempts = 0;
            $this->motorSuccessTicks = 0;

            return;
        }

        if ($this->motorStartAttempts >= self::MAX_START_ATTEMPTS) {
            $this->motorPhase = BackendStatusBadge::MOTOR_PHASE_FAILED;
            $this->motorActionMessage = 'O motor não respondeu a tempo. Tente de novo.';
            $this->motorStartAttempts = 0;
        }
    }

    private function resetMotorUi(): void
    {
        $this->motorPhase = BackendStatusBadge::MOTOR_PHASE_IDLE;
        $this->motorActionMessage = '';
        $this->motorStartAttempts = 0;
        $this->motorSuccessTicks = 0;
    }

    public function render()
    {
        return view('livewire.settings')
            ->layout('layouts.app');
    }
}
