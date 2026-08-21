    {{-- SUBDOMAIN SELECTION MODAL --}}
    @if($showSubdomainModal)
    <div class="disc-modal-overlay" wire:click.self="cancelSubdomainDiscovery">
        <div class="disc-modal disc-modal-lg" role="dialog" aria-modal="true" aria-labelledby="subdomain-modal-title" tabindex="-1" wire:click.stop>
            <div class="disc-modal-header">
                <h3 id="subdomain-modal-title"><i class="bi bi-diagram-3" style="color:var(--vx-primary)"></i> Subdomínios encontrados</h3>
                <button wire:click="cancelSubdomainDiscovery" class="disc-modal-close" aria-label="Fechar seleção de subdomínios" data-modal-close data-modal-initial-focus><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="disc-modal-body">
                @if($subdomainLoading)
                <div style="text-align:center;padding:40px 20px">
                    <div class="disc-spinner" style="width:32px;height:32px;border-width:3px;margin:0 auto 16px"></div>
                    <p style="color:var(--vx-text-dim);font-size:13px;margin:0">Enumerando subdomínios para <strong style="color:var(--vx-text)">{{ $subdomainDomain }}</strong>...</p>
                    <p style="color:var(--vx-text-muted);font-size:11px;margin-top:6px">Isso pode levar até 2 minutos</p>
                    <button type="button" wire:click="cancelSubdomainDiscovery" class="disc-modal-cancel-btn" style="margin-top: 16px; padding: 6px 16px; font-size: 12px; display: inline-flex; align-items: center; gap: 6px; cursor: pointer;">
                        <i class="bi bi-x-octagon-fill"></i> Cancelar Busca
                    </button>
                </div>
                @else
                @php
                    $subdomainQuery = strtolower(trim((string) $subdomainFilter));
                    $filteredSubdomains = collect($subdomainResults)
                        ->filter(fn ($sub) => $subdomainQuery === '' || str_contains(strtolower((string) $sub), $subdomainQuery))
                        ->values();
                    $visibleSubdomains = $filteredSubdomains->take($subdomainVisibleLimit);
                    $hiddenSubdomains = max($filteredSubdomains->count() - $visibleSubdomains->count(), 0);
                @endphp
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
                    <span style="color:var(--vx-text);font-size:13px">
                        <strong>{{ count($subdomainResults) }}</strong> subdomínios encontrados para <strong style="color:var(--vx-text)">{{ $subdomainDomain }}</strong>
                    </span>
                    <div style="display:flex;gap:6px">
                        <button wire:click="selectAllSubdomains" class="disc-modal-cancel-btn" style="font-size:11px;padding:4px 10px">Selecionar Todos</button>
                        <button wire:click="deselectAllSubdomains" class="disc-modal-cancel-btn" style="font-size:11px;padding:4px 10px">Desmarcar Todos</button>
                    </div>
                </div>
                <div style="color:var(--vx-text-muted);font-size:11px;margin-bottom:8px">
                    <i class="bi bi-info-circle"></i> Max. 50 alvos por varredura. Selecionados: <strong style="color:var(--vx-primary)">{{ count($subdomainSelected) }}</strong>
                    @if(count($existingSubdomainsList ?? []) > 0)
                        · <span style="color:var(--sev-medium-text)">{{ count($existingSubdomainsList) }} já varridos</span>
                    @endif
                </div>
                <label class="disc-filter-input disc-subdomain-filter">
                    <i class="bi bi-search"></i>
                    <input type="search"
                           wire:model.live.debounce.250ms="subdomainFilter"
                           placeholder="Filtrar subdomínios encontrados"
                           aria-label="Filtrar subdomínios encontrados">
                    <span>{{ $filteredSubdomains->count() }} resultado(s)</span>
                </label>
                <div class="disc-subdomain-list">
                    {{-- Main domain --}}
                    <label class="disc-sub-item disc-sub-main">
                        <input type="checkbox" value="{{ $subdomainDomain }}" wire:model="subdomainSelected">
                        <span>{{ $subdomainDomain }}</span>
                        <span class="disc-badge disc-badge-web" style="font-size:9px">MAIN</span>
                        @if(in_array($subdomainDomain, $existingSubdomainsList ?? []))
                            <span class="disc-badge disc-badge-tcp" style="font-size:8px">SCANNED</span>
                        @endif
                    </label>
                    {{-- Subdomains --}}
                    @foreach($visibleSubdomains as $sub)
                    <label class="disc-sub-item" wire:key="sub-{{ $loop->index }}">
                        <input type="checkbox" value="{{ $sub }}" wire:model="subdomainSelected">
                        <span>{{ $sub }}</span>
                        @if(in_array($sub, $existingSubdomainsList ?? []))
                            <span class="disc-badge disc-badge-tcp" style="font-size:8px">SCANNED</span>
                        @endif
                    </label>
                    @endforeach
                    @if($filteredSubdomains->isEmpty())
                    <div style="text-align:center;padding:30px;color:var(--vx-text-dim)">
                        <i class="bi bi-search" style="font-size:24px;display:block;margin-bottom:8px;opacity:.3"></i>
                        Nenhum subdominio encontrado para o filtro atual.
                    </div>
                    @endif
                </div>
                @if($hiddenSubdomains > 0)
                <div class="disc-ports-expand-bar">
                    <button wire:click="loadMoreSubdomains" class="disc-ports-expand-btn">
                        <i class="bi bi-chevron-double-down"></i> Mostrar mais {{ min(200, $hiddenSubdomains) }} subdomínio(s)
                    </button>
                </div>
                @endif
                @endif
            </div>
            <div class="disc-modal-footer">
                <button wire:click="cancelSubdomainDiscovery" class="disc-modal-cancel-btn">Cancelar</button>
                @if(!$subdomainLoading)
                <button wire:click="scanSelectedSubdomains" class="disc-confirm-btn" wire:loading.attr="disabled" wire:target="scanSelectedSubdomains">
                    <span wire:loading.remove wire:target="scanSelectedSubdomains"><i class="bi bi-radar"></i> Varrer {{ count($subdomainSelected) }} alvo(s)</span>
                    <span wire:loading wire:target="scanSelectedSubdomains"><span class="disc-spinner"></span> Iniciando...</span>
                </button>
                @endif
            </div>
        </div>
    </div>
    @endif
