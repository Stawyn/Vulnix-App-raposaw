<?php

namespace Tests\Feature;

use App\Livewire\Settings;
use Livewire\Livewire;
use Tests\TestCase;

class SettingsAssistantConfigurationTest extends TestCase
{
    public function test_settings_exposes_a_safe_local_ai_key_configuration(): void
    {
        Livewire::test(Settings::class)
            ->assertSee('Assistente de IA')
            ->assertSee('Chave da IA')
            ->assertSee('Salvar e testar')
            ->assertDontSee('Playwright');
    }
}
