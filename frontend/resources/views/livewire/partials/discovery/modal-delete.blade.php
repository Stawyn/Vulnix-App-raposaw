    {{-- DELETE MODAL --}}
    @if($showDeleteModal)
    <div class="disc-modal-overlay" wire:click.self="cancelDelete">
        <div class="disc-modal" role="dialog" aria-modal="true" aria-labelledby="delete-discovery-title" tabindex="-1" wire:click.stop>
            <div class="disc-modal-header">
                <h3 id="delete-discovery-title"><i class="bi bi-trash3" style="color:var(--sev-critical-text)"></i> Excluir Descoberta</h3>
                <button wire:click="cancelDelete" class="disc-modal-close" aria-label="Fechar exclusão de descoberta" data-modal-close data-modal-initial-focus><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="disc-modal-body">
                <p style="color:var(--vx-text);font-size:14px;margin:0">Excluir todos os ativos descobertos para <strong style="color:var(--vx-text)">{{ $deleteDomainName }}</strong>?</p>
                <p style="color:var(--vx-text-dim);font-size:12px;margin-top:8px">Isso removerá todos os resultados de varredura de portas. Alvos promovidos não serão afetados.</p>
            </div>
            <div class="disc-modal-footer">
                <button wire:click="cancelDelete" class="disc-modal-cancel-btn">Cancelar</button>
                <button wire:click="confirmDelete" class="disc-delete-confirm-btn" wire:loading.attr="disabled" wire:target="confirmDelete">
                    <span wire:loading.remove wire:target="confirmDelete"><i class="bi bi-trash3"></i> Excluir</span>
                    <span wire:loading wire:target="confirmDelete"><span class="disc-spinner"></span> Excluindo...</span>
                </button>
            </div>
        </div>
    </div>
    @endif
