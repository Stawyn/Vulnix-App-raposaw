@php
    $drawerStyle = $drawerStyle ?? 'owasp';
    $bodyClass = $drawerStyle === 'vx' ? 'vx-drawer-body vx-vuln-drawer-body' : 'owasp-vuln-drawer-body';
@endphp

<div class="vx-drawer-tabs-shell" wire:key="vuln-drawer-{{ $selectedVuln->id }}" x-data="{ tab: 'vuln' }">
    <div class="vx-drawer-tabs" role="tablist" aria-label="Detalhes da vulnerabilidade">
        <button
            type="button"
            role="tab"
            class="vx-drawer-tab"
            :class="{ 'is-active': tab === 'vuln' }"
            :aria-selected="tab === 'vuln'"
            @click="tab = 'vuln'"
        >Vulnerabilidade</button>
        <button
            type="button"
            role="tab"
            class="vx-drawer-tab"
            :class="{ 'is-active': tab === 'http' }"
            :aria-selected="tab === 'http'"
            @click="tab = 'http'"
        >Requisição e resposta</button>
    </div>

    <div class="{{ $bodyClass }} vx-vuln-drawer-tab-panel" x-show="tab === 'vuln'" role="tabpanel">
        @include('livewire.partials.vuln-drawer-narrative-sections', [
            'selectedVuln' => $selectedVuln,
            'scan' => $scan,
            'drawerStyle' => $drawerStyle,
            'drawerDetectedLabel' => $drawerDetectedLabel ?? null,
        ])
    </div>

    <div class="{{ $bodyClass }} vx-vuln-drawer-tab-panel vx-vuln-http-panel" x-show="tab === 'http'" x-cloak role="tabpanel">
        @include('livewire.partials.vuln-drawer-http-tab', [
            'selectedVuln' => $selectedVuln,
            'drawerStyle' => $drawerStyle,
        ])
    </div>
</div>
