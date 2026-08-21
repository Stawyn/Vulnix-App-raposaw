{{-- Documentação leiga: documentacao-leiga/laravel/telas/target-form.md --}}
<div class="vx-crud vx-crud-form vx-crud-target-form">
@section('title', $editing ? 'Vulnix - Editar Alvo' : 'Vulnix - Novo Alvo')

@php
    $descriptionMax = \App\Livewire\TargetForm::DESCRIPTION_MAX;
@endphp

{{-- Toolbar --}}
<div class="ax-toolbar vx-crud-header">
    <div class="vx-crud-heading">
        <a wire:navigate href="{{ route('targets.index') }}" class="ax-toolbar-back" aria-label="Voltar aos alvos"><i class="bi bi-chevron-left"></i></a>
        <div>
            <h1 class="ax-toolbar-title">{{ $editing ? 'Editar Alvo' : 'Novo Alvo' }}</h1>
            <p>{{ $editing ? 'Atualize o endereço e a classificação do ativo.' : 'Cadastre um site, API ou host para iniciar análises.' }}</p>
        </div>
    </div>
    <div class="ax-toolbar-actions">
        <a wire:navigate href="{{ route('targets.index') }}" class="ax-btn">Cancelar</a>
        <button class="ax-btn ax-btn-purple" wire:click="save" wire:loading.attr="disabled" wire:target="save">
            <span wire:loading.remove wire:target="save"><i class="bi bi-check-lg"></i> Salvar Alvo</span>
            <span wire:loading wire:target="save"><span class="disc-spinner"></span> Salvando...</span>
        </button>
    </div>
</div>

