{{-- Documentação leiga: documentacao-leiga/laravel/telas/scan-form.md --}}
<div class="vx-crud vx-crud-form vx-crud-scan-form">
@section('title', $editing ? 'Vulnix - Editar Varredura' : 'Vulnix - Nova Varredura')

{{-- Toolbar --}}
<div class="ax-toolbar vx-crud-header">
    <div class="vx-crud-heading">
        <a wire:navigate href="{{ route('scans.index') }}" class="ax-toolbar-back" aria-label="Voltar as varreduras"><i class="bi bi-chevron-left"></i></a>
        <div>
            <h1 class="ax-toolbar-title">{{ $editing ? 'Editar Varredura' : 'Nova Varredura' }}</h1>
            <p>{{ $editing ? 'Atualize a execução programada.' : 'Defina o alvo, o momento e o perfil da análise.' }}</p>
        </div>
    </div>
    <div class="ax-toolbar-actions">
        <a wire:navigate href="{{ route('scans.index') }}" class="ax-btn">Cancelar</a>
        <button class="ax-btn ax-btn-purple" wire:click="save" wire:loading.attr="disabled" wire:target="save" @disabled($targets->isEmpty())>
            <span wire:loading.remove wire:target="save"><i class="bi bi-radar"></i> {{ $actionLabel }}</span>
            <span wire:loading wire:target="save"><span class="disc-spinner"></span> Salvando...</span>
        </button>
    </div>
</div>

