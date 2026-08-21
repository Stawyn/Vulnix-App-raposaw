@props([
    'wireProperty',
    'options' => [],
    'ariaLabel' => '',
    'tag' => null,
    'size' => 'filter',
    'allLabel' => 'Todos',
])

@php
    $pickerClass = 'vx-picker vx-picker--multi ' . ($size === 'filter' ? 'vx-picker--filter' : 'vx-picker--field');
    if ($tag) {
        $pickerClass .= ' vx-picker--tagged';
    }
@endphp

<div {{ $attributes->merge(['class' => $pickerClass]) }}
     x-data="{
         open: false,
         selected: @entangle($wireProperty).live,
         options: @js(array_values($options)),
         allLabel: @js($allLabel),
         toggle(value) {
             const v = String(value);
             const selected = this.selected ?? [];
             this.selected = this.isChecked(value)
                 ? selected.filter((s) => String(s) !== v)
                 : [...selected, value];
         },
         isChecked(value) {
             return (this.selected ?? []).some((s) => String(s) === String(value));
         },
         clearAll() {
             this.selected = [];
             this.open = false;
         },
         summary() {
             const sel = this.selected ?? [];
             if (sel.length === 0) return this.allLabel;
             if (sel.length === 1) {
                 const found = this.options.find((o) => String(o.value) === String(sel[0]));
                 return found ? found.label : '1 selecionado';
             }
             return sel.length + ' selecionados';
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
                :class="{ 'has-selection': (selected ?? []).length > 0 }">
            <span class="vx-picker__value" x-text="summary()">{{ $allLabel }}</span>
            <i class="bi bi-chevron-down vx-picker__chevron" :class="{ 'is-open': open }" aria-hidden="true"></i>
        </button>
        <ul class="vx-picker__menu vx-picker__menu--multi"
            role="listbox"
            aria-multiselectable="true"
            aria-label="{{ $ariaLabel }}"
            x-show="open"
            x-cloak>
            <li role="presentation">
                <button type="button"
                        class="vx-picker__option vx-picker__option--all"
                        role="option"
                        :aria-selected="(selected ?? []).length === 0"
                        :class="{ 'is-selected': (selected ?? []).length === 0 }"
                        @click="clearAll()">
                    <span class="vx-picker__check" aria-hidden="true"></span>
                    <span>{{ $allLabel }}</span>
                </button>
            </li>
            <template x-for="opt in options" :key="opt.value">
                <li role="presentation">
                    <button type="button"
                            class="vx-picker__option"
                            role="option"
                            :aria-selected="isChecked(opt.value)"
                            :class="{ 'is-selected': isChecked(opt.value) }"
                            @click="toggle(opt.value)">
                        <span class="vx-picker__check" aria-hidden="true"></span>
                        <span x-text="opt.label"></span>
                    </button>
                </li>
            </template>
        </ul>
    </div>
</div>
