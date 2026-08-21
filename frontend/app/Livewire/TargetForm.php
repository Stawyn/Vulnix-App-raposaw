<?php

// Documentação leiga: documentacao-leiga/laravel/telas/target-form.md

namespace App\Livewire;

use App\Services\Targets\TargetFormService;
use Illuminate\Database\QueryException;
use Livewire\Component;

/**
 * Formulario para adicionar e editar alvos.
 *
 * Explicacao leiga: cuida dos campos de URL, descricao e tipo de alvo. Depois
 * de validar, entrega os dados para TargetFormService salvar no banco.
 */
class TargetForm extends Component
{
    public const DESCRIPTION_MAX = 200;

    public ?int $targetId = null;

    public array $targets = [
        ['url' => '', 'descricao' => '', 'tipo' => 'web'],
    ];

    public bool $editing = false;

    public bool $authorizationAccepted = false;

    private TargetFormService $targetForm;

    public function boot(TargetFormService $targetForm): void
    {
        $this->targetForm = $targetForm;
    }

    public function mount(?int $target = null): void
    {
        if (!$target) {
            return;
        }

        $this->targetId = $target;
        $this->editing = true;
        $this->targets = $this->targetForm->formRowsForEdit($target);
    }

    public function addRow(): void
    {
        $this->targets[] = ['url' => '', 'descricao' => '', 'tipo' => 'web'];
    }

    public function removeRow(int $index): void
    {
        if (count($this->targets) <= 1) {
            return;
        }

        unset($this->targets[$index]);
        $this->targets = array_values($this->targets);
    }

    protected function rules(): array
    {
        $rules = [];
        foreach ($this->targets as $index => $target) {
            $rules["targets.{$index}.url"] = ['required', 'string', 'max:2048', 'url'];
            $rules["targets.{$index}.descricao"] = 'nullable|string|max:' . self::DESCRIPTION_MAX;
            $rules["targets.{$index}.tipo"] = 'required|in:web,api,network';
        }

        $rules['authorizationAccepted'] = 'accepted';

        return $rules;
    }

    protected function messages(): array
    {
        return [
            'targets.*.url.required' => 'O endereço (URL) é obrigatório.',
            'targets.*.url.url' => 'Endereço inválido. Informe uma URL válida (ex.: https://exemplo.com/).',
            'targets.*.tipo.required' => 'Selecione o tipo do alvo.',
            'targets.*.tipo.in' => 'Selecione um tipo de alvo válido.',
            'targets.*.descricao.max' => 'A descrição pode ter no máximo ' . self::DESCRIPTION_MAX . ' caracteres.',
            'authorizationAccepted.accepted' => 'Confirme que você tem autorização para testar este alvo.',
        ];
    }

    public function save()
    {
        $this->validate();

        try {
            if ($this->editing && $this->targetId) {
                $this->targetForm->update($this->targetId, $this->targets[0]);
                session()->flash('success', 'Alvo atualizado com sucesso.');
            } else {
                $count = $this->targetForm->createMany($this->targets);
                session()->flash('success', "{$count} alvo(s) criado(s) com sucesso.");
            }
        } catch (QueryException $exception) {
            $message = strtolower($exception->getMessage());
            $isLocked = str_contains($message, 'database is locked')
                || str_contains($message, 'database table is locked');

            if (!$isLocked) {
                throw $exception;
            }

            $this->addError(
                'save',
                'Uma varredura está salvando resultados neste momento. Aguarde alguns segundos e tente salvar novamente.'
            );

            return null;
        }

        return $this->redirect(route('targets.index'), navigate: true);
    }

    public function render()
    {
        return view('livewire.target-form')
            ->layout('layouts.app');
    }
}
