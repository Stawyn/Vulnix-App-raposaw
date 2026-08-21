<div class="vx-crud vx-sast">
@section('title', 'Vulnix - SAST')

@php
    $failOnPickerOptions = collect($failOnOptions)
        ->map(fn ($label, $value) => ['value' => $value, 'label' => $label])
        ->values()
        ->all();
    $profileIcons = [
        'ci' => 'bi-lightning-charge-fill',
        'audit' => 'bi-shield-check',
        'research' => 'bi-binoculars-fill',
    ];
    $selectedProfileLabel = $profiles[$profile] ?? 'Auditoria completa';
    $selectedFailOnLabel = $failOnOptions[$failOn] ?? 'Não bloquear';
@endphp

    <div class="ax-toolbar vx-crud-header">
        <div class="vx-crud-heading">
            <a href="{{ route('dashboard') }}" wire:navigate class="ax-toolbar-back" aria-label="Voltar ao painel"><i class="bi bi-chevron-left" aria-hidden="true"></i></a>
            <div>
                <h1 class="ax-toolbar-title">Análise de código</h1>
                <p>Encontre riscos no código-fonte sem executar a aplicação. {{ $scans->total() }} {{ $scans->total() === 1 ? 'análise registrada' : 'análises registradas' }}.</p>
            </div>
        </div>
    </div>

