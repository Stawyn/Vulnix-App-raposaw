<!DOCTYPE html>
<html lang="pt-BR" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Vulnix - Plataforma de análise de vulnerabilidades">
    <meta name="color-scheme" content="light dark">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Vulnix')</title>

    {{-- Apply saved theme before CSS loads to avoid flash --}}
    <script>
        (function () {
            const t = localStorage.getItem('vulnix-theme');
            document.documentElement.dataset.theme = t === 'dark' ? 'dark' : 'light';
        })();
    </script>

    {{-- Bootstrap Icons --}}
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    {{-- Google Fonts: Inter --}}
    <link href="https://fonts.googleapis.com/css2?family=Inter:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;1,400&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @livewireStyles
</head>
<body>
    <a href="#main-content" class="vx-skip-link">Pular para o conteúdo</a>

    {{-- ═══════════════════════════════════════════════════════
         TITLEBAR — drag area unificada: logo + controles
         ════════════════════════════════════════════════════ --}}
    <div class="ax-titlebar" role="banner">

        {{-- Esquerda: logo + nome --}}
        <div class="ax-tb-brand">
            <a href="{{ route('dashboard') }}" wire:navigate.hover class="ax-tb-brand-link" aria-label="Ir ao painel principal">
                <img src="{{ Vite::asset('resources/images/logo.png') }}" alt="" class="ax-tb-brand-logo" aria-hidden="true">
                <span class="ax-tb-brand-name">Vulnix</span>
                <span class="ax-tb-brand-divider" aria-hidden="true"></span>
                <span class="ax-tb-brand-sub">Scanner de Vulnerabilidades</span>
            </a>
        </div>

        {{-- Direita: status + tema + separador + controles da janela --}}
        <div class="ax-tb-right">
            @persist('backend-status-badge')
                <livewire:backend-status-badge />
            @endpersist

            <button type="button" class="ax-theme-toggle" data-theme-toggle
                    title="Alternar tema" aria-label="Alternar tema claro/escuro">
                <i class="bi bi-moon-stars" data-theme-icon aria-hidden="true"></i>
                <span data-theme-label>Escuro</span>
            </button>

            <div class="ax-tb-sep" aria-hidden="true"></div>

            <button type="button" class="ax-wc"
                    data-window-action="minimize"
                    data-window-action-url="{{ route('native.window.minimize') }}"
                    title="Minimizar" aria-label="Minimizar janela">
                <i class="bi bi-dash" aria-hidden="true"></i>
            </button>
            <button type="button" class="ax-wc"
                    data-window-action="maximize"
                    data-window-action-url="{{ route('native.window.maximize') }}"
                    title="Maximizar" aria-label="Maximizar janela">
                <i class="bi bi-square" aria-hidden="true"></i>
            </button>
            <button type="button" class="ax-wc ax-wc-close"
                    data-window-action="close"
                    data-window-action-url="{{ route('native.window.close') }}"
                    title="Fechar" aria-label="Fechar janela">
                <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
        </div>
    </div>

    {{-- ═══════════════════════════════════════════════════════
         LAYOUT
         ════════════════════════════════════════════════════ --}}
    <div class="ax-layout">

        {{-- ═══ SIDEBAR ═══ --}}
        <aside class="ax-sidebar" aria-label="Menu de navegação">
            <nav class="ax-nav">
                <ul class="ax-nav-list">

                    {{-- Painel principal --}}
                    <li class="ax-nav-section">
                        <a href="{{ route('dashboard') }}" wire:navigate.hover
                           class="ax-nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                            <i class="bi bi-grid-3x3-gap" aria-hidden="true"></i>
                            <span>Painel</span>
                        </a>
                    </li>

                    {{-- Análise --}}
                    <li class="ax-nav-section">
                        <span class="ax-nav-section-label">Análise</span>

                        <div class="ax-nav-item-wrap">
                            <a href="{{ route('discovery') }}" wire:navigate.hover
                               class="ax-nav-link {{ request()->routeIs('discovery') ? 'active' : '' }}">
                                <i class="bi bi-search" aria-hidden="true"></i>
                                <span>Descoberta</span>
                            </a>
                            <span class="ax-nav-tooltip">Encontre hosts e portas dentro do seu escopo autorizado</span>
                        </div>

                        <div class="ax-nav-item-wrap">
                            <a href="{{ route('targets.index') }}" wire:navigate.hover
                               class="ax-nav-link {{ request()->routeIs('targets.*') ? 'active' : '' }}">
                                <i class="bi bi-bullseye" aria-hidden="true"></i>
                                <span>Alvos</span>
                            </a>
                            <span class="ax-nav-tooltip">Sites, APIs e servidores para analisar</span>
                        </div>

                        <div class="ax-nav-item-wrap">
                            @php
                                $_scansAtivos = \Illuminate\Support\Facades\Cache::remember(
                                    'vulnix:ui:sidebar:active-scans',
                                    5,
                                    fn () => \App\Models\Scan::where('status', 'em_progresso')->count()
                                );
                            @endphp
                            <a href="{{ route('scans.index') }}" wire:navigate.hover
                               class="ax-nav-link {{ request()->routeIs('scans.*') ? 'active' : '' }}">
                                <i class="bi bi-broadcast" aria-hidden="true"></i>
                                <span>Varreduras</span>
                                @if($_scansAtivos > 0)
                                    <span class="ax-nav-badge ax-nav-badge--live" aria-label="{{ $_scansAtivos }} em andamento">{{ $_scansAtivos > 99 ? '99+' : $_scansAtivos }}</span>
                                @endif
                            </a>
                            <span class="ax-nav-tooltip">Análises de segurança em execução e concluídas</span>
                        </div>

                        <div class="ax-nav-item-wrap">
                            <span class="ax-nav-link ax-nav-link-soon" aria-disabled="true" title="Em desenvolvimento">
                                <i class="bi bi-code-square" aria-hidden="true"></i>
                                <span>SAST</span>
                                <span class="ax-nav-soon-badge">Em progresso</span>
                            </span>
                            <span class="ax-nav-tooltip">Análise estática de código — recurso em desenvolvimento</span>
                        </div>

                        <div class="ax-nav-item-wrap">
                            <a href="{{ route('email-breach.index') }}" wire:navigate.hover
                               class="ax-nav-link {{ request()->routeIs('email-breach.*') ? 'active' : '' }}">
                                <i class="bi bi-envelope-exclamation" aria-hidden="true"></i>
                                <span>Exposição de e-mail</span>
                            </a>
                            <span class="ax-nav-tooltip">Verifique se um e-mail apareceu em vazamentos públicos</span>
                        </div>
                    </li>

                    {{-- Resultados --}}
                    <li class="ax-nav-section">
                        <span class="ax-nav-section-label">Resultados</span>

                        <div class="ax-nav-item-wrap">
                            @php
                                $_vulnsAbertos = \Illuminate\Support\Facades\Cache::remember(
                                    'vulnix:ui:sidebar:open-vulns',
                                    15,
                                    fn () => \App\Models\Vulnerabilidade::where('status', 'aberto')->count()
                                );
                            @endphp
                            <a href="{{ route('vulnerabilities.index') }}" wire:navigate.hover
                               class="ax-nav-link {{ request()->routeIs('vulnerabilities.*') ? 'active' : '' }}">
                                <i class="bi bi-shield-exclamation" aria-hidden="true"></i>
                                <span>Vulnerabilidades</span>
                                @if($_vulnsAbertos > 0)
                                    <span class="ax-nav-badge ax-nav-badge--alert" aria-label="{{ $_vulnsAbertos }} em aberto">{{ $_vulnsAbertos > 99 ? '99+' : $_vulnsAbertos }}</span>
                                @endif
                            </a>
                            <span class="ax-nav-tooltip">Problemas de segurança encontrados nas análises</span>
                        </div>

                        <div class="ax-nav-item-wrap">
                            <a href="{{ route('reports.index') }}" wire:navigate.hover
                               class="ax-nav-link {{ request()->routeIs('reports.*') ? 'active' : '' }}">
                                <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                                <span>Relatórios</span>
                            </a>
                            <span class="ax-nav-tooltip">Relatórios de varredura (Técnico e Executivo)</span>
                        </div>
                    </li>

                </ul>
            </nav>

            {{-- Launcher da Assistência de IA — fixo, acima do campo de usuário --}}
            <div class="ax-sidebar-assistant">
                <button
                    type="button"
                    id="vx-copilot-sidebar-trigger"
                    class="ax-account-trigger ax-assistant-trigger"
                    aria-label="Abrir Assistente Vulnix"
                    title="Abrir Assistente Vulnix"
                >
                    <span class="ax-account-avatar ax-assistant-avatar" aria-hidden="true">
                        <i class="bi bi-stars"></i>
                    </span>
                    <span class="ax-account-name">Assistente</span>
                    <i class="bi bi-chevron-right ax-account-chevron" aria-hidden="true"></i>
                </button>
            </div>

            @auth
                <div
                    class="ax-sidebar-account {{ request()->routeIs('settings') ? 'is-active' : '' }}"
                    x-data="{ open: false }"
                    x-on:click.outside="open = false"
                    x-on:keydown.escape.window="if (open) { open = false; $nextTick(() => $refs.accountTrigger.focus()) }"
                >
                    <button
                        type="button"
                        class="ax-account-trigger"
                        x-ref="accountTrigger"
                        x-on:click="open = !open"
                        x-bind:aria-expanded="open.toString()"
                        aria-controls="ax-account-panel"
                        aria-haspopup="true"
                        aria-label="Abrir menu da conta de {{ auth()->user()->name }}"
                    >
                        <span class="ax-account-avatar" aria-hidden="true">
                            <i class="bi bi-person"></i>
                        </span>
                        <span class="ax-account-name">{{ \Illuminate\Support\Str::limit(auth()->user()->name, 22) }}</span>
                        <i class="bi bi-chevron-up ax-account-chevron" aria-hidden="true"></i>
                    </button>

                    <div
                        id="ax-account-panel"
                        class="ax-account-panel"
                        x-show="open"
                        x-cloak
                        role="group"
                        aria-label="Opções da conta"
                    >
                        <div class="ax-account-email" title="{{ auth()->user()->email }}">
                            {{ \Illuminate\Support\Str::limit(auth()->user()->email, 32) }}
                        </div>

                        <a
                            href="{{ route('settings') }}"
                            wire:navigate.hover
                            class="ax-account-action {{ request()->routeIs('settings') ? 'active' : '' }}"
                            x-on:click="open = false"
                        >
                            <i class="bi bi-gear-fill" aria-hidden="true"></i>
                            <span>Configurações</span>
                        </a>

                        <form method="POST" action="{{ route('auth.logout') }}" class="ax-account-logout-form">
                            @csrf
                            <button type="submit" class="ax-account-action ax-account-action-danger">
                                <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                                <span>Sair</span>
                            </button>
                        </form>
                    </div>
                </div>
            @endauth
        </aside>

        {{-- ═══ CONTEÚDO PRINCIPAL ═══ --}}
        <main class="ax-content" id="main-content" tabindex="-1">
            {{ $slot }}
        </main>

    </div>

    {{-- ═══════════════════════════════════════════════════════
         SISTEMA DE TOAST — notificações flutuantes
         ════════════════════════════════════════════════════ --}}
    <div
        class="vx-toast-container"
        x-data="vxToasts()"
        x-on:toast.window="add($event.detail)"
        x-on:toast-success.window="add({ message: $event.detail.message ?? $event.detail, type: 'success' })"
        x-on:toast-error.window="add({ message: $event.detail.message ?? $event.detail, type: 'error' })"
        x-on:toast-warning.window="add({ message: $event.detail.message ?? $event.detail, type: 'warning' })"
        x-on:toast-info.window="add({ message: $event.detail.message ?? $event.detail, type: 'info' })"
        aria-live="polite"
        aria-atomic="false"
        aria-label="Notificações"
    >
        <template x-for="t in toasts" :key="t.id">
            <div
                class="vx-toast"
                :class="'vx-toast-' + t.type"
                x-show="t.visible"
                x-transition:leave.duration.200ms
            >
                <span class="vx-toast-icon" aria-hidden="true">
                    <i :class="{
                        'bi bi-check-lg': t.type === 'success',
                        'bi bi-x-lg':     t.type === 'error',
                        'bi bi-exclamation': t.type === 'warning',
                        'bi bi-info':     t.type === 'info'
                    }"></i>
                </span>
                <span class="vx-toast-msg" x-text="t.message" role="status"></span>
                <button class="vx-toast-close" @click="dismiss(t.id)" aria-label="Fechar notificação">
                    <i class="bi bi-x" aria-hidden="true"></i>
                </button>
            </div>
        </template>
    </div>

    {{-- Definido antes do @livewireScripts para que Alpine encontre a função no x-data --}}
    <script>
        function vxToasts() {
            return {
                toasts: [],
                add(detail) {
                    if (!detail || !detail.message) return;
                    const id = Date.now() + Math.random();
                    this.toasts.push({ id, message: detail.message, type: detail.type || 'success', visible: true });
                    setTimeout(() => this.dismiss(id), 4500);
                },
                dismiss(id) {
                    const t = this.toasts.find(t => t.id === id);
                    if (t) t.visible = false;
                    setTimeout(() => { this.toasts = this.toasts.filter(t => t.id !== id); }, 220);
                }
            };
        }

        function vxBulkSelectTable(pageIds) {
            return {
                pageIds: (pageIds ?? []).map(String),
                init() {
                    this.$watch('selected', () => this.$nextTick(() => this.syncAllCheckboxVisuals()));
                    this.$nextTick(() => this.syncAllCheckboxVisuals());

                    const tbody = this.$el?.querySelector('tbody');
                    if (this.$el && typeof MutationObserver !== 'undefined') {
                        this._vxBulkSelectObserver = new MutationObserver(() => {
                            this.$nextTick(() => this.syncAllCheckboxVisuals());
                        });
                        this._vxBulkSelectObserver.observe(this.$el, { childList: true, subtree: true });
                    }

                    this._vxBulkSelectOnMorph = () => {
                        if (!this.$el?.isConnected) {
                            return;
                        }
                        this.$nextTick(() => this.syncAllCheckboxVisuals());
                    };
                    document.addEventListener('livewire:navigated', this._vxBulkSelectOnMorph);
                },
                destroy() {
                    this._vxBulkSelectObserver?.disconnect();
                    if (this._vxBulkSelectOnMorph) {
                        document.removeEventListener('livewire:navigated', this._vxBulkSelectOnMorph);
                    }
                },
                asStrings(list) {
                    return (list ?? []).map((value) => String(value));
                },
                isRowChecked(id) {
                    return this.asStrings(this.selected).includes(String(id));
                },
                allOnPageSelected() {
                    const selected = this.asStrings(this.selected);
                    return this.pageIds.length > 0 && this.pageIds.every((id) => selected.includes(id));
                },
                syncAllCheckboxVisuals() {
                    const root = this.$el;
                    if (!root) {
                        return;
                    }

                    const selected = this.asStrings(this.selected);
                    const selectedOnPage = selected.filter((id) => this.pageIds.includes(id)).length;
                    const allSelected = this.allOnPageSelected();

                    const header = root.querySelector('thead input[type="checkbox"]');
                    if (header) {
                        header.indeterminate = false;
                        header.checked = allSelected;
                        header.indeterminate = selectedOnPage > 0 && !allSelected;
                    }

                    root.querySelectorAll('tbody input[type="checkbox"][data-vx-select-id]').forEach((input) => {
                        input.checked = selected.includes(String(input.dataset.vxSelectId));
                    });
                },
                toggleRow(id) {
                    id = String(id);
                    const current = this.asStrings(this.selected);
                    this.selected = this.isRowChecked(id)
                        ? current.filter((value) => value !== id)
                        : [...current, id];
                    this.$nextTick(() => this.syncAllCheckboxVisuals());
                },
                toggleAllOnPage() {
                    const current = this.asStrings(this.selected);
                    this.selected = this.allOnPageSelected()
                        ? current.filter((id) => !this.pageIds.includes(id))
                        : [...new Set([...current, ...this.pageIds])];
                    this.$nextTick(() => this.syncAllCheckboxVisuals());
                },
            };
        }
    </script>

    {{-- discHostStatus: bolinha de status contínua para hosts descobertos --}}
    <script>
        function discDomainAccordion(domain, initiallyOpen) {
            window.__discExpandedDomains = window.__discExpandedDomains || new Set();

            return {
                domain,
                open: window.__discExpandedDomains.has(domain) || Boolean(initiallyOpen),

                init() {
                    if (this.open) {
                        window.__discExpandedDomains.add(this.domain);
                    }
                },

                toggle() {
                    this.open = !this.open;
                    if (this.open) {
                        window.__discExpandedDomains.add(this.domain);
                    } else {
                        window.__discExpandedDomains.delete(this.domain);
                    }
                }
            };
        }
    </script>

    <script>
        function discHostStatus(url, intervalMs) {
            intervalMs = intervalMs || 30000;
            window.__discHostStatusCache = window.__discHostStatusCache || new Map();
            return {
                url:        url,
                status:     'idle',   // idle | checking | online | offline
                _timer:     null,
                _initial:   null,
                _ctrl:      null,
                _timeoutMs: 1800,

                get statusLabel() {
                    if (this.status === 'checking') return 'Verificando…';
                    if (this.status === 'online')   return 'Online ✓';
                    if (this.status === 'offline')  return 'Offline / inacessível';
                    return 'Aguardando verificação';
                },

                startPolling(options) {
                    options = options || {};
                    this._timeoutMs = options.timeoutMs || this._timeoutMs;

                    const cached = window.__discHostStatusCache.get(this.url);
                    if (cached && Date.now() - cached.at < intervalMs) {
                        this.status = cached.status;
                    }

                    const delayMs = options.delayMs || 0;
                    const shouldCheckNow = options.immediate !== false || delayMs > 0 || !cached;
                    if (shouldCheckNow) {
                        this._initial = setTimeout(() => this.check(), delayMs);
                    }

                    this._timer = setInterval(() => this.check(), intervalMs);
                },

                check() {
                    if (this._ctrl) { try { this._ctrl.abort(); } catch(e){} }
                    this._ctrl = new AbortController();
                    this.status = 'checking';
                    const abort = setTimeout(() => this._ctrl.abort(), this._timeoutMs);
                    fetch(this.url, { method: 'HEAD', mode: 'no-cors', signal: this._ctrl.signal })
                        .then(() => {
                            clearTimeout(abort);
                            this.status = 'online';
                            window.__discHostStatusCache.set(this.url, { status: this.status, at: Date.now() });
                        })
                        .catch(() => {
                            clearTimeout(abort);
                            this.status = 'offline';
                            window.__discHostStatusCache.set(this.url, { status: this.status, at: Date.now() });
                        });
                },

                destroy() {
                    if (this._initial) clearTimeout(this._initial);
                    if (this._timer) clearInterval(this._timer);
                    if (this._ctrl)  try { this._ctrl.abort(); } catch(e){}
                }
            };
        }
    </script>

    @livewireScripts

    {{-- Converte session flash em toast --}}
    @if(session('success') || session('error') || session('warning') || session('info'))
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            setTimeout(function () {
                @if(session('success'))
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: @json(session('success')), type: 'success' } }));
                @endif
                @if(session('error'))
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: @json(session('error')), type: 'error' } }));
                @endif
                @if(session('warning'))
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: @json(session('warning')), type: 'warning' } }));
                @endif
                @if(session('info'))
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: @json(session('info')), type: 'info' } }));
                @endif
            }, 150);
        });
    </script>
    @endif

    <script>
        // ── Tema claro/escuro ──────────────────────────────────────────────
        (function () {
            const root   = document.documentElement;
            const toggle = document.querySelector('[data-theme-toggle]');
            const icon   = document.querySelector('[data-theme-icon]');
            const label  = document.querySelector('[data-theme-label]');

            function applyTheme(theme) {
                const t = theme === 'dark' ? 'dark' : 'light';
                root.dataset.theme = t;
                root.style.colorScheme = t;
                document.body?.classList.toggle('is-dark-theme', t === 'dark');
                localStorage.setItem('vulnix-theme', t);
                if (icon)  icon.className    = t === 'dark' ? 'bi bi-sun'        : 'bi bi-moon-stars';
                if (label) label.textContent  = t === 'dark' ? 'Claro'           : 'Escuro';
                window.dispatchEvent(new CustomEvent('vulnix-theme-change', { detail: { theme: t } }));
            }

            applyTheme(root.dataset.theme || 'light');
            toggle?.addEventListener('click', () => applyTheme(root.dataset.theme === 'dark' ? 'light' : 'dark'));
        })();
    </script>

    <script>
        // ── Controles da janela Electron ───────────────────────────────────
        (function () {
            const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            document.querySelectorAll('[data-window-action]').forEach(btn => {
                btn.addEventListener('click', async () => {
                    const url    = btn.dataset.windowActionUrl;
                    const action = btn.dataset.windowAction;
                    if (!url) return;
                    try {
                        await fetch(url, {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': token,
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                        });
                        if (action === 'close') window.close();
                    } catch {
                        if (action === 'close') window.close();
                    }
                });
            });
        })();
    </script>

    <script>
        // Foco acessível para modais Livewire renderizados dinamicamente.
        (function () {
            const focusableSelector = [
                'a[href]',
                'button:not([disabled])',
                'input:not([disabled])',
                'select:not([disabled])',
                'textarea:not([disabled])',
                '[tabindex]:not([tabindex="-1"])'
            ].join(',');
            let activeDialog = null;

            function visibleDialog() {
                const dialogs = Array.from(document.querySelectorAll('.disc-modal[role="dialog"]'));
                return dialogs.filter(dialog => dialog.getClientRects().length > 0).pop() || null;
            }

            function focusables(dialog) {
                return Array.from(dialog.querySelectorAll(focusableSelector))
                    .filter(el => el instanceof HTMLElement && el.getClientRects().length > 0);
            }

            function focusDialog(dialog) {
                const preferred = dialog.querySelector('[data-modal-initial-focus]');
                const target = preferred || focusables(dialog)[0] || dialog;
                if (target instanceof HTMLElement) {
                    target.focus({ preventScroll: true });
                }
            }

            const observer = new MutationObserver(() => {
                const dialog = visibleDialog();
                if (dialog && dialog !== activeDialog) {
                    activeDialog = dialog;
                    setTimeout(() => focusDialog(dialog), 0);
                } else if (!dialog) {
                    activeDialog = null;
                }
            });

            observer.observe(document.body, { childList: true, subtree: true });
            activeDialog = visibleDialog();
            if (activeDialog) {
                setTimeout(() => focusDialog(activeDialog), 0);
            }

            document.addEventListener('keydown', event => {
                const dialog = visibleDialog();
                if (!dialog) return;

                if (event.key === 'Escape') {
                    const close = dialog.querySelector('[data-modal-close]');
                    if (close instanceof HTMLElement) {
                        event.preventDefault();
                        close.click();
                    }
                    return;
                }

                if (event.key !== 'Tab') return;

                const items = focusables(dialog);
                if (items.length === 0) {
                    event.preventDefault();
                    dialog.focus({ preventScroll: true });
                    return;
                }

                const first = items[0];
                const last = items[items.length - 1];

                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus({ preventScroll: true });
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus({ preventScroll: true });
                }
            });

            document.addEventListener('focusin', event => {
                const dialog = visibleDialog();
                if (!dialog || dialog.contains(event.target)) return;
                focusDialog(dialog);
            });
        })();
    </script>

    @stack('scripts')

    <script>
        // Reset scroll position of main content area on wire:navigate page change
        document.addEventListener('livewire:navigated', () => {
            document.querySelector('.ax-content')?.scrollTo({ top: 0, behavior: 'instant' });
        });
    </script>

    {{-- Indicador global passivo: informa atividade sem bloquear a interface. --}}
    <div id="global-loading-bar" class="global-loading-bar" aria-hidden="true"></div>

    <style>
        .global-loading-bar {
            position: fixed;
            top: 0;
            left: 0;
            height: 3px;
            width: 100%;
            background: var(--vx-brand-coral);
            z-index: 99999;
            opacity: 0;
            transform: scaleX(0);
            transform-origin: left;
            transition: transform 0.18s ease-out, opacity 0.12s ease-out;
            pointer-events: none;
        }
        .global-loading-bar.is-loading {
            opacity: 1;
            transform: scaleX(0.72);
        }
        .global-loading-bar.is-finishing {
            opacity: 1;
            transform: scaleX(1);
        }
    </style>

    <script>
        (() => {
        const installVulnixNavigationCoordinator = () => {
            if (!window.Livewire) {
                return;
            }

            if (window.__vulnixNavigationCoordinatorInstalled) {
                return;
            }

            window.__vulnixNavigationCoordinatorInstalled = true;

            const bar = document.getElementById('global-loading-bar');
            const userActionSelector = [
                '[wire\\:click]',
                '[wire\\:submit]',
                'button[type="submit"]',
                'form[wire\\:submit]',
            ].join(',');
            const appNavigationSelector = [
                '.ax-nav a[wire\\:navigate]',
                '.ax-nav a[wire\\:navigate\\.hover]',
                '.ax-tb-brand-link[wire\\:navigate]',
                '.ax-tb-brand-link[wire\\:navigate\\.hover]',
            ].join(',');
            const NAVIGATION_COALESCE_MS = 0;
            const USER_ACTIVITY_BAR_DELAY_MS = 45;
            let lastUserActionAt = 0;
            let pendingUserRequests = 0;
            let showTimer = null;
            let resetTimer = null;
            let desiredHref = null;
            let navigationEpoch = 0;
            let hasCoordinatorNavigationInFlight = false;
            let coalesceTimer = null;
            let watchdogTimer = null;

            const markUserAction = (event) => {
                if (!event.target.closest(userActionSelector)) {
                    return;
                }

                lastUserActionAt = Date.now();
            };

            document.addEventListener('pointerdown', markUserAction, true);
            document.addEventListener('submit', markUserAction, true);
            document.addEventListener('keydown', (event) => {
                if (!['Enter', ' '].includes(event.key)) {
                    return;
                }

                markUserAction(event);
            }, true);

            const comparableHref = (href) => {
                try {
                    const url = new URL(href, window.location.href);
                    url.hash = '';
                    return url.href;
                } catch (_) {
                    return href;
                }
            };

            const isSameHref = (first, second) => comparableHref(first) === comparableHref(second);

            const normalizePath = (href) => {
                try {
                    const path = new URL(href, window.location.href).pathname.replace(/\/$/, '');
                    return path === '' ? '/' : path;
                } catch (_) {
                    return href;
                }
            };

            const syncActiveNavFromUrl = (preferredLink = null) => {
                const current = normalizePath(window.location.href);
                let activeLink = preferredLink;

                if (!activeLink) {
                    document.querySelectorAll(appNavigationSelector).forEach((link) => {
                        const path = normalizePath(link.href);
                        const matches = path === '/'
                            ? current === '/'
                            : current === path || current.startsWith(`${path}/`);

                        if (matches) {
                            activeLink = link;
                        }
                    });
                }

                document.querySelectorAll('.ax-nav-link').forEach((link) => {
                    const isActive = activeLink && link === activeLink;
                    link.classList.toggle('active', Boolean(isActive));
                    link.toggleAttribute('data-current', Boolean(isActive));
                });
            };

            const prefetchSidebarRoutes = () => {
                document.querySelectorAll(appNavigationSelector).forEach((link) => {
                    link.dispatchEvent(new MouseEvent('mouseenter', { bubbles: true }));
                });
            };

            const setPendingNavigation = () => {
                // Navegacao sem indicadores visuais de carregamento no menu/conteudo.
            };

            const clearNavigationState = () => {
                clearTimeout(coalesceTimer);
                clearTimeout(watchdogTimer);
                desiredHref = null;
                hasCoordinatorNavigationInFlight = false;
                setPendingNavigation(null);
            };

            const armNavigationWatchdog = (epoch) => {
                clearTimeout(watchdogTimer);
                watchdogTimer = setTimeout(() => {
                    if (epoch === navigationEpoch) {
                        clearNavigationState();
                    }
                }, 12000);
            };

            const dispatchDesiredNavigation = (epoch) => {
                if (epoch !== navigationEpoch || !desiredHref) {
                    return;
                }

                const href = desiredHref;
                if (isSameHref(href, window.location.href) && !hasCoordinatorNavigationInFlight) {
                    clearNavigationState();
                    return;
                }

                if (!window.Livewire?.navigate) {
                    window.location.href = href;
                    return;
                }

                hasCoordinatorNavigationInFlight = true;

                try {
                    window.Livewire.navigate(href);
                    armNavigationWatchdog(epoch);
                } catch (_) {
                    window.location.href = href;
                }
            };

            const requestAppNavigation = (href) => {
                desiredHref = comparableHref(href);
                navigationEpoch += 1;
                const epoch = navigationEpoch;

                setPendingNavigation(desiredHref);
                clearTimeout(coalesceTimer);
                coalesceTimer = setTimeout(() => dispatchDesiredNavigation(epoch), NAVIGATION_COALESCE_MS);
            };

            document.addEventListener('click', (event) => {
                const link = event.target.closest(appNavigationSelector);
                if (!link || !window.Livewire?.navigate) {
                    return;
                }

                if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                    return;
                }

                const url = new URL(link.href, window.location.href);
                if (url.origin !== window.location.origin || link.target === '_blank') {
                    return;
                }

                event.preventDefault();
                event.stopImmediatePropagation();

                if (isSameHref(url.href, window.location.href) && !hasCoordinatorNavigationInFlight) {
                    clearNavigationState();
                    return;
                }

                requestAppNavigation(url.href);
                syncActiveNavFromUrl(link);
            }, true);

            document.addEventListener('livewire:navigate', (event) => {
                if (event.detail?.history) {
                    clearNavigationState();
                    return;
                }

                const nextHref = event.detail?.url?.href ? comparableHref(event.detail.url.href) : null;
                if (!desiredHref || !nextHref || !isSameHref(nextHref, desiredHref)) {
                    return;
                }

                hasCoordinatorNavigationInFlight = true;
                setPendingNavigation(desiredHref);
                armNavigationWatchdog(navigationEpoch);
            });

            document.addEventListener('livewire:navigated', () => {
                clearTimeout(watchdogTimer);

                if (desiredHref && !isSameHref(window.location.href, desiredHref)) {
                    navigationEpoch += 1;
                    const epoch = navigationEpoch;
                    clearTimeout(coalesceTimer);
                    setPendingNavigation(desiredHref);
                    dispatchDesiredNavigation(epoch);
                    return;
                }

                clearNavigationState();
                syncActiveNavFromUrl();
            });

            const scheduleSidebarPrefetch = () => {
                const run = () => prefetchSidebarRoutes();
                if ('requestIdleCallback' in window) {
                    window.requestIdleCallback(run, { timeout: 2500 });
                } else {
                    window.setTimeout(run, 1200);
                }
            };

            scheduleSidebarPrefetch();

            const showActivity = () => {
                clearTimeout(resetTimer);
                clearTimeout(showTimer);
                bar.classList.remove('is-finishing');
                showTimer = setTimeout(() => {
                    if (pendingUserRequests > 0) {
                        bar.classList.add('is-loading');
                    }
                }, USER_ACTIVITY_BAR_DELAY_MS);
            };

            const finishActivity = () => {
                pendingUserRequests = Math.max(0, pendingUserRequests - 1);
                if (pendingUserRequests > 0) {
                    return;
                }

                clearTimeout(showTimer);
                if (!bar.classList.contains('is-loading')) {
                    return;
                }

                bar.classList.remove('is-loading');
                bar.classList.add('is-finishing');
                resetTimer = setTimeout(() => {
                    bar.classList.remove('is-finishing');
                }, 180);
            };

            window.Livewire.hook('request', ({ respond, fail }) => {
                const isUserTriggered = Date.now() - lastUserActionAt < 700;

                if (!isUserTriggered) {
                    respond(() => {});
                    return;
                }

                lastUserActionAt = 0;
                pendingUserRequests += 1;
                showActivity();

                let finished = false;
                const finishOnce = () => {
                    if (finished) {
                        return;
                    }

                    finished = true;
                    finishActivity();
                };

                respond(finishOnce);
                fail(finishOnce);
            });
        };

        document.addEventListener('livewire:init', installVulnixNavigationCoordinator);
        installVulnixNavigationCoordinator();

        const installSidebarTooltips = () => {
            const collapsedNav = window.matchMedia('(max-width: 900px)');

            document.querySelectorAll('.ax-nav-item-wrap').forEach((wrap) => {
                const tip = wrap.querySelector('.ax-nav-tooltip');
                if (!tip) {
                    return;
                }

                const syncTooltipTop = () => {
                    if (!collapsedNav.matches) {
                        tip.style.removeProperty('--vx-nav-tooltip-top');
                        return;
                    }

                    const rect = wrap.getBoundingClientRect();
                    tip.style.setProperty('--vx-nav-tooltip-top', `${rect.top + rect.height / 2}px`);
                };

                wrap.addEventListener('mouseenter', syncTooltipTop);
                wrap.addEventListener('focusin', syncTooltipTop);
                wrap.addEventListener('mouseleave', () => tip.style.removeProperty('--vx-nav-tooltip-top'));
                wrap.addEventListener('focusout', () => tip.style.removeProperty('--vx-nav-tooltip-top'));
            });
        };

        installSidebarTooltips();
        })();
    </script>
    <!-- ═══════════════════════════════════════════════════════
         INTEGRAÇÃO DO COPILOTO INTELIGENTE (CO-PILOT / AUTOPILOT)
         ════════════════════════════════════════════════════ -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/driver.js@1.0.1/dist/driver.css"/>
    <script src="https://cdn.jsdelivr.net/npm/driver.js@1.0.1/dist/driver.js.iife.js"></script>

    {{-- O launcher do Assistente vive na barra lateral (#vx-copilot-sidebar-trigger). --}}

    <!-- Painel Lateral (Drawer) do Assistente -->
    <div id="vx-copilot-drawer" class="vx-copilot-drawer" aria-hidden="true" inert>
        <div class="vx-copilot-drawer-header">
            <span class="vx-copilot-drawer-title">
                <img src="{{ Vite::asset('resources/images/logo.png') }}" alt="" class="vx-copilot-logo" aria-hidden="true">
                Assistente Vulnix
            </span>
            <div class="vx-copilot-drawer-actions">
                <button type="button" id="vx-copilot-clear" class="vx-copilot-drawer-action" title="Limpar conversa" aria-label="Limpar conversa">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none">
                        <path d="M4 7h16" />
                        <path d="M10 11v6" />
                        <path d="M14 11v6" />
                        <path d="M6 7l1 14h10l1-14" />
                        <path d="M9 7V4h6v3" />
                    </svg>
                </button>
                <button type="button" class="vx-copilot-drawer-close vx-copilot-drawer-action" title="Recolher assistente" aria-label="Recolher Assistente Vulnix">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none">
                        <path d="M9 6l6 6-6 6" />
                    </svg>
                </button>
            </div>
        </div>
        <div class="vx-copilot-drawer-body">
            <iframe id="vx-copilot-iframe" title="Assistente Vulnix" data-src="{{ route('assistant', [], false) }}" src="about:blank" frameborder="0"></iframe>
            <div id="vx-copilot-status" class="vx-copilot-status is-ready" role="status" aria-live="polite">
                <div class="vx-copilot-status-card">
                    <div class="vx-copilot-status-icon">
                        <img src="{{ Vite::asset('resources/images/logo.png') }}" alt="" class="vx-copilot-status-logo" aria-hidden="true">
                    </div>
                    <strong id="vx-copilot-status-title">Conectando ao Assistente</strong>
                    <p id="vx-copilot-status-text">Carregando assistente com IA...</p>
                    <button type="button" id="vx-copilot-retry" class="vx-copilot-retry">Tentar novamente</button>
                </div>
            </div>
        </div>
    </div>

    <style>
        body.vx-overlay-open .vx-copilot-drawer {
            pointer-events: none;
        }

        .ax-titlebar {
            z-index: 100010;
        }

        /* Estilo do Painel Lateral (Drawer) */
        .vx-copilot-drawer {
            position: fixed;
            top: 36px; /* Fica logo abaixo da barra de título nativa */
            right: 0;
            width: min(460px, calc(100vw - 24px));
            height: calc(100vh - 36px);
            background: #0d0f14;
            border-left: 1px solid #1f2937;
            box-shadow: -18px 0 36px rgba(15, 23, 42, 0.22);
            z-index: var(--vx-z-copilot);
            display: flex;
            flex-direction: column;
            pointer-events: none;
            transform: translateX(calc(100% + 1px));
            transition: transform 0.14s cubic-bezier(0.1, 0.8, 0.3, 1);
        }
        .vx-copilot-drawer.open {
            pointer-events: auto;
            transform: translateX(0);
        }
        @media (max-width: 432px) {
            .vx-copilot-drawer {
                width: calc(100vw - 32px);
            }
        }
        .vx-copilot-drawer-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            min-height: 58px;
            padding: 12px 18px;
            background: #161b25;
            border-bottom: 1px solid #1f2937;
        }
        .vx-copilot-drawer-title {
            font-size: 0.95rem;
            font-weight: 600;
            color: var(--vx-brand-coral);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .vx-copilot-logo {
            width: 19px;
            height: 19px;
            display: block;
            object-fit: contain;
        }
        .vx-copilot-drawer-actions {
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .vx-copilot-drawer-action {
            width: 30px;
            height: 30px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: transparent;
            border: none;
            color: #64748b;
            cursor: pointer;
            font-size: 0.95rem;
            border-radius: 8px;
            transition: color 0.15s, background 0.15s;
        }
        .vx-copilot-drawer-action svg {
            width: 16px;
            height: 16px;
            stroke: currentColor;
            stroke-width: 2.2;
            stroke-linecap: round;
            stroke-linejoin: round;
        }
        .vx-copilot-drawer-action:hover {
            color: var(--vx-brand-coral);
            background: rgba(255, 107, 107, 0.12);
        }
        .vx-copilot-drawer-body {
            flex: 1;
            min-height: 0;
            overflow: hidden;
            background: #0d0f14;
            position: relative;
        }
        #vx-copilot-iframe {
            width: 100%;
            height: 100%;
            display: block;
            border: 0;
            background: #0d0f14;
        }
        .vx-copilot-status {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background: #0d0f14;
            color: #e2e8f0;
        }
        .vx-copilot-status.is-ready {
            display: none;
        }
        .vx-copilot-status-card {
            width: min(100%, 280px);
            padding: 18px;
            border: 1px solid #1f2937;
            border-radius: 10px;
            background: #111827;
            text-align: center;
        }
        .vx-copilot-status-icon {
            width: 34px;
            height: 34px;
            margin: 0 auto 10px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--vx-primary-hover);
            background: rgba(140, 82, 255, 0.14);
        }
        .vx-copilot-status-logo {
            width: 22px;
            height: 22px;
            display: block;
            object-fit: contain;
        }
        .vx-copilot-status-card strong {
            display: block;
            margin-bottom: 6px;
            font-size: 0.92rem;
        }
        .vx-copilot-status-card p {
            margin: 0;
            color: #94a3b8;
            font-size: 0.8rem;
            line-height: 1.45;
        }
        .vx-copilot-retry {
            display: none;
            margin: 14px auto 0;
            border: 1px solid #334155;
            border-radius: 8px;
            background: #172033;
            color: #dbeafe;
            padding: 7px 12px;
            font-size: 0.78rem;
            font-weight: 700;
            cursor: pointer;
        }
        .vx-copilot-status.is-error .vx-copilot-retry {
            display: inline-flex;
        }

        /* Estilos customizados escuros do Driver.js para combinar com o Vulnix */
        .vx-copilot-popover {
            background: #161b25 !important;
            border: 1px solid var(--vx-primary) !important;
            color: #e2e8f0 !important;
            border-radius: 8px !important;
            padding: 12px !important;
            box-shadow: 0 10px 25px rgba(0,0,0,0.5) !important;
        }
        .driver-popover-arrow {
            border-color: var(--vx-primary) !important;
        }
        .driver-popover-title {
            color: var(--vx-primary) !important;
            font-size: 0.95rem !important;
            font-weight: 600 !important;
            margin-bottom: 6px !important;
        }
        .driver-popover-description {
            color: #e2e8f0 !important;
            font-size: 0.85rem !important;
            line-height: 1.4 !important;
        }
        .driver-popover-footer button {
            background: var(--vx-primary) !important;
            color: #ffffff !important;
            border: none !important;
            text-shadow: none !important;
            border-radius: 4px !important;
            padding: 4px 8px !important;
            font-size: 0.75rem !important;
        }
        .driver-popover-footer button:hover {
            background: var(--vx-primary-hover) !important;
        }
        .vx-copilot-fallback-highlight {
            outline: 3px solid var(--vx-primary) !important;
            outline-offset: 4px !important;
            box-shadow: 0 0 0 8px rgba(140, 82, 255, 0.18) !important;
            border-radius: 8px !important;
            position: relative;
            z-index: 100011 !important;
        }
    </style>

    <script>
        (() => {
        const COPILOT_FRAME_URL = @json(route('assistant', [], false));
        const COPILOT_ALLOWED_ORIGIN = window.location.origin;
        let copilotFrameLoaded = false;
        let copilotLoadTimer = null;

        function setCopilotPreference(isOpen) {
            try {
                localStorage.setItem('vx_copilot_open', isOpen ? 'true' : 'false');
            } catch (_) {}
        }

        function getCopilotPreference() {
            try {
                return localStorage.getItem('vx_copilot_open') === 'true';
            } catch (_) {
                return false;
            }
        }

        function setCopilotStatus(state, title, text) {
            const status = document.getElementById('vx-copilot-status');
            const statusTitle = document.getElementById('vx-copilot-status-title');
            const statusText = document.getElementById('vx-copilot-status-text');
            if (!status || !statusTitle || !statusText) return;

            status.classList.toggle('is-ready', state === 'ready');
            status.classList.toggle('is-error', state === 'error');
            statusTitle.textContent = title;
            statusText.textContent = text;
        }

        function ensureCopilotFrameLoaded() {
            const iframe = document.getElementById('vx-copilot-iframe');
            if (!iframe) return;

            if (copilotFrameLoaded && iframe.getAttribute('src') !== 'about:blank') {
                setCopilotStatus('ready', '', '');
                return;
            }

            setCopilotStatus('loading', 'Conectando ao Assistente', 'Carregando assistente com IA...');
            clearTimeout(copilotLoadTimer);
            copilotLoadTimer = setTimeout(() => {
                if (!copilotFrameLoaded) {
                    setCopilotStatus('error', 'Assistente indisponível', 'Não foi possível abrir o assistente. Tente novamente.');
                }
            }, 15000);
            const nextSrc = iframe.dataset.src || COPILOT_FRAME_URL;
            if (iframe.getAttribute('src') !== nextSrc) {
                iframe.setAttribute('src', nextSrc);
            }
        }

        function setOverlayOpen(isOpen) {
            document.body.classList.toggle('vx-overlay-open', Boolean(isOpen));
            if (isOpen) {
                closeCopilot();
            }
        }

        window.setOverlayOpen = setOverlayOpen;

        function openCopilot() {
            const drawer = document.getElementById('vx-copilot-drawer');
            if (!drawer) return;
            drawer.classList.add('open');
            drawer.removeAttribute('inert');
            drawer.setAttribute('aria-hidden', 'false');
            setCopilotPreference(true);
            ensureCopilotFrameLoaded();
        }

        function closeCopilot(options = {}) {
            const drawer = document.getElementById('vx-copilot-drawer');
            if (!drawer) return;
            drawer.classList.remove('open');
            drawer.setAttribute('inert', '');
            drawer.setAttribute('aria-hidden', 'true');
            setCopilotPreference(false);
        }

        function toggleCopilot() {
            const drawer = document.getElementById('vx-copilot-drawer');
            if (!drawer) return;
            if (drawer.classList.contains('open')) {
                closeCopilot();
            } else {
                openCopilot();
            }
        }

        function retryCopilotConnection() {
            copilotFrameLoaded = false;
            const iframe = document.getElementById('vx-copilot-iframe');
            if (!iframe) return;
            iframe.setAttribute('src', 'about:blank');
            setTimeout(ensureCopilotFrameLoaded, 0);
        }

        function clearCopilotConversation() {
            const iframe = document.getElementById('vx-copilot-iframe');
            if (!iframe || iframe.getAttribute('src') === 'about:blank') return;
            iframe.contentWindow?.postMessage({ type: 'vx:assistant-clear' }, COPILOT_ALLOWED_ORIGIN);
        }

        window.openCopilot = openCopilot;
        window.closeCopilot = closeCopilot;
        window.toggleCopilot = toggleCopilot;
        window.retryCopilotConnection = retryCopilotConnection;
        window.clearCopilotConversation = clearCopilotConversation;

        // Inicialização do Driver.js
        let copilotDriver = null;

        function bootCopilot() {
            const iframe = document.getElementById('vx-copilot-iframe');
            if (iframe && iframe.dataset.copilotBound !== 'true') {
                iframe.dataset.copilotBound = 'true';
                iframe.addEventListener('load', () => {
                    if (iframe.getAttribute('src') !== 'about:blank') {
                        copilotFrameLoaded = true;
                        clearTimeout(copilotLoadTimer);
                    }
                });
            }

            window.addEventListener('message', (event) => {
                if (event.origin !== COPILOT_ALLOWED_ORIGIN) return;
                if (event.data?.type === 'vx:assistant-ready') {
                    // O iframe já respondeu: cancela o watchdog para ele não
                    // substituir um estado pronto por erro alguns segundos depois.
                    copilotFrameLoaded = true;
                    clearTimeout(copilotLoadTimer);
                    // O próprio painel explica quando a chave ainda não foi
                    // configurada. Não o esconda atrás de uma tela de erro.
                    setCopilotStatus('ready', '', '');
                }
            });

            // Binding delegado sobrevive aos morphs e à navegação do Livewire.
            if (document.body.dataset.copilotTriggerBound !== 'true') {
                document.body.dataset.copilotTriggerBound = 'true';
                document.addEventListener('click', (event) => {
                    if (event.target.closest('#vx-copilot-sidebar-trigger')) {
                        event.preventDefault();
                        openCopilot();
                    }
                });
            }

            const closeButton = document.querySelector('.vx-copilot-drawer-close');
            if (closeButton && closeButton.dataset.copilotBound !== 'true') {
                closeButton.dataset.copilotBound = 'true';
                closeButton.addEventListener('click', closeCopilot);
            }

            const clearButton = document.getElementById('vx-copilot-clear');
            if (clearButton && clearButton.dataset.copilotBound !== 'true') {
                clearButton.dataset.copilotBound = 'true';
                clearButton.addEventListener('click', clearCopilotConversation);
            }

            const retryButton = document.getElementById('vx-copilot-retry');
            if (retryButton && retryButton.dataset.copilotBound !== 'true') {
                retryButton.dataset.copilotBound = 'true';
                retryButton.addEventListener('click', retryCopilotConnection);
            }

            if (document.body.dataset.copilotConfigBound !== 'true') {
                document.body.dataset.copilotConfigBound = 'true';
                window.addEventListener('assistant-key-updated', () => {
                    const frame = document.getElementById('vx-copilot-iframe');
                    if (!frame || frame.getAttribute('src') === 'about:blank') return;
                    frame.contentWindow?.postMessage({ type: 'vx:assistant-refresh' }, COPILOT_ALLOWED_ORIGIN);
                });
            }

            if (document.body.dataset.copilotEscapeBound !== 'true') {
                document.body.dataset.copilotEscapeBound = 'true';
                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape' && !document.body.classList.contains('vx-overlay-open')) {
                        closeCopilot();
                    }
                });
            }

            document.addEventListener('livewire:init', () => {
                if (window.Livewire && document.body.dataset.vulnixOverlayBound !== 'true') {
                    document.body.dataset.vulnixOverlayBound = 'true';
                    Livewire.on('vulnix-overlay', ({ open }) => {
                        setOverlayOpen(Boolean(open));
                    });
                }
            });

            document.addEventListener('livewire:navigating', () => {
                setOverlayOpen(false);
            });

            if (window.Livewire && document.body.dataset.vulnixOverlayBound !== 'true') {
                document.body.dataset.vulnixOverlayBound = 'true';
                Livewire.on('vulnix-overlay', ({ open }) => {
                    setOverlayOpen(Boolean(open));
                });
            }

            if (window.driver && window.driver.js) {
                copilotDriver = window.driver.js.driver({
                    showProgress: true,
                    animate: true,
                    overlayColor: 'rgba(13, 15, 20, 0.82)',
                    stageRadius: 8,
                    popoverClass: 'vx-copilot-popover'
                });
            }

            // Verifica se há destaque pendente pós-navegação
            const pendingHighlight = sessionStorage.getItem('pending_highlight');
            if (pendingHighlight) {
                sessionStorage.removeItem('pending_highlight');
                const action = JSON.parse(pendingHighlight);
                closeCopilot({ persist: false });
                
                // Aguarda um pequeno delay para garantir que o Livewire e Alpine carreguem a tela
                setTimeout(() => {
                    executeSpotlight(action.target_selector, action.popover);
                }, 600);
            } else if (getCopilotPreference()) {
                openCopilot();
            }
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', bootCopilot, { once: true });
        } else {
            bootCopilot();
        }

        // Execução do Spotlight focal
        function executeSpotlight(selector, popoverData) {
            const element = document.querySelector(selector);
            if (!element) {
                console.warn(`[Copilot] Elemento ${selector} não encontrado nesta tela.`);
                return;
            }

            closeCopilot({ persist: false });
            window.setTimeout(() => {
                element.scrollIntoView({ block: 'center', inline: 'center' });
                if (!copilotDriver) {
                    element.classList.add('vx-copilot-fallback-highlight');
                    window.setTimeout(() => {
                        element.classList.remove('vx-copilot-fallback-highlight');
                    }, 5000);
                    return;
                }

                copilotDriver.highlight({
                    element: selector,
                    popover: {
                        title: popoverData.title,
                        description: popoverData.description,
                        side: "bottom",
                        align: "start"
                    }
                });
            }, 220);
        }

        // Ouvinte de mensagens da iframe do Assistente Vulnix
        window.addEventListener('message', (event) => {
            // Garante a segurança restringindo a origem
            if (event.origin !== COPILOT_ALLOWED_ORIGIN) return;

            const data = event.data;
            if (data && data.type === 'vx:run-copilot') {
                const action = data.action;
                console.log("[Copilot] Comando recebido:", action);

                if (action.type === 'autopilot' || action.type === 'navigate') {
                    const currentPath = window.location.pathname;
                    const targetPath = action.target_page;

                    // Normalização para caminhos relativos/barra final
                    const cleanCurrent = currentPath.replace(/\/$/, "") || "/";
                    const cleanTarget = targetPath.replace(/\/$/, "") || "/";

                    if (cleanCurrent !== cleanTarget) {
                        // Persiste a instrução de highlight para rodar após o carregamento da nova rota
                        sessionStorage.setItem('pending_highlight', JSON.stringify(action));
                        closeCopilot({ persist: false });
                        // Navegação nativa via Livewire ou redirect completo
                        window.location.href = targetPath;
                    } else {
                        // Já está na página, executa o destaque imediatamente
                        executeSpotlight(action.target_selector, action.popover);
                    }
                } 
                else if (action.type === 'tour') {
                    if (copilotDriver) {
                        closeCopilot({ persist: false });
                        window.setTimeout(() => {
                            copilotDriver.setSteps(action.steps);
                            copilotDriver.drive();
                        }, 220);
                    }
                }
            }
        });
        })();
    </script>
</body>
</html>
