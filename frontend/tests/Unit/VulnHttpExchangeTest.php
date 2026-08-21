<?php

namespace Tests\Unit;

use App\Models\Vulnerabilidade;
use App\Models\VulnerabilityEvidence;
use App\Support\VulnHttpExchange;
use PHPUnit\Framework\TestCase;

class VulnHttpExchangeTest extends TestCase
{
    public function test_extracts_request_and_response_from_metadata(): void
    {
        $exchange = VulnHttpExchange::fromMetadata([
            'request' => "GET /login HTTP/1.1\nHost: example.test\n",
            'response' => "HTTP/1.1 200 OK\nContent-Type: text/html\n",
        ]);

        $this->assertStringContainsString('GET /login', (string) $exchange[0]);
        $this->assertStringContainsString('HTTP/1.1 200', (string) $exchange[1]);
    }

    public function test_builds_exchange_from_http_probe(): void
    {
        [$request, $response] = VulnHttpExchange::fromHttpProbe(
            [
                'confirmed' => true,
                'url' => 'http://172.66.147.243:80/',
                'status_code' => 403,
                'evidence' => 'HTTP confirmado via GET http://172.66.147.243:80/: status 403, Server: cloudflare',
            ],
            'http://172.66.147.243:80/',
            'HTTP confirmado via GET http://172.66.147.243:80/: status 403, Server: cloudflare',
        );

        $this->assertStringContainsString('GET / HTTP/1.1', (string) $request);
        $this->assertStringContainsString('Host: 172.66.147.243', (string) $request);
        $this->assertStringContainsString('HTTP/1.1 403', (string) $response);
        $this->assertStringContainsString('Server: cloudflare', (string) $response);
    }

    public function test_for_open_port_with_probe_metadata(): void
    {
        $vuln = new Vulnerabilidade([
            'url_afetada' => 'http://172.66.147.243:80/',
            'evidencia' => "Host: 172.66.147.243, Port: 80\nHTTP confirmado via GET http://172.66.147.243:80/: status 403, Server: cloudflare",
        ]);

        $evidence = new VulnerabilityEvidence([
            'raw_metadata' => [
                'http_probe' => [
                    'confirmed' => true,
                    'url' => 'http://172.66.147.243:80/',
                    'status_code' => 403,
                    'evidence' => 'HTTP confirmado via GET http://172.66.147.243:80/: status 403, Server: cloudflare',
                ],
            ],
            'evidence' => 'HTTP confirmado via GET http://172.66.147.243:80/: status 403, Server: cloudflare',
        ]);

        $vuln->setRelation('evidences', collect([$evidence]));

        $exchange = VulnHttpExchange::for($vuln);

        $this->assertTrue($exchange['has_content']);
        $this->assertNotNull($exchange['request']);
        $this->assertNotNull($exchange['response']);
    }
}
