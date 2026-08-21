<?php

namespace Tests\Unit;

use App\Models\Vulnerabilidade;
use App\Models\VulnerabilityEvidence;
use App\Models\VulnerabilityType;
use App\Support\VulnDrawerNarrative;
use PHPUnit\Framework\TestCase;

class VulnDrawerNarrativeTest extends TestCase
{
    public function test_aggregates_nuclei_metadata_sections(): void
    {
        $type = new VulnerabilityType([
            'descricao' => 'Descrição do catálogo',
            'impacto' => 'Impacto catalogado',
            'remediacao' => 'Remediação do catálogo',
            'cwe_id' => 'CWE-79',
            'cve_id' => 'CVE-2024-0001',
            'cvss_score' => '6.1',
            'cvss_metrics' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:R/S:C/C:L/I:L/A:N',
        ]);

        $vuln = new Vulnerabilidade([
            'nome' => 'XSS refletido',
            'descricao' => 'Descrição persistida',
            'url_afetada' => 'https://example.test/search?q=1',
            'severidade' => 'high',
            'fontes' => ['nuclei'],
            'ocorrencias' => 2,
        ]);
        $vuln->setRelation('vulnerabilityType', $type);

        $evidence = new VulnerabilityEvidence([
            'source_key' => 'nuclei',
            'raw_metadata' => [
                'template-id' => 'xss-reflected',
                'matched-at' => 'https://example.test/search?q=1',
                'method' => 'GET',
                'info' => [
                    'description' => 'Reflected input in response.',
                    'impact' => 'Session hijacking possible.',
                    'remediation' => 'Encode output and validate input.',
                    'classification' => [
                        'cvss-score' => 6.1,
                        'cvss-metrics' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:R/S:C/C:L/I:L/A:N',
                        'cwe-id' => ['CWE-79'],
                        'cve-id' => ['CVE-2024-0001'],
                    ],
                ],
            ],
            'evidence' => 'matcher: reflected',
        ]);

        $vuln->setRelation('evidences', collect([$evidence]));

        $narrative = VulnDrawerNarrative::for($vuln);

        $this->assertStringContainsString('Descrição do catálogo', $narrative['description']);
        $this->assertStringContainsString('Impacto catalogado', $narrative['impact']);
        $this->assertStringContainsString('Remediação do catálogo', $narrative['remediation']);
        $this->assertSame('CWE-79', $narrative['classification']['cwe']);
        $this->assertSame('CVE-2024-0001', $narrative['classification']['cve']);
        $this->assertSame('6.1', $narrative['classification']['cvss_score']);
        $this->assertStringContainsString('CVSS:3.1/', $narrative['classification']['cvss_metrics']);

        $labels = array_column($narrative['attack_rows'], 'label');
        $this->assertContains('URL afetada', $labels);
        $this->assertContains('URL casada', $labels);
        $this->assertContains('Método', $labels);
    }

    public function test_catalog_wins_over_metadata(): void
    {
        $type = new VulnerabilityType([
            'descricao' => 'Texto canônico do catálogo',
            'impacto' => 'Impacto canônico',
            'remediacao' => 'Correção canônica',
            'cwe_id' => 'CWE-89',
            'cve_id' => 'CVE-2024-9999',
            'cvss_score' => '9.8',
            'cvss_metrics' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H',
        ]);

        $vuln = new Vulnerabilidade([
            'descricao' => 'Descrição da instância',
            'sugestao_ia' => 'Sugestão da instância',
            'cwe_id' => 'CWE-22',
            'cve_id' => 'CVE-2024-0001',
        ]);
        $vuln->setRelation('vulnerabilityType', $type);

        $evidence = new VulnerabilityEvidence([
            'source_key' => 'nuclei',
            'raw_metadata' => [
                'info' => [
                    'description' => 'Descrição nos metadados',
                    'impact' => 'Impacto nos metadados',
                    'remediation' => 'Remediação nos metadados',
                    'classification' => [
                        'cvss-score' => 4.0,
                        'cvss-metrics' => 'CVSS:3.1/AV:L/AC:L/PR:N/UI:N/S:U/C:L/I:N/A:N',
                        'cwe-id' => ['CWE-79'],
                        'cve-id' => ['CVE-2024-0001'],
                    ],
                ],
            ],
        ]);
        $vuln->setRelation('evidences', collect([$evidence]));

        $narrative = VulnDrawerNarrative::for($vuln);

        $this->assertSame('Texto canônico do catálogo', $narrative['description']);
        $this->assertSame('Impacto canônico', $narrative['impact']);
        $this->assertSame('Correção canônica', $narrative['remediation']);
        $this->assertSame('CWE-89', $narrative['classification']['cwe']);
        $this->assertSame('CVE-2024-9999', $narrative['classification']['cve']);
        $this->assertSame('9.8', $narrative['classification']['cvss_score']);
        $this->assertStringContainsString('C:H/I:H/A:H', $narrative['classification']['cvss_metrics']);
    }