{{-- Form --}}
<div class="ax-form-section">
    <div class="vx-crud-section-heading">
        <div>
            <h2>Configuração da execução</h2>
            <p>Escolha o ativo e quando a varredura deve iniciar.</p>
        </div>
    </div>

    {{-- Intro banner --}}
    @unless($editing)
    <div class="vx-form-intro">
        <i class="bi bi-radar vx-form-intro-icon"></i>
        <div class="vx-form-intro-text">
            <strong>Como funciona uma varredura?</strong>
            <p>Escolha o alvo e o perfil de análise. O Vulnix executará o perfil selecionado
               e registrará os achados identificados. Você pode acompanhar o progresso em tempo real.</p>
        </div>
    </div>
    @endunless

    @if($targets->isEmpty())
        <div class="ax-alert ax-alert-warning vx-form-blocker" role="alert">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <div>
                <strong>Cadastre um alvo antes de criar a varredura.</strong>
                <p>O alvo define qual site, API ou servidor será analisado.</p>
                <a wire:navigate href="{{ route('targets.create') }}" class="ax-btn ax-btn-purple">Cadastrar alvo</a>
            </div>
        </div>
    @endif

    @if ($errors->any())
        <div class="ax-alert ax-alert-danger" role="alert" style="margin-bottom: 20px;">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <div>@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
        </div>
    @endif

    @if($targets->isNotEmpty())
    <div class="ax-form-row">
        <div class="ax-form-group" style="flex: 2;">
            <div class="vx-label-row">
                <label for="scan-target-select">Alvo</label>
                <span class="vx-hint" tabindex="0" aria-label="O que é um alvo?" aria-describedby="hint-scan-target">
                    ?<span class="vx-hint-bubble vx-hint-bubble-bottom" role="tooltip" id="hint-scan-target">
                        O alvo é o site ou sistema que será analisado. Cadastre alvos em <strong>Alvos → Novo Alvo</strong> antes de criar uma varredura.
                    </span>
                </span>
            </div>
            @php
                $initLabel = $target_id
                    ? ($targets->firstWhere('id', (int)$target_id)?->url ?? '')
                    : '';
                $initDesc = $target_id
                    ? ($targets->firstWhere('id', (int)$target_id)?->descricao ?? '')
                    : '';
                $allTargets = $targets->map(fn($t) => [
                    'id'  => (string) $t->id,
                    'url' => $t->url,
                    'desc' => $t->descricao ?? '',
                ])->values();
            @endphp
            <div
                wire:ignore
                x-data="{
                    open: false,
                    query: '',
                    selectedId: @js((string)$target_id),
                    selectedLabel: @js($initLabel . ($initDesc ? ' — ' . $initDesc : '')),
                    targets: @js($allTargets),
                    get filtered() {
                        if (!this.query) return this.targets.slice(0, 30);
                        const q = this.query.toLowerCase();
                        return this.targets.filter(t =>
                            t.url.toLowerCase().includes(q) ||
                            t.desc.toLowerCase().includes(q)
                        ).slice(0, 30);
                    },
                    select(t) {
                        this.selectedId = t.id;
                        this.selectedLabel = t.url + (t.desc ? ' — ' + t.desc : '');
                        this.query = '';
                        this.open = false;
                        $wire.set('target_id', t.id);
                    },
                    clear() {
                        this.selectedId = '';
                        this.selectedLabel = '';
                        this.query = '';
                        $wire.set('target_id', '');
                    }
                }"
                x-on:click.outside="open = false"
                class="vx-combobox"
            >
                {{-- Estado: nenhum alvo selecionado --}}
                <template x-if="!selectedId">
                    <div class="vx-combobox-input-wrap">
                        <i class="bi bi-search vx-combobox-icon"></i>
                        <input
                            type="text"
                            class="ax-form-control vx-combobox-input @error('target_id') is-invalid @enderror"
                            placeholder="Buscar alvo por URL ou descrição..."
                            x-model="query"
                            x-on:focus="open = true"
                            x-on:input="open = true"
                            autocomplete="off"
                            spellcheck="false"
                            aria-label="Buscar alvo"
                            aria-describedby="scan-target-error"
                            aria-invalid="{{ $errors->has('target_id') ? 'true' : 'false' }}"
                            aria-autocomplete="list"
                            :aria-expanded="open.toString()"
                        >
                    </div>
                </template>

                {{-- Estado: alvo selecionado --}}
                <template x-if="selectedId">
                    <div class="vx-combobox-selected @error('target_id') is-invalid @enderror">
                        <i class="bi bi-check-circle-fill" style="color: var(--vx-success, #22c55e); font-size: 13px; flex-shrink: 0;"></i>
                        <span class="vx-combobox-selected-label" x-text="selectedLabel"></span>
                        <button type="button" x-on:click="clear()" class="vx-combobox-clear" aria-label="Remover seleção de alvo">
                            <i class="bi bi-x"></i>
                        </button>
                    </div>
                </template>

                {{-- Dropdown de resultados --}}
                <div
                    class="vx-combobox-dropdown"
                    x-show="open"
                    x-transition:enter="transition ease-out duration-100"
                    x-transition:enter-start="opacity-0 -translate-y-1"
                    x-transition:enter-end="opacity-100 translate-y-0"
                    x-transition:leave="transition ease-in duration-75"
                    x-transition:leave-start="opacity-100"
                    x-transition:leave-end="opacity-0"
                    role="listbox"
                >
                    <template x-if="filtered.length === 0">
                        <div class="vx-combobox-empty">
                            Nenhum alvo encontrado para "<span x-text="query"></span>".
                            <a href="{{ route('targets.create') }}" wire:navigate style="color: var(--vx-primary); margin-left: 4px;">Cadastrar novo?</a>
                        </div>
                    </template>
                    <template x-for="t in filtered" :key="t.id">
                        <div class="vx-combobox-option" x-on:click="select(t)" role="option" :aria-selected="t.id === selectedId">
                            <span class="vx-combobox-option-url" x-text="t.url"></span>
                            <span class="vx-combobox-option-desc" x-text="t.desc" x-show="t.desc"></span>
                        </div>
                    </template>
                    <template x-if="targets.length > 30 && filtered.length === 30 && query">
                        <div class="vx-combobox-hint">
                            Mostrando 30 de {{ $targets->count() }} alvos. Refine a busca para ver mais.
                        </div>
                    </template>
                </div>
            </div>
            @error('target_id')
                <div id="scan-target-error" class="field-error" role="alert">{{ $message }}</div>
            @enderror
        </div>
        <div class="ax-form-group" style="flex: 1;">
            <div class="vx-label-row">
                <label for="scan-schedule">Agendamento</label>
                <span class="vx-hint" tabindex="0" aria-label="O que é o agendamento?" aria-describedby="hint-scan-schedule">
                    ?<span class="vx-hint-bubble vx-hint-bubble-bottom" role="tooltip" id="hint-scan-schedule">
                        Opcional. Se preenchido, a varredura só começa na data e hora indicadas.<br>
                        Deixe em branco para iniciar imediatamente ao salvar.
                    </span>
                </span>
            </div>
            <input type="datetime-local" class="ax-form-control" id="scan-schedule" wire:model="agendamento">
            <div class="field-hint">Deixe em branco para iniciar agora.</div>
        </div>
        <div class="ax-form-group" style="flex: 1;">
            <div class="vx-label-row">
                <label for="scan-recorrencia">Recorrência</label>
                <span class="vx-hint" tabindex="0" aria-label="O que é recorrência?" aria-describedby="hint-scan-recorrencia">
                    ?<span class="vx-hint-bubble vx-hint-bubble-bottom" role="tooltip" id="hint-scan-recorrencia">
                        Opcional. Se selecionado, o Vulnix repetirá esta varredura automaticamente na frequência escolhida.<br>
                        Útil para monitoramento contínuo de segurança.
                    </span>
                </span>
            </div>
            <select class="ax-form-control" id="scan-recorrencia" wire:model="recorrencia">
                <option value="">Não repetir (única)</option>
                @foreach(\App\Models\Scan::RECORRENCIA_LABELS as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
            <div class="field-hint">Recorrência requer agendamento ou inicia agora.</div>
        </div>
    </div>

    <div class="vx-crud-section-divider"></div>
    <div class="vx-crud-section-heading vx-crud-section-heading-compact">
        <div>
            <h2>Perfil de varredura</h2>
            <p>Selecione o nível e o motor mais adequados para esta análise.</p>
        </div>
    </div>
    <div class="ax-form-row">
        <div class="ax-form-group" style="flex: 1 1 100%;">
            <div class="vx-label-row">
                <label>Perfil de Varredura</label>
                <span class="vx-hint" tabindex="0" aria-label="O que é o perfil de varredura?" aria-describedby="hint-scan-profile">
                    ?<span class="vx-hint-bubble vx-hint-bubble-bottom" role="tooltip" id="hint-scan-profile">
                        Define <strong>como</strong> o alvo será analisado. Cada perfil tem foco, profundidade e tempo diferentes.<br><br>
                        Passe o mouse no <strong>?</strong> de cada cartão para ver o que ele cobre. Para uma visão inicial rápida da rede, comece com <strong>Port Scan</strong>.
                    </span>
                </span>
            </div>
            <div class="field-hint" style="margin-bottom: 12px;">Selecione um perfil abaixo para ver os detalhes e o que ele é capaz de encontrar.</div>
            @include('livewire.partials.scan-profile-picker', [
                'wireModel' => 'tipo_scan',
                'selectedProfile' => $tipo_scan,
                'profileAvailability' => $profileAvailability,
            ])
        </div>
    </div>
    @endif
</div>
</div>
