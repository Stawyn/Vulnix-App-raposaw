    {{-- Search Bar --}}
    <div id="vx-discovery-card" class="disc-search-bar">
        <form wire:submit="startDiscovery" class="disc-search-form" x-data="{
            domain: @js($domainInput ?? ''),
            hostStatus: 'idle',
            _checkTimer: null,
            _ctrl: null,

            init() {
                const current = this.domain.trim();
                if (current.length < 3) return;

                const cached = this.readCachedStatus(current);
                this.hostStatus = cached || 'checking';
                this._checkTimer = setTimeout(() => this.checkHost(current), 120);
            },

            onInput(val) {
                this.domain = val;
                clearTimeout(this._checkTimer);
                if (val.trim().length < 3) { this.hostStatus = 'idle'; return; }
                this.hostStatus = this.readCachedStatus(val.trim()) || 'checking';
                this._checkTimer = setTimeout(() => this.checkHost(val.trim()), 800);
            },

            cacheKey(raw) {
                return 'vulnix:discovery-host-status:' + raw.toLowerCase();
            },

            readCachedStatus(raw) {
                try {
                    const cached = JSON.parse(sessionStorage.getItem(this.cacheKey(raw)) || 'null');
                    if (!cached || !cached.status || (Date.now() - cached.at) > 300000) return null;
                    return cached.status;
                } catch (e) {
                    return null;
                }
            },

            writeCachedStatus(raw, status) {
                try {
                    sessionStorage.setItem(this.cacheKey(raw), JSON.stringify({ status, at: Date.now() }));
                } catch (e) {}
            },

            checkHost(raw) {
                if (this._ctrl) { try { this._ctrl.abort(); } catch(e){} }
                this._ctrl = new AbortController();
                const timer = setTimeout(() => this._ctrl.abort(), 60000);
                let url = raw;
                if (!/^https?:\/\//i.test(url)) url = 'https://' + url;
                fetch(url, { method: 'HEAD', mode: 'no-cors', signal: this._ctrl.signal })
                    .then(() => {
                        clearTimeout(timer);
                        this.hostStatus = 'online';
                        this.writeCachedStatus(raw, 'online');
                    })
                    .catch(err => {
                        clearTimeout(timer);
                        this.hostStatus = (err && err.name === 'AbortError') ? 'timeout' : 'offline';
                        this.writeCachedStatus(raw, this.hostStatus);
                    });
            }
        }">
            <div class="disc-search-form__row disc-search-form__row--primary">
                <div class="disc-input-group">
                    <div class="disc-input-wrap">
                        {{-- Bolinha de status: verde = online, vermelho = offline, cinza = idle, giratória = verificando --}}
                        <span class="disc-host-dot"
                              :class="{
                                  'disc-host-dot--idle':     hostStatus === 'idle',
                                  'disc-host-dot--checking': hostStatus === 'checking',
                                  'disc-host-dot--online':   hostStatus === 'online',
                                  'disc-host-dot--offline':  hostStatus === 'offline' || hostStatus === 'timeout'
                              }"
                              :title="hostStatus === 'idle'     ? 'Aguardando domínio' :
                                      hostStatus === 'checking'  ? 'Verificando conectividade…' :
                                      hostStatus === 'online'    ? 'Alvo acessível ✓' :
                                      hostStatus === 'timeout'   ? 'Tempo esgotado (60s) — alvo inacessível' :
                                                                   'Alvo inacessível ou offline'"
                              aria-hidden="true"></span>
                        <span id="discovery-host-status" class="vx-sr-only" aria-live="polite"
                              x-text="hostStatus === 'idle' ? 'Aguardando domínio ou IP.' :
                                      hostStatus === 'checking' ? 'Verificando conectividade do alvo.' :
                                      hostStatus === 'online' ? 'Alvo acessível.' :
                                      hostStatus === 'timeout' ? 'Tempo esgotado ao verificar o alvo.' :
                                      'Alvo inacessível ou offline.'"></span>
                        <input type="text"
                               id="discovery-domain-input"
                               wire:model="domainInput"
                               x-on:input="onInput($event.target.value)"
                               placeholder="Domínio ou IP"
                               class="disc-search-input"
                               aria-label="Domínio ou IP para escanear"
                               aria-describedby="hint-discovery-domain discovery-domain-hint discovery-domain-error discovery-host-status"
                               aria-invalid="{{ $errors->has('domainInput') ? 'true' : 'false' }}"
                               @if($isScanning) disabled @endif>
                        <span class="vx-hint disc-input-hint" tabindex="0" @click.prevent.stop aria-label="O que informar como alvo?" aria-describedby="hint-discovery-domain">
                            ?<span class="vx-hint-bubble vx-hint-bubble-bottom vx-hint-bubble-end" role="tooltip" id="hint-discovery-domain">
                                Informe o <strong>domínio</strong> ou o <strong>endereço IP</strong> que você tem autorização para analisar — por exemplo <code>empresa.com</code> ou <code>192.168.1.10</code>.<br><br>
                                A bolinha ao lado indica se o alvo parece acessível antes da varredura. Use somente alvos dentro do seu escopo autorizado.
                            </span>
                        </span>
                    </div>
                    <div id="discovery-domain-hint" class="disc-field-hint" x-show="domain.trim().length > 0 && domain.trim().length < 3" x-cloak>
                        Digite ao menos 3 caracteres.
                    </div>
                </div>

                <div class="disc-form-options" role="group" aria-label="Opções de descoberta">
                    <label class="disc-toggle-label">
                        <input type="checkbox" wire:model="useSubdomainDiscovery" @if($isScanning) disabled @endif aria-describedby="hint-discovery-subdomains">
                        <span>Subdomínios</span>
                        <span class="vx-hint disc-toggle-hint" tabindex="0" @click.prevent.stop aria-label="O que significa incluir subdomínios?" aria-describedby="hint-discovery-subdomains">
                            ?<span class="vx-hint-bubble vx-hint-bubble-bottom" role="tooltip" id="hint-discovery-subdomains">
                                Antes de testar portas, o Vulnix procura endereços relacionados ao domínio informado — por exemplo <code>api.seusite.com</code> ou <code>loja.seusite.com</code>.<br><br>
                                Útil para mapear a superfície completa do alvo, mas pode levar alguns minutos a mais. Use somente com autorização para analisar esses hosts.
                            </span>
                        </span>
                    </label>
                    <x-vx-picker
                        wire-property="portsRange"
                        :value="$portsRange"
                        defer
                        :options="[
                            ['value' => 'top1000', 'label' => 'Top 1000'],
                            ['value' => 'all', 'label' => '1–65535'],
                            ['value' => 'none', 'label' => 'Nenhuma'],
                        ]"
                        aria-label="Faixa de portas a varrer"
                        tag="Portas"
                        describedby="hint-discovery-ports"
                        :disabled="$isScanning"
                    >
                        <x-slot:hint>
                        <span class="vx-hint disc-option-hint" tabindex="0" aria-label="O que significa a faixa de portas?" aria-describedby="hint-discovery-ports">
                            ?<span class="vx-hint-bubble vx-hint-bubble-bottom vx-hint-bubble-end" role="tooltip" id="hint-discovery-ports">
                                Define quantas portas de rede serão testadas em cada host encontrado.<br><br>
                                <strong>Top 1000 (rápido):</strong> cobre as portas mais usadas e costuma terminar em poucos minutos.<br><br>
                                <strong>1–65535:</strong> varredura completa — bem mais demorada; use quando precisar de cobertura total.<br><br>
                                <strong>Nenhuma:</strong> testa só uma porta — a do alvo (<code>host:4242</code> → 4242) ou <strong>80</strong> se não houver porta no domínio/IP.
                            </span>
                        </span>
                        </x-slot:hint>
                    </x-vx-picker>
                    <x-vx-picker
                        wire-property="timingTemplate"
                        :value="$timingTemplate"
                        defer
                        :options="[
                            ['value' => 'T3', 'label' => 'Normal'],
                            ['value' => 'T4', 'label' => 'Rápida'],
                            ['value' => 'T5', 'label' => 'Agressiva'],
                        ]"
                        aria-label="Velocidade da varredura de portas"
                        tag="Velocidade"
                        describedby="hint-discovery-timing"
                        :disabled="$isScanning"
                    >
                        <x-slot:hint>
                        <span class="vx-hint disc-option-hint" tabindex="0" aria-label="O que significa a velocidade da varredura?" aria-describedby="hint-discovery-timing">
                            ?<span class="vx-hint-bubble vx-hint-bubble-bottom vx-hint-bubble-end" role="tooltip" id="hint-discovery-timing">
                                Controla o ritmo com que as portas são testadas.<br><br>
                                <strong>Normal:</strong> equilíbrio entre velocidade e discrição — boa opção em redes desconhecidas.<br><br>
                                <strong>Rápida:</strong> recomendada na maioria dos casos quando você já tem autorização.<br><br>
                                <strong>Agressiva:</strong> máxima velocidade — pode gerar bloqueios ou alertas em redes sensíveis; use só com autorização explícita.
                            </span>
                        </span>
                        </x-slot:hint>
                    </x-vx-picker>
                </div>

                <div class="disc-form-actions">
                    @if($isScanning)
                        <button type="button" wire:click="cancelScan" class="disc-scan-btn disc-scan-btn-cancel">
                            <i class="bi bi-x-octagon-fill"></i> Cancelar Varredura
                        </button>
                    @else
                        <button type="submit"
                                class="disc-scan-btn"
                                wire:loading.attr="disabled"
                                wire:target="startDiscovery,scanSelectedSubdomains"
                                :disabled="domain.trim().length < 3"
                                aria-label="Escanear alvo">
                            <span wire:loading.remove wire:target="startDiscovery,scanSelectedSubdomains">
                                <i class="bi bi-radar" aria-hidden="true"></i> Escanear
                            </span>
                            <span wire:loading wire:target="startDiscovery,scanSelectedSubdomains">Preparando…</span>
                        </button>
                    @endif
                </div>
            </div>

            <div class="disc-search-form__row disc-search-form__row--consent">
                <div class="disc-scope-guard-row @error('authorizationAccepted') is-invalid @enderror">
                    <div class="disc-scope-guard-row__main">
                        <label class="disc-scope-guard">
                            <input type="checkbox"
                                   wire:model="authorizationAccepted"
                                   @if($isScanning) disabled @endif
                                   aria-describedby="hint-discovery-authorization discovery-authorization-error">
                            <span class="disc-scope-guard__text">Tenho autorização para descobrir hosts e escanear portas deste alvo.</span>
                        </label>
                        <span class="vx-hint disc-scope-hint" tabindex="0" @click.prevent.stop aria-label="Por que preciso confirmar autorização?" aria-describedby="hint-discovery-authorization">
                            ?<span class="vx-hint-bubble vx-hint-bubble-bottom vx-hint-bubble-end" role="tooltip" id="hint-discovery-authorization">
                                A descoberta envia consultas de rede ao domínio informado e pode testar portas nos hosts encontrados.<br><br>
                                Marque somente se você é responsável pelo alvo ou tem <strong>autorização por escrito</strong> do proprietário. Varreduras não autorizadas podem violar políticas internas ou a lei.
                            </span>
                        </span>
                    </div>
                    @error('authorizationAccepted')
                    <p id="discovery-authorization-error" class="disc-scope-guard__error" role="alert">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            @if($isScanning)
            <div class="disc-scan-status disc-scan-status--embedded" role="status" aria-live="polite" aria-busy="true">
                <div class="disc-scan-status__track @if(($progressValue ?? 0) <= 0) is-indeterminate @endif" aria-hidden="true">
                    @if(($progressValue ?? 0) > 0)
                    <div class="disc-scan-status__fill" style="width:{{ $progressValue }}%"></div>
                    @else
                    <div class="disc-scan-status__fill"></div>
                    @endif
                </div>
                <div class="disc-scan-status__meta">
                    <span class="disc-scan-status__msg">{{ $scanMessage ?: 'Varredura em andamento…' }}</span>
                    @if(($progressValue ?? 0) > 0)
                    <span class="disc-scan-status__pct">{{ $progressLabel }}%</span>
                    @endif
                </div>
            </div>
            @endif
        </form>
        @error('domainInput')
        <div id="discovery-domain-error" class="disc-alert disc-alert-error" role="alert" style="width:100%">
            <i class="bi bi-exclamation-triangle-fill"></i><span>{{ $message }}</span>
        </div>
        @enderror
    </div>

    @if($scanError)
    <div class="disc-alert disc-alert-error" role="alert" aria-live="assertive"><i class="bi bi-exclamation-triangle-fill"></i><span>{{ $scanError }}</span>
        <button wire:click="$set('scanError', '')" class="disc-alert-close" aria-label="Dispensar erro"><i class="bi bi-x-lg"></i></button></div>
    @endif
    @if($scanNotice)
    <div class="disc-alert disc-alert-info" role="status" aria-live="polite">
        <i class="bi bi-info-circle-fill"></i><span>{{ $scanNotice }}</span>
        <button wire:click="$set('scanNotice', '')" class="disc-alert-close" aria-label="Dispensar aviso"><i class="bi bi-x-lg"></i></button>
    </div>
    @endif
    @if(!$isScanning && $scanMessage)
    <div class="disc-alert disc-alert-success" role="status" aria-live="polite">
        <i class="bi bi-check2-circle"></i><span>{{ $scanMessage }}</span>
        <button wire:click="$set('scanMessage', '')" class="disc-alert-close" aria-label="Dispensar mensagem"><i class="bi bi-x-lg"></i></button>
    </div>
    @endif