    public function test_does_not_fake_cvss_from_severity(): void
    {
        $vuln = new Vulnerabilidade([
            'descricao' => 'Achado sem metadados CVSS',
            'severidade' => 'critical',
            'cwe_id' => 'CWE-22',
        ]);
        $vuln->setRelation('evidences', collect());
        $vuln->setRelation('vulnerabilityType', null);

        $narrative = VulnDrawerNarrative::for($vuln);

        $this->assertSame('CWE-22', $narrative['classification']['cwe']);
        $this->assertSame(VulnDrawerNarrative::EMPTY_LABEL, $narrative['classification']['cvss_score']);
        $this->assertSame(VulnDrawerNarrative::EMPTY_LABEL, $narrative['classification']['cvss_metrics']);
    }

    public function test_empty_sections_use_nao_informado(): void
    {
        $vuln = new Vulnerabilidade([
            'descricao' => '',
            'severidade' => 'info',
        ]);
        $vuln->setRelation('evidences', collect());
        $vuln->setRelation('vulnerabilityType', null);

        $narrative = VulnDrawerNarrative::for($vuln);

        $this->assertSame(VulnDrawerNarrative::EMPTY_LABEL, $narrative['description']);
        $this->assertSame(VulnDrawerNarrative::EMPTY_LABEL, $narrative['impact']);
        $this->assertSame(VulnDrawerNarrative::EMPTY_LABEL, $narrative['remediation']);
        $this->assertSame(VulnDrawerNarrative::EMPTY_LABEL, $narrative['classification']['cwe']);
        $this->assertSame(VulnDrawerNarrative::EMPTY_LABEL, $narrative['classification']['cve']);
    }

    public function test_owasp_issue_metadata_paths(): void
    {
        $vuln = new Vulnerabilidade([
            'url_afetada' => 'https://app.test/login',
            'sugestao_ia' => 'Correção sugerida pela IA',
        ]);

        $evidence = new VulnerabilityEvidence([
            'source_key' => 'owaspr',
            'raw_metadata' => [
                'issue' => [
                    'issue_background' => 'Missing security header.',
                    'issue_background_detail' => 'Clickjacking risk.',
                    'remediation_background' => 'Add X-Frame-Options.',
                    'path' => '/login',
                    'parameter' => 'username',
                    'cwe_id' => '1021',
                ],
            ],
        ]);

        $vuln->setRelation('evidences', collect([$evidence]));
        $vuln->setRelation('vulnerabilityType', null);

        $narrative = VulnDrawerNarrative::for($vuln);

        $this->assertStringContainsString('Missing security header', $narrative['description']);
        $this->assertStringContainsString('Clickjacking', $narrative['impact']);
        $this->assertSame('Correção sugerida pela IA', $narrative['remediation']);
        $this->assertSame('CWE-1021', $narrative['classification']['cwe']);
    }

    public function test_open_port_attack_rows_are_compact(): void
    {
        $type = new VulnerabilityType([
            'descricao' => 'Serviço SSH exposto na rede.',
            'impacto' => 'Acesso administrativo ao servidor.',
            'remediacao' => 'Restrinja origem e use chaves fortes.',
            'cwe_id' => 'CWE-284',
            'cvss_score' => '5.3',
        ]);

        $vuln = new Vulnerabilidade([
            'nome' => 'Porta aberta: 22/tcp (SSH)',
            'parameter_key' => 'tcp:22',
            'url_afetada' => '192.168.1.10:22',
            'descricao' => 'Serviço SSH exposto na rede.',
            'evidencia' => "Host: 192.168.1.10, Port: 22, Protocol: tcp, State: open, Service: ssh",
            'fontes' => ['nmap'],
            'ocorrencias' => 3,
        ]);
        $vuln->setRelation('vulnerabilityType', $type);
        $vuln->setRelation('evidences', collect());

        $narrative = VulnDrawerNarrative::for($vuln);
        $labels = array_column($narrative['attack_rows'], 'label');

        $this->assertContains('Alvo', $labels);
        $this->assertContains('Porta / serviço', $labels);
        $this->assertNotContains('URL afetada', $labels);
        $this->assertNotContains('Host', $labels);
        $this->assertNotContains('Ocorrências', $labels);
        $this->assertNotContains('Origem', $labels);
        $this->assertNotContains('Produto', $labels);
        $this->assertSame('Serviço SSH exposto na rede.', $narrative['description']);
        $this->assertSame('Acesso administrativo ao servidor.', $narrative['impact']);
    }

    public function test_classification_hides_empty_values_in_consumer(): void
    {
        $vuln = new Vulnerabilidade([
            'descricao' => 'Achado sem classificação',
            'cwe_id' => 'CWE-22',
        ]);
        $vuln->setRelation('evidences', collect());
        $vuln->setRelation('vulnerabilityType', null);

        $narrative = VulnDrawerNarrative::for($vuln);

        $this->assertSame('CWE-22', $narrative['classification']['cwe']);
        $this->assertSame(VulnDrawerNarrative::EMPTY_LABEL, $narrative['classification']['cve']);
        $this->assertSame(VulnDrawerNarrative::EMPTY_LABEL, $narrative['classification']['cvss_score']);
    }
}
