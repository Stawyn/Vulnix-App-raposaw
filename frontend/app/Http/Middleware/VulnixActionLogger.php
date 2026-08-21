<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Registra acoes de navegacao e Livewire para diagnostico.
 *
 * Explicacao leiga: cada clique importante passa por uma requisicao HTTP.
 * Este middleware grava um rastro curto e seguro no arquivo de log, sem salvar
 * senhas, tokens ou payloads grandes.
 */
class VulnixActionLogger
{
    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = microtime(true);
        $requestId = (string) Str::uuid();
        $context = $this->baseContext($request, $requestId);

        try {
            $response = $next($request);
            $context['status'] = $response->getStatusCode();
            $context['duration_ms'] = $this->durationMs($startedAt);

            if ($this->shouldLog($request, $response->getStatusCode())) {
                Log::channel('vulnix_actions')->info('http.request', [
                    ...$context,
                    ...$this->livewireContext($request),
                ]);
            }

            return $response;
        } catch (Throwable $exception) {
            $context['duration_ms'] = $this->durationMs($startedAt);
            $context['exception'] = get_class($exception);
            $context['error'] = $exception->getMessage();

            Log::channel('vulnix_actions')->error('http.exception', [
                ...$context,
                ...$this->livewireContext($request),
            ]);

            throw $exception;
        }
    }

    private function baseContext(Request $request, string $requestId): array
    {
        return [
            'request_id' => $requestId,
            'method' => $request->method(),
            'path' => $request->path(),
            'route' => $request->route()?->getName(),
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 180, ''),
            'query_keys' => array_keys($request->query()),
            'input_keys' => $request->isMethod('GET')
                ? []
                : array_values(array_diff(array_keys($request->all()), [
                    '_token',
                    'password',
                    'password_confirmation',
                    'token',
                    'components',
                ])),
        ];
    }

    private function livewireContext(Request $request): array
    {
        if (!$request->is('livewire/update')) {
            return [];
        }

        $components = [];
        foreach ((array) $request->input('components', []) as $component) {
            $componentName = null;
            $snapshot = $component['snapshot'] ?? null;

            if (is_string($snapshot)) {
                $decoded = json_decode($snapshot, true);
                $componentName = $decoded['memo']['name'] ?? null;
            }

            $components[] = [
                'component' => $componentName,
                'calls' => collect($component['calls'] ?? [])
                    ->pluck('method')
                    ->filter()
                    ->values()
                    ->all(),
                'updated_fields' => array_keys((array) ($component['updates'] ?? [])),
            ];
        }

        return ['livewire' => $components];
    }

    private function shouldLog(Request $request, int $status): bool
    {
        if ($status >= 400) {
            return true;
        }

        if (!config('logging.vulnix_actions_enabled', true)) {
            return false;
        }

        return !$request->is('build/*')
            && !$request->is('vendor/*')
            && !$request->is('_ignition/*')
            && !$request->is('favicon.ico')
            && !$request->is('livewire/livewire.js');
    }

    private function durationMs(float $startedAt): int
    {
        return (int) round((microtime(true) - $startedAt) * 1000);
    }
}
