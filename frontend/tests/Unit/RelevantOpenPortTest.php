<?php

namespace Tests\Unit;

use App\Models\Vulnerabilidade;
use App\Support\RelevantOpenPort;
use PHPUnit\Framework\TestCase;

class RelevantOpenPortTest extends TestCase
{
    public function test_non_open_port_findings_always_show(): void
    {
        $vuln = new Vulnerabilidade([
            'nome' => 'Certificado TLS expirado',
            'parameter_key' => null,
        ]);

        $this->assertFalse(RelevantOpenPort::isOpenPortFinding($vuln));
        $this->assertTrue(RelevantOpenPort::shouldShowInVulnTab($vuln));
    }

    public function test_tier_a_port_is_relevant_even_without_service(): void
    {
        $vuln = new Vulnerabilidade([
            'nome' => 'Porta aberta detectada: 443/tcp (desconhecido)',
            'parameter_key' => 'tcp:443',
            'descricao' => 'Servico detectado pelo Nmap: desconhecido',
        ]);

        $this->assertTrue(RelevantOpenPort::isOpenPortFinding($vuln));
        $this->assertTrue(RelevantOpenPort::isRelevant($vuln));
        $this->assertTrue(RelevantOpenPort::shouldShowInVulnTab($vuln));
    }

    public function test_ephemeral_unknown_port_without_signals_is_hidden(): void
    {
        $vuln = new Vulnerabilidade([
            'nome' => 'Porta aberta detectada: 49152/tcp (desconhecido)',
            'parameter_key' => 'tcp:49152',
            'descricao' => 'Servico detectado pelo Nmap: desconhecido',
            'evidencia' => 'Host: 10.0.0.1, Port: 49152, Protocol: tcp, State: open, Service: desconhecido',
        ]);

        $this->assertFalse(RelevantOpenPort::isRelevant($vuln));
        $this->assertFalse(RelevantOpenPort::shouldShowInVulnTab($vuln));
    }

    public function test_named_service_makes_ephemeral_port_relevant(): void
    {
        $vuln = new Vulnerabilidade([
            'nome' => 'Porta aberta detectada: 49152/tcp (redis)',
            'parameter_key' => 'tcp:49152',
            'descricao' => 'Servico detectado pelo Nmap: redis',
        ]);

        $this->assertTrue(RelevantOpenPort::isRelevant($vuln));
    }

    public function test_http_probe_and_nse_output_are_relevant(): void
    {
        $probe = new Vulnerabilidade([
            'nome' => 'Porta aberta detectada: 8080/tcp (http)',
            'parameter_key' => 'tcp:8080',
            'descricao' => 'Servico detectado pelo Nmap: http. HTTP confirmado por resposta real: status 200 em http://10.0.0.1:8080/',
        ]);

        $scripts = new Vulnerabilidade([
            'nome' => 'Porta aberta detectada: 50000/tcp (unknown)',
            'parameter_key' => 'tcp:50000',
            'descricao' => 'Servico detectado pelo Nmap: unknown',
            'evidencia' => "Host: 10.0.0.1, Port: 50000, Protocol: tcp, State: open, Service: unknown\n\nScripts NSE:\nhttp-title: Admin Panel",
        ]);

        $this->assertTrue(RelevantOpenPort::isRelevant($probe));
        $this->assertTrue(RelevantOpenPort::isRelevant($scripts));
    }

    public function test_parse_port_from_parameter_key(): void
    {
        $vuln = new Vulnerabilidade(['parameter_key' => 'udp:53', 'nome' => 'Porta aberta detectada: 53/udp (domain)']);

        $this->assertSame(53, RelevantOpenPort::parsePort($vuln));
        $this->assertSame('domain', RelevantOpenPort::parseServiceName($vuln));

        $underscore = new Vulnerabilidade(['parameter_key' => 'tcp_80', 'nome' => 'Porta aberta detectada']);
        $this->assertSame(80, RelevantOpenPort::parsePort($underscore));
    }

    public function test_parse_port_from_url_when_catalog_nome_is_generic(): void
    {
        $vuln = new Vulnerabilidade([
            'nome' => 'Porta aberta detectada',
            'parameter_key' => null,
            'url_afetada' => 'http://172.66.147.243:443/',
            'descricao' => 'Servico detectado pelo Nmap: http Cloudflare http proxy',
            'evidencia' => 'Host: 172.66.147.243, Port: 443, Protocol: tcp, State: open, Service: http',
        ]);

        $this->assertSame(443, RelevantOpenPort::parsePort($vuln));
        $this->assertSame('http', RelevantOpenPort::parseServiceName($vuln));
    }
}
