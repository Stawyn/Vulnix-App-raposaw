@php
    $profiles = \App\Models\Scan::visibleProfiles();
    $compact = (bool) ($compact ?? false);
@endphp

<div class="vx-profile-picker {{ $compact ? 'is-compact' : '' }}">
    <div class="vx-profile-grid">
        @foreach($profiles as $key => $label)
            @php
                $meta = \App\Models\Scan::TIPO_META[$key] ?? [];
                $state = $profileAvailability[$key] ?? ['available' => true, 'online' => true, 'launchable' => false, 'message' => null, 'reason' => null];
                $available = (bool) ($state['available'] ?? true);
                $statusText = $available
                    ? (($state['online'] ?? true) ? 'Disponível' : 'Pendente')
                    : 'Indisponível';
            @endphp

            <label class="vx-profile-card {{ !$available ? 'is-disabled' : '' }}" wire:key="profile-{{ $wireModel }}-{{ $key }}">
                <input
                    type="radio"
                    class="vx-profile-input"
                    wire:model="{{ $wireModel }}"
                    value="{{ $key }}"
                    @disabled(!$available)
                >

                <span class="vx-profile-dot {{ $available ? (($state['online'] ?? true) ? 'is-on' : 'is-warn') : 'is-off' }}"
                      title="{{ $statusText }}"
                      aria-label="{{ $statusText }}"></span>

                <span class="vx-profile-top">
                    <span class="vx-profile-icon" aria-hidden="true">
                        <i class="bi {{ $meta['icon'] ?? 'bi-broadcast' }}"></i>
                    </span>
                    <span class="vx-profile-head">
                        <span class="vx-profile-title-row">
                            <span class="vx-profile-title">{{ $label }}</span>
                            <span class="vx-hint vx-profile-hint"
                                  tabindex="0"
                                  role="button"
                                  aria-label="Saiba mais sobre {{ $label }}"
                                  aria-describedby="hint-profile-{{ $wireModel }}-{{ $key }}"
                                  onclick="event.preventDefault(); event.stopPropagation();"
                                  onmousedown="event.preventDefault(); event.stopPropagation();">
                                ?<span class="vx-hint-bubble vx-hint-bubble-bottom vx-hint-bubble-start" role="tooltip" id="hint-profile-{{ $wireModel }}-{{ $key }}">{{ \App\Models\Scan::profileHint($key) }}</span>
                            </span>
                        </span>
                    </span>
                </span>
            </label>
        @endforeach
    </div>
</div>

@once
<style>
    .vx-profile-picker {
        width: 100%;
        overflow: visible;
    }

    .vx-profile-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 12px;
        width: 100%;
    }

    .vx-profile-picker.is-compact .vx-profile-grid {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    .vx-profile-card {
        position: relative;
        display: flex;
        flex-direction: column;
        gap: 10px;
        min-height: 0;
        padding: 14px;
        border: 1px solid var(--vx-border);
        border-radius: 8px;
        background: var(--vx-bg-card);
        color: var(--vx-text);
        cursor: pointer;
        transition: border-color 120ms ease, box-shadow 120ms ease, background 120ms ease;
        text-transform: none;
        letter-spacing: normal;
        font-weight: 400;
        overflow: visible;
    }

    .vx-profile-card:hover {
        border-color: var(--vx-primary);
        box-shadow: var(--vx-surface-shadow-strong);
    }

    .vx-profile-card:has(input:checked) {
        border-color: var(--vx-primary);
        background: var(--vx-primary-soft);
        box-shadow: 0 0 0 2px var(--vx-primary-border);
    }

    .vx-profile-card.is-disabled {
        cursor: not-allowed;
        opacity: 0.64;
        background: var(--vx-bg-darker);
    }

    .vx-profile-input {
        position: absolute;
        width: 1px;
        height: 1px;
        opacity: 0;
        pointer-events: none;
    }

    .vx-profile-top {
        display: grid;
        grid-template-columns: 36px minmax(0, 1fr);
        align-items: center;
        gap: 10px;
        padding-right: 18px;
    }

    .vx-profile-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 36px;
        height: 36px;
        border-radius: 8px;
        background: var(--vx-primary-soft);
        color: var(--vx-primary-hover);
        font-size: 18px;
    }

    .vx-profile-head {
        min-width: 0;
        display: flex;
        flex-direction: column;
        gap: 3px;
    }

    .vx-profile-title-row {
        display: flex;
        align-items: center;
        gap: 4px;
        min-width: 0;
    }

    .vx-profile-title {
        font-size: 14px;
        font-weight: 700;
        line-height: 1.3;
        color: var(--vx-text);
        min-width: 0;
    }

    .vx-profile-hint {
        margin-left: 0;
        flex-shrink: 0;
        z-index: 3;
    }

    .vx-profile-hint .vx-hint-bubble {
        width: min(260px, 70vw);
        font-size: 11px;
        line-height: 1.5;
    }

    .vx-profile-dot {
        position: absolute;
        top: 14px;
        right: 14px;
        width: 10px;
        height: 10px;
        border-radius: 50%;
    }

    .vx-profile-dot.is-on {
        background: #16a34a;
        box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.2);
    }

    .vx-profile-dot.is-warn {
        background: #d97706;
        box-shadow: 0 0 0 3px rgba(217, 119, 6, 0.2);
    }

    .vx-profile-dot.is-off {
        background: #dc2626;
        box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.2);
    }

    @media (max-width: 720px) {
        .vx-profile-grid {
            grid-template-columns: 1fr;
        }
    }
</style>
@endonce
