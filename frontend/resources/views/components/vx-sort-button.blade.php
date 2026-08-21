@props([
    'sort',
    'dir' => 'desc',
    'options' => [],
    'cycleAction' => 'cycleSort',
    'toggleAction' => 'toggleSortDir',
    'ariaLabel' => 'Ordenação da lista',
])

@php
    $labels = collect($options)->pluck('label', 'value');
    $currentLabel = $labels[$sort] ?? ($options[0]['label'] ?? 'Ordenar');
    $isAsc = strtolower($dir) === 'asc';
    $values = array_column($options, 'value');
    $currentIndex = array_search($sort, $values, true);
    $nextIndex = $currentIndex === false ? 0 : ($currentIndex + 1) % max(count($values), 1);
    $nextLabel = $labels[$values[$nextIndex] ?? null] ?? $currentLabel;
@endphp

<div {{ $attributes->merge(['class' => 'vx-sort']) }} role="group" aria-label="{{ $ariaLabel }}">
    <button type="button"
            class="vx-sort__criterion"
            wire:click="{{ $cycleAction }}"
            wire:loading.attr="disabled"
            title="Ordenar por — clique para alternar o critério"
            aria-label="Ordenando por {{ $currentLabel }}. Alternar para {{ $nextLabel }}">
        <i class="bi bi-arrow-down-up vx-sort__icon" aria-hidden="true"></i>
        <span class="vx-sort__tag" aria-hidden="true">Ordem</span>
        <span class="vx-sort__value">{{ $currentLabel }}</span>
    </button>
    <button type="button"
            class="vx-sort__dir"
            wire:click="{{ $toggleAction }}"
            wire:loading.attr="disabled"
            title="{{ $isAsc ? 'Crescente' : 'Decrescente' }} — clique para inverter"
            aria-label="Ordem {{ $isAsc ? 'crescente' : 'decrescente' }}. Clique para inverter.">
        <i class="bi {{ $isAsc ? 'bi-sort-down-alt' : 'bi-sort-down' }}" aria-hidden="true"></i>
    </button>
</div>
