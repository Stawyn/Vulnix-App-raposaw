@props(['status', 'error' => null])

@php
    $cls = match($status) {
        'concluido'    => 'completed',
        'em_progresso' => 'running',
        'falhou'       => 'failed',
        'aguardando'   => 'pending',
        'cancelado'    => 'cancelled',
        default        => 'pending',
    };
    $label = match($status) {
        'concluido'    => 'Concluída',
        'em_progresso' => 'Analisando',
        'falhou'       => 'Falhou',
        'aguardando'   => 'Aguardando',
        'cancelado'    => 'Cancelada',
        default        => ucfirst($status),
    };
@endphp

<div class="ax-status ax-status-{{ $cls }}" 
     @if($status === 'falhou' && $error) title="{{ $error }}" style="cursor:help" @endif
     {{ $attributes }}>
    @if($status === 'em_progresso')
        <span class="vx-pulse-dot" style="display: inline-block; width: 6px; height: 6px; border-radius: 50%; background: currentColor; margin-right: 6px;"></span>
    @endif
    {{ $label }}
</div>
