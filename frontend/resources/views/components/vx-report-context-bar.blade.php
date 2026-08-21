@props([
    'scan' => null,
    'target' => null,
])

@php
    $targetModel = $target ?? $scan?->target;
@endphp

<div {{ $attributes->class(['vx-reports-context-bar']) }} aria-label="Contexto do relatório">
    @if($targetModel)
        <div class="vx-reports-context-bar__item">
            <i class="bi bi-globe2" aria-hidden="true"></i>
            <span><strong>Alvo:</strong> <span class="mono">{{ $targetModel->url }}</span></span>
        </div>
    @endif

    @if($targetModel && !$scan)
        <div class="vx-reports-context-bar__item">
            <i class="bi bi-bullseye" aria-hidden="true"></i>
            <span><strong>Tipo:</strong> {{ strtoupper($targetModel->tipo ?? 'web') }}</span>
        </div>
    @endif

    @if($scan)
        <div class="vx-reports-context-bar__item">
            <i class="bi bi-gear-fill" aria-hidden="true"></i>
            <span><strong>Perfil:</strong> {{ $scan->tipo_label }}</span>
        </div>
        <div class="vx-reports-context-bar__item">
            <i class="bi bi-calendar-check" aria-hidden="true"></i>
            <span><strong>Executado em:</strong> {{ ($scan->iniciado_em ?: $scan->created_at)?->format('d/m/Y H:i:s') ?? '—' }}</span>
        </div>
        <div class="vx-reports-context-bar__item">
            <i class="bi bi-hash" aria-hidden="true"></i>
            <span><strong>Varredura:</strong> <span class="mono">#{{ $scan->id }}</span></span>
        </div>
    @endif
</div>
