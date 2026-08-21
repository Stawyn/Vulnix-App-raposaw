<?php

namespace App\Services\Backend;

use Illuminate\Support\Facades\Http;

/**
 * Probe HTTP simples.
 *
 * Explicacao leiga: tenta acessar uma URL rapidamente para descobrir se ela
 * responde, qual status HTTP voltou, quais headers principais existem e qual
 * titulo a pagina tem. Isso ajuda a enriquecer assets descobertos.
 */
class HttpProbeClient
{
    public function probe(string $url): array
    {
        $start = microtime(true);

        $response = Http::withHeaders([
            'User-Agent' => 'Vulnix Security Scanner Prober/1.0',
        ])->timeout(3)->get($url);

        $body = $response->body();
        $title = '';
        if (preg_match('/<title>(.*?)<\/title>/is', $body, $matches)) {
            $title = trim(strip_tags($matches[1]));
        }

        $headers = $response->headers();

        return [
            'status' => $response->status(),
            'headers' => $headers,
            'title' => $title ?: 'Sem Titulo',
            'server' => $headers['Server'][0] ?? $headers['server'][0] ?? 'Desconhecido',
            'elapsed_ms' => round((microtime(true) - $start) * 1000),
        ];
    }
}
