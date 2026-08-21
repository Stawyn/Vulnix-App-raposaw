<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Vulnix - Assistente</title>
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    :root {
      /* Vulnix dark tokens (drawer é sempre dark) */
      --vx-bg: #0d0d0f;
      --vx-bg-card: #18181c;
      --vx-bg-subtle: #111115;
      --vx-bg-darker: #222226;
      --vx-border: #2a2a2e;
      --vx-border-strong: #3a3a3e;
      --vx-text: #f1f5f9;
      --vx-text-dim: #cbd5e1;
      --vx-text-muted: #94a3b8;
      --vx-primary: #FF6B6B;
      --vx-primary-soft: rgba(255, 107, 107, 0.14);
      --vx-primary-border: rgba(255, 107, 107, 0.32);
      --vx-scroll-thumb: #3a3a3e;
      --vx-scroll-thumb-hover: #505054;
      --radius-sm: 6px;
      --radius-md: 8px;
      --radius-lg: 12px;
      --radius-pill: 999px;
      --ax-transition: 180ms cubic-bezier(0.4, 0, 0.2, 1);
      --mono: ui-monospace, 'Cascadia Code', 'SFMono-Regular', Consolas, monospace;
    }

    html, body {
      width: 100%;
      height: 100%;
      min-height: 0;
    }

    body {
      min-height: 100dvh;
      font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
      background: var(--vx-bg);
      color: var(--vx-text);
      display: flex;
      flex-direction: column;
      overflow: hidden;
      font-size: 13px;
      line-height: 1.45;
      -webkit-font-smoothing: antialiased;
    }

    /* ── Messages area ── */
    #messages {
      flex: 1 1 auto;
      min-height: 0;
      overflow-y: auto;
      overflow-x: hidden;
      overscroll-behavior: contain;
      padding: 18px 16px;
      display: flex;
      flex-direction: column;
      gap: 12px;
      scroll-behavior: smooth;
    }

    #messages::-webkit-scrollbar { width: 6px; }
    #messages::-webkit-scrollbar-track { background: transparent; }
    #messages::-webkit-scrollbar-thumb { background: var(--vx-scroll-thumb); border-radius: 999px; }
    #messages::-webkit-scrollbar-thumb:hover { background: var(--vx-scroll-thumb-hover); }

    .msg {
      display: flex;
      gap: 10px;
      animation: msgIn 180ms var(--ax-transition);
    }

    @keyframes msgIn {
      from { opacity: 0; transform: translateY(4px); }
      to   { opacity: 1; transform: none; }
    }

    .msg.user { align-self: flex-end; flex-direction: row-reverse; max-width: 92%; }
    .msg.bot  { align-self: flex-start; max-width: 98%; }

    .avatar {
      width: 24px; height: 24px;
      border-radius: 50%;
      flex-shrink: 0;
      display: flex; align-items: center; justify-content: center;
      font-size: 11px;
      margin-top: 2px;
    }
    .msg.user .avatar {
      background: rgba(255, 107, 107, 0.12);
      border: 1px solid rgba(255, 107, 107, 0.26);
      color: var(--vx-primary);
    }
    .msg.bot .avatar {
      background: #2B3032;
      border: 1px solid #42494c;
      color: #ffffff;
      overflow: hidden;
    }
    .avatar-logo {
      width: 16px;
      height: 16px;
      display: block;
      object-fit: contain;
    }

    .bubble {
      padding: 10px 12px;
      border-radius: var(--radius-lg);
      font-size: 13px;
      line-height: 1.6;
    }

    .msg.user .bubble {
      background: var(--vx-primary-soft);
      border: 1px solid var(--vx-primary-border);
      border-top-right-radius: var(--radius-sm);
      color: var(--vx-text-dim);
    }

    .msg.bot .bubble {
      background: var(--vx-bg-card);
      border: 1px solid var(--vx-border);
      border-top-left-radius: var(--radius-sm);
    }

    .msg.bot .bubble.is-error {
      color: #fecaca;
      background: rgba(239, 68, 68, 0.08);
      border-color: rgba(239, 68, 68, 0.32);
    }

    /* Markdown inside bubbles — Vulnix product typography */
    .bubble strong { font-weight: 650; color: var(--vx-primary); }
    .bubble em { font-style: italic; color: var(--vx-text-muted); }

    .bubble code {
      font-family: var(--mono);
      font-size: 12px;
      background: var(--vx-bg-darker);
      border: 1px solid var(--vx-border);
      border-radius: var(--radius-sm);
      padding: 1px 5px;
    }

    .bubble pre {
      background: var(--vx-bg);
      border: 1px solid var(--vx-border);
      border-radius: var(--radius-md);
      padding: 10px 12px;
      overflow-x: auto;
      margin: 6px 0;
    }
    .bubble pre code {
      background: none; border: none; padding: 0;
      font-size: 12px;
    }

    .bubble ul, .bubble ol {
      padding-left: 18px;
      margin: 5px 0;
      display: flex;
      flex-direction: column;
      gap: 3px;
    }

    .bubble table {
      border-collapse: collapse;
      width: 100%;
      margin: 6px 0;
      font-size: 12px;
    }
    .bubble th, .bubble td {
      border: 1px solid var(--vx-border);
      padding: 5px 8px;
      text-align: left;
    }
    .bubble th { background: var(--vx-bg-darker); font-weight: 650; }

    .bubble p + p { margin-top: 6px; }
    .bubble h1, .bubble h2, .bubble h3 {
      font-weight: 650;
      margin: 8px 0 3px;
      color: var(--vx-primary);
    }
    .bubble h1 { font-size: 15px; }
    .bubble h2 { font-size: 14px; }
    .bubble h3 { font-size: 13px; }

    /* Copilot action pill — feedback de navegação executada */
    .copilot-pill {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      margin-top: 8px;
      padding: 4px 10px;
      background: var(--vx-primary-soft);
      border: 1px solid var(--vx-primary-border);
      border-radius: var(--radius-pill);
      font-size: 11px;
      color: var(--vx-primary);
      font-weight: 650;
    }
    .copilot-pill svg { flex-shrink: 0; }

    /* Loading feedback */
    #typing .bubble {
      min-width: 178px;
      background: rgba(255, 107, 107, 0.08);
      border-color: rgba(255, 107, 107, 0.28);
    }
    .typing-loading {
      display: flex;
      align-items: center;
      gap: 10px;
      color: var(--vx-text-dim);
    }
    .typing-spinner {
      width: 18px;
      height: 18px;
      border-radius: 50%;
      border: 2px solid rgba(255, 107, 107, 0.22);
      border-top-color: var(--vx-primary);
      flex: 0 0 auto;
      animation: vx-spin .75s linear infinite;
    }
    .typing-copy {
      display: flex;
      flex-direction: column;
      gap: 1px;
      min-width: 0;
    }
    .typing-title {
      color: var(--vx-text);
      font-size: 12px;
      font-weight: 750;
      line-height: 1.3;
    }
    .typing-subtitle {
      color: var(--vx-text-muted);
      font-size: 11px;
      line-height: 1.3;
    }
    @keyframes vx-spin {
      to { transform: rotate(360deg); }
    }

    @media (prefers-reduced-motion: reduce) {
      .typing-spinner {
        animation: none;
        border-top-color: rgba(255, 107, 107, 0.22);
      }
    }

    /* Quick suggestions */
    .suggestions {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
      min-width: 0;
      margin-bottom: 10px;
      overflow: visible;
    }
    .suggestion-chip {
      border: 1px solid var(--vx-border-strong);
      background: var(--vx-bg-card);
      color: var(--vx-text-dim);
      border-radius: var(--radius-pill);
      padding: 5px 10px;
      flex: 0 1 auto;
      max-width: 100%;
      font-size: 11px;
      line-height: 1.3;
      text-align: left;
      white-space: normal;
      overflow-wrap: anywhere;
      cursor: pointer;
      transition: border-color var(--ax-transition), color var(--ax-transition), background var(--ax-transition);
    }
    .suggestion-chip:hover,
    .suggestion-chip:focus-visible {
      border-color: var(--vx-primary);
      color: var(--vx-text);
      background: var(--vx-primary-soft);
      outline: none;
    }
    .assistant-mode {
      display: flex;
      align-items: center;
      gap: 6px;
      font-size: 10px;
      color: var(--vx-text-muted);
      margin-bottom: 6px;
      min-height: 14px;
    }
    .assistant-mode::before {
      content: '';
      width: 6px;
      height: 6px;
      flex: 0 0 auto;
      border-radius: 50%;
      background: currentColor;
      opacity: .72;
    }

    /* ── Input area ── */
    .input-area {
      padding: 10px 16px 14px;
      border-top: 1px solid var(--vx-border);
      background: var(--vx-bg-subtle);
      flex-shrink: 0;
    }

    .input-row {
      display: flex;
      align-items: flex-end;
      gap: 6px;
      background: var(--vx-bg-card);
      border: 1px solid var(--vx-border-strong);
      border-radius: var(--radius-md);
      padding: 6px 6px 6px 12px;
      transition: border-color var(--ax-transition), box-shadow var(--ax-transition);
    }
    .input-row:focus-within {
      border-color: var(--vx-primary);
      box-shadow: 0 0 0 3px rgba(255, 107, 107, 0.12);
    }

    #input {
      flex: 1;
      background: none;
      border: none;
      color: var(--vx-text);
      font-family: inherit;
      font-size: 13px;
      resize: none;
      max-height: 100px;
      min-height: 20px;
      line-height: 1.5;
      padding: 3px 0;
      outline: none;
    }
    #input::placeholder { color: var(--vx-text-muted); }

    #send-btn {
      width: 30px; height: 30px;
      border-radius: var(--radius-sm);
      background: var(--vx-primary);
      border: none;
      cursor: pointer;
      color: #ffffff;
      display: flex; align-items: center; justify-content: center;
      flex-shrink: 0;
      transition: opacity var(--ax-transition), box-shadow var(--ax-transition);
    }
    #send-btn:hover:not(:disabled) {
      opacity: .88;
      box-shadow: 0 0 12px rgba(255, 107, 107, 0.3);
    }
    #send-btn:disabled { opacity: .55; cursor: default; }
    #send-btn.is-loading {
      opacity: 1;
      cursor: wait;
    }
    #send-btn.is-loading svg {
      display: none;
    }
    #send-btn.is-loading::after {
      content: '';
      width: 14px;
      height: 14px;
      border-radius: 50%;
      border: 2px solid rgba(255, 255, 255, 0.35);
      border-top-color: #ffffff;
      animation: vx-spin .75s linear infinite;
    }

    /* Error toast */
    #toast {
      position: fixed;
      bottom: 4rem;
      left: 50%;
      transform: translateX(-50%) translateY(6px);
      background: #18181c;
      border: 1px solid #ef4444;
      color: #fca5a5;
      padding: 8px 14px;
      border-radius: var(--radius-md);
      font-size: 12px;
      font-weight: 600;
      opacity: 0;
      transition: opacity .2s, transform .2s;
      pointer-events: none;
      z-index: 999;
      max-width: 90%;
      text-align: center;
    }
    #toast.show { opacity: 1; transform: translateX(-50%) translateY(0); }

    .sr-only {
      position: absolute !important;
      width: 1px !important;
      height: 1px !important;
      padding: 0 !important;
      margin: -1px !important;
      overflow: hidden !important;
      clip: rect(0, 0, 0, 0) !important;
      white-space: nowrap !important;
      border: 0 !important;
    }
  </style>
