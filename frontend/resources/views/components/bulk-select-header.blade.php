@props([
    'label' => 'Selecionar todos os itens',
])

<input
    type="checkbox"
    {{ $attributes }}
    aria-label="{{ $label }}"
    @click.prevent="toggleAllOnPage()"
>
