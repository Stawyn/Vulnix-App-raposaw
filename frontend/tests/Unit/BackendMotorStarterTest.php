<?php

namespace Tests\Unit;

use App\Services\Backend\BackendHealthClient;
use App\Services\Backend\BackendMotorStarter;
use App\Services\Backend\BackendPortReclaimer;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BackendMotorStarterTest extends TestCase
{
    public function test_start_if_offline_returns_ok_when_motor_already_running(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/health' => Http::response([
                'status' => 'ok',
                'database_path' => database_path('database.sqlite'),
            ], 200),
        ]);

        $starter = new BackendMotorStarter(new BackendHealthClient(), new BackendPortReclaimer());
        $result = $starter->startIfOffline();

        $this->assertTrue($result['ok']);
        $this->assertSame('Motor já está ativo.', $result['message']);
    }

    public function test_status_reports_running_when_health_is_ok(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/health' => Http::response(['status' => 'ok'], 200),
        ]);

        $starter = new BackendMotorStarter(new BackendHealthClient(), new BackendPortReclaimer());
        $status = $starter->status();

        $this->assertSame('running', $status['state']);
    }
}