</head>
@php
    $assistantEmbedConfig = [
        'apiUrl' => rtrim(config('vulnix.api_url'), '/') . '/api/v1/assistant',
        'logoUrl' => Vite::asset('resources/images/logo.png'),
        'saudacao' => 'Olá! Posso ajudar com alvos, varreduras, resultados e relatórios. O que você precisa fazer?',
    ];
@endphp
<body id="vx-assistant-app" data-config='@json($assistantEmbedConfig)'>

  <h1 class="sr-only">Assistente Vulnix</h1>

  <div id="messages" role="log" aria-label="Conversa com o Assistente Vulnix" aria-live="polite"></div>

  <div class="input-area">
    <div id="assistant-mode" class="assistant-mode" aria-live="polite"></div>
    <div id="suggestions" class="suggestions" role="list" aria-label="Sugestões rápidas"></div>
    <div class="input-row">
      <textarea id="input" rows="1" placeholder="Ex.: Como cadastro um alvo?" autocomplete="off" aria-label="Mensagem para o Assistente Vulnix" aria-controls="messages"></textarea>
      <button id="send-btn" aria-label="Enviar">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
          <path d="M22 2L11 13"/><path d="M22 2L15 22 11 13 2 9l20-7z"/>
        </svg>
      </button>
    </div>
  </div>

  <div id="toast"></div>

  <script src="{{ asset('js/vx-assistant-embed.js') }}" defer></script>
</body>
</html>
