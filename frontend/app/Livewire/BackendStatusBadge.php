<?php

namespace App\Livewire;

use App\Services\Backend\BackendHealthClient;
use App\Services\Backend\BackendMotorStarter;
use Livewire\Component;

/**
 * Badge de status do motor no topo do app.
 */
class BackendStatusBadge extends Component
{
    public const MOTOR_PHASE_IDLE = 'idle';
    public const MOTOR_PHASE_WORKING = 'working';
    public const MOTOR_PHASE_SUCCESS = 'success';
    public const MOTOR_PHASE_FAILED = 'failed';

    private const MAX_START_ATTEMPTS = 45;

    public bool $online = false;
    public bool $databaseOk = false;
    public string $message = 'Sistema offline';
    public string $checkedAt = '';
    public string $backendDatabasePath = '';
    public string $frontendDatabasePath = '';

    public bool $checked = false;
    public bool $showDetails = false;
    public bool $diagnosticsRefreshing = false;
    public array $apiStatuses = [];
    public array $scannerProfiles = [];
    public array $ipIntel = [];
    public bool $motorPortBusy = false;
    public string $motorPhase = self::MOTOR_PHASE_IDLE;
    public string $motorActionMessage = '';
    public int $motorStartAttempts = 0;
    public int $motorSuccessTicks = 0;

    private BackendHealthClient $health;
    private BackendMotorStarter $motor;

    public function boot(BackendHealthClient $health, BackendMotorStarter $motor): void
    {
        $this->health = $health;
        $this->motor = $motor;
    }

    public function mount(): void
    {
        $this->checkedAt = '--:--';
    }

    public function ping(): void
    {
        $result = $this->health->health();

        $this->checked = true;
        $this->online = (bool) $result['online'];
        $this->backendDatabasePath = (string) $result['database_path'];
        $this->scannerProfiles = (array) ($result['scanner_profiles'] ?? []);
        $this->ipIntel = (array) ($result['ip_intel'] ?? []);
        $motorStatus = $this->motor->status();
        $this->motorPortBusy = ($motorStatus['state'] ?? '') === 'port_busy';
        $this->frontendDatabasePath = $this->health->currentSqliteDatabasePath();
        $this->databaseOk = $this->online && $this->health->databaseMatches($this->backendDatabasePath);
        $this->message = $this->online
            ? ($this->databaseOk ? 'Sistema online' : 'Sistema online, mas usando outro banco de dados')
            : 'Sistema offline';
        $this->checkedAt = now()->format('H:i:s');

        if ($this->showDetails) {
            $this->checkAllApis();
        }

        if ($this->online && $this->motorPhase === self::MOTOR_PHASE_IDLE) {
            $this->motorPortBusy = false;
        }
    }

    public function tickMotorSuccessClear(): void
    {
        if ($this->motorPhase !== self::MOTOR_PHASE_SUCCESS) {
            return;
        }

        $this->motorSuccessTicks++;
        if ($this->motorSuccessTicks >= 3) {
            $this->resetMotorUi();
        }
    }

    public function refreshDiagnostics(bool $panelOpen = false): void
    {
        $this->showDetails = $panelOpen;

        if ($panelOpen) {
            $this->diagnosticsRefreshing = true;
            $this->checkAllApis();
        }

        $this->ping();

        if ($panelOpen) {
            $this->checkAllApis();
            $this->diagnosticsRefreshing = false;
        }
    }

    public function checkAllApis(): void
    {
        $this->apiStatuses = $this->health->apiDiagnostics($this->online, $this->databaseOk, $this->ipIntel, $this->scannerProfiles);
    }

    public function startMotor(): void
    {
        if ($this->showDetails && ($this->diagnosticsRefreshing || $this->apiStatuses === [])) {
            return;
        }

        if ($this->motorPhase === self::MOTOR_PHASE_WORKING) {
            return;
        }

        if ($this->online) {
            $this->motorPhase = self::MOTOR_PHASE_SUCCESS;
            $this->motorActionMessage = 'Motor ativo.';

            return;
        }

        $this->motorActionMessage = '';
        $this->motorSuccessTicks = 0;

        $result = $this->motor->startIfOffline();

        if (! $result['ok']) {
            $this->motorPhase = self::MOTOR_PHASE_FAILED;
            $this->motorActionMessage = $result['message'];
            $this->motorStartAttempts = 0;

            return;
        }

        if ($this->online) {
            $this->motorPhase = self::MOTOR_PHASE_SUCCESS;
            $this->motorActionMessage = 'Motor ativo.';
            $this->refreshDiagnostics($this->showDetails);

            return;
        }

        $this->motorPhase = self::MOTOR_PHASE_WORKING;
        $this->motorStartAttempts = 0;
        $this->refreshDiagnostics($this->showDetails);
    }

    public function pollMotorStartup(): void
    {
        if ($this->motorPhase !== self::MOTOR_PHASE_WORKING) {
            return;
        }

        $this->motorStartAttempts++;

        $result = $this->health->health(true);
        $this->online = (bool) $result['online'];
        $this->backendDatabasePath = (string) $result['database_path'];
        $this->scannerProfiles = (array) ($result['scanner_profiles'] ?? []);
        $this->ipIntel = (array) ($result['ip_intel'] ?? []);
        $motorStatus = $this->motor->status();
        $this->motorPortBusy = ($motorStatus['state'] ?? '') === 'port_busy';
        $this->databaseOk = $this->online && $this->health->databaseMatches($this->backendDatabasePath);
        $this->checkedAt = now()->format('H:i:s');

        if ($this->showDetails) {
            $this->checkAllApis();
        }

        if ($this->online) {
            $this->motorPhase = self::MOTOR_PHASE_SUCCESS;
            $this->motorActionMessage = 'Motor ativo.';
            $this->motorStartAttempts = 0;
            $this->motorSuccessTicks = 0;
            $this->motorPortBusy = false;

            return;
        }

        if ($this->motorStartAttempts >= self::MAX_START_ATTEMPTS) {
            $this->motorPhase = self::MOTOR_PHASE_FAILED;
            $this->motorActionMessage = 'O motor não respondeu a tempo. Tente de novo.';
            $this->motorStartAttempts = 0;
        }
    }

    private function resetMotorUi(): void
    {
        $this->motorPhase = self::MOTOR_PHASE_IDLE;
        $this->motorActionMessage = '';
        $this->motorStartAttempts = 0;
        $this->motorSuccessTicks = 0;
    }

    public function render()
    {
        return view('livewire.backend-status-badge');
    }
}
