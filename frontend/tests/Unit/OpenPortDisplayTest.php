<?php

namespace Tests\Unit;

use App\Models\Vulnerabilidade;
use App\Support\OpenPortDisplay;
use App\Support\RelevantOpenPort;
use PHPUnit\Framework\TestCase;

class OpenPortDisplayTest extends TestCase
{
    public function test_title_formats_port_and_service(): void
    {
        $vuln = new Vulnerabilidade([
            'nome' => 'Porta aberta detectada: 443/tcp (ssl/http)',
            'parameter_key' => 'tcp:443',
        ]);

        $this->assertSame('Porta 443 — HTTP', OpenPortDisplay::title($vuln));
    }

    public function test_subtitle_uses_nmap_product_details(): void
    {
        $vuln = new Vulnerabilidade([
            'nome' => 'Porta aberta detectada: 80/tcp (http)',
            'parameter_key' => 'tcp:80',
            'descricao' => 'Servico detectado pelo Nmap: http Apache httpd 2.4.41',
        ]);

        $this->assertSame('http Apache httpd 2.4.41', OpenPortDisplay::subtitle($vuln));
    }

    public function test_subtitle_extracts_server_header_from_evidence(): void
    {
        $vuln = new Vulnerabilidade([
            'nome' => 'Porta aberta detectada: 443/tcp (https)',
            'parameter_key' => 'tcp:443',
            'descricao' => 'Servico detectado pelo Nmap: https',
            'evidencia' => "Host: 10.0.0.1, Port: 443, Protocol: tcp, State: open, Service: https\nServer: nginx/1.18.0",
        ]);

        $this->assertSame('Server: nginx/1.18.0', OpenPortDisplay::subtitle($vuln));
    }

    public function test_non_open_port_uses_original_name(): void
    {
        $vuln = new Vulnerabilidade([
            'nome' => 'SSH weak MAC algorithms',
            'parameter_key' => null,
        ]);

        $this->assertFalse(RelevantOpenPort::isOpenPortFinding($vuln));
        $this->assertSame('SSH weak MAC algorithms', OpenPortDisplay::title($vuln));
        $this->assertNull(OpenPortDisplay::subtitle($vuln));
    }

    public function test_for_returns_title_and_subtitle_array(): void
    {
        $vuln = new Vulnerabilidade([
            'nome' => 'Porta aberta detectada: 22/tcp (ssh)',
            'parameter_key' => 'tcp:22',
            'descricao' => 'Servico detectado pelo Nmap: ssh OpenSSH 8.9p1',
        ]);

        $display = OpenPortDisplay::for($vuln);

        $this->assertSame('Porta 22 — SSH', $display['title']);
        $this->assertSame('ssh OpenSSH 8.9p1', $display['subtitle']);
    }

    public function test_title_from_url_when_nome_is_catalog_generic(): void
    {
        $vuln = new Vulnerabilidade([
            'nome' => 'Porta aberta detectada',
            'url_afetada' => 'http://172.66.147.243:8080/',
            'descricao' => 'Servico detectado pelo Nmap: http Cloudflare http proxy',
            'evidencia' => 'Host: 172.66.147.243, Port: 8080, Protocol: tcp, State: open, Service: http',
        ]);

        $this->assertSame('Porta 8080 — HTTP', OpenPortDisplay::title($vuln));
        $this->assertSame('172.66.147.243:8080', OpenPortDisplay::endpointLabel($vuln));
    }

    public function test_title_preserves_utf8_accents_when_service_is_unknown(): void
    {
        $vuln = new Vulnerabilidade([
            'nome' => 'Porta aberta: 912/tcp (Malha de Comunicação)',
            'parameter_key' => 'tcp:912',
        ]);

        $this->assertSame('Porta 912 ' . "\u{2014}" . ' MALHA DE COMUNICAÇÃO', OpenPortDisplay::title($vuln));
    }

    public function test_endpoint_uses_host_from_evidence_when_url_empty(): void
    {
        $vuln = new Vulnerabilidade([
            'nome' => 'Porta aberta detectada: 3389/tcp (ms-wbt-server)',
            'parameter_key' => 'tcp:3389',
            'evidencia' => 'Host: 127.0.0.1, Port: 3389, Protocol: tcp, State: open, Service: ms-wbt-server',
        ]);

        $this->assertSame('127.0.0.1:3389', OpenPortDisplay::endpointLabel($vuln));
    }

    public function test_port_facts_and_impact_summary(): void
    {
        $vuln = new Vulnerabilidade([
            'nome' => 'Porta aberta detectada',
            'parameter_key' => 'tcp_80',
            'url_afetada' => 'http://172.66.147.243:80/',
            'descricao' => 'Servico detectado pelo Nmap: http Cloudflare http proxy. HTTP confirmado por resposta real: status 403 em http://172.66.147.243:80/',
            'evidencia' => "Host: 172.66.147.243, Port: 80, Protocol: tcp, State: open, Service: http\nHTTP confirmado por GET: status 403\nScripts NSE:\nhttp-title: Example Domain\nhttp-server-header: cloudflare",
            'fontes' => ['Nmap'],
        ]);

        $facts = OpenPortDisplay::portFacts($vuln);
        $this->assertNotNull($facts);
        $this->assertSame(80, $facts['port']);
        $this->assertSame('tcp', $facts['protocol']);
        $this->assertSame('HTTP', $facts['service']);
        $this->assertSame('172.66.147.243:80', $facts['endpoint']);
        $this->assertSame('http Cloudflare http proxy', $facts['product']);
        $this->assertStringContainsString('HTTP 403', (string) $facts['http']);
        $this->assertStringContainsString('cloudflare', (string) $facts['http']);
        $this->assertNull($facts['mismatch']);

        $impact = OpenPortDisplay::impactSummary($vuln);
        $this->assertNotNull($impact);
        $this->assertStringNotContainsString('Nmap', $impact);
        $this->assertSame('Varredura de portas', OpenPortDisplay::sourceLabel('nmap'));
    }

    public function test_mismatch_warning_for_http_on_mysql_port(): void
    {
        $vuln = new Vulnerabilidade([
            'nome' => 'Porta aberta: 3306/TCP (HTTP)',
            'parameter_key' => 'tcp:3306',
            'descricao' => 'Serviço web detectado. Detecção: http; Porta tipicamente associada a MySQL; serviço detectado: HTTP.',
            'evidencia' => "Host: 10.0.0.5, Port: 3306, Protocol: tcp, State: open, Service: http\nDivergencia: Porta tipicamente associada a MySQL; serviço detectado: HTTP.\nHTTP confirmado via GET http://10.0.0.5:3306/: status 200, Server: nginx",
        ]);

        $facts = OpenPortDisplay::portFacts($vuln);
        $this->assertNotNull($facts);
        $this->assertSame('HTTP', $facts['service']);
        $this->assertNotNull($facts['mismatch']);
        $this->assertStringContainsString('MySQL', (string) $facts['mismatch']);
        $this->assertStringContainsString('HTTP', (string) $facts['mismatch']);
        $this->assertSame(
            'Porta tipicamente associada a MySQL; serviço detectado: HTTP.',
            OpenPortDisplay::mismatchWarning($vuln)
        );
    }
}
