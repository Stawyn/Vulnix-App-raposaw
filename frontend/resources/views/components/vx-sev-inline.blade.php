@props([
    'severity' => 'info',
    'label' => null,
])

@php
    $sevKey = $severity ?: 'info';
    $displayLabel = $label ?? (\App\Models\Vulnerabilidade::SEVERIDADE_LABELS[$sevKey] ?? ucfirst($sevKey));
@endphp

<span {{ $attributes->class(['vx-sev-inline', 'sev-' . $sevKey]) }}>
    <span class="vx-sev-inline-dot" aria-hidden="true"></span>
    <span class="vx-sev-inline-label">{{ $displayLabel }}</span>
</span>