<section class="vx-sast-grid">
    <form class="vx-sast-panel vx-sast-form"
          wire:submit.prevent="createAndRun"
          x-data="{
              profile: @entangle('profile'),
              useLlm: @entangle('useLlm'),
              skipSecretScan: @entangle('skipSecretScan'),
              failOn: @entangle('failOn'),
              profiles: @js($profiles),
              failOnLabels: @js($failOnOptions),
              profileLabel() {
                  return this.profiles[this.profile] ?? 'Auditoria completa';
              },
              failOnLabel() {
                  return this.failOnLabels[this.failOn] ?? 'Não bloquear';
              },
          }">
        <header class="vx-sast-panel__hero">
            <div class="vx-sast-panel__hero-copy">
                <span class="vx-sast-eyebrow">Nova análise</span>
                <h2>Configure a revisão do projeto</h2>
                <p>Escolha uma pasta autorizada, defina a profundidade e revise o relatório gerado.</p>
            </div>
            <span class="vx-hint" tabindex="0" aria-label="O que é análise de código?" title="O Vulnix lê o código-fonte e procura sinais de risco sem iniciar a aplicação. Analise somente projetos próprios ou autorizados.">?</span>
        </header>

        @if(!$engineStatus['ready'])
            <div class="vx-sast-availability" role="alert">
                <i class="bi bi-exclamation-triangle"></i>
                <div>
                    <strong>Análise temporariamente indisponível</strong>
                    <span>{{ $engineStatus['message'] }}</span>
                </div>
                <button type="button" class="ax-btn" wire:click="refreshEngineStatus">Tentar novamente</button>
            </div>
        @endif

        <ol class="vx-sast-steps" aria-label="Como funciona a análise">
            <li class="vx-sast-step">
                <span class="vx-sast-step__badge" aria-hidden="true">1</span>
                <div class="vx-sast-step__copy">
                    <strong>Escolha a pasta</strong>
                    <small>O código permanece no computador, salvo quando a opção de IA for ativada.</small>
                </div>
            </li>
            <li class="vx-sast-step" aria-hidden="true"><span class="vx-sast-step__rail"></span></li>
            <li class="vx-sast-step">
                <span class="vx-sast-step__badge" aria-hidden="true">2</span>
                <div class="vx-sast-step__copy">
                    <strong>Defina a profundidade</strong>
                    <small>Mais profundidade significa maior cobertura e mais tempo de análise.</small>
                </div>
            </li>
            <li class="vx-sast-step" aria-hidden="true"><span class="vx-sast-step__rail"></span></li>
            <li class="vx-sast-step">
                <span class="vx-sast-step__badge" aria-hidden="true">3</span>
                <div class="vx-sast-step__copy">
                    <strong>Revise o relatório</strong>
                    <small>Os resultados incluem risco, evidência e orientação de correção.</small>
                </div>
            </li>
        </ol>

        <div class="vx-sast-body">
            <section class="vx-sast-section" aria-labelledby="vx-sast-section-project">
                <div class="vx-sast-section__head">
                    <h3 id="vx-sast-section-project">Projeto</h3>
                    <p>Informe onde o código está e como identificar o relatório.</p>
                </div>
                <div class="vx-sast-form-grid vx-sast-form-grid--project">
                    <label class="vx-field vx-field-wide">
                        <span class="vx-field-label">
                            Pasta do projeto
                            <span class="vx-hint" tabindex="0" aria-label="Qual pasta informar?" title="Use a pasta raiz do repositório ou aplicação. Dependências e artefatos gerados são ignorados automaticamente.">?</span>
                        </span>
                        <input type="text" wire:model.blur="projectPath" placeholder="Ex.: C:\Projetos\minha-aplicacao" aria-describedby="sast-project-path-help">
                        <small id="sast-project-path-help" class="vx-field-help">Informe a pasta principal do projeto. Subpastas de dependências e arquivos gerados são ignorados automaticamente.</small>
                        @error('projectPath') <small class="vx-field-error">{{ $message }}</small> @enderror
                    </label>

                    <label class="vx-field">
                        <span class="vx-field-label">Nome para identificar o relatório</span>
                        <input type="text" wire:model.blur="projectName" placeholder="Ex.: API de Pagamentos" aria-describedby="sast-project-name-help">
                        <small id="sast-project-name-help" class="vx-field-help">É apenas um nome de identificação; não altera a pasta nem o código.</small>
                        @error('projectName') <small class="vx-field-error">{{ $message }}</small> @enderror
                    </label>
                </div>
            </section>

            <div class="vx-sast-section-divider" role="presentation"></div>

            <section class="vx-sast-section" aria-labelledby="vx-sast-section-depth">
                <div class="vx-sast-section__head">
                    <h3 id="vx-sast-section-depth">Profundidade da análise</h3>
                    <p>Escolha conforme o momento do projeto. A auditoria completa atende a maioria dos casos.</p>
                </div>
                <fieldset class="vx-sast-profile-fieldset">
                    <legend class="vx-sr-only">Qual profundidade você precisa?</legend>
                    <div class="vx-sast-profile-grid">
                        @foreach($profiles as $value => $label)
                            <label class="vx-sast-profile-card @if($value === 'audit') is-recommended @endif">
                                <input type="radio" name="sast-profile" value="{{ $value }}" wire:model="profile">
                                <span class="vx-sast-profile-content">
                                    <span class="vx-sast-profile-icon" aria-hidden="true"><i class="bi {{ $profileIcons[$value] ?? 'bi-code-square' }}"></i></span>
                                    <span class="vx-sast-profile-heading">
                                        <strong>{{ $label }}</strong>
                                        <em>{{ $profileDetails[$value]['eyebrow'] }}</em>
                                    </span>
                                    <span class="vx-sast-profile-desc">{{ $profileDetails[$value]['description'] }}</span>
                                    <small>{{ $profileDetails[$value]['impact'] }}</small>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @error('profile') <small class="vx-field-error">{{ $message }}</small> @enderror
                </fieldset>
            </section>

            <div class="vx-sast-section-divider" role="presentation"></div>

            <section class="vx-sast-section" aria-labelledby="vx-sast-section-behavior">
                <div class="vx-sast-section__head">
                    <h3 id="vx-sast-section-behavior">Comportamento e IA</h3>
                    <p>Defina quando sinalizar falha e se deseja explicações assistidas.</p>
                </div>

                <div class="vx-sast-behavior-grid">
                    <div class="vx-field">
                        <span class="vx-field-label">Quando sinalizar que a análise falhou?</span>
                        <x-vx-picker
                            wire-property="failOn"
                            :value="$failOn"
                            :options="$failOnPickerOptions"
                            size="field"
                            defer
                            aria-label="Quando sinalizar que a análise falhou"
                            describedby="sast-fail-on-help"
                        />
                        <small id="sast-fail-on-help" class="vx-field-help">{{ $failOnDescriptions[$failOn] }}</small>
                    </div>

                    <label class="vx-field">
                        <span class="vx-field-label">Limite de análises assistidas por IA</span>
                        <input type="number" min="1" max="1000" wire:model.blur="maxLlmBundles" placeholder="Usar o limite recomendado" x-bind:disabled="!useLlm" aria-describedby="sast-ai-limit-help">
                        <small id="sast-ai-limit-help" class="vx-field-help">Máximo de grupos de evidências enviados para explicação. Se ficar vazio: 80 na validação rápida, 160 na auditoria completa e 250 na investigação ampla.</small>
                        @error('maxLlmBundles') <small class="vx-field-error">{{ $message }}</small> @enderror
                    </label>
                </div>

                <div class="vx-sast-options">
                    <label class="vx-sast-option-card">
                        <input type="checkbox" wire:model="useLlm">
                        <span>
                            <strong>Gerar explicações com IA</strong>
                            <small>Ajuda a correlacionar evidências e explicar correções. Somente grupos selecionados de código são enviados ao serviço configurado.</small>
                        </span>
                    </label>
                    <label class="vx-sast-option-card is-caution">
                        <input type="checkbox" wire:model="skipSecretScan">
                        <span>
                            <strong>Não procurar credenciais expostas</strong>
                            <small>Reduz a cobertura e pode deixar senhas, tokens ou chaves sem detecção. Mantenha desmarcado salvo quando houver uma razão específica.</small>
                        </span>
                    </label>
                </div>
            </section>
        </div>

        <footer class="vx-sast-footer">
            <div class="vx-sast-footer__summary" aria-live="polite">
                <span class="vx-sast-chip"><i class="bi bi-layers"></i> <span x-text="profileLabel()">{{ $selectedProfileLabel }}</span></span>
                <span class="vx-sast-chip"><i class="bi bi-sliders"></i> <span x-text="failOnLabel()">{{ $selectedFailOnLabel }}</span></span>
                <span class="vx-sast-chip" :class="useLlm ? 'is-active' : ''"><i class="bi bi-stars"></i> <span x-text="'IA ' + (useLlm ? 'ativada' : 'desativada')">IA {{ $useLlm ? 'ativada' : 'desativada' }}</span></span>
                <span class="vx-sast-chip" :class="!skipSecretScan ? 'is-active' : 'is-muted'"><i class="bi bi-key"></i> <span x-text="'Credenciais ' + (skipSecretScan ? 'ignoradas' : 'incluídas')">Credenciais {{ $skipSecretScan ? 'ignoradas' : 'incluídas' }}</span></span>
            </div>
            <div class="vx-sast-footer__actions">
                <p class="vx-sast-footer__hint">Recomendado: auditoria completa, sem bloqueio e busca de credenciais ativada.</p>
                <button type="submit" class="ax-btn ax-btn-purple" @disabled(!$engineStatus['ready']) wire:loading.attr="disabled" wire:target="createAndRun">
                    <span wire:loading.remove wire:target="createAndRun"><i class="bi bi-play-fill"></i> Iniciar análise</span>
                    <span wire:loading wire:target="createAndRun"><span class="disc-spinner"></span> Analisando...</span>
                </button>
            </div>
        </footer>
    </form>
