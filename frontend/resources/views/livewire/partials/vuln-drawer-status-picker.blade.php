@php
    $vulnStatus = $selectedVuln->status ?? 'aberto';
    $statusOptions = collect(\App\Models\Vulnerabilidade::STATUS_LABELS)
        ->map(fn (string $label, string $key) => ['value' => $key, 'label' => $label])
        ->values()
        ->all();
@endphp

<x-vx-action-picker
    wire-method="updateVulnStatus"
    :wire-arguments="[$selectedVuln->id]"
    :value="$vulnStatus"
    :options="$statusOptions"
    aria-label="Alterar status da vulnerabilidade"
    tag="Status"
    status-tone
    class="vx-vuln-drawer-status-picker"
/>
