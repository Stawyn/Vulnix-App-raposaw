@props([
    'viewUrl' => null,
    'downloadUrl' => null,
    'jsonUrl' => null,
    'sarifUrl' => null,
    'layout' => 'compact',
    'viewLabel' => 'Ver relatório',
    'downloadLabel' => 'Baixar',
    'viewExternal' => true,
    'size' => 'sm',
])

@php
    $isHero = $layout === 'hero';
    $isText = $layout === 'text';
    $btnSize = ($isText || $isHero) ? '' : ($size === 'sm' ? 'ax-btn-sm' : '');
    $wrapperClass = match ($layout) {
        'hero' => 'vx-report-actions vx-report-actions--hero',
        'text' => 'vx-report-actions vx-report-actions--text',
        default => 'vx-report-actions',
    };
@endphp

<div {{ $attributes->class([$wrapperClass]) }} role="group" aria-label="Ações do relatório">
    @if($viewUrl)
        @if($isHero)
            <a href="{{ $viewUrl }}"
               class="ax-btn ax-btn-purple"
               @if($viewExternal) target="_blank" rel="noopener" @endif
               aria-label="{{ $viewLabel }}">
                <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                {{ $viewLabel }}
            </a>
        @elseif($isText)
            <a href="{{ $viewUrl }}"
               class="ax-btn ax-btn-purple-outline"
               @if($viewExternal) target="_blank" rel="noopener" @endif
               aria-label="{{ $viewLabel }}">
                <i class="bi bi-eye" aria-hidden="true"></i>
                {{ $viewLabel }}
            </a>
        @else
            <a href="{{ $viewUrl }}"
               class="ax-btn {{ $btnSize }} ax-btn-purple-outline"
               @if($viewExternal) target="_blank" rel="noopener" @endif
               title="{{ $viewLabel }}"
               aria-label="{{ $viewLabel }}">
                <i class="bi bi-eye" aria-hidden="true"></i>
            </a>
        @endif
    @endif

    @if($downloadUrl)
        @if($isHero)
            <a href="{{ $downloadUrl }}"
               class="ax-btn ax-btn-purple-outline vx-report-actions__icon-btn"
               title="{{ $downloadLabel }}"
               aria-label="{{ $downloadLabel }}">
                <i class="bi bi-download" aria-hidden="true"></i>
            </a>
        @elseif($isText)
            <a href="{{ $downloadUrl }}"
               class="ax-btn ax-btn-purple-outline"
               aria-label="{{ $downloadLabel }}">
                <i class="bi bi-download" aria-hidden="true"></i>
                {{ $downloadLabel }}
            </a>
        @else
            <a href="{{ $downloadUrl }}"
               class="ax-btn {{ $btnSize }} ax-btn-purple-outline"
               title="{{ $downloadLabel }}"
               aria-label="{{ $downloadLabel }}">
                <i class="bi bi-download" aria-hidden="true"></i>
            </a>
        @endif
    @endif

    @if($jsonUrl)
        <a href="{{ $jsonUrl }}"
           class="ax-btn {{ $btnSize }} ax-btn-scan-outline"
           title="Baixar JSON"
           aria-label="Baixar JSON">
            <i class="bi bi-braces" aria-hidden="true"></i>
        </a>
    @endif

    @if($sarifUrl)
        <a href="{{ $sarifUrl }}"
           class="ax-btn {{ $btnSize }} ax-btn-purple-outline"
           title="Baixar SARIF"
           aria-label="Baixar SARIF">
            <i class="bi bi-file-earmark-code" aria-hidden="true"></i>
        </a>
    @endif
</div>
