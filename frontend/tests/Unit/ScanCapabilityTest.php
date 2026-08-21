<?php

namespace Tests\Unit;

use App\Models\Scan;
use Tests\TestCase;

class ScanCapabilityTest extends TestCase
{
    public function test_capability_labels_use_short_names(): void
    {
        $this->assertSame('Port Scan', Scan::capabilityLabel('nmap'));
        $this->assertSame('CVE Scan', Scan::capabilityLabel('nuclei'));
        $this->assertSame('Auditoria web', Scan::capabilityLabel('owaspr'));
        $this->assertSame('Auditoria web', Scan::capabilityLabel('owasp'));
        $this->assertSame('Full', Scan::capabilityLabel('owasp_owaspr'));
    }

    public function test_sanitize_capability_message_replaces_vendor_text(): void
    {
        $this->assertSame(
            'Verificador de exposições indisponível no pacote.',
            Scan::sanitizeCapabilityMessage('Nuclei nao encontrado.')
        );
    }

    public function test_capabilities_for_diagnostic_maps_states_without_hints(): void
    {
        $capabilities = Scan::capabilitiesForDiagnostic([
            'nmap' => ['available' => true, 'online' => true, 'launchable' => false],
            'nuclei' => ['available' => false, 'online' => false, 'launchable' => false, 'message' => 'Nuclei nao encontrado.'],
            'owaspr' => ['available' => true, 'online' => false, 'launchable' => true],
            'owasp_owaspr' => ['available' => true, 'online' => true, 'launchable' => false],
        ]);

        $this->assertCount(4, $capabilities);
        $this->assertSame('online', $capabilities[0]['state']);
        $this->assertSame('offline', $capabilities[1]['state']);
        $this->assertSame('offline', $capabilities[2]['state']);
        $this->assertNull($capabilities[1]['hint']);
        $this->assertNull($capabilities[2]['hint']);
    }

    public function test_aggregate_capability_status_warns_when_partial_ready(): void
    {
        $capabilities = Scan::capabilitiesForDiagnostic([
            'nmap' => ['available' => true, 'online' => true, 'launchable' => false],
            'nuclei' => ['available' => false, 'online' => false, 'launchable' => false],
            'owaspr' => ['available' => true, 'online' => true, 'launchable' => false],
            'owasp_owaspr' => ['available' => true, 'online' => true, 'launchable' => false],
        ]);

        $aggregate = Scan::aggregateCapabilityStatus($capabilities, true);

        $this->assertSame('warning', $aggregate['status']);
        $this->assertStringContainsString('3 de 4 capacidades prontas', $aggregate['desc']);
    }
}
