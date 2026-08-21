@if($selectedVuln->scan)
    <div class="vx-drawer-section">
        <div class="vx-drawer-section-label">Varredura de origem</div>
        <a wire:navigate href="{{ route('scans.show', $selectedVuln->scan_id) }}" class="vx-drawer-link">
            <i class="bi bi-radar" aria-hidden="true"></i>
            Scan #{{ $selectedVuln->scan_id }} — {{ $selectedVuln->scan->tipo_label }}
            <span class="vx-vuln-muted">detectado em {{ $drawerDetectedLabel }}</span>
        </a>
    </div>
@endif
