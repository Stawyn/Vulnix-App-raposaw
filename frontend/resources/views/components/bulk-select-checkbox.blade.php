@props([
    'id',
    'label' => 'Selecionar item',
])

<input
    type="checkbox"
    data-vx-select-id="{{ (string) $id }}"
    {{ $attributes }}
    aria-label="{{ $label }}"
    @click.prevent="toggleRow('{{ (string) $id }}')"
>
