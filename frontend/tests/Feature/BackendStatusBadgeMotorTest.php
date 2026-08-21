<?php

namespace Tests\Feature;

use App\Livewire\BackendStatusBadge;
use App\Services\Backend\BackendHealthClient;
use App\Services\Backend\BackendMotorStarter;
use Livewire\Livewire;
use Tests\TestCase;

class BackendStatusBadgeMotorTest extends TestCase
{
    public function test_start_motor_ignored_while_diagnostics_refreshing_with_panel_open(): void
    {
        $this->mock(BackendMotorStarter::class, function ($mock): void {
            $mock->shouldReceive('startIfOffline')->never();
        });

        Livewire::test(BackendStatusBadge::class)
            ->set('showDetails', true)
            ->set('diagnosticsRefreshing', true)
            ->set('apiStatuses', [
                ['key' => 'internal_services', 'name' => 'Serviços internos', 'status' => 'warning', 'desc' => 'teste', 'icon' => 'bi-hdd-network-fill'],
            ])
            ->call('startMotor')
            ->assertSet('motorPhase', BackendStatusBadge::MOTOR_PHASE_IDLE);
    }

    public function test_start_motor_ignored_while_diagnostics_empty_with_panel_open(): void
    {
        $this->mock(BackendMotorStarter::class, function ($mock): void {
            $mock->shouldReceive('startIfOffline')->never();
        });

        Livewire::test(BackendStatusBadge::class)
            ->set('showDetails', true)
            ->set('apiStatuses', [])
            ->call('startMotor')
            ->assertSet('motorPhase', BackendStatusBadge::MOTOR_PHASE_IDLE);
    }

    public function test_start_motor_does_not_start_again_when_already_online(): void
    {
        $this->mock(BackendMotorStarter::class, function ($mock): void {
            $mock->shouldReceive('startIfOffline')->never();
        });

        Livewire::test(BackendStatusBadge::class)
            ->set('online', true)
            ->call('startMotor')
            ->assertSet('motorPhase', BackendStatusBadge::MOTOR_PHASE_SUCCESS)
            ->assertSet('motorActionMessage', 'Motor ativo.');
    }

    public function test_start_motor_sets_working_phase_when_launch_succeeds(): void
    {
        $this->mock(BackendMotorStarter::class, function ($mock): void {
            $mock->shouldReceive('status')->andReturn(['state' => 'offline', 'message' => '']);
            $mock->shouldReceive('startIfOffline')
                ->once()
                ->andReturn(['ok' => true, 'message' => 'Religando motor…']);
        });

        $this->mock(BackendHealthClient::class, function ($mock): void {
            $mock->shouldReceive('health')->andReturn([
                'online' => false,
                'database_path' => '',
                'scanner_profiles' => [],
                'ip_intel' => [],
            ]);
            $mock->shouldReceive('currentSqliteDatabasePath')->andReturn('');
            $mock->shouldReceive('databaseMatches')->andReturn(false);
            $mock->shouldReceive('apiDiagnostics')->andReturn([]);
        });

        Livewire::test(BackendStatusBadge::class)
            ->call('startMotor')
            ->assertSet('motorPhase', BackendStatusBadge::MOTOR_PHASE_WORKING)
            ->assertSet('motorActionMessage', '');
    }

    public function test_start_motor_keeps_idle_when_launch_fails(): void
    {
        $this->mock(BackendMotorStarter::class, function ($mock): void {
            $mock->shouldReceive('status')->andReturn(['state' => 'port_busy', 'message' => '']);
            $mock->shouldReceive('startIfOffline')
                ->once()
                ->andReturn(['ok' => false, 'message' => 'Não deu para liberar a porta. Tente de novo.']);
        });

        $this->mock(BackendHealthClient::class, function ($mock): void {
            $mock->shouldReceive('health')->andReturn([
                'online' => false,
                'database_path' => '',
                'scanner_profiles' => [],
                'ip_intel' => [],
            ]);
            $mock->shouldReceive('currentSqliteDatabasePath')->andReturn('');
            $mock->shouldReceive('databaseMatches')->andReturn(false);
            $mock->shouldReceive('apiDiagnostics')->andReturn([]);
        });

        Livewire::test(BackendStatusBadge::class)
            ->call('startMotor')
            ->assertSet('motorPhase', BackendStatusBadge::MOTOR_PHASE_FAILED);
    }

    public function test_poll_motor_startup_clears_working_when_online(): void
    {
        $this->mock(BackendMotorStarter::class, function ($mock): void {
            $mock->shouldReceive('status')->andReturn(['state' => 'offline', 'message' => '']);
        });

        $this->mock(BackendHealthClient::class, function ($mock): void {
            $mock->shouldReceive('health')->andReturn([
                'online' => true,
                'database_path' => '/tmp/vulnix.db',
                'scanner_profiles' => [],
                'ip_intel' => [],
            ]);
            $mock->shouldReceive('databaseMatches')->andReturn(true);
            $mock->shouldReceive('apiDiagnostics')->andReturn([]);
        });

        Livewire::test(BackendStatusBadge::class)
            ->set('motorPhase', BackendStatusBadge::MOTOR_PHASE_WORKING)
            ->call('pollMotorStartup')
            ->assertSet('motorPhase', BackendStatusBadge::MOTOR_PHASE_SUCCESS)
            ->assertSet('online', true)
            ->assertSet('motorActionMessage', 'Motor ativo.');
    }
}
