@props([
    'wireMethod',
    'wireArguments' => [],
    'value',
    'options' => [],
    'ariaLabel' => '',
    'tag' => null,
    'size' => 'field',
    'disabled' => false,
    'wireTarget' => null,
    'statusTone' => false,
])

@php
    $labels = collect($options)->pluck('label', 'value');
    $displayLabel = $labels[$value] ?? ($options[0]['label'] ?? '');
    $pickerClass = 'vx-picker ' . ($size === 'filter' ? 'vx-picker--filter' : 'vx-picker--field');
    if ($tag) {
        $pickerClass .= ' vx-picker--tagged';
    }
    if ($statusTone) {
        $pickerClass .= ' vx-vuln-status-picker vx-vuln-status-picker--' . ($value ?: 'aberto');
    }
    $target = $wireTarget ?? $wireMethod;
@endphp

<div {{ $attributes->merge(['class' => $pickerClass]) }}
     @if($statusTone) :class="'vx-vuln-status-picker vx-vuln-status-picker--' + effectiveValue()" @endif
     x-data="{
         open: false,
         selected: @js($value),
         defaultValue: @js($value),
         options: @js($options),
         wireMethod: @js($wireMethod),
         wireArguments: @js($wireArguments),
         effectiveValue() {
             const v = this.selected;
             return (v == null || v === '') ? this.defaultValue : v;
         },
         labelFor(value) {
             const v = (value == null || value === '') ? this.defaultValue : value;
             return this.options.find((o) => o.value === v)?.label ?? this.options[0]?.label ?? '';
         },
         choose(value) {
             if (this.selected === value) {
                 this.open = false;
                 return;
             }
             this.selected = value;
             this.open = false;
             $wire.call(this.wireMethod, ...this.wireArguments, value);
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
                @if($disabled) disabled @endif
                wire:loading.attr="disabled"
                wire:target="{{ $target }}">
            <span class="vx-picker__value @if($statusTone) vx-vuln-status-text vx-vuln-status-text--{{ $value ?: 'aberto' }} @endif"
                  @if($statusTone) :class="'vx-vuln-status-text vx-vuln-status-text--' + effectiveValue()" @endif
                  x-text="labelFor(selected)">{{ $displayLabel }}</span>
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
</div>
