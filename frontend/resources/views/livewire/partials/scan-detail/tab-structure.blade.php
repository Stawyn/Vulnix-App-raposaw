        {{-- ───── TAB: SITE STRUCTURE (TREE) ───── --}}
        <div class="@if($activeTab !== 'site_structure') d-none @endif">
            <div class="owasp-card vx-coverage {{ $covClass('structure_tab') }}"
                 @if($showsCoverage) title="{{ $covTitle('structure_tab') }}" @endif>
                <div class="owasp-card-header">
                    <span><i class="bi bi-diagram-3-fill" style="color: var(--owasp-primary); margin-right:6px;"></i>{{ $isNetworkScan ? 'Serviços de Rede & Portas Abertas' : 'Estrutura do Site & Endpoints Descobertos' }}</span>
                    <span class="owasp-tree-count" style="font-size: 11px;">{{ number_format($identifiedCount) }} {{ $scan->tipo_scan === 'subdomain' ? 'subdomínios identificados' : ($isNetworkScan ? 'serviços abertos' : 'caminhos identificados') }}</span>
                </div>
                <div class="owasp-card-body" style="max-height: 540px; overflow-y: auto; padding: 12px 14px;">
                    @if($isNetworkScan)
                        @if(empty($networkServices))
                            <div class="empty-state">
                                <i class="bi bi-hdd-network"></i>
                                <div>Nenhuma porta aberta ou serviço de rede foi reportado por esta varredura.</div>
                            </div>
                        @else
                            <table class="ax-table mb-0">
                                <thead>
                                    <tr>
                                        <th>Host</th>
                                        <th>Porta</th>
                                        <th>Protocolo</th>
                                        <th>Servico</th>
                                        <th>Severidade</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($networkServices as $service)
                                        <tr>
                                            <td class="mono">{{ $service['host'] }}</td>
                                            <td class="mono">{{ $service['port'] }}</td>
                                            <td>{{ strtoupper($service['protocol']) }}</td>
                                            <td>{{ $service['service'] }}</td>
                                            <td>{{ $service['severity'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    @elseif(empty($urlTree))
                        <div class="empty-state">
                            <i class="bi bi-folder-x"></i>
                            <div>Nenhum caminho ou endpoint mapeado até o momento. Se a varredura já terminou, este motor não retornou sitemap para o alvo.</div>
                        </div>
                    @else
                        <div class="owasp-tree-container">
                            @foreach($urlTree as $rootKey => $node)
                                @include('livewire.partials.url-tree-node', ['node' => $node, 'depth' => 0])
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
