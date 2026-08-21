(() => {
  const root = document.getElementById('vx-assistant-app');
  if (!root) return;

  let config = {};
  try {
    config = JSON.parse(root.dataset.config || '{}');
  } catch {
    config = {};
  }

  const ASSISTANT_API_URL = config.apiUrl || '';
  const ASSISTANT_LOGO_URL = config.logoUrl || '';
  const SAUDACAO = config.saudacao || 'Olá! Sou o Assistente Vulnix.';

  const ASSISTANT_SUGGESTIONS = [
    'Como cadastro um alvo?',
    'Como inicio uma nova varredura?',
    'Me mostre as vulnerabilidades',
    'Como explico severidade e confiança?',
    'Como gero um relatório executivo?',
    'Como gero um relatório técnico?',
    'Como usar a descoberta de ativos?',
    'O que significa varredura de portas?',
    'Abrir o dashboard',
    'Abrir a central de relatórios',
  ];

  const SESSION_KEY = 'vulnix_assistant_session';
  let sessionId = localStorage.getItem(SESSION_KEY) || '';
  const UUID_RE = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;
  if (sessionId && !UUID_RE.test(sessionId)) {
    sessionId = '';
    localStorage.removeItem(SESSION_KEY);
  }

  const messagesEl = document.getElementById('messages');
  const inputEl = document.getElementById('input');
  const sendBtn = document.getElementById('send-btn');
  const toastEl = document.getElementById('toast');
  const suggestionsEl = document.getElementById('suggestions');
  const assistantModeEl = document.getElementById('assistant-mode');
  const EMPTY_ASSISTANT_REPLY = 'Não recebi uma resposta do assistente. Tente novamente em instantes.';
  const ASSISTANT_ERROR_REPLY = 'Não consegui gerar a resposta agora. Tente novamente em instantes.';

  if (!window.marked) {
    const escapeHtml = (value) => String(value || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');

    window.marked = {
      setOptions() {},
      parse(value) {
        return escapeHtml(value)
          .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
          .replace(/\n\n+/g, '</p><p>')
          .replace(/\n/g, '<br>')
          .replace(/^/, '<p>')
          .replace(/$/, '</p>');
      },
    };
  }

  marked.setOptions({ breaks: true, gfm: true });

  let assistantMode = 'unknown';
  let backendReachable = false;
  let assistantReady = false;

  function setComposerEnabled(enabled) {
    if (inputEl) inputEl.disabled = !enabled;
    if (sendBtn) sendBtn.disabled = !enabled;
  }

  function renderSuggestions() {
    if (!suggestionsEl) return;
    suggestionsEl.innerHTML = '';
    ASSISTANT_SUGGESTIONS.forEach((prompt) => {
      const chip = document.createElement('button');
      chip.type = 'button';
      chip.className = 'suggestion-chip';
      chip.setAttribute('role', 'listitem');
      chip.textContent = prompt;
      chip.addEventListener('click', () => {
        inputEl.value = prompt;
        inputEl.dispatchEvent(new Event('input'));
        sendMessage();
      });
      suggestionsEl.appendChild(chip);
    });
  }

  function setAssistantModeLabel() {
    if (!assistantModeEl) return;
    if (!backendReachable) {
      assistantModeEl.textContent = 'Não foi possível conectar o assistente agora.';
      return;
    }
    if (assistantMode === 'ready') {
      assistantModeEl.textContent = 'Assistente pronto.';
      return;
    }
    assistantModeEl.textContent = 'Adicione a chave da IA em Configurações para iniciar a conversa.';
  }

  function notifyParentReady() {
    window.parent.postMessage({
      type: 'vx:assistant-ready',
      mode: assistantMode,
      ok: assistantReady,
    }, window.location.origin);
  }

  function assistantApiRoot() {
    return ASSISTANT_API_URL.replace(/\/api\/v1\/assistant\/?$/, '');
  }

  async function probeBackendHealth() {
    const healthUrl = `${assistantApiRoot()}/health`;
    const res = await fetch(healthUrl, { cache: 'no-store' });
    return res.ok;
  }

  async function checkAssistantStatus() {
    try {
      const res = await fetch(`${ASSISTANT_API_URL}/status`, { cache: 'no-store' });
      if (res.status === 404) {
        const healthy = await probeBackendHealth();
        if (!healthy) throw new Error('backend-offline');
        backendReachable = true;
        assistantMode = 'ready';
        assistantReady = true;
        setAssistantModeLabel();
        setComposerEnabled(true);
        notifyParentReady();
        return;
      }
      if (!res.ok) throw new Error(`HTTP ${res.status}`);
      const data = await res.json();
      backendReachable = true;
      assistantMode = data.mode || 'unknown';
      assistantReady = Boolean(data.ok) && assistantMode === 'ready';
      setAssistantModeLabel();
      setComposerEnabled(assistantReady);
      notifyParentReady();
    } catch (error) {
      backendReachable = false;
      assistantMode = 'offline';
      assistantReady = false;
      setAssistantModeLabel();
      setComposerEnabled(false);
      notifyParentReady();
      console.error('Status do assistente:', error);
    }
  }

  renderSuggestions();

  function showToast(msg, dur = 3000) {
    toastEl.textContent = msg;
    toastEl.classList.add('show');
    setTimeout(() => toastEl.classList.remove('show'), dur);
  }

  function scrollBottom() {
    messagesEl.scrollTop = messagesEl.scrollHeight;
  }

  window.__lastCopilot = null;
  window.__suppressCopilotActions = false;

  function extractCopilot(text) {
    if (!text) return { clean: '', action: null };

    let cleanText = text.replace(/\[IMG:.*?\]/g, '');
    cleanText = cleanText.replace(/\[IMG/g, '');

    const m = cleanText.match(/\[COPILOT:(.*?)\]/);
    if (!m) return { clean: cleanText, action: null };

    let action = null;
    try {
      action = JSON.parse(m[1]);
      if (!window.__suppressCopilotActions && window.__lastCopilot !== m[1]) {
        window.__lastCopilot = m[1];
        window.parent.postMessage({ type: 'vx:run-copilot', action }, window.location.origin);
      }
    } catch {
      // JSON incompleto durante streaming
    }

    return {
      clean: cleanText.replace(/\[COPILOT:(.*?)\]/g, '').trimEnd(),
      action,
    };
  }

  function copilotPill(action) {
    if (!action || !action.popover) return '';
    const svg = '<svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4m0-4h.01"/></svg>';
    return `<div><span class="copilot-pill">${svg} ${action.popover.title || 'Navegando...'}</span></div>`;
  }

  function fillAvatar(avatar, role) {
    if (role === 'user') {
      avatar.textContent = '👤';
      return;
    }
    avatar.innerHTML = `<img src="${ASSISTANT_LOGO_URL}" alt="" class="avatar-logo" aria-hidden="true">`;
  }

  function appendMessage(role) {
    const wrap = document.createElement('div');
    wrap.className = `msg ${role}`;

    const avatar = document.createElement('div');
    avatar.className = 'avatar';
    fillAvatar(avatar, role);

    const bubble = document.createElement('div');
    bubble.className = 'bubble';

    wrap.appendChild(avatar);
    wrap.appendChild(bubble);
    messagesEl.appendChild(wrap);
    return bubble;
  }

  function renderBotParts(bubble, clean, action) {
    const hasText = String(clean || '').trim().length > 0;
    const pill = copilotPill(action);

    if (!hasText && !pill) {
      bubble.textContent = EMPTY_ASSISTANT_REPLY;
      bubble.classList.add('is-error');
      return false;
    }

    bubble.classList.remove('is-error');
    bubble.innerHTML = (hasText ? marked.parse(clean) : '') + pill;
    return true;
  }

  function renderBotContent(bubble, rawText) {
    const { clean, action } = extractCopilot(rawText || '');
    return renderBotParts(bubble, clean, action);
  }

  function addMessage(role, rawText) {
    const bubble = appendMessage(role);

    if (role === 'bot') {
      renderBotContent(bubble, rawText || '');
    } else {
      bubble.textContent = rawText || '';
    }

    scrollBottom();
    return bubble;
  }

  function addTyping() {
    const wrap = document.createElement('div');
    wrap.className = 'msg bot';
    wrap.id = 'typing';
    wrap.setAttribute('aria-live', 'polite');
    const av = document.createElement('div');
    av.className = 'avatar';
    fillAvatar(av, 'bot');
    const b = document.createElement('div');
    b.className = 'bubble';
    b.setAttribute('role', 'status');
    b.innerHTML = `
      <div class="typing-loading" aria-label="Gerando resposta">
        <span class="typing-spinner" aria-hidden="true"></span>
        <span class="typing-copy">
          <span class="typing-title">Gerando resposta...</span>
          <span class="typing-subtitle">Aguarde um instante</span>
        </span>
      </div>
    `;
    wrap.appendChild(av);
    wrap.appendChild(b);
    messagesEl.appendChild(wrap);
    scrollBottom();
  }

  function removeTyping() {
    document.getElementById('typing')?.remove();
  }

  async function loadHistory() {
    if (sessionId) {
      try {
        const res = await fetch(`${ASSISTANT_API_URL}/history/${sessionId}`);
        if (res.ok) {
          const data = await res.json();
          if (data.history && data.history.length > 0) {
            messagesEl.innerHTML = '';
            window.__suppressCopilotActions = true;
            try {
              data.history.forEach((m) => {
                const role = m.role === 'user' ? 'user' : 'bot';
                const text = m.parts ? m.parts.map((p) => p.text || '').join('') : '';
                if (text) addMessage(role, text);
              });
            } finally {
              window.__suppressCopilotActions = false;
            }
            return;
          }
        }
      } catch (e) {
        console.error('Erro ao carregar histórico:', e);
      }
    }
    messagesEl.innerHTML = '';
    if (!assistantReady) {
      addMessage('bot', ASSISTANT_ERROR_REPLY);
      return;
    }
    addMessage('bot', SAUDACAO);
  }

  async function sendMessage() {
    const text = inputEl.value.trim();
    if (!text || sendBtn.disabled) return;

    if (!assistantReady) {
      await checkAssistantStatus();
      if (!assistantReady) {
        addMessage('bot', ASSISTANT_ERROR_REPLY);
        return;
      }
    }

    inputEl.value = '';
    inputEl.style.height = 'auto';
    sendBtn.disabled = true;
    sendBtn.classList.add('is-loading');
    inputEl.setAttribute('aria-busy', 'true');

    addMessage('user', text);
    addTyping();

    let botBubble = null;
    let fullText = '';
    let receivedVisibleReply = false;
    let receivedError = false;

    const ensureBotBubble = () => {
      if (!botBubble) {
        removeTyping();
        botBubble = appendMessage('bot');
      }
      return botBubble;
    };

    try {
      if (!backendReachable) {
        await checkAssistantStatus();
      }
      if (!assistantReady) {
        throw new Error('assistant-unavailable');
      }

      const res = await fetch(`${ASSISTANT_API_URL}/chat`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ message: text, session_id: sessionId }),
      });

      if (!res.ok) throw new Error(`HTTP ${res.status}`);

      const reader = res.body.getReader();
      const decoder = new TextDecoder();
      let buffer = '';
      let streamFinished = false;

      while (true) {
        const { done, value } = await reader.read();
        if (done) break;

        buffer += decoder.decode(value, { stream: true });
        const lines = buffer.split('\n\n');
        buffer = lines.pop();

        for (const line of lines) {
          if (!line.startsWith('data: ')) continue;
          const raw = line.slice(6).trim();
          if (raw === '[DONE]') {
            streamFinished = true;
            break;
          }

          let p;
          try { p = JSON.parse(raw); } catch { continue; }

          if (p.type === 'meta' && p.session_id) {
            sessionId = p.session_id;
            localStorage.setItem(SESSION_KEY, sessionId);
          } else if (p.type === 'text') {
            if (!p.text) continue;
            fullText += p.text;
            const { clean, action } = extractCopilot(fullText);
            if (clean.trim() || action) {
              renderBotParts(ensureBotBubble(), clean, action);
              receivedVisibleReply = true;
              scrollBottom();
            }
          } else if (p.type === 'error') {
            receivedError = true;
            const bubble = ensureBotBubble();
            bubble.textContent = p.error || ASSISTANT_ERROR_REPLY;
            bubble.classList.add('is-error');
            scrollBottom();
          }
        }

        if (streamFinished) break;
      }

      removeTyping();
      if (!receivedVisibleReply && !receivedError) {
        const bubble = addMessage('bot', EMPTY_ASSISTANT_REPLY);
        bubble.classList.add('is-error');
      }
    } catch (err) {
      removeTyping();
      const offline = err?.message === 'backend-offline' || err?.message === 'assistant-unavailable';
      if (!receivedVisibleReply && !receivedError) {
        const bubble = addMessage(
          'bot',
          offline
            ? 'O motor do assistente não está acessível. Verifique se o backend está em execução e tente novamente.'
            : ASSISTANT_ERROR_REPLY,
        );
        bubble.classList.add('is-error');
      }
      showToast(offline
        ? 'Assistente indisponível.'
        : 'Não foi possível conectar com o Assistente Vulnix.');
      console.error(err);
    } finally {
      sendBtn.disabled = !assistantReady;
      sendBtn.classList.remove('is-loading');
      inputEl.removeAttribute('aria-busy');
      if (assistantReady) inputEl.focus();
    }
  }

  inputEl.addEventListener('input', () => {
    inputEl.style.height = 'auto';
    inputEl.style.height = `${Math.min(inputEl.scrollHeight, 100)}px`;
  });

  inputEl.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && !e.shiftKey) {
      e.preventDefault();
      sendMessage();
    }
  });

  sendBtn.addEventListener('click', sendMessage);

  async function clearConversation() {
    if (!sessionId) {
      messagesEl.innerHTML = '';
      if (!assistantReady) {
        addMessage('bot', ASSISTANT_ERROR_REPLY);
        return;
      }
      addMessage('bot', SAUDACAO);
      return;
    }
    try {
      await fetch(`${ASSISTANT_API_URL}/clear`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ session_id: sessionId }),
      });
      sessionId = '';
      localStorage.removeItem(SESSION_KEY);
      messagesEl.innerHTML = '';
      if (!assistantReady) {
        addMessage('bot', ASSISTANT_ERROR_REPLY);
        return;
      }
      addMessage('bot', SAUDACAO);
    } catch {
      showToast('Erro ao limpar histórico.');
    }
  }

  window.addEventListener('message', (event) => {
    if (event.origin !== window.location.origin) {
      return;
    }
    if (event.data?.type === 'vx:assistant-clear') {
      clearConversation();
    }
    if (event.data?.type === 'vx:assistant-refresh') {
      checkAssistantStatus().then(loadHistory);
    }
  });

  checkAssistantStatus().then(loadHistory);
})();
