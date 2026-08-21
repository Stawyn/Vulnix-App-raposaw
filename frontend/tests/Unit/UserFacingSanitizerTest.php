<?php

namespace Tests\Unit;

use App\Support\UserFacingSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserFacingSanitizerTest extends TestCase
{
    public function test_sanitize_known_capability_messages(): void
    {
        $this->assertSame(
            'Verificador de exposições indisponível no pacote.',
            UserFacingSanitizer::sanitize('Nuclei nao encontrado.')
        );
    }

    public function test_sanitize_redacts_paths_and_local_urls(): void
    {
        $input = 'Falha em C:\\Tools_bin\\nmap\\nmap.exe ao chamar http://127.0.0.1:8001/health';
        $result = UserFacingSanitizer::sanitize($input);

        $this->assertIsString($result);
        $this->assertStringNotContainsString('Tools_bin', $result);
        $this->assertStringNotContainsString('8001', $result);
        $this->assertStringNotContainsString('nmap.exe', $result);
        $this->assertStringNotContainsStringIgnoringCase('nmap', $result);
    }

    public function test_sanitize_capability_message_delegates(): void
    {
        $this->assertSame(
            UserFacingSanitizer::sanitize('nmap nao encontrado.'),
            UserFacingSanitizer::sanitizeCapabilityMessage('nmap nao encontrado.')
        );
    }

    #[DataProvider('sourceLabelProvider')]
    public function test_source_label_maps_vendors_to_user_facing_names(string $source, string $expected): void
    {
        $this->assertSame($expected, UserFacingSanitizer::sourceLabel($source));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function sourceLabelProvider(): array
    {
        return [
            'nmap' => ['nmap', 'Varredura de portas'],
            'nuclei' => ['nuclei', 'Assinaturas conhecidas'],
            'owasp' => ['owasp', 'Análise web'],
            'owaspr' => ['owaspr', 'Rastreamento HTTP'],
            'unknown vendor' => ['burpsuite', 'Motor Vulnix'],
            'empty' => ['', 'Motor Vulnix'],
        ];
    }

    public function test_sanitize_returns_null_for_empty(): void
    {
        $this->assertNull(UserFacingSanitizer::sanitize(null));
        $this->assertNull(UserFacingSanitizer::sanitize('   '));
    }

    public function test_sanitize_inline_redacts_vendor_tokens_without_generic_replacement(): void
    {
        $result = UserFacingSanitizer::sanitizeInline('Server: Burp Suite Professional');

        $this->assertIsString($result);
        $this->assertStringNotContainsStringIgnoringCase('burp', $result);
        $this->assertStringStartsWith('Server:', $result);
    }

    public function test_sanitize_motor_message_maps_vendor_completion_lines(): void
    {
        $this->assertSame(
            'Varredura finalizada.',
            UserFacingSanitizer::sanitizeMotorMessage('Scan do Nuclei finalizado (1 vulns unicas).')
        );
    }
}
