<?php

namespace Tests\Unit;

use App\Models\Vulnerabilidade;
use App\Support\VulnContentLocalizer;
use App\Support\VulnDrawerNarrative;
use PHPUnit\Framework\TestCase;

class VulnContentLocalizerTest extends TestCase
{
    public function test_open_port_findings_display_full_confidence(): void
    {
        $vuln = new Vulnerabilidade([
            'nome' => 'Porta aberta detectada: 80/tcp (http)',
            'parameter_key' => 'tcp:80',
            'confianca' => 95,
        ]);

        $this->assertSame(100, VulnContentLocalizer::displayConfidence($vuln));
    }

    public function test_localizer_returns_database_text_as_is(): void
    {
        $text = 'Uma cifra fraca é definida como um algoritmo de criptografia que usa uma chave de comprimento insuficiente.';
        $localized = VulnContentLocalizer::localize($text, null, 'description');

        $this->assertSame($text, $localized);
    }

    public function test_empty_description_uses_empty_label(): void
    {
        $this->assertSame(
            VulnDrawerNarrative::EMPTY_LABEL,
            VulnContentLocalizer::localize('', null, 'description'),
        );
    }
}
