<?php

namespace Tests\Unit;

use App\Services\Backend\BackendHealthClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BackendHealthClientDiagnosticsTest extends TestCase
{
    public function test_internal_services_include_capability_sublist_when_motor_online(): void
    {
        Http::fake([
            'http://ip-api.com/json/1.1.1.1*' => Http::response(['status' => 'success'], 200),
            'https://1.1.1.1/cdn-cgi/trace' => Http::response('ok', 200),
        ]);

        $client = new BackendHealthClient();
        $rows = $client->apiDiagnostics(true, true, [], [
            'nmap' => ['available' => true, 'online' => true, 'launchable' => false],
            'nuclei' => ['available' => true, 'online' => true, 'launchable' => false],
            'owaspr' => ['available' => true, 'online' => false, 'launchable' => true],
            'owasp' => ['available' => true, 'online' => true, 'launchable' => false],
            'owasp_owaspr' => ['available' => true, 'online' => true, 'launchable' => false],
        ]);

        $internal = collect($rows)->firstWhere('key', 'internal_services');
        $this->assertSame('warning', $internal['status']);
        $this->assertSame(3, $internal['ready']);
        $this->assertSame(4, $internal['total']);
        $this->assertSame('3 de 4', $internal['capabilitySummary']);
        $this->assertCount(4, $internal['capabilities']);
        $this->assertSame('Port Scan', $internal['capabilities'][0]['label']);
        $this->assertSame('offline', $internal['capabilities'][2]['state']);
        $this->assertSame('Auditoria web', $internal['capabilities'][2]['label']);
    }

    public function test_internal_services_capability_summary_absent_when_motor_offline(): void
    {
        Http::fake([
            'http://ip-api.com/json/1.1.1.1*' => Http::response(['status' => 'success'], 200),
            'https://1.1.1.1/cdn-cgi/trace' => Http::response('ok', 200),
        ]);

        $client = new BackendHealthClient();
        $rows = $client->apiDiagnostics(false, true, [], [
            'nmap' => ['available' => true, 'online' => true, 'launchable' => false],
            'nuclei' => ['available' => true, 'online' => true, 'launchable' => false],
        ]);

        $internal = collect($rows)->firstWhere('key', 'internal_services');
        $this->assertSame('offline', $internal['status']);
        $this->assertSame(0, $internal['ready']);
        $this->assertSame(4, $internal['total']);
        $this->assertNull($internal['capabilitySummary']);
        $this->assertSame([], $internal['capabilities']);
    }

    public function test_external_services_online_when_motor_and_ip_api_are_available(): void
    {
        Http::fake([
            'http://ip-api.com/json/1.1.1.1*' => Http::response(['status' => 'success'], 200),
            'https://1.1.1.1/cdn-cgi/trace' => Http::response('ok', 200),
        ]);

        $client = new BackendHealthClient();
        $rows = $client->apiDiagnostics(true, true, [
            'online_api_reachable' => true,
            'offline_rdap_available' => true,
        ]);

        $external = collect($rows)->firstWhere('name', 'Serviços externos');
        $this->assertSame('online', $external['status']);
    }

    public function test_external_services_warning_when_only_local_rdap_available(): void
    {
        Http::fake([
            'http://ip-api.com/json/1.1.1.1*' => Http::response(['status' => 'fail'], 200),
            'http://ip-api.com/json/*' => Http::response(['status' => 'fail'], 200),
            'https://dns.google/*' => Http::response([], 500),
            'https://1.1.1.1/*' => Http::response([], 500),
        ]);

        $client = new BackendHealthClient();
        $rows = $client->apiDiagnostics(true, true, [
            'offline_rdap_available' => true,
        ]);

        $external = collect($rows)->firstWhere('name', 'Serviços externos');
        $this->assertSame('warning', $external['status']);
    }

    public function test_health_includes_ip_intel_payload_when_backend_responds(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/health' => Http::response([
                'status' => 'ok',
                'database_path' => database_path('database.sqlite'),
                'ip_intel' => [
                    'online_api_reachable' => true,
                    'offline_rdap_available' => true,
                ],
            ], 200),
        ]);

        $client = new BackendHealthClient();
        $health = $client->health();

        $this->assertTrue($health['online']);
        $this->assertTrue($health['ip_intel']['online_api_reachable']);
    }
}
