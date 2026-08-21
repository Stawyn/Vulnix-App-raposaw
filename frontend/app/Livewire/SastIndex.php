<?php

namespace App\Livewire;

use App\Models\SastScan;
use App\Services\Sast\SastScanRunner;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithPagination;

class SastIndex extends Component
{
    use WithPagination;

    public string $projectPath = '';
    public string $projectName = '';
    public string $profile = 'audit';
    public bool $useLlm = false;
    public bool $skipSecretScan = false;
    public string $failOn = 'none';
    public ?int $maxLlmBundles = null;
    public string $search = '';

    private SastScanRunner $runner;

    public function boot(SastScanRunner $runner): void
    {
        $this->runner = $runner;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function refreshEngineStatus(): void
    {
        Cache::forget('vulnix:sast:engine-status');
        $this->dispatch('toast', message: 'Status do motor SAST atualizado.', type: 'info');
    }

    public function createAndRun()
    {
        $this->validate([
            'projectPath' => ['required', 'string', 'max:1000'],
            'projectName' => ['nullable', 'string', 'max:255'],
            'profile' => ['required', 'in:ci,audit,research'],
            'failOn' => ['required', 'in:none,critical,high,medium,low'],
            'maxLlmBundles' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        $path = trim($this->projectPath);
        if (!is_dir($path)) {
            $this->addError('projectPath', 'Informe uma pasta de projeto válida.');
            return null;
        }

        $scan = SastScan::create([
            'project_name' => $this->projectName !== ''
                ? trim($this->projectName)
                : $this->nameFromPath($path),
            'target_path' => $path,
            'profile' => $this->profile,
            'status' => 'aguardando',
            'options' => [
                'use_llm' => $this->useLlm,
                'skip_gitleaks' => $this->skipSecretScan,
                'fail_on' => $this->failOn,
                'max_llm_bundles' => $this->maxLlmBundles,
            ],
        ]);

        return $this->runScan($scan->id);
    }

    public function runScan(int $id)
    {
        $scan = SastScan::findOrFail($id);
        $result = $this->runner->run($scan);

        session()->flash($result['ok'] ? 'success' : 'warning', $result['message']);
        $this->dispatch('toast', message: $result['message'], type: $result['ok'] ? 'success' : 'warning');

        if ($result['ok']) {
            return $this->redirect(route('sast.report', $scan->fresh()), navigate: true);
        }

        return null;
    }

    public function render()
    {
        $query = SastScan::query()->recent();

        if ($this->search !== '') {
            $term = '%' . $this->search . '%';
            $query->where(function ($query) use ($term) {
                $query
                    ->where('project_name', 'like', $term)
                    ->orWhere('target_path', 'like', $term)
                    ->orWhere('profile', 'like', $term)
                    ->orWhere('status', 'like', $term);
            });
        }

        return view('livewire.sast-index', [
            'scans' => $query->paginate(10),
            'engineStatus' => $this->runner->engineStatus(),
            'profiles' => SastScan::PROFILE_LABELS,
            'profileDetails' => SastScan::PROFILE_DETAILS,
            'failOnOptions' => SastScan::FAIL_ON_LABELS,
            'failOnDescriptions' => SastScan::FAIL_ON_DESCRIPTIONS,
        ])->layout('layouts.app');
    }

    private function nameFromPath(string $path): string
    {
        $normalized = str_replace('\\', '/', rtrim($path, "\\/"));

        return Str::headline(basename($normalized) ?: 'Projeto SAST');
    }
}
