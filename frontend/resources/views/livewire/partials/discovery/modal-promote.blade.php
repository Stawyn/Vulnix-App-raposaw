    {{-- PROMOTE MODAL --}}
    @if($showPromoteModal)
    <div class="disc-modal-overlay" wire:click.self="cancelPromotion">
        <div class="disc-modal" role="dialog" aria-modal="true" aria-labelledby="promote-modal-title" tabindex="-1" wire:click.stop>
            <div class="disc-modal-header">
                <h3 id="promote-modal-title"><i class="bi bi-plus-circle" style="color:var(--vx-primary)"></i> Adicionar como Alvo</h3>
                <button wire:click="cancelPromotion" class="disc-modal-close" aria-label="Fechar adição de alvo" data-modal-close data-modal-initial-focus><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="disc-modal-body">
                @if($promoteHostInfo && !empty($promoteHostInfo->is_cdn) && $promoteHostInfo->is_cdn)
                <div class="disc-modal-cdn-warn">
                    <i class="bi bi-shield-exclamation"></i>
                    <span>Este alvo está atrás de <strong>{{ $promoteHostInfo->cdn_name }}</strong>. As varreduras atingirão o CDN, não o servidor de origem.</span>
                </div>
                @endif
                <label class="disc-modal-label">URL DO ALVO</label>
                <div class="disc-modal-url">{{ $promoteUrl }}</div>
                <label class="disc-modal-label" style="margin-top:16px">DESCRIÇÃO</label>
                <input type="text" wire:model="promoteDescription" placeholder="ex.: Servidor web principal, Gateway de API..." class="disc-modal-input">
            </div>
            <div class="disc-modal-footer">
                <button wire:click="cancelPromotion" class="disc-modal-cancel-btn">Cancelar</button>
                <button wire:click="confirmPromotion" class="disc-confirm-btn" wire:loading.attr="disabled" wire:target="confirmPromotion">
                    <span wire:loading.remove wire:target="confirmPromotion"><i class="bi bi-check2"></i> Confirmar</span>
                    <span wire:loading wire:target="confirmPromotion"><span class="disc-spinner"></span> Salvando...</span>
                </button>
            </div>
        </div>
    </div>
    @endif