</section>

<div class="vx-sast-history">
    <div class="vx-sast-history__head">
        <h2>Histórico de análises</h2>
        <p>Consulte execuções anteriores, abra relatórios ou repita uma análise.</p>
    </div>

    <div class="ax-filter vx-crud-commandbar">
        <div class="ax-filter-input-wrap">
            <span class="ax-filter-icon"><i class="bi bi-search"></i></span>
            <input type="text" class="ax-filter-input" placeholder="Buscar por projeto, caminho, perfil ou status"
                   aria-label="Filtrar análises de código"
                   wire:model.live.debounce.300ms="search">
            @if($search)
                <button class="ax-filter-clear" wire:click="$set('search', '')" aria-label="Limpar filtro"><i class="bi bi-x"></i></button>
            @endif
        </div>
    </div>

    <div class="ax-table-wrap vx-crud-table-wrap vx-sast-table-wrap">
        <table class="ax-table ax-table-actions-sticky vx-crud-table">
            <thead>
                <tr>
                    <th>Projeto</th>
                    <th>Perfil</th>
                    <th>Achados</th>
                    <th>Status</th>
                    <th>Duração</th>
                    <th>Ações</th>
                </tr>
            </thead>
            <tbody>
                @forelse($scans as $scan)
                    @php
                        $counts = $scan->normalizedSeverityCounts();
                    @endphp
                    <tr wire:key="sast-{{ $scan->id }}">
                        <td class="vx-crud-primary-cell">
                            <div class="vx-crud-primary-line">
                                <span class="vx-crud-row-icon"><i class="bi bi-code-square"></i></span>
                                <span>{{ $scan->project_name }}</span>
                            </div>
                            <div class="vx-crud-secondary" title="{{ $scan->target_path }}">{{ \Illuminate\Support\Str::limit($scan->target_path, 74) }}</div>
                        </td>
                        <td>{{ $scan->profile_label }}</td>
                        <td>
                            <x-severity-indicators
                                :critical="$counts['critical']"
                                :high="$counts['high']"
                                :medium="$counts['medium']"
                                :low="$counts['low']"
                                :info="0"
                            />
                            @if($scan->needsReviewCount() > 0)
                                <div class="ax-status-sub">{{ $scan->needsReviewCount() }} para revisão</div>
                            @endif
                        </td>
                        <td>
                            <x-status-badge :status="$scan->status" :error="$scan->error_message" />
                            @if($scan->finished_at)
                                <div class="ax-status-sub">{{ $scan->finished_at->format('d/m/Y H:i:s') }}</div>
                            @endif
                        </td>
                        <td>{{ $scan->duration_label }}</td>
                        <td>
                            <div class="vx-crud-row-actions">
                                @if($scan->report_path)
                                    @php $sastLinks = app(\App\Services\Reports\ReportLinkService::class); @endphp
                                    <x-vx-report-actions
                                        :view-url="$sastLinks->sastViewUrl($scan)"
                                        :download-url="$sastLinks->sastDownloadHtmlUrl($scan)"
                                        :json-url="$sastLinks->sastDownloadJsonUrl($scan)"
                                        :sarif-url="$sastLinks->sastDownloadSarifUrl($scan)"
                                        view-label="Ver relatório #{{ $scan->id }}"
                                        download-label="Baixar HTML #{{ $scan->id }}"
                                    />
                                @endif
                                @if(in_array($scan->status, ['aguardando', 'falhou', 'cancelado']))
                                    <button type="button" wire:click="runScan({{ $scan->id }})" wire:loading.attr="disabled" wire:target="runScan({{ $scan->id }})" class="ax-btn-sm ax-btn-scan-outline" title="Executar novamente" aria-label="Executar análise #{{ $scan->id }}"><i class="bi bi-play-fill"></i></button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">
                            <div class="ax-empty">
                                <i class="bi bi-code-square"></i>
                                <div class="ax-empty-title">Nenhuma análise registrada.</div>
                                <div class="ax-empty-sub">Informe uma pasta de código autorizada para gerar o primeiro relatório.</div>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <div class="ax-pagination">
            <span class="ax-page-info">{{ $scans->total() > 0 ? $scans->firstItem().' até '.$scans->lastItem().' de '.$scans->total() : '0 resultados' }}</span>
            <div class="ax-page-nav">
                <button class="ax-page-arrow" aria-label="Página anterior" @if(!$scans->onFirstPage()) wire:click="previousPage" @endif @disabled($scans->onFirstPage()) wire:loading.attr="disabled" wire:target="previousPage"><i class="bi bi-chevron-left"></i></button>
                <span class="ax-page-num">{{ $scans->currentPage() }}</span>
                <button class="ax-page-arrow" aria-label="Próxima página" @if($scans->hasMorePages()) wire:click="nextPage" @endif @disabled(!$scans->hasMorePages()) wire:loading.attr="disabled" wire:target="nextPage"><i class="bi bi-chevron-right"></i></button>
            </div>
            <span class="ax-page-size">10 <i class="bi bi-caret-down-fill" style="font-size:10px"></i></span>
        </div>
    </div>
</div>
</div>