{{-- Form Card --}}
<div class="ax-form-section">
    <div class="vx-crud-section-heading vx-crud-section-heading-compact">
        <div>
            <h2>Dados do alvo</h2>
            <p>{{ $editing ? 'Informações usadas para identificar e organizar o ativo.' : 'Informe o endereço do site, API ou host que será analisado.' }}</p>
        </div>
    </div>

    <div class="vx-target-form-body">
        @if ($errors->any())
            <div class="ax-alert ax-alert-danger" role="alert">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <div>Revise os campos destacados antes de salvar.</div>
            </div>
        @endif

        <div class="vx-target-form-ident">
            <div class="ax-form-group vx-crud-field-primary vx-target-form-url">
                <div class="vx-label-row">
                    <label for="target-url">Endereço do alvo</label>
                    <span class="vx-hint" tabindex="0" aria-label="O que é o endereço do alvo?" aria-describedby="hint-target-url">
                        ?<span class="vx-hint-bubble vx-hint-bubble-bottom" role="tooltip" id="hint-target-url">
                            Cole aqui o endereço completo do site ou sistema, começando com <strong>https://</strong> ou <strong>http://</strong>.<br><br>
                            Exemplos:<br>
                            • <code>https://meusite.com.br</code><br>
                            • <code>http://192.168.1.1</code><br>
                            • <code>https://api.meusite.com.br/v1</code>
                        </span>
                    </span>
                </div>
                <input type="text" class="ax-form-control @error('targets.0.url') is-invalid @enderror"
                       id="target-url"
                       wire:model="targets.0.url"
                       placeholder="https://meusite.com.br"
                       aria-describedby="target-url-hint target-url-error"
                       aria-invalid="{{ $errors->has('targets.0.url') ? 'true' : 'false' }}">
                <div id="target-url-hint" class="field-hint">
                    Use o endereço completo com <code>https://</code>.
                    Para limitar a varredura a uma seção específica, inclua o caminho:
                    <code>https://meusite.com.br/loja/</code>.
                </div>
                @error('targets.0.url')
                    <div id="target-url-error" class="field-error" role="alert">{{ $message }}</div>
                @enderror
            </div>

            <div class="ax-form-group vx-target-form-description" x-data="{ count: @entangle('targets.0.descricao') }">
                <div class="vx-label-row">
                    <label for="target-description">Descrição</label>
                    <span class="vx-hint" tabindex="0" aria-label="Para que serve a descrição?" aria-describedby="hint-target-description">
                        ?<span class="vx-hint-bubble vx-hint-bubble-bottom" role="tooltip" id="hint-target-description">
                            Campo opcional. Use para lembrar do que se trata o alvo — útil quando você tiver vários cadastrados.<br><br>
                            Ex: "portal de vendas", "ambiente de homologação", "API de pagamentos".
                        </span>
                    </span>
                </div>
                <input type="text" class="ax-form-control @error('targets.0.descricao') is-invalid @enderror"
                       id="target-description"
                       wire:model="targets.0.descricao"
                       maxlength="{{ $descriptionMax }}"
                       placeholder="Ex.: portal público, ambiente de homologação, API interna"
                       aria-describedby="target-description-hint target-description-error">
                <div id="target-description-hint" class="field-hint vx-field-hint-row">
                    <span>Nome interno para organizar seus alvos na lista.</span>
                    <span class="vx-field-counter" aria-live="polite" x-text="((count ?? '').length) + '/{{ $descriptionMax }}'"></span>
                </div>
                @error('targets.0.descricao')
                    <div id="target-description-error" class="field-error" role="alert">{{ $message }}</div>
                @enderror
            </div>
        </div>

        <div class="vx-crud-section-divider"></div>

        <div class="ax-form-group vx-target-form-type">
            <div class="vx-label-row">
                <label>Tipo de alvo</label>
                <span class="vx-hint" tabindex="0" aria-label="O que é o tipo de alvo?" aria-describedby="hint-target-type">
                    ?<span class="vx-hint-bubble vx-hint-bubble-bottom vx-hint-bubble-end" role="tooltip" id="hint-target-type">
                        Diz ao Vulnix como tratar o alvo para escolher as verificações certas.<br><br>
                        <strong>Web</strong> — sites comuns com páginas e formulários.<br>
                        <strong>API</strong> — serviços que retornam dados (JSON, REST).<br>
                        <strong>Rede</strong> — servidores, IPs ou dispositivos internos.
                    </span>
                </span>
            </div>
            <div class="vx-type-picker" role="radiogroup" aria-label="Tipo de alvo">
                <label class="vx-type-card">
                    <input type="radio" wire:model="targets.0.tipo" value="web">
                    <span class="vx-type-icon"><i class="bi bi-globe2"></i></span>
                    <span>
                        <strong>Web</strong>
                        <small>Sites, aplicações e páginas HTTP.</small>
                    </span>
                </label>
                <label class="vx-type-card">
                    <input type="radio" wire:model="targets.0.tipo" value="api">
                    <span class="vx-type-icon"><i class="bi bi-braces"></i></span>
                    <span>
                        <strong>API</strong>
                        <small>Endpoints REST, JSON e serviços HTTP.</small>
                    </span>
                </label>
                <label class="vx-type-card">
                    <input type="radio" wire:model="targets.0.tipo" value="network">
                    <span class="vx-type-icon"><i class="bi bi-hdd-network"></i></span>
                    <span>
                        <strong>Rede</strong>
                        <small>Hosts, IPs, portas e serviços expostos.</small>
                    </span>
                </label>
            </div>
            <div class="field-hint">Esse tipo ajuda o Vulnix a sugerir os perfis de varredura mais adequados.</div>
            @error('targets.0.tipo')
                <div class="field-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="vx-crud-section-divider vx-target-form-consent-divider"></div>

        <div class="disc-scope-guard-row @error('authorizationAccepted') is-invalid @enderror">
            <div class="disc-scope-guard-row__main">
                <label class="disc-scope-guard">
                    <input type="checkbox"
                           wire:model="authorizationAccepted"
                           aria-describedby="hint-target-authorization target-authorization-error">
                    <span class="disc-scope-guard__text">Confirmo que tenho permissão do proprietário do sistema para cadastrar e analisar este alvo com o Vulnix.</span>
                </label>
                <span class="vx-hint disc-scope-hint" tabindex="0" @click.prevent.stop aria-label="Por que preciso confirmar autorização?" aria-describedby="hint-target-authorization">
                    ?<span class="vx-hint-bubble vx-hint-bubble-bottom vx-hint-bubble-end" role="tooltip" id="hint-target-authorization">
                        Cadastrar um alvo permite registrar varreduras e análises no Vulnix.<br><br>
                        Marque somente se você é responsável pelo sistema ou tem <strong>autorização por escrito</strong> do proprietário.
                    </span>
                </span>
            </div>
            @error('authorizationAccepted')
                <p id="target-authorization-error" class="disc-scope-guard__error" role="alert">{{ $message }}</p>
            @enderror
        </div>
    </div>
</div>
</div>
