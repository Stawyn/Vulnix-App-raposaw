<?php

namespace App\Livewire;

use App\Services\EmailBreach\EmailBreachService;
use Livewire\Component;

class EmailBreachIndex extends Component
{
    public string $email = '';

    public bool $loading = false;

    public string $error = '';

    /** @var array<string, mixed>|null */
    public ?array $result = null;

    public string $breachSearch = '';
    public string $yearFrom = '';
    public string $yearTo = '';

    public string $sortBy = 'date';
    public string $sortDir = 'desc';

    public const SORT_OPTIONS = [
        ['value' => 'date', 'label' => 'Ano'],
        ['value' => 'name', 'label' => 'Incidente'],
        ['value' => 'records', 'label' => 'Registros'],
    ];

    private EmailBreachService $breachService;

    public function boot(EmailBreachService $breachService): void
    {
        $this->breachService = $breachService;
    }

    public function checkEmail(): void
    {
        $this->resetErrorBag();
        $this->error = '';
        $this->result = null;
        $this->reset(['breachSearch', 'yearFrom', 'yearTo']);

        $this->validate([
            'email' => ['required', $this->emailValidationRule(), 'max:320'],
        ], [
            'email.required' => 'Informe o e-mail que deseja verificar.',
            'email.email' => 'Informe um endereço de e-mail válido.',
        ]);

        $this->loading = true;

        try {
            $response = $this->breachService->check($this->email);
            if (! $response['ok']) {
                $this->error = (string) ($response['message'] ?? 'Falha na consulta.');
                return;
            }

            $this->result = is_array($response['data']) ? $response['data'] : null;
        } finally {
            $this->loading = false;
        }
    }

    public function cycleSort(): void
    {
        $values = array_column(self::SORT_OPTIONS, 'value');
        $current = array_search($this->sortBy, $values, true);
        $next = $current === false ? 0 : ($current + 1) % count($values);

        $this->sortBy = $values[$next];
        $this->sortDir = $this->sortBy === 'name' ? 'asc' : 'desc';
    }

    public function toggleSortDir(): void
    {
        $this->sortDir = $this->sortDir === 'asc' ? 'desc' : 'asc';
    }

    /** @param list<array<string, mixed>> $breaches */
    public function sortBreaches(array $breaches): array
    {
        $descending = $this->sortDir === 'desc';

        $keyFor = function (array $breach) {
            return match ($this->sortBy) {
                'name' => mb_strtolower((string) ($breach['name'] ?? '')),
                'records' => (int) ($breach['records'] ?? 0),
                default => preg_match('/\d{4}/', (string) ($breach['date'] ?? ''), $m) ? (int) $m[0] : 0,
            };
        };

        usort($breaches, function (array $a, array $b) use ($keyFor, $descending) {
            $result = $keyFor($a) <=> $keyFor($b);

            return $descending ? -$result : $result;
        });

        return $breaches;
    }

    private function emailValidationRule(): string
    {
        return app()->environment('local') ? 'email:rfc' : 'email:rfc,dns';
    }

    public function clearResult(): void
    {
        $this->result = null;
        $this->error = '';
        $this->reset(['breachSearch', 'yearFrom', 'yearTo']);
    }

    public function render()
    {
        return view('livewire.email-breach-index');
    }
}
