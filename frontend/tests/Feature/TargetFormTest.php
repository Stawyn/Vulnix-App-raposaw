<?php

namespace Tests\Feature;

use App\Livewire\TargetForm;
use App\Models\Target;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TargetFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_save_persists_deferred_tipo_and_authorization_without_live_sync(): void
    {
        Livewire::test(TargetForm::class)
            ->set('targets.0.url', 'https://api.example.com')
            ->set('targets.0.descricao', 'API de pagamentos')
            ->set('targets.0.tipo', 'api')
            ->set('authorizationAccepted', true)
            ->call('save')
            ->assertRedirect(route('targets.index'));

        $this->assertDatabaseHas('targets', [
            'url' => 'https://api.example.com',
            'descricao' => 'API de pagamentos',
            'tipo' => 'api',
            'ativo' => true,
        ]);
    }

    public function test_save_requires_authorization_accepted(): void
    {
        Livewire::test(TargetForm::class)
            ->set('targets.0.url', 'https://example.com')
            ->set('targets.0.tipo', 'web')
            ->set('authorizationAccepted', false)
            ->call('save')
            ->assertHasErrors(['authorizationAccepted' => 'accepted']);

        $this->assertDatabaseCount('targets', 0);
    }

    public function test_edit_updates_target_with_deferred_fields(): void
    {
        $target = Target::query()->create([
            'url' => 'https://old.example.com',
            'descricao' => 'Antigo',
            'tipo' => 'web',
            'ativo' => true,
        ]);

        Livewire::test(TargetForm::class, ['target' => $target->id])
            ->set('targets.0.url', 'https://new.example.com')
            ->set('targets.0.tipo', 'network')
            ->set('authorizationAccepted', true)
            ->call('save')
            ->assertRedirect(route('targets.index'));

        $this->assertDatabaseHas('targets', [
            'id' => $target->id,
            'url' => 'https://new.example.com',
            'tipo' => 'network',
        ]);
    }
}
