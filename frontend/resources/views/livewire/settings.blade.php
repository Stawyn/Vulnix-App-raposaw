<div class="vx-crud vx-settings-page" @if(! $diagnosticsLoaded) wire:init="loadInitialDiagnostics" @endif>
    @if($motorPhase === \App\Livewire\BackendStatusBadge::MOTOR_PHASE_WORKING)
        <div wire:poll.2s="pollMotorStartup" aria-hidden="true"></div>
    @elseif($motorPhase === \App\Livewire\BackendStatusBadge::MOTOR_PHASE_SUCCESS)
        <div wire:poll.2s="tickMotorSuccessClear" aria-hidden="true"></div>
    @endif
    @section('title', 'Vulnix — Configurações')

    {{-- Header --}}
    <div class="ax-toolbar vx-crud-header">
        <div class="vx-crud-heading">
            <a href="{{ route('dashboard') }}" wire:navigate.hover class="ax-toolbar-back" aria-label="Voltar ao painel"><i class="bi bi-chevron-left"></i></a>
            <div>
                <h1 class="ax-toolbar-title">Configurações & Diagnósticos</h1>
                <p>Status técnico da infraestrutura e dos motores de varredura do Vulnix.</p>
            </div>
        </div>
        <div class="ax-toolbar-actions" style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
            @if(! $diagnosticsLoaded)
                <span class="vx-status-chip vx-settings-loading" role="status" aria-live="polite">
                    <span class="disc-spinner" aria-hidden="true"></span> Carregando diagnósticos…
                </span>
            @elseif($motorPhase === \App\Livewire\BackendStatusBadge::MOTOR_PHASE_WORKING)
                <span class="vx-status-chip" style="font-size:12px; color: var(--vx-text-dim);" role="status" aria-live="polite">
                    Religando motor…
                </span>
            @elseif($motorPhase === \App\Livewire\BackendStatusBadge::MOTOR_PHASE_FAILED)
                <button type="button"
                        class="ax-btn ax-btn-purple"
                        wire:click="startMotor"
                        wire:loading.attr="disabled"
                        wire:target="startMotor">
                    <span wire:loading.remove wire:target="startMotor">Tentar novamente</span>
                    <span wire:loading wire:target="startMotor">Religando…</span>
                </button>
            @elseif(!$online)
                <button type="button"
                        class="ax-btn ax-btn-purple"
                        wire:click="startMotor"
                        wire:loading.attr="disabled"
                        wire:target="startMotor">
                    <span wire:loading.remove wire:target="startMotor">
                        <i class="bi bi-plug-fill"></i> Religar motor
                    </span>
                    <span wire:loading wire:target="startMotor">Religando…</span>
                </button>
            @endif
            <button class="ax-btn ax-btn-purple" wire:click="loadDiagnostics" wire:loading.attr="disabled" wire:target="loadDiagnostics,loadInitialDiagnostics" @disabled(! $diagnosticsLoaded)>
                <i class="bi bi-arrow-clockwise"></i> Atualizar Status
            </button>
        </div>
        @if($motorActionMessage !== '' && $motorPhase !== \App\Livewire\BackendStatusBadge::MOTOR_PHASE_WORKING)
            <p style="margin: 8px 0 0; font-size: 12px; color: {{ $motorPhase === \App\Livewire\BackendStatusBadge::MOTOR_PHASE_SUCCESS ? '#059669' : 'var(--vx-brand-coral)' }};" role="status">
                {{ $motorActionMessage }}
            </p>
        @endif
    </div>

    <section class="vx-settings-assistant" aria-labelledby="vx-settings-assistant-title">
        <div class="vx-settings-assistant__heading">
            <span class="vx-settings-assistant__icon" aria-hidden="true"><i class="bi bi-stars"></i></span>
            <div>
                <h2 id="vx-settings-assistant-title">Assistente de IA</h2>
                <p>Adicione sua chave para habilitar respostas inteligentes. Ela fica salva apenas nesta instalação e nunca é mostrada novamente.</p>
            </div>
        </div>

        <form wire:submit="saveAssistantKey" class="vx-settings-assistant__form">
            <div class="vx-settings-assistant__field">
                <label for="assistant-api-key">Chave da IA</label>
                <input
                    id="assistant-api-key"
                    type="password"
                    class="ax-form-control"
                    wire:model="assistantApiKey"
                    autocomplete="new-password"
                    autocapitalize="none"
                    spellcheck="false"
                    placeholder="{{ $assistantHasKey ? '••••••••  Uma chave já está configurada' : 'Cole sua chave aqui' }}"
                    aria-describedby="assistant-key-state"
                >
            </div>

            <div class="vx-settings-assistant__actions">
                <button type="submit" class="ax-btn ax-btn-purple" wire:loading.attr="disabled" wire:target="saveAssistantKey">
                    <span wire:loading.remove wire:target="saveAssistantKey"><i class="bi bi-key-fill" aria-hidden="true"></i> Salvar e testar</span>
                    <span wire:loading wire:target="saveAssistantKey">Salvando…</span>
                </button>
                @if($assistantHasKey)
                    <button type="button" class="ax-btn" wire:click="testAssistantKey" wire:loading.attr="disabled" wire:target="testAssistantKey">
                        <span wire:loading.remove wire:target="testAssistantKey"><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Testar</span>
                        <span wire:loading wire:target="testAssistantKey">Testando…</span>
                    </button>
                    <button type="button" class="ax-btn vx-settings-assistant__remove" wire:click="clearAssistantKey" wire:confirm="Remover a chave da IA desta instalação?" wire:loading.attr="disabled" wire:target="clearAssistantKey">
                        Remover
                    </button>
                @endif
            </div>

            <p id="assistant-key-state" class="vx-settings-assistant__state is-{{ $assistantTestState ?: 'idle' }}" role="status" aria-live="polite">
                <i class="bi @if(in_array($assistantTestState, ['connected', 'configured'], true)) bi-check-circle-fill @elseif($assistantTestState === 'invalid') bi-x-circle-fill @elseif($assistantTestState === 'error') bi-exclamation-triangle-fill @else bi-info-circle-fill @endif" aria-hidden="true"></i>
                {{ $assistantTestMessage ?: 'A configuração da chave será verificada quando os diagnósticos terminarem.' }}
            </p>
        </form>
    </section>

    {{-- Grid layout --}}
    <div class="vx-dashboard-main-grid" style="grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); gap: 20px; margin-top: 20px;">
        
        {{-- Card 1: Infraestrutura --}}
        <div class="vx-panel">
            <div class="vx-panel-header" style="border-bottom: 1px solid var(--vx-border); padding-bottom: 12px;">
                <h2 class="vx-panel-title">
                    <i class="bi bi-cpu-fill text-primary" style="margin-right: 8px;"></i>
                    Infraestrutura de dados
                </h2>
            </div>
            <div class="vx-panel-body" style="padding-top: 16px;">
                <table class="owasp-meta-table">
                    <tbody>
                        <tr>
                            <td class="label" style="font-weight: bold; width: 40%;">Motor integrado</td>
                            <td class="value">
                                @if($online)
                                    <span class="vx-status-chip is-completed" style="background: rgba(16, 185, 129, 0.15); color: #10b981; border: 1px solid rgba(16, 185, 129, 0.3); padding: 2px 8px; border-radius: 4px; font-weight: bold;">Online</span>
                                @else
                                    <span class="vx-status-chip is-failed" style="background: rgba(239, 68, 68, 0.15); color: #ef4444; border: 1px solid rgba(239, 68, 68, 0.3); padding: 2px 8px; border-radius: 4px; font-weight: bold;">Offline</span>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <td class="label" style="font-weight: bold;">Latência de resposta</td>
                            <td class="value"><span style="color: var(--vx-text-dim);">{{ $latency }}</span></td>
                        </tr>
                        <tr>
                            <td class="label" style="font-weight: bold;">Armazenamento</td>
                            <td class="value"><span style="font-weight: bold;">{{ $dbEngine }}</span></td>
                        </tr>
                        <tr>
                            <td class="label" style="font-weight: bold;">Tamanho dos dados</td>
                            <td class="value"><span style="color: var(--vx-text-dim); font-weight: bold;">{{ $dbSize }}</span></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Card 2: Capacidades de varredura --}}
        <div class="vx-panel">
            <div class="vx-panel-header" style="border-bottom: 1px solid var(--vx-border); padding-bottom: 12px;">
                <h2 class="vx-panel-title">
                    <i class="bi bi-shield-fill-check text-primary" style="margin-right: 8px;"></i>
                    Capacidades de varredura
                </h2>
            </div>
            <div class="vx-panel-body" style="padding-top: 16px;">
                <table class="owasp-meta-table">
                    <tbody>
                        @foreach($scanCapabilities as $cap)
                            <tr wire:key="settings-cap-{{ $cap['key'] }}">
                                <td class="label" style="font-weight: bold; width: 40%;">{{ $cap['label'] }}</td>
                                <td class="value">
                                    @if($cap['state'] === 'online')
                                        <span style="color: #10b981; font-weight: bold;"><i class="bi bi-check-circle-fill"></i> Pronto</span>
                                    @elseif($cap['state'] === 'warning')
                                        <span style="color: #facc15; font-weight: bold;"><i class="bi bi-lightning-charge-fill"></i> {{ $cap['statusLabel'] }}</span>
                                    @else
                                        <span style="color: #ef4444; font-weight: bold;"><i class="bi bi-x-circle-fill"></i> Indisponível</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        <tr>
                            <td class="label" style="font-weight: bold;">Captura de pacotes (Windows)</td>
                            <td class="value">
                                @if($captureDriverAvailable)
                                    <span style="color: #10b981; font-weight: bold;">Ativo</span>
                                @else
                                    <span style="color: #facc15; font-weight: bold;">Ausente — necessário para varredura de rede avançada</span>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <td class="label" style="font-weight: bold;">Snapshot visual (Descoberta)</td>
                            <td class="value">
                                @if($online && $screenshotAvailable)
                                    <span style="color: #10b981; font-weight: bold;"><i class="bi bi-check-circle-fill"></i> Disponível</span>
                                @elseif($online)
                                    <span style="color: #facc15; font-weight: bold;"><i class="bi bi-exclamation-triangle-fill"></i> Indisponível</span>
                                    <div class="vx-settings-capability-note">Repare o pacote do Vulnix e atualize o status para habilitar este recurso.</div>
                                @else
                                    <span style="color: #94a3b8; font-weight: bold;">—</span>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <td class="label" style="font-weight: bold;">Catálogo local de verificações</td>
                            <td class="value"><span style="color: var(--vx-primary); font-weight: bold;">{{ number_format($catalogChecksCount, 0, ',', '.') }}</span> verificações carregadas</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    {{-- Card 3: Lista completa de serviços detectados --}}
    <div class="vx-panel" style="margin-top: 20px;">
        <div class="vx-panel-header" style="border-bottom: 1px solid var(--vx-border); padding-bottom: 12px;">
            <h2 class="vx-panel-title">
                <i class="bi bi-activity text-primary" style="margin-right: 8px;"></i>
                Diagnóstico de Comunicação de Serviços
            </h2>
        </div>
        <div class="vx-panel-body" style="padding: 0;">
            <div class="ax-table-wrap">
                <table class="ax-table">
                    <thead>
                        <tr>
                            <th style="width: 30%;">Serviço / API</th>
                            <th style="width: 15%;">Status</th>
                            <th>Descrição detalhada</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($apiStatuses as $api)
                            <tr>
                                <td>
                                    <div style="font-weight: bold; color: var(--vx-text); font-size: 13px; display: inline-flex; align-items: center; gap: 8px;">
                                        <i class="bi {{ $api['icon'] ?? 'bi-cpu' }}" style="color: var(--vx-primary);"></i>
                                        {{ $api['name'] }}
                                    </div>
                                </td>
                                <td>
                                    @if(($api['status'] ?? '') === 'online')
                                        <span style="color: #10b981; font-weight: bold;"><i class="bi bi-check-circle-fill"></i> Ativo</span>
                                    @elseif(($api['status'] ?? '') === 'warning')
                                        <span style="color: #facc15; font-weight: bold;"><i class="bi bi-exclamation-triangle-fill"></i> Alerta</span>
                                    @else
                                        <span style="color: #ef4444; font-weight: bold;"><i class="bi bi-x-circle-fill"></i> Inativo</span>
                                    @endif
                                </td>
                                <td style="color: var(--vx-text-dim);">
                                    {{ $api['desc'] }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="text-center" style="padding: 20px; color: var(--vx-text-muted);">
                                    Nenhum serviço mapeado para diagnóstico.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
