    {{-- IP INTEL DETAILS MODAL --}}
    @if($showIpIntelModal)
    <div class="disc-modal-overlay" wire:click.self="closeIpIntel">
        <div class="disc-modal disc-modal-lg disc-modal-ip-intel" role="dialog" aria-modal="true" aria-labelledby="ip-intel-title" tabindex="-1" wire:click.stop>
            @if($ipIntelLoading)
                <div wire:init="loadIpIntel"></div>
            @endif

            <div class="disc-modal-header @if($ipIntelLoading) disc-modal-header--ip-intel-loading @endif">
                <div class="disc-modal-header__titles">
                    <h3 id="ip-intel-title"><i class="bi bi-globe" style="color:var(--vx-primary)"></i> Geolocalização & Inteligência de IP</h3>
                    @if($ipIntelLoading && $ipIntelIp !== '')
                        <p class="ip-intel-modal__target">{{ $ipIntelIp }}</p>
                    @endif
                </div>
                <button wire:click="closeIpIntel" class="disc-modal-close" aria-label="Fechar"><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="disc-modal-body disc-modal-body--ip-intel @if($ipIntelLoading) is-loading @endif">
                @if($ipIntelLoading)
                    <div class="ip-intel-loading"
                         role="status"
                         aria-live="polite"
                         aria-busy="true"
                         aria-label="Consultando informações do IP {{ $ipIntelIp }}">
                        <span class="vx-sr-only">Consultando {{ $ipIntelIp }}</span>
                        <div class="ip-intel-loading__layout">
                            <div class="ip-intel-loading__panel">
                                <div class="ip-intel-skeleton-card">
                                    @foreach(range(1, 7) as $row)
                                        <div class="ip-intel-skeleton-row">
                                            <span class="ip-intel-skeleton ip-intel-skeleton--key"></span>
                                            <span class="ip-intel-skeleton ip-intel-skeleton--value @if($row % 3 === 0) is-short @endif"></span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                            <div class="ip-intel-loading__panel">
                                <div class="ip-intel-skeleton ip-intel-skeleton--map" aria-hidden="true"></div>
                            </div>
                        </div>
                    </div>
                @elseif($ipIntelError)
                    <div style="display:flex; flex-direction:column; align-items:center; justify-content:center; min-height: 320px; color: var(--sev-critical-text); padding: 20px; text-align:center;">
                        <i class="bi bi-exclamation-triangle" style="font-size:48px; margin-bottom:12px;"></i>
                        <h4 style="margin-bottom:8px; font-weight:700;">Não foi possível consultar o IP</h4>
                        <p style="font-size:13px; max-width: 500px; color: var(--vx-text-dim);">{{ $ipIntelError }}</p>
                    </div>
                @elseif($ipIntelData)
                    @php
                        $localTimeDisplay = 'N/A';
                        if (!empty($ipIntelData['timezone'])) {
                            try {
                                $dt = new \DateTime('now', new \DateTimeZone($ipIntelData['timezone']));
                                $localTimeDisplay = $dt->format('H:i') . ' (' . $dt->format('O') . ') ' . $dt->format('Y.m.d');
                            } catch (\Exception $e) {
                                $localTimeDisplay = 'N/A';
                            }
                        }
                        $translateIpIntelValue = static function ($value) {
                            $text = trim((string) $value);

                            return match ($text) {
                                'Private Network' => 'Rede privada',
                                'Local Network' => 'Rede local',
                                'Unknown' => 'Desconhecido',
                                default => $text !== '' ? $text : 'N/A',
                            };
                        };
                        $mapQuery = ($ipIntelData['lat'] || $ipIntelData['lon'])                            ? "{$ipIntelData['lat']},{$ipIntelData['lon']}"                            : urlencode(($ipIntelData['city'] ?? '') . ' ' . ($ipIntelData['country'] ?? ''));
                    @endphp
                    <div class="ip-intel-container" style="display: grid; grid-template-columns: 1.3fr 1fr; gap: 20px; min-height: 420px;">
                        {{-- Left side - complete info table --}}
                        <div class="ip-intel-info" style="display: flex; flex-direction: column; gap: 10px;">
                            <div class="ip-intel-title-sec" style="font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 1px; color: var(--vx-primary); margin-bottom: 2px;">
                                <i class="bi bi-database-fill"></i> Base de geolocalização ({{ date('d.m.Y') }})
                            </div>
                            <div class="ip-intel-grid" style="display: flex; flex-direction: column; background: var(--vx-bg-card); border: 1px solid var(--vx-border-strong); border-radius: 8px; overflow: hidden; box-shadow: 0 4px 12px rgba(0,0,0,0.1);">
                                {{-- Endereço IP --}}
                                <div class="ip-intel-row" style="display: flex; justify-content: space-between; padding: 10px 14px; border-bottom: 1px solid var(--vx-border-strong); background: var(--vx-bg-darker); align-items: center;">
                                    <span style="font-weight: 700; color: var(--vx-text-dim); font-size: 12px;">Endereço IP</span>
                                    <span style="font-weight: 850; color: var(--vx-text); font-size: 14px; font-family: monospace;">{{ $ipIntelData['ip'] }}</span>
                                </div>
                                {{-- Nome do host --}}
                                <div class="ip-intel-row" style="display: flex; justify-content: space-between; padding: 10px 14px; border-bottom: 1px solid var(--vx-border-strong); align-items: center;">
                                    <span style="font-weight: 700; color: var(--vx-text-dim); font-size: 12px;">Nome do host</span>
                                    <span style="font-weight: 600; color: var(--vx-text); font-size: 12px; text-align: right; word-break: break-all; max-width: 65%;">{{ $ipIntelData['hostname'] ?: 'Sem registro reverso' }}</span>
                                </div>

                                {{-- Faixa de IP --}}
                                <div class="ip-intel-row" style="display: flex; justify-content: space-between; padding: 10px 14px; border-bottom: 1px solid var(--vx-border-strong); align-items: center;">
                                    <span style="font-weight: 700; color: var(--vx-text-dim); font-size: 12px;">Faixa de IP</span>
                                    <span style="font-weight: 700; color: var(--sev-high-text); font-size: 12px; font-family: monospace;">
                                        {{ $ipIntelData['ip_range'] ?: 'N/A' }}                                        @if(!empty($ipIntelData['ip_range']) && str_contains($ipIntelData['ip_range'], '/'))
                                            <span style="color: var(--vx-text-muted); font-size:10px;">CIDR</span>
                                        @endif
                                    </span>
                                </div>
                                {{-- ASN --}}
                                <div class="ip-intel-row" style="display: flex; justify-content: space-between; padding: 10px 14px; border-bottom: 1px solid var(--vx-border-strong); align-items: center;">
                                    <span style="font-weight: 700; color: var(--vx-text-dim); font-size: 12px;">ASN</span>
                                    <span style="font-weight: 700; color: var(--sev-medium-text); font-size: 12px; font-family: monospace;">{{ $ipIntelData['asn'] ?: 'N/A' }}</span>
                                </div>
                                {{-- Provedor / organização --}}
                                <div class="ip-intel-row" style="display: flex; justify-content: space-between; padding: 10px 14px; border-bottom: 1px solid var(--vx-border-strong); align-items: center;">
                                    <span style="font-weight: 700; color: var(--vx-text-dim); font-size: 12px;">Provedor / Organização</span>
                                    <span style="font-weight: 600; color: var(--vx-text); font-size: 12px; text-align: right; max-width: 65%;">{{ $translateIpIntelValue($ipIntelData['isp'] ?: ($ipIntelData['org'] ?? '')) }}</span>
                                </div>
                                {{-- País --}}
                                <div class="ip-intel-row" style="display: flex; justify-content: space-between; padding: 10px 14px; border-bottom: 1px solid var(--vx-border-strong); align-items: center;">
                                    <span style="font-weight: 700; color: var(--vx-text-dim); font-size: 12px;">País</span>
                                    <span style="font-weight: 750; color: var(--vx-text); font-size: 12px; display: inline-flex; align-items: center;">
                                        @if(!empty($ipIntelData['country_code']))
                                            {!! \App\Livewire\DiscoveryIndex::countryFlag($ipIntelData['country_code']) !!}
                                            <span style="margin-left: 6px;">{{ $translateIpIntelValue($ipIntelData['country']) }} ({{ $ipIntelData['country_code'] }})</span>
                                        @else
                                            N/A
                                        @endif
                                    </span>
                                </div>
                                {{-- Região --}}
                                <div class="ip-intel-row" style="display: flex; justify-content: space-between; padding: 10px 14px; border-bottom: 1px solid var(--vx-border-strong); align-items: center;">
                                    <span style="font-weight: 700; color: var(--vx-text-dim); font-size: 12px;">Região</span>
                                    <span style="font-weight: 600; color: var(--vx-text); font-size: 12px;">{{ $translateIpIntelValue($ipIntelData['region'] ?? '') }}</span>
                                </div>
                                {{-- Cidade --}}
                                <div class="ip-intel-row" style="display: flex; justify-content: space-between; padding: 10px 14px; border-bottom: 1px solid var(--vx-border-strong); align-items: center;">
                                    <span style="font-weight: 700; color: var(--vx-text-dim); font-size: 12px;">Cidade</span>
                                    <span style="font-weight: 600; color: var(--vx-text); font-size: 12px;">{{ $translateIpIntelValue($ipIntelData['city'] ?? '') }}</span>
                                </div>

                                {{-- Fuso horário --}}
                                <div class="ip-intel-row" style="display: flex; justify-content: space-between; padding: 10px 14px; border-bottom: 1px solid var(--vx-border-strong); align-items: center;">
                                    <span style="font-weight: 700; color: var(--vx-text-dim); font-size: 12px;">Fuso horário</span>
                                    <span style="font-weight: 600; color: var(--vx-text); font-size: 12px; font-family: monospace;">{{ $ipIntelData['timezone'] ?: 'N/A' }}</span>
                                </div>

                                {{-- Horário local --}}
                                <div class="ip-intel-row" style="display: flex; justify-content: space-between; padding: 10px 14px; border-bottom: 1px solid var(--vx-border-strong); align-items: center;">
                                    <span style="font-weight: 700; color: var(--vx-text-dim); font-size: 12px;">Horário local</span>
                                    <span style="font-weight: 600; color: var(--vx-text); font-size: 12px; font-family: monospace;">{{ $localTimeDisplay }}</span>
                                </div>

                                {{-- CEP --}}
                                <div class="ip-intel-row" style="display: flex; justify-content: space-between; padding: 10px 14px; border-bottom: 1px solid var(--vx-border-strong); align-items: center;">
                                    <span style="font-weight: 700; color: var(--vx-text-dim); font-size: 12px;">CEP</span>
                                    <span style="font-weight: 600; color: var(--vx-text); font-size: 12px;">{{ $ipIntelData['zip'] ?: 'N/A' }}</span>
                                </div>

                                {{-- CDN / Proxy Warning --}}
                                @if(!empty($ipIntelData['is_cdn']) && $ipIntelData['is_cdn'])
                                <div class="ip-intel-row" style="display: flex; justify-content: space-between; padding: 10px 14px; background: rgba(246,130,31,0.06); align-items: center;">
                                    <span style="font-weight: 700; color: #F6821F; font-size: 12px;"><i class="bi bi-shield-fill-exclamation"></i> CDN / Proxy</span>
                                    <span class="disc-badge-cdn-sm" style="margin:0; background: rgba(246,130,31,.12); color: #F6821F; border: 1px solid rgba(246,130,31,.30);">{{ $ipIntelData['cdn_name'] }}</span>
                                </div>
                                @endif
                            </div>
                        </div>
                        {{-- Mapa aproximado da origem do IP. --}}
                        <div class="ip-intel-map-container" style="display: flex; flex-direction: column; gap: 12px;">
                            <div class="ip-intel-title-sec" style="font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 1px; color: var(--vx-text-dim); margin-bottom: 2px;">
                                <i class="bi bi-map-fill"></i> Mapa aproximado
                            </div>
                            <div style="position: relative; flex-grow: 1; border: 1px solid var(--vx-border-strong); background: var(--vx-bg-card); border-radius: 8px; overflow: hidden; box-shadow: 0 4px 12px rgba(0,0,0,0.1); min-height: 380px; display: flex; flex-direction: column;">
                                {{-- Fallback Map Background --}}
                                <div style="position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 20px; text-align: center; background: radial-gradient(circle, var(--vx-bg-darker) 0%, var(--vx-bg-subtle) 100%); z-index: 1;">
                                    <div style="width: 64px; height: 64px; border-radius: 50%; background: rgba(59,130,246,0.1); display: flex; align-items: center; justify-content: center; margin-bottom: 16px;">
                                        <i class="bi bi-map-fill" style="font-size: 32px; color: var(--vx-primary)"></i>
                                    </div>
                                    <h5 style="margin-bottom: 6px; font-weight: 750; color: var(--vx-text);">Mapa de Geolocalização</h5>
                                    <p style="font-size: 12px; color: var(--vx-text-dim); max-width: 280px; margin-bottom: 12px;">Coordenadas: <strong>{{ $ipIntelData['lat'] ?? '—' }}, {{ $ipIntelData['lon'] ?? '—' }}</strong></p>
                                    <div style="font-size: 11px; color: var(--vx-text-muted); background: var(--vx-bg-card); border: 1px solid var(--vx-border-strong); padding: 8px 12px; border-radius: 6px; max-width: 300px;">
                                        Localização aproximada em <strong style="color:var(--vx-text)">{{ $ipIntelData['city'] ?? '—' }}, {{ $ipIntelData['country'] ?? '—' }}</strong>.
                                    </div>
                                </div>
                                {{-- Iframe loaded on top --}}
                                <iframe                                    width="100%"                                    height="100%"                                    frameborder="0"                                    style="position: relative; border:0; width: 100%; height: 100%; min-height: 380px; z-index: 2; background: transparent;"                                    src="https://maps.google.com/maps?q={{ $mapQuery }}&hl=pt&z=10&t=&output=embed"
                                    allowfullscreen>
                                </iframe>
                            </div>
                        </div>
                    </div>
                @endif
            </div>
            <div class="disc-modal-footer">
                <button wire:click="closeIpIntel" class="disc-modal-cancel-btn">Fechar</button>
            </div>
        </div>
    </div>
    @endif
