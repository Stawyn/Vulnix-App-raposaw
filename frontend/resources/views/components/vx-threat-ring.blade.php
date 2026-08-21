@props([
    'tone' => 'is-empty',
    'percent' => 25,
    'label' => '',
    'icon' => 'bi-shield-check',
    'ariaLabel' => '',
    'size' => 'md',
    'variant' => 'threat',
])

@php
    $gaugeR = $size === 'sm' ? 14 : 50;
    $viewBox = $size === 'sm' ? 36 : 120;
    $center = $viewBox / 2;
    $strokeWidth = $size === 'sm' ? 3.5 : 8;
    $gaugeCirc = round(2 * M_PI * $gaugeR, 2);
    $pct = max(0, min(100, (int) $percent));

    if ($variant === 'progress') {
        $gaugeDash = round($pct / 100 * $gaugeCirc, 2);
        $arcRotate = -90;
    } else {
        $gaugeDash = round(($pct / 100) * $gaugeCirc, 2);
        $arcRotate = 35;
    }

    $gaugeColor = match ($tone) {
        'is-progress' => '#14b8a6',
        'is-critical' => 'var(--sev-critical)',
        'is-high' => 'var(--sev-high)',
        'is-medium' => 'var(--sev-medium)',
        'is-low' => 'var(--sev-low)',
        'is-info' => 'var(--sev-info)',
        default => 'var(--sev-low)',
    };
    $ringLabel = $ariaLabel !== '' ? $ariaLabel : ($label !== '' ? "Nível de ameaça: {$label}" : 'Nível de ameaça');
@endphp

<div {{ $attributes->class([
    'vx-threat-ring',
    'vx-threat-ring--' . $size,
    'vx-threat-ring--' . $variant,
    $tone,
]) }}
     aria-label="{{ $ringLabel }}"
     @if($size === 'md') role="img" @endif>
    <svg class="vx-threat-ring__svg"
         viewBox="0 0 {{ $viewBox }} {{ $viewBox }}"
         fill="none"
         xmlns="http://www.w3.org/2000/svg"
         aria-hidden="true">
        <circle
            cx="{{ $center }}" cy="{{ $center }}" r="{{ $gaugeR }}"
            class="vx-threat-ring__halo"
            stroke-width="1"
        />
        <circle
            cx="{{ $center }}" cy="{{ $center }}" r="{{ $gaugeR }}"
            class="vx-threat-ring__track"
            stroke-width="{{ $strokeWidth }}"
            fill="none"
            stroke-linecap="round"
        />
        <circle
            class="vx-threat-ring__arc"
            cx="{{ $center }}" cy="{{ $center }}" r="{{ $gaugeR }}"
            stroke="{{ $gaugeColor }}"
            stroke-width="{{ $strokeWidth }}"
            fill="none"
            stroke-linecap="round"
            stroke-dasharray="{{ $gaugeDash }} {{ $gaugeCirc }}"
            stroke-dashoffset="0"
            transform="rotate({{ $arcRotate }} {{ $center }} {{ $center }})"
            style="--gauge-full: {{ $gaugeCirc }}; --gauge-fill: {{ $gaugeDash }};"
        />
    </svg>
    <div class="vx-threat-ring__inner">
        @if($size === 'md')
            <i class="bi {{ $icon }} vx-threat-ring__icon" aria-hidden="true"></i>
            <span class="vx-threat-ring__label">{{ $label }}</span>
        @else
            <span class="vx-threat-ring__pct">{{ $pct }}%</span>
        @endif
    </div>
</div>
