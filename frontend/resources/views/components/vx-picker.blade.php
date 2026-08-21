@props([
    'wireProperty',
    'value',
    'options' => [],
    'ariaLabel' => '',
    'tag' => null,
    'size' => 'field',
    'disabled' => false,
    'describedby' => null,
    'defer' => false,
])

@php
    $labels = collect($options)->pluck('label', 'value');
    $displayLabel = $labels[$value] ?? ($options[0]['label'] ?? '');
    $pickerClass = 'vx-picker ' . ($size === 'filter' ? 'vx-picker--filter' : 'vx-picker--field');
    if ($tag) {
        $pickerClass .= ' vx-picker--tagged';
    }
@endphp

<div {{ $attributes->merge(['class' => $pickerClass]) }}
     x-data="{
         open: false,
         @if($defer)
         selected: @entangle($wireProperty),
         @else
         selected: @entangle($wireProperty).live,
         @endif
         defaultValue: @js($value),
         options: @js($options),
         effectiveValue() {
             const v = this.selected;
             return (v == null || v === '') ? this.defaultValue : v;
         },
         labelFor(value) {
             const v = (value == null || value === '') ? this.defaultValue : value;
             return this.options.find((o) => o.value === v)?.label ?? this.options[0]?.label ?? '';
         },
         choose(value) {
             this.selected = value;
             this.open = false;
         },
     }"
     @click.outside="open = false"
     @keydown.escape.window="open = false">
    @if($tag)
        <span class="vx-picker__tag" aria-hidden="true">{{ $tag }}</span>
    @endif
    <div class="vx-picker__control">
        <button type="button"
                class="vx-picker__trigger"
                @click="open = !open"
                :aria-expanded="open"
                aria-haspopup="listbox"
                aria-label="{{ $ariaLabel }}"
                @if($describedby) aria-describedby="{{ $describedby }}" @endif
                @if($disabled) disabled @endif>
            <span class="vx-picker__value" x-text="labelFor(selected)">{{ $displayLabel }}</span>
            <i class="bi bi-chevron-down vx-picker__chevron" :class="{ 'is-open': open }" aria-hidden="true"></i>
        </button>
        <ul class="vx-picker__menu" role="listbox" aria-label="{{ $ariaLabel }}" x-show="open" x-cloak>
            <template x-for="opt in options" :key="opt.value">
                <li role="presentation">
                    <button type="button"
                            class="vx-picker__option"
                            :class="{ 'is-selected': effectiveValue() === opt.value }"
                            role="option"
                            :aria-selected="effectiveValue() === opt.value"
                            @click="choose(opt.value)"
                            x-text="opt.label"></button>
                </li>
            </template>
        </ul>
    </div>
    @if(isset($hint))
        {{ $hint }}
    @endif
</div>
