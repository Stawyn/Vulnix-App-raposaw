<?php

namespace Tests\Feature;

use App\Livewire\ReportTargetIndex;
use App\Models\Scan;
use App\Models\Target;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StabilityAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_sast_blade_does_not_link_toolbar_to_reports_hub(): void
    {
        $path = resource_path('views/livewire/sast-index.blade.php');
        $this->assertFileExists($path);
        $this->assertStringNotContainsString("route('reports.index')", file_get_contents($path));
    }

    public function test_reports_hub_uses_canonical_table_without_duplicate_action_column(): void
    {
        $target = Target::query()->create([
            'url' => 'https://stability.test',
            'descricao' => 'Teste',
            'tipo' => 'web',
        ]);

        Scan::query()->create([
            'target_id' => $target->id,
            'tipo_scan' => 'nmap',
            'status' => 'concluido',
        ]);

        Livewire::test(ReportTargetIndex::class)
            ->assertSee('vx-table-sevs', false)
            ->assertSee('Concluída')
            ->assertDontSee('vx-report-actions-col', false);
    }

    public function test_email_breach_page_does_not_expose_vendor_names(): void
    {
        $path = resource_path('views/livewire/email-breach-index.blade.php');
        $this->assertFileExists($path);
        $contents = strtolower(file_get_contents($path));
        $this->assertStringNotContainsString('hibp', $contents);
        $this->assertStringNotContainsString('haveibeenpwned', $contents);
        $this->assertStringNotContainsString('xposedornot', $contents);
    }
}
