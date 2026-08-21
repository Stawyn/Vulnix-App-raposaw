    {{-- Asset Tree --}}
    @forelse($tree as $domain => $hosts)
    @php
        $firstAsset = $hosts->flatten()->first();
        $hostInfo = \App\Support\JsonField::object($firstAsset?->host_info);
    @endphp
    <div class="disc-domain-card"
         wire:key="domain-{{ $domain }}"
         x-data="discDomainAccordion(@js($domain), @js(in_array($domain, $expandedDomains, true)))">
        <div class="disc-domain-header">
            <button type="button"
                    class="disc-domain-header-toggle"
                    @click="toggle()"
                    :aria-expanded="open.toString()"
                    aria-controls="domain-body-{{ md5($domain) }}">
                <div class="disc-domain-left">
                    <i class="bi" :class="open ? 'bi-chevron-down' : 'bi-chevron-right'" style="font-size:12px;color:var(--vx-text-dim)" aria-hidden="true"></i>
                {{-- Bolinha de status contínua do domínio raiz (poll a cada 30s) --}}
                <span class="disc-domain-icon"
                      x-data="discHostStatus('https://{{ $domain }}/', 30000)"
                      x-init="startPolling({ timeoutMs: 1800 })"
                      x-effect="$el.title = statusLabel"
                      onclick="event.stopPropagation()">
                    <span class="disc-host-dot disc-host-dot--sm"
                          :class="{
                              'disc-host-dot--idle':     status === 'idle',
                              'disc-host-dot--checking': status === 'checking',
                              'disc-host-dot--online':   status === 'online',
                              'disc-host-dot--offline':  status === 'offline'
                          }"
                          aria-hidden="true"></span>
                </span>
                <span class="disc-domain-name">{{ $domain }}</span>
                <span class="disc-count-badge">{{ $hosts->flatten()->count() }} serviços</span>
                @if($hostInfo && !empty($hostInfo->is_cdn) && $hostInfo->is_cdn)
                    <span class="disc-badge disc-badge-cdn"><i class="bi bi-shield-exclamation"></i> {{ $hostInfo->cdn_name ?? 'CDN/Proxy' }}</span>
                @endif
                @if($hostInfo && !empty($hostInfo->country_code) && $hostInfo->country_code !== 'LO')
                    <span class="disc-badge disc-badge-country">{!! \App\Livewire\DiscoveryIndex::countryFlag($hostInfo->country_code) !!} {{ $hostInfo->country_code }}</span>
                @endif
            </div>
            </button>
            <div class="disc-domain-actions">
                <button type="button"
                        wire:click="openDeleteModal('{{ $domain }}')"
                        class="disc-delete-btn"
                        title="Excluir"
                        aria-label="Excluir descoberta de {{ $domain }}">
                    <i class="bi bi-trash3" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        @php
            $domainKey = md5($domain);
            $domainQuery = strtolower(trim((string) ($domainFilters[$domainKey] ?? '')));
            $domainServiceFilter = $domainServiceFilters[$domainKey] ?? 'all';
            $domainTotalServices = $hosts->flatten()->count();
            $filteredHosts = $hosts
                ->map(function ($ports) use ($domainQuery, $domainServiceFilter) {
                    return $ports->filter(function ($port) use ($domainQuery, $domainServiceFilter) {
                        $isWebPort = \App\Livewire\DiscoveryIndex::isWebService($port->service ?? '');
                        $matchesKind = $domainServiceFilter === 'all'
                            || ($domainServiceFilter === 'web' && $isWebPort)
                            || ($domainServiceFilter === 'tcp' && !$isWebPort);

                        if (!$matchesKind) {
                            return false;
                        }

                        if ($domainQuery === '') {
                            return true;
                        }

                        $searchText = strtolower(implode(' ', [
                            $port->domain,
                            $port->subdomain,
                            $port->ip,
                            $port->port,
                            $port->service,
                            $port->metadata,
                        ]));

                        return str_contains($searchText, $domainQuery);
                    });
                })
                ->filter(fn ($ports) => $ports->isNotEmpty());
            $hostLimit = $domainHostLimits[$domain] ?? 20;
            $visibleHosts = $filteredHosts->take($hostLimit);
            $filteredServiceTotal = $filteredHosts->flatten()->count();
            $hiddenHosts = max($filteredHosts->count() - $visibleHosts->count(), 0);
        @endphp
        <div class="disc-domain-body" id="domain-body-{{ $domainKey }}" x-show="open" x-cloak>
            <div class="disc-domain-tools" onclick="event.stopPropagation()">
                <label class="disc-filter-input">
                    <i class="bi bi-search"></i>
                    <input type="search"
                           wire:model.live.debounce.250ms="domainFilters.{{ $domainKey }}"
                           placeholder="Filtrar por host, IP, porta ou serviço"
                           aria-label="Filtrar serviços de {{ $domain }}">
                </label>
                <x-vx-picker
                    wire-property="domainServiceFilters.{{ $domainKey }}"
                    :value="$domainServiceFilters[$domainKey] ?? 'all'"
                    :options="[
                        ['value' => 'all', 'label' => 'Todos os serviços'],
                        ['value' => 'web', 'label' => 'Apenas web'],
                        ['value' => 'tcp', 'label' => 'Apenas rede'],
                    ]"
                    aria-label="Filtrar tipo de serviço"
                    size="filter"
                />
                <span class="disc-filter-count">{{ $filteredServiceTotal }} de {{ $domainTotalServices }} serviço(s)</span>
            </div>

            @forelse($visibleHosts as $hostName => $ports)
            @php
                $hInfo = \App\Support\JsonField::object($ports->first()?->host_info);
            @endphp
            @php
                $firstPort = $ports->first();
                $hostSvc   = strtolower($firstPort->service ?? '');
                $hostProto = in_array($hostSvc, ['https','https-alt','ssl','ssl/http','ssl/https']) ? 'https' : 'http';
                $hostCheckUrl = "{$hostProto}://{$hostName}/";
            @endphp
            <div class="disc-host-block" wire:key="host-{{ $domain }}-{{ $loop->index }}"
                 x-data="discHostStatus('{{ $hostCheckUrl }}', 30000)"
                 x-init="startPolling({ immediate: false, delayMs: {{ min(2200 + ($loop->index * 140), 5000) }}, timeoutMs: 1800 })">
                {{-- Host Header --}}
                <div class="disc-host-header">
                    <div class="disc-host-left">
                        <span class="disc-host-title-wrap" style="display:inline-flex;align-items:center;gap:6px">
                            {{-- Bolinha de status por host (poll a cada 30s) --}}
                            <span :title="statusLabel" style="display:inline-flex;align-items:center">
                                <span class="disc-host-dot disc-host-dot--sm"
                                      :class="{
                                          'disc-host-dot--idle':     status === 'idle',
                                          'disc-host-dot--checking': status === 'checking',
                                          'disc-host-dot--online':   status === 'online',
                                          'disc-host-dot--offline':  status === 'offline'
                                      }"
                                      aria-hidden="true"></span>
                            </span>
                            <span class="disc-host-name" style="font-weight: 750; color: var(--vx-text)">{{ $hostName }}</span>
                        </span>
                        {{-- Inline metadata tag list --}}
                        <div class="disc-host-meta-bar">
                            <span class="disc-meta-tag"><span class="disc-meta-tag-label">IP:</span> {{ $ports->first()->ip }}</span>
                            @if($hInfo)
                                @if(!empty($hInfo->os_name))
                                    <span class="disc-meta-tag"><i class="bi bi-cpu"></i> {{ $hInfo->os_name }}</span>
                                @endif
                                @if(!empty($hInfo->isp))
                                    <span class="disc-meta-tag" title="{{ $hInfo->isp }}"><i class="bi bi-building"></i> {{ \Illuminate\Support\Str::limit($hInfo->isp, 24) }}</span>
                                @endif
                                @if(!empty($hInfo->country_code))
                                    <span class="disc-meta-tag">{!! \App\Livewire\DiscoveryIndex::countryFlag($hInfo->country_code) !!} {{ $hInfo->country_code }}</span>
                                @endif
                                @if(!empty($hInfo->is_cdn) && $hInfo->is_cdn)
                                    <span class="disc-badge-cdn-sm" title="CDN/Proxy: {{ $hInfo->cdn_name }}"><i class="bi bi-shield-exclamation"></i> {{ $hInfo->cdn_name }}</span>
                                @endif
                            @endif
                            <button type="button" wire:click.stop="showIpIntel('{{ $ports->first()->ip ?? '' }}')" class="disc-meta-link" title="Inteligência de IP" style="background:none;border:none;padding:0;font-size:inherit;font-family:inherit;color:inherit;cursor:pointer;display:inline-flex;align-items:center;gap:4px;"><i class="bi bi-geo-alt-fill" style="color:var(--vx-primary)"></i> IP Info</button>
                        </div>
                    </div>
                    <div class="disc-host-actions">
                        <button type="button"
                                wire:click.stop="deleteHost(@js($domain), @js($hostName))"
                                class="disc-delete-sm disc-delete-host"
                                title="Remover host"
                                aria-label="Remover {{ $hostName }} da descoberta">
                            <i class="bi bi-trash3" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                {{-- Lista de portas com limite renderizado no servidor para continuar leve com muitos resultados. --}}
                @php
                    $hostKey = md5($domain . '|' . $hostName);
                    $visiblePortLimit = $hostPortLimits[$hostKey] ?? 10;
                    $visiblePorts = $ports->take($visiblePortLimit);
                    $remainingPorts = max($ports->count() - $visiblePorts->count(), 0);
                @endphp
                <div class="disc-ports-list">
                    @foreach($visiblePorts as $port)
                        @php
                            $isWeb = \App\Livewire\DiscoveryIndex::isWebService($port->service ?? '');
                        @endphp
                        <div class="disc-port-row" wire:key="port-{{ $port->id }}">
                            <div class="disc-port-left">
                                <div class="disc-port-line"></div>
                                <span class="disc-port-badge-lg">
                                    <span class="disc-pnum">{{ $port->port }}</span>
                                    <span class="disc-psvc">{{ strtoupper($port->service) }}</span>
                                </span>
                                @if($isWeb)
                                    <span class="disc-badge disc-badge-web">WEB</span>
                                @else
                                    <span class="disc-badge disc-badge-tcp">TCP</span>
                                @endif
                                <span class="disc-port-url">
                                    @php
                                        $host = $port->subdomain ?: $port->domain;
                                        $svc = strtolower($port->service);
                                        $proto = in_array($svc, ['https','https-alt','ssl','ssl/http','ssl/https']) ? 'https' : 'http';
                                        $isStd = ($proto==='http' && $port->port==80) || ($proto==='https' && $port->port==443);
                                        $url = $isStd ? "{$proto}://{$host}/" : "{$proto}://{$host}:{$port->port}/";
                                    @endphp
                                    {{ $url }}
                                </span>
                                {{-- Prober Badges / Action --}}
                                @php
                                    $meta = \App\Support\JsonField::object($port->metadata);
                                    $hasProbe = $meta && !empty($meta->http_probed);
                                @endphp
                                @if($hasProbe)
                                    <div class="disc-probe-actions" onclick="event.stopPropagation()">
                                    @if($meta->http_status === 'Error')
                                        <span class="disc-http-badge is-error" title="{{ $meta->http_error_msg ?? 'Falha de conexão' }}">
                                            <i class="bi bi-x-circle" aria-hidden="true"></i> Offline
                                        </span>
                                    @else
                                        @php
                                            $statusClass = ((int)$meta->http_status >= 200 && (int)$meta->http_status < 400) ? 'is-success' : 'is-warning';
                                        @endphp
                                        <button type="button"
                                                wire:click="openProbeDetails({{ $port->id }})"
                                                class="disc-http-badge {{ $statusClass }}"
                                                title="Clique para ver o snapshot técnico"
                                                aria-label="Ver snapshot HTTP {{ $meta->http_status }} ({{ $meta->http_response_time }} ms)">
                                            <i class="bi bi-eye" aria-hidden="true"></i>
                                            <span class="disc-http-badge__code">{{ $meta->http_status }}</span>
                                            <span class="disc-http-badge__latency">{{ $meta->http_response_time }}ms</span>
                                        </button>
                                    @endif
                                    <button type="button"
                                            wire:click="probeAsset({{ $port->id }})"
                                            class="disc-retest-btn"
                                            title="Retestar este serviço (teste roda no servidor)"
                                            aria-label="Retestar HTTP da porta {{ $port->port }}"
                                            wire:loading.attr="disabled"
                                            wire:target="probeAsset({{ $port->id }})">
                                        <span wire:loading.remove wire:target="probeAsset({{ $port->id }})">
                                            <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
                                        </span>
                                        <span wire:loading wire:target="probeAsset({{ $port->id }})">
                                            <span class="disc-spinner" style="border-top-color:var(--vx-text-dim);border-width:1.5px;width:9px;height:9px"></span>
                                        </span>
                                    </button>
                                    </div>
                                @elseif($isWeb)
                                    <button wire:click="probeAsset({{ $port->id }})"
                                            class="disc-probe-action-btn"
                                            title="Testar status HTTP e capturar snapshot"
                                            wire:loading.attr="disabled"
                                            wire:target="probeAsset({{ $port->id }})">
                                        <span wire:loading.remove wire:target="probeAsset({{ $port->id }})">
                                            <i class="bi bi-activity"></i> Testar
                                        </span>
                                        <span wire:loading wire:target="probeAsset({{ $port->id }})">
                                            <span class="disc-spinner" style="border-top-color:var(--vx-primary);border-width:1.5px;width:10px;height:10px"></span>
                                        </span>
                                    </button>
                                @endif
                                @if($meta && !empty($meta->service_detail) && $meta->service_detail !== $port->service)
                                    <span class="disc-svc-detail" style="margin-left: 6px;">{{ $meta->service_detail }}</span>
                                @endif
                            </div>
                            <div class="disc-port-right">
                                @if(in_array($url, $targetUrls))
                                    <span class="disc-promoted-tag"><i class="bi bi-check2-circle"></i> Promovido</span>
                                @else
                                    <button wire:click="openPromoteModal({{ $port->id }})" class="disc-add-btn"><i class="bi bi-plus-lg"></i> Adicionar como Alvo</button>
                                @endif
                                <button type="button"
                                        wire:click.stop="deleteAsset({{ $port->id }})"
                                        class="disc-delete-sm"
                                        title="Remover serviço"
                                        aria-label="Remover serviço {{ $port->port }} de {{ $hostName }}">
                                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                    @endforeach
                    @if($remainingPorts > 0)
                        <div class="disc-ports-expand-bar">
                            <button wire:click="loadMorePorts(@js($domain), @js($hostName))" class="disc-ports-expand-btn">
                                <i class="bi bi-chevron-double-down"></i> Mostrar mais {{ min(25, $remainingPorts) }} de {{ $remainingPorts }} porta(s)
                            </button>
                        </div>
                    @endif
                </div>
            </div>
            @empty
            <div class="disc-filter-empty">
                <i class="bi bi-search"></i>
                Nenhum serviço encontrado com os filtros atuais.
            </div>
            @endforelse

            @if($hiddenHosts > 0)
            <div class="disc-ports-expand-bar">
                <button wire:click="loadMoreHosts(@js($domain))" class="disc-ports-expand-btn">
                    <i class="bi bi-chevron-double-down"></i> Mostrar mais {{ $hiddenHosts }} host(s)
                </button>
            </div>
            @endif
        </div>
    </div>
    @empty
    <div class="disc-empty">
        <div class="disc-empty-icon"><i class="bi bi-radar"></i></div>
        <p class="disc-empty-title">Nenhum ativo descoberto ainda</p>
        <p class="disc-empty-sub">Informe um domínio ou IP no campo acima para mapear portas e serviços expostos.</p>
    </div>
    @endforelse
