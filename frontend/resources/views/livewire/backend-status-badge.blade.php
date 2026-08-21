@php
    $badgeState = !$checked ? 'is-warning' : ($online && $databaseOk ? 'is-online' : ($online ? 'is-warning' : 'is-offline'));
    $statusClass = !$checked ? 'status-yellow' : ($online && $databaseOk ? 'status-green' : ($online ? 'status-yellow' : 'status-red'));
    $statusLabel = !$checked ? 'Verificando' : ($online && $databaseOk ? 'Online' : ($online ? 'Alerta' : 'Offline'));
    $diagnosticsReady = ! $diagnosticsRefreshing && ! empty($apiStatuses);
@endphp

<div wire:init="ping"
     wire:poll.visible.30s="ping"
     class="position-relative d-inline-block" x-data="{ open: false, capsOpen: false }" x-on:click.outside="open = false; capsOpen = false; $wire.set('showDetails', false)" x-on:keydown.escape.window="open = false; capsOpen = false; $wire.set('showDetails', false)" style="z-index: 1050;">
    @if($motorPhase === \App\Livewire\BackendStatusBadge::MOTOR_PHASE_WORKING)
        <div wire:poll.2s="pollMotorStartup" aria-hidden="true"></div>
    @elseif($motorPhase === \App\Livewire\BackendStatusBadge::MOTOR_PHASE_SUCCESS)
        <div wire:poll.2s="tickMotorSuccessClear" aria-hidden="true"></div>
    @endif
    <button type="button"
            x-on:click="open = !open; if (!open) { capsOpen = false; $wire.set('showDetails', false) } else { $wire.refreshDiagnostics(true) }"
            class="ax-backend-dot-button {{ $badgeState }}"
            title="Diagnóstico do sistema: {{ $statusLabel }}"
            aria-label="Abrir diagnóstico do sistema. Status: {{ $statusLabel }}"
            aria-haspopup="dialog"
            aria-controls="ax-diagnostic-panel"
            x-bind:aria-expanded="open.toString()">
        <span class="ax-backend-dot-pulsing {{ $statusClass }}" aria-hidden="true"></span>
        <span class="ax-backend-status-label">
            {{ !$checked ? 'Motor verificando' : ($online ? 'Motor online' : 'Motor offline') }}
        </span>
    </button>

    <div x-show="open"
         x-cloak
         x-transition:enter="transition ease-out duration-150"
         x-transition:enter-start="opacity-0 transform scale-95 translate-y-[-8px]"
         x-transition:enter-end="opacity-100 transform scale-100 translate-y-0"
         x-transition:leave="transition ease-in duration-100"
         x-transition:leave-start="opacity-100 transform scale-100 translate-y-0"
         x-transition:leave-end="opacity-0 transform scale-95 translate-y-[-8px]"
         id="ax-diagnostic-panel"
         role="dialog"
         aria-modal="false"
         aria-labelledby="ax-diagnostic-title"
         class="ax-diagnostic-panel">

        <div class="ax-diagnostic-header">
            <span id="ax-diagnostic-title" class="ax-diagnostic-title">Diagnóstico</span>
            <span class="ax-diagnostic-meta">
                @if($diagnosticsRefreshing)
                    <span class="ax-diagnostic-meta-spinner" aria-hidden="true"></span>
                    <span class="visually-hidden">Atualizando</span>
                @endif
                <time class="ax-diagnostic-time" datetime="{{ $checkedAt }}">{{ $checkedAt }}</time>
            </span>
        </div>

        <div class="ax-diagnostic-list">
            @forelse($apiStatuses as $api)
                @php
                    $statusDotClass = match ($api['status'] ?? 'offline') {
                        'online' => 'is-online',
                        'warning' => 'is-warning',
                        default => 'is-offline',
                    };
                    $statusAriaLabel = match ($api['status'] ?? 'offline') {
                        'online' => 'Ativo',
                        'warning' => 'Alerta',
                        default => 'Offline',
                    };
                @endphp
                <div class="ax-diagnostic-item is-{{ $api['status'] }}">
                    <div class="ax-diagnostic-icon">
                        <i class="bi {{ $api['icon'] }}" aria-hidden="true"></i>
                    </div>
                    <div class="ax-diagnostic-copy">
                        <div class="ax-diagnostic-row">
                            <span class="ax-diagnostic-name-group">
                                <span class="ax-diagnostic-name">{{ $api['name'] }}</span>
                                @if(($api['key'] ?? '') === 'internal_services')
                                    @if($online && ($api['total'] ?? 0) > 0)
                                        <span class="ax-diagnostic-cap-count" aria-label="{{ ($api['ready'] ?? 0) }} de {{ $api['total'] }} capacidades prontas">{{ $api['ready'] }}/{{ $api['total'] }}</span>
                                    @elseif(!$online)
                                        <span class="ax-diagnostic-cap-count" aria-hidden="true">—</span>
                                    @endif
                                @endif
                                @if(($api['key'] ?? '') === 'internal_services' && !empty($api['capabilities']))
                                    <button type="button"
                                            class="ax-diagnostic-chevron"
                                            x-on:click.stop="capsOpen = !capsOpen"
                                            x-bind:class="{ 'is-open': capsOpen }"
                                            x-bind:aria-expanded="capsOpen.toString()"
                                            aria-controls="ax-diagnostic-caps"
                                            aria-label="Mostrar capacidades de varredura"
                                            title="Capacidades de varredura">
                                        <i class="bi bi-chevron-right" aria-hidden="true"></i>
                                    </button>
                                @endif
                            </span>
                            <span class="ax-diagnostic-dot {{ $statusDotClass }}"
                                  role="img"
                                  aria-label="{{ $statusAriaLabel }}"
                                  title="{{ $statusAriaLabel }}"></span>
                        </div>
                        @if(!empty($api['capabilities']))
                            <ul id="ax-diagnostic-caps"
                                class="ax-diagnostic-sublist"
                                role="list"
                                aria-label="Capacidades de varredura"
                                x-show="capsOpen"
                                x-cloak>
                                @foreach($api['capabilities'] as $cap)
                                    @php
                                        $capDotClass = match ($cap['state'] ?? 'offline') {
                                            'online' => 'is-online',
                                            'warning' => 'is-warning',
                                            default => 'is-offline',
                                        };
                                    @endphp
                                    <li class="ax-diagnostic-subitem is-{{ $cap['state'] }}">
                                        <span class="ax-diagnostic-subname">{{ $cap['label'] }}</span>
                                        <span class="ax-diagnostic-dot is-sub {{ $capDotClass }}"
                                              role="img"
                                              aria-label="{{ $cap['statusLabel'] }}"
                                              title="{{ $cap['statusLabel'] }}"></span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            @empty
                <div class="ax-diagnostic-loading" role="status" aria-live="polite" aria-busy="true">
                    <span class="ax-diagnostic-loading-label">Atualizando diagnóstico…</span>
                    <div class="ax-diagnostic-loading-track disc-scan-status__track is-indeterminate" aria-hidden="true">
                        <div class="disc-scan-status__fill"></div>
                    </div>
                </div>
            @endforelse
        </div>

        <div class="ax-diagnostic-footer">
            @if($motorPhase === \App\Livewire\BackendStatusBadge::MOTOR_PHASE_WORKING)
                <div class="ax-diagnostic-working" role="status" aria-live="polite">
                    <span class="ax-diagnostic-working-label">Religando motor…</span>
                    <div class="ax-diagnostic-working-track disc-scan-status__track is-indeterminate" aria-hidden="true">
                        <div class="disc-scan-status__fill"></div>
                    </div>
                </div>
            @elseif($motorPhase === \App\Livewire\BackendStatusBadge::MOTOR_PHASE_SUCCESS && $motorActionMessage !== '')
                <p class="ax-diagnostic-action-msg is-success" role="status">{{ $motorActionMessage }}</p>
            @elseif($motorPhase === \App\Livewire\BackendStatusBadge::MOTOR_PHASE_FAILED && $diagnosticsReady)
                @if($motorActionMessage !== '')
                    <p class="ax-diagnostic-action-msg is-error" role="status">{{ $motorActionMessage }}</p>
                @endif
                <button type="button"
                        class="ax-btn ax-btn-purple ax-diagnostic-restart-btn"
                        wire:click="startMotor"
                        wire:loading.attr="disabled"
                        wire:target="refreshDiagnostics,ping,checkAllApis,startMotor">
                    <span wire:loading.remove wire:target="refreshDiagnostics,ping,checkAllApis,startMotor">Tentar novamente</span>
                    <span wire:loading wire:target="refreshDiagnostics,ping,checkAllApis,startMotor" aria-hidden="true">Religando…</span>
                </button>
            @elseif(!$online && $diagnosticsReady)
                <button type="button"
                        class="ax-btn ax-btn-purple ax-diagnostic-restart-btn"
                        wire:click="startMotor"
                        wire:loading.attr="disabled"
                        wire:target="refreshDiagnostics,ping,checkAllApis,startMotor">
                    <span wire:loading.remove wire:target="refreshDiagnostics,ping,checkAllApis,startMotor">
                        <i class="bi bi-plug-fill" aria-hidden="true"></i> Religar motor
                    </span>
                    <span wire:loading wire:target="refreshDiagnostics,ping,checkAllApis,startMotor" aria-hidden="true">Religando…</span>
                </button>
            @endif
        </div>
    </div>

    <style>
        .ax-backend-dot-pulsing {
            display: inline-block;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            position: relative;
        }

        .ax-backend-dot-pulsing::after {
            content: '';
            position: absolute;
            inset: -4px;
            border-radius: 50%;
            animation: ax-pulse-glow 1.6s infinite ease-out;
        }

        .status-green {
            background: #10b981;
        }

        .status-green::after {
            background: rgba(16, 185, 129, 0.4);
        }

        .status-yellow {
            background: #f59e0b;
        }

        .status-yellow::after {
            background: rgba(245, 158, 11, 0.4);
        }

        .status-red {
            background: var(--vx-brand-coral);
        }

        .status-red::after {
            background: rgba(255, 107, 107, 0.4);
        }

        .ax-backend-dot-button {
            -webkit-app-region: no-drag;
            min-width: 26px;
            height: 26px;
            padding: 0 8px;
            border: 1px solid transparent;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.06);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            cursor: pointer;
            user-select: none;
            transition: background 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .ax-backend-status-label {
            color: #dbe3ef;
            font-size: 10.5px;
            font-weight: 750;
            line-height: 1;
            white-space: nowrap;
        }

        .ax-backend-dot-button:hover,
        .ax-backend-dot-button:focus-visible {
            background: rgba(140, 82, 255, 0.14);
            border-color: rgba(140, 82, 255, 0.3);
            outline: none;
        }

        .ax-backend-dot-button:focus-visible {
            box-shadow: 0 0 0 2px rgba(140, 82, 255, 0.35);
        }

        .ax-diagnostic-panel {
            position: absolute;
            right: 0;
            top: calc(100% + 8px);
            width: min(360px, calc(100vw - 24px));
            padding: 10px 12px 12px;
            overflow: hidden;
            border: 1px solid var(--vx-border-subtle);
            border-radius: 12px;
            background: var(--vx-bg-card);
            box-shadow: var(--vx-surface-shadow-strong);
            color: var(--vx-text);
            font-family: inherit;
            z-index: 2000;
        }

        .ax-diagnostic-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 8px;
            padding: 0 2px 8px;
            border-bottom: 1px solid var(--vx-border-subtle);
        }

        .ax-diagnostic-title {
            min-width: 0;
            color: var(--vx-text);
            font-size: 13px;
            font-weight: 600;
            line-height: 1.2;
        }

        .ax-diagnostic-meta {
            flex: 0 0 auto;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .ax-diagnostic-meta-spinner {
            width: 12px;
            height: 12px;
            border: 2px solid var(--vx-primary-border);
            border-top-color: var(--vx-primary);
            border-radius: 50%;
            animation: ax-diagnostic-spin 0.8s linear infinite;
        }

        .ax-diagnostic-time {
            color: var(--vx-text-muted);
            font-size: 11px;
            font-variant-numeric: tabular-nums;
        }

        .ax-diagnostic-list {
            display: flex;
            flex-direction: column;
            border: 1px solid var(--vx-border-subtle);
            border-radius: 8px;
            background: var(--vx-bg-card);
            overflow: hidden;
        }

        .ax-diagnostic-item {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 10px 12px;
            border-bottom: 1px solid var(--vx-border-subtle);
            background: transparent;
        }

        .ax-diagnostic-item:last-child {
            border-bottom: none;
        }

        .ax-diagnostic-icon {
            flex: 0 0 20px;
            width: 20px;
            height: 20px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-top: 2px;
            border-radius: 6px;
            color: var(--vx-primary-hover);
            background: var(--vx-primary-soft);
            font-size: 12px;
        }

        .ax-diagnostic-copy {
            flex: 1 1 auto;
            min-width: 0;
        }

        .ax-diagnostic-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            min-width: 0;
            min-height: 24px;
        }

        .ax-diagnostic-name-group {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            min-width: 0;
            overflow: hidden;
        }

        .ax-diagnostic-name {
            min-width: 0;
            overflow: hidden;
            color: var(--vx-text);
            font-size: 12.5px;
            font-weight: 600;
            line-height: 1.2;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .ax-diagnostic-cap-count {
            flex: 0 0 auto;
            color: var(--vx-text-muted);
            font-size: 11px;
            font-weight: 600;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        .ax-diagnostic-dot {
            flex: 0 0 auto;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            display: inline-block;
        }

        .ax-diagnostic-dot.is-sub {
            width: 8px;
            height: 8px;
        }

        .ax-diagnostic-dot.is-online {
            background: #22c55e;
            box-shadow: 0 0 0 2px rgba(34, 197, 94, 0.22);
        }

        .ax-diagnostic-dot.is-warning {
            background: #f59e0b;
            box-shadow: 0 0 0 2px rgba(245, 158, 11, 0.22);
        }

        .ax-diagnostic-dot.is-offline {
            background: #ef4444;
            box-shadow: 0 0 0 2px rgba(239, 68, 68, 0.22);
        }

        .ax-diagnostic-chevron {
            flex: 0 0 auto;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 20px;
            height: 20px;
            padding: 0;
            border: none;
            border-radius: 4px;
            background: transparent;
            color: var(--vx-text-dim);
            cursor: pointer;
            transition: background 120ms ease, color 120ms ease;
        }

        .ax-diagnostic-chevron:hover,
        .ax-diagnostic-chevron:focus-visible {
            background: var(--vx-primary-soft);
            color: var(--vx-primary);
            outline: none;
        }

        .ax-diagnostic-chevron .bi {
            font-size: 11px;
            line-height: 1;
            transition: transform 120ms ease;
        }

        .ax-diagnostic-chevron.is-open .bi {
            transform: rotate(90deg);
        }

        .ax-diagnostic-sublist {
            list-style: none;
            margin: 8px 0 0;
            padding: 4px 0 2px 10px;
            border-left: 2px solid var(--vx-border-subtle);
            display: flex;
            flex-direction: column;
            gap: 0;
        }

        .ax-diagnostic-subitem {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 6px 0 6px 8px;
            border: none;
            background: transparent;
        }

        .ax-diagnostic-subitem + .ax-diagnostic-subitem {
            border-top: 1px solid var(--vx-border-subtle);
        }

        .ax-diagnostic-subname {
            overflow: hidden;
            color: var(--vx-text);
            font-size: 11px;
            font-weight: 600;
            line-height: 1.2;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .ax-diagnostic-loading {
            display: flex;
            flex-direction: column;
            gap: 8px;
            padding: 14px 12px 12px;
        }

        .ax-diagnostic-loading-label {
            color: var(--vx-text-dim);
            font-size: 11px;
            font-weight: 600;
            text-align: center;
        }

        .ax-diagnostic-loading-track {
            width: 100%;
        }

        .ax-diagnostic-footer {
            margin-top: 10px;
            padding-top: 10px;
            border-top: 1px solid var(--vx-border-subtle);
            display: flex;
            flex-direction: column;
            gap: 8px;
            min-height: 0;
        }

        .ax-diagnostic-action-msg {
            margin: 0;
            font-size: 11px;
            line-height: 1.35;
            color: var(--vx-text-muted);
        }

        .ax-diagnostic-action-msg.is-success {
            color: var(--sev-low-text);
        }

        .ax-diagnostic-action-msg.is-error {
            color: var(--sev-critical-text);
        }

        .ax-diagnostic-working {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .ax-diagnostic-working-label {
            color: var(--vx-text-dim);
            font-size: 11px;
            font-weight: 600;
        }

        .ax-diagnostic-working-track {
            width: 100%;
        }

        .ax-diagnostic-restart-btn {
            width: 100%;
        }

        .ax-diagnostic-panel .visually-hidden {
            position: absolute;
            width: 1px;
            height: 1px;
            padding: 0;
            margin: -1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border: 0;
        }

        @keyframes ax-diagnostic-spin {
            to { transform: rotate(360deg); }
        }

        @keyframes ax-pulse-glow {
            0% {
                transform: scale(0.6);
                opacity: 1;
            }
            100% {
                transform: scale(1.8);
                opacity: 0;
            }
        }
    </style>
</div>
