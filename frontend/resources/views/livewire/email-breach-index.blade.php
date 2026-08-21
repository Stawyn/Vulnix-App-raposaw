<div class="vx-email-breach">
    @section('title', 'Vulnix - Exposição de e-mail')

    <div class="ax-toolbar vx-crud-header">
        <div class="vx-crud-heading">
            <a href="{{ route('dashboard') }}" wire:navigate class="ax-toolbar-back" aria-label="Voltar ao dashboard"><i class="bi bi-chevron-left"></i></a>
            <div>
                <h1 class="ax-toolbar-title" style="display: inline-flex; align-items: center; gap: 8px;">
                    Exposição de e-mail
                    <span class="vx-hint" tabindex="0" aria-label="Sobre exposição de e-mail" aria-describedby="hint-email-breach-about">
                        ?
                        <span class="vx-hint-bubble vx-hint-bubble-bottom" role="tooltip" id="hint-email-breach-about" style="width: 360px;">
                            Verifica se um e-mail apareceu em vazamentos públicos conhecidos.<br><br>
                            Só o endereço informado é usado na consulta. O Vulnix não armazena o e-mail após exibir o resultado.
                        </span>
                    </span>
                </h1>
                <p>Verifique vazamentos e incidentes de segurança de contas de e-mail corporativas ou pessoais.</p>
            </div>
        </div>
    </div>

    <section class="vx-panel vx-email-breach-search">
        <div class="vx-panel-header">
            <div>
                <h2 class="vx-panel-title">Consultar vazamentos</h2>
                <p class="vx-panel-subtitle">Digite um e-mail corporativo ou pessoal para ver incidentes e dados expostos.</p>
            </div>
        </div>
        <div class="vx-panel-body">
            <form wire:submit.prevent="checkEmail" class="vx-email-breach-form">
                <label class="vx-email-breach-form__label" for="vx-email-breach-input">E-mail</label>
                <div class="vx-email-breach-form__row">
                    <div class="vx-email-breach-form__input-wrap">
                        <i class="bi bi-envelope" aria-hidden="true"></i>
                        <input
                            id="vx-email-breach-input"
                            type="email"
                            wire:model.live.debounce.300ms="email"
                            class="vx-email-breach-form__input"
                            placeholder="nome@empresa.com"
                            autocomplete="email"
                            inputmode="email"
                            @disabled($loading)
                            required
                        >
                    </div>
                    <button type="submit" class="ax-btn ax-btn-purple vx-email-breach-form__submit" @disabled($loading)>
                        @if($loading)
                            <span class="vx-inline-spinner" aria-hidden="true"></span>
                            Consultando…
                        @else
                            <i class="bi bi-search" aria-hidden="true"></i>
                            Verificar
                        @endif
                    </button>
                </div>
                @error('email')
                    <p class="vx-form-error" role="alert">{{ $message }}</p>
                @enderror
                @if($error !== '')
                    <div class="vx-alert vx-alert--danger" role="alert">{{ $error }}</div>
                @endif
            </form>
        </div>
    </section>

    @if($result)
        @php
            $pwned = (bool) ($result['pwned'] ?? false);
            $breachCount = (int) ($result['breach_count'] ?? 0);
            $pasteCount = (int) ($result['paste_count'] ?? 0);
            $riskScore = $result['risk_score'] ?? null;
            $breaches = is_array($result['breaches'] ?? null) ? $result['breaches'] : [];
            $maskedEmail = $result['email'] ?? $email;
            $bSearch = trim(mb_strtolower($breachSearch));
            $yFrom = (int) $yearFrom;
            $yTo = (int) $yearTo;
            $filteredBreaches = array_values(array_filter($breaches, function ($breach) use ($bSearch, $yFrom, $yTo) {
                if ($bSearch !== '') {
                    $haystack = mb_strtolower(($breach['name'] ?? '') . ' ' . ($breach['domain'] ?? '') . ' ' . ($breach['description'] ?? ''));
                    if (! str_contains($haystack, $bSearch)) {
                        return false;
                    }
                }
                if ($yFrom > 0 || $yTo > 0) {
                    preg_match('/\d{4}/', (string) ($breach['date'] ?? ''), $match);
                    $year = isset($match[0]) ? (int) $match[0] : 0;
                    if ($year === 0 || ($yFrom > 0 && $year < $yFrom) || ($yTo > 0 && $year > $yTo)) {
                        return false;
                    }
                }

                return true;
            }));
            $filteredBreaches = $this->sortBreaches($filteredBreaches);
        @endphp

        <section class="vx-panel vx-email-breach-result {{ $pwned ? 'is-pwned' : 'is-clean' }}" aria-live="polite">
            <div class="vx-panel-header">
                <div class="vx-email-breach-result__summary">
                    <span class="vx-email-breach-result__icon" aria-hidden="true">
                        <i class="bi {{ $pwned ? 'bi-shield-exclamation' : 'bi-shield-check' }}"></i>
                    </span>
                    <div>
                        <h2 class="vx-panel-title">
                            @if($pwned)
                                Exposição encontrada
                            @else
                                Nenhum vazamento conhecido
                            @endif
                        </h2>
                        <p class="vx-panel-subtitle">
                            Resultado para <strong>{{ $maskedEmail }}</strong>
                        </p>
                    </div>
                </div>
                <button type="button" class="ax-btn ax-btn-purple-outline" wire:click="clearResult">Nova consulta</button>
            </div>

            <div class="vx-panel-body">
                <div class="vx-email-breach-stats">
                    <div class="vx-email-breach-stat">
                        <span class="vx-email-breach-stat__value">{{ $breachCount }}</span>
                        <span class="vx-email-breach-stat__label">Vazamentos</span>
                    </div>
                    <div class="vx-email-breach-stat">
                        <span class="vx-email-breach-stat__value">{{ $pasteCount }}</span>
                        <span class="vx-email-breach-stat__label">Pastes públicos</span>
                    </div>
                    @if($riskScore !== null)
                        <div class="vx-email-breach-stat">
                            <span class="vx-email-breach-stat__value">{{ $riskScore }}</span>
                            <span class="vx-email-breach-stat__label">Pontuação de risco</span>
                        </div>
                    @endif
                </div>

                @if($pwned && count($breaches) > 0)
                    <div class="vx-email-breach-filter">
                        <div class="ax-filter-input-wrap vx-email-breach-filter__search">
                            <span class="ax-filter-icon"><i class="bi bi-search" aria-hidden="true"></i></span>
                            <input type="text" class="ax-filter-input" placeholder="Buscar incidente, domínio ou descrição"
                                   aria-label="Filtrar vazamentos" wire:model.live.debounce.250ms="breachSearch">
                            @if($breachSearch !== '')
                                <button class="ax-filter-clear" wire:click="$set('breachSearch', '')" aria-label="Limpar busca"><i class="bi bi-x" aria-hidden="true"></i></button>
                            @endif
                        </div>
                        <div class="vx-filter-daterange" role="group" aria-label="Filtrar por ano">
                            <input type="number" class="vx-filter-date vx-filter-year" wire:model.live.debounce.400ms="yearFrom"
                                   placeholder="Ano de" aria-label="Ano inicial" inputmode="numeric" min="1990" max="2100">
                            <span class="vx-filter-date-sep" aria-hidden="true">até</span>
                            <input type="number" class="vx-filter-date vx-filter-year" wire:model.live.debounce.400ms="yearTo"
                                   placeholder="Ano até" aria-label="Ano final" inputmode="numeric" min="1990" max="2100">
                        </div>
                        <x-vx-sort-button :sort="$sortBy" :dir="$sortDir"
                            :options="\App\Livewire\EmailBreachIndex::SORT_OPTIONS"
                            aria-label="Ordenação dos vazamentos" />
                    </div>

                    @if(count($filteredBreaches) === 0)
                        <p class="vx-email-breach-note">Nenhum vazamento corresponde ao filtro.
                            <button type="button" class="vx-linklike" wire:click="$set('breachSearch', ''); $set('yearFrom', ''); $set('yearTo', '')">Limpar filtro</button>
                        </p>
                    @else
                    <div class="vx-email-breach-table-wrap">
                        <table class="ax-table vx-email-breach-table">
                            <thead>
                                <tr>
                                    <th scope="col">Incidente</th>
                                    <th scope="col">Domínio</th>
                                    <th scope="col">Ano</th>
                                    <th scope="col">Dados expostos</th>
                                    <th scope="col">Registros</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($filteredBreaches as $breach)
                                    @php
                                        $name = (string) ($breach['name'] ?? 'Desconhecido');
                                        $domain = (string) ($breach['domain'] ?? '—');
                                        $date = (string) ($breach['date'] ?? '—');
                                        $records = (int) ($breach['records'] ?? 0);
                                        $classes = is_array($breach['data_classes'] ?? null) ? $breach['data_classes'] : [];
                                        $description = (string) ($breach['description'] ?? '');
                                    @endphp
                                    <tr>
                                        <td>
                                            <div class="vx-email-breach-incident">
                                                <strong>{{ $name }}</strong>
                                                @if($description !== '')
                                                    <p class="vx-email-breach-incident__desc">{{ \Illuminate\Support\Str::limit($description, 180) }}</p>
                                                @endif
                                            </div>
                                        </td>
                                        <td>{{ $domain !== '' ? $domain : '—' }}</td>
                                        <td>{{ $date !== '' ? $date : '—' }}</td>
                                        <td>
                                            @if(count($classes) > 0)
                                                <div class="vx-email-breach-tags">
                                                    @foreach(array_slice($classes, 0, 4) as $class)
                                                        <span class="vx-tag">{{ $class }}</span>
                                                    @endforeach
                                                    @if(count($classes) > 4)
                                                        <span class="vx-tag vx-tag--muted">+{{ count($classes) - 4 }}</span>
                                                    @endif
                                                </div>
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td>{{ $records > 0 ? number_format($records, 0, ',', '.') : '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @endif
                @elseif($pwned)
                    <p class="vx-email-breach-note">Há indícios de exposição (pastes ou metadados), mas sem detalhes adicionais de incidentes.</p>
                @else
                    <p class="vx-email-breach-note is-clean">
                        Este endereço não consta nas bases consultadas. Isso não garante que nunca foi exposto — apenas que não há registro público conhecido.
                    </p>
                @endif

                <footer class="vx-email-breach-attribution">
                    <p>{{ $result['attribution'] ?? 'Dados agregados de bases públicas de vazamentos. O endereço consultado não é armazenado pelo Vulnix.' }}</p>
                </footer>
            </div>
        </section>
    @endif
</div>
