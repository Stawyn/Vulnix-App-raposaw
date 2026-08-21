<?php

// Documentação leiga: documentacao-leiga/laravel/telas/scan-form.md

namespace App\Livewire;

use App\Models\Scan;
use App\Repositories\TargetRepository;
use App\Services\Scans\ScanProfileService;
use App\Services\Scans\ScanService;
use Livewire\Component;

/**
 * Formulario de scans.
 *
 * Explicacao leiga: controla a tela onde o usuario escolhe alvo, perfil,
 * agendamento e recorrencia antes de criar uma nova varredura.
 *
 * O componente valida e redireciona; criacao, recorrencia e disponibilidade
 * tecnica dos perfis ficam nos servicos.
 */
class ScanForm extends Component
{
    public ?int $scanId = null;
    public bool $editing = false;

    public string $target_id = '';
    public string $tipo_scan = 'nmap';
    public string $agendamento = '';
    public string $recorrencia = '';
    public array $profileAvailability = [];

    private ScanProfileService $profiles;
    private ScanService $scans;
    private TargetRepository $targets;

    public function boot(ScanProfileService $profiles, ScanService $scans, TargetRepository $targets): void
    {
        $this->profiles = $profiles;
        $this->scans = $scans;
        $this->targets = $targets;
    }

    public function mount(?int $scan = null): void
    {
        $this->refreshProfileAvailability();

        if ($scan) {
            $this->scanId = $scan;
            $this->editing = true;

            $model = Scan::findOrFail($scan);
            $this->target_id = (string) $model->target_id;
            $this->tipo_scan = $model->tipo_scan;
            $this->agendamento = $model->agendamento?->format('Y-m-d\TH:i') ?? '';
            $this->recorrencia = $model->recorrencia ?? '';
            return;
        }

        $this->tipo_scan = Scan::firstAvailableProfile($this->profileAvailability, $this->tipo_scan);
    }

    protected function rules(): array
    {
        return [
            'target_id' => 'required|exists:targets,id',
            'tipo_scan' => 'required|in:' . implode(',', array_keys(Scan::TIPO_LABELS)),
            'agendamento' => 'nullable|date',
            'recorrencia' => 'nullable|in:' . implode(',', array_keys(Scan::RECORRENCIA_LABELS)),
        ];
    }

    protected function messages(): array
    {
        return [
            'target_id.required' => 'Selecione um alvo para a varredura.',
            'target_id.exists' => 'O alvo selecionado não existe.',
        ];
    }

    public function save()
    {
        $this->validate();
        $this->refreshProfileAvailability();

        if (!$this->selectedProfileAvailable()) {
            session()->flash('warning', 'Perfil indisponível.');
            return;
        }

        $recorrencia = $this->recorrencia ?: null;
        $proximaExecucao = match (true) {
            (bool) ($recorrencia && $this->agendamento) => $this->agendamento,
            (bool) $recorrencia => $this->scans->nextExecution($recorrencia),
            default => null,
        };

        $data = [
            'target_id' => $this->target_id,
            'tipo_scan' => $this->tipo_scan,
            'status' => 'aguardando',
            'agendamento' => $this->agendamento ?: null,
            'recorrencia' => $recorrencia,
            'proxima_execucao' => $proximaExecucao,
        ];

        if ($this->editing && $this->scanId) {
            Scan::findOrFail($this->scanId)->update($data);
            session()->flash('success', 'Varredura atualizada com sucesso.');
            return $this->redirect(route('scans.index'), navigate: true);
        }

        $scan = $this->scans->create($data);

        if (!empty($this->agendamento)) {
            $msg = $recorrencia
                ? 'Varredura agendada com recorrência ' . Scan::RECORRENCIA_LABELS[$recorrencia] . ' - próxima execução: ' . $this->agendamento . '.'
                : 'Varredura agendada com sucesso para ' . $this->agendamento . '.';
            session()->flash('success', $msg);
            return $this->redirect(route('scans.index'), navigate: true);
        }

        session()->flash(
            'success',
            $recorrencia
                ? 'Varredura recorrente criada. Iniciando agora e repetindo ' . (Scan::RECORRENCIA_LABELS[$recorrencia] ?? $recorrencia) . '.'
                : 'Varredura criada. Iniciando a análise agora.'
        );

        return $this->redirect(
            route('scans.show', ['scan' => $scan->id, 'autostart' => 1]),
            navigate: true
        );
    }

    public function refreshProfileAvailability(): void
    {
        $this->profileAvailability = $this->profiles->availability();
    }

    public function selectedProfileAvailable(): bool
    {
        return (bool) ($this->profileAvailability[$this->tipo_scan]['available'] ?? true);
    }

    public function selectedProfileMessage(): string
    {
        return (string) (
            $this->profileAvailability[$this->tipo_scan]['message']
            ?? $this->profileAvailability[$this->tipo_scan]['reason']
            ?? 'Serviços internos indisponíveis agora.'
        );
    }

    public function actionLabel(): string
    {
        if ($this->editing) {
            return 'Salvar alterações';
        }

        return $this->agendamento ? 'Agendar varredura' : 'Iniciar varredura';
    }

    public function render()
    {
        return view('livewire.scan-form', [
            'targets' => $this->targets->activeTargets(),
            'actionLabel' => $this->actionLabel(),
        ])->layout('layouts.app');
    }
}
