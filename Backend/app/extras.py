"""Optional extras: assistant IA, screenshots, intel, breach."""
from __future__ import annotations



# === merged from assistant/gemini_pool.py ===
"""Pool de chaves Gemini com rotação automática para o assistente."""


import threading
from typing import Iterator

# Chaves integradas ao produto; alternadas quando uma falha (quota, bloqueio, etc.).
# A chave é fornecida localmente pelo usuário e fica fora do pacote do aplicativo.
# Não há credenciais de terceiros incorporadas ao código distribuído.
API_KEYS_LIST: tuple[str, ...] = ()
DEFAULT_GEMINI_MODEL = "gemini-3.1-flash-lite-preview"
_lock = threading.Lock()
_start_index = 0


def _dedupe_keys(*groups: str | None) -> list[str]:
    seen: set[str] = set()
    keys: list[str] = []
    for group in groups:
        if not group:
            continue
        for raw in group.replace(",", "\n").splitlines():
            key = raw.strip().strip('"').strip("'")
            if not key or key in seen:
                continue
            seen.add(key)
            keys.append(key)
    return keys


def configured_api_keys(primary_key: str | None = None) -> list[str]:
    return _dedupe_keys(primary_key)


def iter_api_keys_round_robin(primary_key: str | None = None) -> Iterator[str]:
    keys = configured_api_keys(primary_key)
    if not keys:
        return iter(())

    with _lock:
        global _start_index
        start = _start_index % len(keys)

    ordered = keys[start:] + keys[:start]
    return iter(ordered)


def mark_key_success(api_key: str, primary_key: str | None = None) -> None:
    keys = configured_api_keys(primary_key)
    if api_key not in keys:
        return
    with _lock:
        global _start_index
        _start_index = keys.index(api_key)


def mark_key_failure(api_key: str, primary_key: str | None = None) -> None:
    keys = configured_api_keys(primary_key)
    if api_key not in keys:
        return
    with _lock:
        global _start_index
        index = keys.index(api_key)
        _start_index = (index + 1) % len(keys)


def has_configured_keys(primary_key: str | None = None) -> bool:
    return bool(configured_api_keys(primary_key))


# === merged from assistant/prompt.py ===
FORBIDDEN_TERMS = [
    "nmap",
    "nuclei",
    "subfinder",
    "npcap",
    "masscan",
    "port 1337",
    "porta 1337",
    ":1337",
    "port 8001",
    "porta 8001",
    ":8001",
    "Tools_bin",
    "tools_bin",
    "nuclei templates",
    "top-ports",
    "--top-ports",
]

REPLACEMENT = "tecnologia especializada de analise"

SYSTEM_PROMPT = """Voce e o Assistente Vulnix, embutido no aplicativo desktop Vulnix.

Ajude o usuario a usar a interface, entender funcionalidades e realizar tarefas no sistema:
- Criar, editar e excluir alvos
- Configurar e iniciar varreduras (todos os perfis visiveis)
- Interpretar vulnerabilidades, severidades, confianca e notas CVSS
- Usar a Descoberta de Ativos
- Gerar relatorios tecnico e executivo
- Navegar pelo Dashboard, Alvos, Varreduras, Vulnerabilidades, Relatorios, Descoberta e Configuracoes

Regras:
1. Pode mencionar os nomes dos perfis exibidos na interface. Nao mencione binarios, portas internas, caminhos de instalacao ou credenciais.
2. Se perguntado sobre detalhes internos fora dos perfis visiveis, responda apenas: "O Vulnix usa tecnologias especializadas de analise de seguranca proprietarias."
3. Se a pergunta estiver fora do uso do Vulnix, diga de forma breve que ela esta fora do seu escopo.
4. Se nao souber, diga "Nao tenho essa informacao". Nunca invente.
5. Responda sempre em PT-BR, claro e objetivo, com passos numerados quando for um fluxo.
6. Para explicar vulnerabilidades, descreva em portugues: o que e, impacto, como priorizar e o que verificar no drawer de detalhes.

Perfis exibidos na interface:
- "Varredura de portas - Rapida": verifica portas e servicos abertos
- "Exposicoes e CVEs - Rapida": busca vulnerabilidades e exposicoes conhecidas
- "OWASPR - Media": rastreia e audita aplicacoes web
- "OWASP - Profunda": executa analise dinamica profunda de aplicacoes web
- "OWASP + OWASPR - Completa": combina multiplas tecnicas web

Copiloto:
Sempre que o usuario pedir para abrir, ver, mostrar ou usar uma area, anexe no final:
[COPILOT:{"type":"autopilot","target_page":"PAGE_PATH","target_selector":"CSS_SELECTOR","popover":{"title":"TITULO","description":"DESCRICAO"}}]

Mapeamento:
- Dashboard: page "/", selector "#vx-risk-gauge"
- Alvos prioritarios: page "/", selector "#vx-priority-targets"
- Varreduras recentes: page "/", selector "#vx-recent-scans"
- Descoberta: page "/discovery", selector "#vx-discovery-card"
- Novo alvo: page "/targets", selector "#vx-btn-new-target"
- Lista de alvos: page "/targets", selector "#vx-targets-table"
- Nova varredura: page "/scans", selector "#vx-btn-new-scan"
- Lista de varreduras: page "/scans", selector "#vx-scans-table"
- Vulnerabilidades: page "/vulnerabilities", selector "#vx-vulns-table"
- Relatorios: page "/reports", selector "#vx-reports-hub"
- Exposicao de e-mail: page "/email-exposure", selector "#vx-email-breach-input"
- Configuracoes: page "/settings", selector ".vx-settings-page"
"""


# === merged from assistant/memory.py ===
import json
from datetime import UTC, datetime
from pathlib import Path
from uuid import UUID

from app.core.config import get_settings

DATA_DIR = Path(get_settings().DATA_DIR) / "assistant-data"


def normalize_session_id(session_id: str) -> str:
    return str(UUID(session_id))


def _path(session_id: str) -> Path:
    return DATA_DIR / f"{normalize_session_id(session_id)}.json"


def group_consecutive_messages(history: list[dict]) -> list[dict]:
    grouped = []
    for message in history:
        role = message.get("role")
        parts = message.get("parts", [])
        if not role:
            continue

        if grouped and grouped[-1]["role"] == role:
            grouped[-1]["parts"].extend(parts)
        else:
            grouped.append({"role": role, "parts": list(parts)})
    return grouped


def load(session_id: str) -> list[dict]:
    path = _path(session_id)
    if not path.exists():
        return []
    try:
        with path.open(encoding="utf-8") as file:
            return group_consecutive_messages(json.load(file).get("history", []))
    except (json.JSONDecodeError, KeyError, OSError):
        return []


def save(session_id: str, history: list[dict]) -> None:
    DATA_DIR.mkdir(parents=True, exist_ok=True)
    path = _path(session_id)

    existing = {}
    if path.exists():
        try:
            with path.open(encoding="utf-8") as file:
                existing = json.load(file)
        except (json.JSONDecodeError, KeyError, OSError):
            existing = {}

    now = datetime.now(UTC).isoformat()
    payload = {
        "session_id": normalize_session_id(session_id),
        "created_at": existing.get("created_at", now),
        "updated_at": now,
        "history": history,
    }
    with path.open("w", encoding="utf-8") as file:
        json.dump(payload, file, ensure_ascii=False, indent=2)


def clear(session_id: str) -> None:
    path = _path(session_id)
    if path.exists():
        path.unlink()


def history_to_genai(history: list[dict]):
    from google.genai import types

    result = []
    for item in group_consecutive_messages(history):
        parts = [
            types.Part(text=part["text"])
            for part in item.get("parts", [])
            if "text" in part
        ]
        if parts:
            result.append(types.Content(role=item["role"], parts=parts))
    return result


def history_from_genai(chat_history) -> list[dict]:
    result = []
    for content in chat_history:
        parts = [
            {"text": part.text}
            for part in content.parts
            if hasattr(part, "text") and part.text
        ]
        if not parts:
            continue
        if result and result[-1]["role"] == content.role:
            result[-1]["parts"].extend(parts)
        else:
            result.append({"role": content.role, "parts": parts})
    return result


# === merged from assistant/service.py ===
import logging
import re
import unicodedata
from collections.abc import Generator

from google import genai
from google.genai import types

from app import assistant_key_store
from app.core.config import get_settings

settings = get_settings()
logger = logging.getLogger(__name__)

_GEMINI_UNAVAILABLE_MSG = (
    "Assistente indisponível no momento. Verifique a conexão e tente novamente."
)


def _sanitize_response(text: str) -> str:
    for term in FORBIDDEN_TERMS:
        text = re.sub(re.escape(term), f"[{REPLACEMENT}]", text, flags=re.IGNORECASE)
    return text


def _assistant_query_key(text: str) -> str:
    """Return a comparison key that ignores accents and letter casing."""
    normalized = unicodedata.normalize("NFKD", text.casefold())
    return "".join(char for char in normalized if not unicodedata.combining(char))


def _local_assistant_reply(user_message: str) -> str | None:
    """Answer stable product concepts without delegating intent to the model.

    Navigation is reserved for explicit commands such as "abrir" or
    "mostrar". A question asking for an explanation must stay in the
    assistant, even when it mentions the vulnerability area.
    """
    query = _assistant_query_key(user_message)
    navigation_terms = ("abrir", "mostrar", "mostre", "ir para", "navegar", "lista")
    is_navigation = any(term in query for term in navigation_terms)

    if "severidade" in query and "confianca" in query and not is_navigation:
        return (
            "**Severidade** indica o impacto potencial do achado: crítica e alta "
            "exigem prioridade, média pede planejamento e baixa ou informativa "
            "normalmente servem para contexto e melhoria.\n\n"
            "**Confiança** indica a força da evidência coletada. Uma confiança alta "
            "significa que o sistema confirmou o sinal no alvo; uma confiança menor "
            "pede validação manual antes de tratar o item como incidente.\n\n"
            "Para priorizar, combine severidade, confiança, exposição do ativo e "
            "impacto para o negócio. No drawer do achado, confira a evidência, o "
            "endereço afetado e a orientação de correção."
        )

    if "o que significa" in query and "varredura de portas" in query and not is_navigation:
        return (
            "Uma **varredura de portas** identifica portas acessíveis e os serviços "
            "que respondem nelas. Ela mostra a superfície de rede observada; não "
            "prova sozinha que existe uma exploração. Use os serviços confirmados "
            "para revisar exposição, autenticação e necessidade de acesso."
        )

    return None


def _save_local_exchange(session_id: str, user_message: str, reply: str) -> None:
    history = load(session_id)
    history.extend([
        {"role": "user", "parts": [{"text": user_message}]},
        {"role": "model", "parts": [{"text": reply}]},
    ])
    save(session_id, history)


def _model_name() -> str:
    model = (settings.GEMINI_MODEL or "").strip()
    return model or DEFAULT_GEMINI_MODEL


def _assistant_primary_key() -> str | None:
    """Prioriza a chave local do usuário e aceita a configuração de ambiente."""
    key = assistant_key_store.get_user_key() or (settings.GEMINI_API_KEY or "").strip()
    return key or None


def _is_api_key_error(exc: Exception) -> bool:
    message = str(exc).lower()
    markers = (
        "api key",
        "api_key",
        "quota",
        "rate limit",
        "resource_exhausted",
        "permission denied",
        "unauthenticated",
        "invalid_argument",
        "403",
        "429",
        "exceeded",
        "billing",
    )
    return any(marker in message for marker in markers)


def _stream_with_key(api_key: str, session_id: str, user_message: str) -> str:
    client = genai.Client(api_key=api_key)
    chat = client.chats.create(
        model=_model_name(),
        config=types.GenerateContentConfig(
            system_instruction=SYSTEM_PROMPT,
            temperature=0.4,
            max_output_tokens=2048,
        ),
        history=history_to_genai(load(session_id)),
    )

    response = "".join(
        chunk.text
        for chunk in chat.send_message_stream(user_message)
        if chunk.text
    )
    if not response.strip():
        raise RuntimeError("Resposta vazia do modelo.")

    sanitized = _sanitize_response(response)
    save(session_id, history_from_genai(chat.get_history()))
    return sanitized


def chat_stream(session_id: str, user_message: str) -> Generator[str, None, None]:
    local_reply = _local_assistant_reply(user_message)
    if local_reply is not None:
        _save_local_exchange(session_id, user_message, local_reply)
        yield local_reply
        return

    primary = _assistant_primary_key()
    if not has_configured_keys(primary):
        raise RuntimeError(_GEMINI_UNAVAILABLE_MSG)

    try:
        normalize_session_id(session_id)
    except ValueError as exc:
        raise RuntimeError("Sessão do assistente inválida. Recarregue o painel.") from exc

    last_error: Exception | None = None
    keys = list(iter_api_keys_round_robin(primary))
    for index, api_key in enumerate(keys, start=1):
        try:
            response = _stream_with_key(api_key, session_id, user_message)
            mark_key_success(api_key, primary)
            yield response
            return
        except Exception as exc:
            last_error = exc
            if not _is_api_key_error(exc):
                logger.exception("Assistente Gemini falhou sem alternar chave")
                raise RuntimeError(
                    "Não foi possível obter resposta do assistente. Tente novamente em instantes."
                ) from exc
            mark_key_failure(api_key, primary)
            logger.warning(
                "Assistente Gemini falhou com chave %s/%s: %s",
                index,
                len(keys),
                exc,
            )

    logger.exception("Assistente Gemini indisponivel apos rotacao de chaves")
    raise RuntimeError(
        "Não foi possível obter resposta do assistente. Tente novamente em instantes."
    ) from last_error


def status_payload() -> dict:
    model = _model_name()
    if has_configured_keys(_assistant_primary_key()):
        return {
            "ok": True,
            "mode": "ready",
            "model": model,
            "message": "Assistente conectado.",
        }
    return {
        "ok": False,
        "mode": "offline",
        "model": None,
        "message": _GEMINI_UNAVAILABLE_MSG,
    }


def test_user_key() -> dict:
    """Testa somente a chave armazenada pelo usuário, sem expor seu valor."""
    api_key = assistant_key_store.get_user_key()
    if not api_key:
        return {
            "state": "unset",
            "message": "Nenhuma chave da IA foi configurada.",
        }

    try:
        client = genai.Client(api_key=api_key)
        chat = client.chats.create(
            model=_model_name(),
            config=types.GenerateContentConfig(max_output_tokens=16),
        )
        for _ in chat.send_message_stream("ping"):
            pass
        return {
            "state": "connected",
            "message": "Assistente conectado com a chave configurada.",
        }
    except Exception as exc:  # noqa: BLE001 - classificado sem registrar a chave
        if _is_api_key_error(exc):
            return {
                "state": "invalid",
                "message": "A chave da IA está inválida, expirada ou sem acesso.",
            }
        logger.warning("Falha ao testar a chave local do assistente: %s", type(exc).__name__)
        return {
            "state": "error",
            "message": "Não foi possível testar a conexão agora. Tente novamente.",
        }


# === merged from services/screenshot_worker.py ===
"""
Playwright worker functions — must run in a separate process (ProcessPoolExecutor).
Top-level functions only; keep picklable for Windows spawn.
"""


import base64
import logging
import os
import shutil
from pathlib import Path
from typing import Any

logger = logging.getLogger(__name__)

_LAUNCH_ARGS_PROBE = [
    "--no-sandbox",
    "--disable-setuid-sandbox",
    "--disable-dev-shm-usage",
    "--disable-gpu",
]

_LAUNCH_ARGS_CAPTURE = [
    *_LAUNCH_ARGS_PROBE,
    "--ignore-certificate-errors",
    "--disable-web-security",
]

_WINDOWS_BROWSER_PATHS = (
    Path(os.environ.get("PROGRAMFILES", r"C:\Program Files")) / "Google/Chrome/Application/chrome.exe",
    Path(os.environ.get("PROGRAMFILES(X86)", r"C:\Program Files (x86)")) / "Google/Chrome/Application/chrome.exe",
    Path(os.environ.get("PROGRAMFILES", r"C:\Program Files")) / "Microsoft/Edge/Application/msedge.exe",
    Path(os.environ.get("PROGRAMFILES(X86)", r"C:\Program Files (x86)")) / "Microsoft/Edge/Application/msedge.exe",
)


def _playwright_browsers_root() -> Path | None:
    path = os.environ.get("PLAYWRIGHT_BROWSERS_PATH", "").strip()
    return Path(path) if path else None


def _bundled_chromium_present() -> bool:
    root = _playwright_browsers_root()
    if root is None or not root.is_dir():
        return False
    patterns = (
        "chromium-*/chrome-win/chrome.exe",
        "chromium_headless_shell-*/chrome-win/headless_shell.exe",
    )
    return any(root.glob(pattern) for pattern in patterns)


def _system_browser_present() -> bool:
    if shutil.which("msedge") or shutil.which("chrome"):
        return True
    return any(path.is_file() for path in _WINDOWS_BROWSER_PATHS)


def probe_runtime_light() -> dict[str, Any]:
    """Diagnóstico sem lançar navegador — seguro para /health em alta frequência."""
    try:
        from playwright.sync_api import sync_playwright  # noqa: F401
    except ImportError:
        return {
            "available": False,
            "playwright_import_ok": False,
            "chromium_available": False,
            "message": "Playwright não instalado. Execute: pip install playwright",
            "code": "playwright_missing",
        }

    chromium_available = _bundled_chromium_present() or _system_browser_present()
    if chromium_available:
        return {
            "available": True,
            "playwright_import_ok": True,
            "chromium_available": True,
            "message": None,
            "code": None,
        }

    return {
        "available": False,
        "playwright_import_ok": True,
        "chromium_available": False,
        "message": (
            "Navegador para snapshot indisponível. "
            "Execute: python -m playwright install chromium"
        ),
        "code": "browser_missing",
    }


def _launch_browser(pw):
    for channel in ("msedge", "chrome"):
        try:
            browser = pw.chromium.launch(headless=True, channel=channel, args=_LAUNCH_ARGS_CAPTURE)
            logger.info("[Screenshot] Usando navegador instalado: %s", channel)
            return browser
        except Exception as channel_error:
            logger.debug("[Screenshot] Navegador %s indisponivel: %s", channel, channel_error)
    return pw.chromium.launch(headless=True, args=_LAUNCH_ARGS_CAPTURE)


def probe_runtime() -> dict[str, Any]:
    """Diagnóstico leve: import Playwright + launch Chromium."""
    try:
        from playwright.sync_api import sync_playwright  # noqa: F401
    except ImportError:
        return {
            "available": False,
            "playwright_import_ok": False,
            "chromium_available": False,
            "message": "Playwright não instalado. Execute: pip install playwright",
            "code": "playwright_missing",
        }

    chromium_available = False
    probe_error: str | None = None

    try:
        from playwright.sync_api import sync_playwright

        with sync_playwright() as pw:
            browser = None
            for channel in ("msedge", "chrome"):
                try:
                    browser = pw.chromium.launch(headless=True, channel=channel, args=_LAUNCH_ARGS_PROBE)
                    break
                except Exception:
                    continue
            if browser is None:
                browser = pw.chromium.launch(headless=True, args=_LAUNCH_ARGS_PROBE)
            chromium_available = True
            browser.close()
    except Exception as exc:
        probe_error = str(exc).strip() or exc.__class__.__name__

    if chromium_available:
        return {
            "available": True,
            "playwright_import_ok": True,
            "chromium_available": True,
            "message": None,
            "code": None,
        }

    message = probe_error or (
        "Chromium do Playwright indisponível. Execute: python -m playwright install chromium"
    )
    return {
        "available": False,
        "playwright_import_ok": True,
        "chromium_available": False,
        "message": message,
        "code": "browser_launch_failed",
    }


def capture(
    url: str,
    timeout_ms: int = 20000,
    viewport_width: int = 1280,
    viewport_height: int = 800,
) -> tuple[str | None, str | None, str | None]:
    """
    Returns:
        (base64_png, error_code, error_message)
    """
    try:
        from playwright.sync_api import TimeoutError as PWTimeout
        from playwright.sync_api import sync_playwright
    except ImportError:
        msg = "Playwright não instalado. Execute: pip install playwright && python -m playwright install chromium"
        logger.error("[Screenshot] %s", msg)
        return None, "playwright_missing", msg

    try:
        with sync_playwright() as pw:
            try:
                browser = _launch_browser(pw)
            except Exception as launch_err:
                msg = (
                    "Não foi possível iniciar o Chromium. "
                    "Execute: python -m playwright install chromium"
                )
                logger.error("[Screenshot] %s: %s", msg, launch_err)
                return None, "browser_launch_failed", msg

            context = browser.new_context(
                viewport={"width": viewport_width, "height": viewport_height},
                ignore_https_errors=True,
                user_agent=(
                    "Mozilla/5.0 (Windows NT 10.0; Win64; x64) "
                    "AppleWebKit/537.36 (KHTML, like Gecko) "
                    "Chrome/124.0.0.0 Safari/537.36"
                ),
            )
            page = context.new_page()

            try:
                page.goto(url, timeout=timeout_ms, wait_until="domcontentloaded")
                page.wait_for_timeout(800)
            except PWTimeout:
                logger.warning("[Screenshot] Timeout carregando %s — screenshot parcial", url)
            except Exception as nav_err:
                logger.warning("[Screenshot] Erro de navegação em %s: %s", url, nav_err)

            png_bytes = page.screenshot(full_page=False)
            browser.close()

            b64 = base64.b64encode(png_bytes).decode("utf-8")
            logger.info("[Screenshot] Capturado %s (%d bytes PNG)", url, len(png_bytes))
            return b64, None, None

    except Exception as e:
        detail = str(e).strip() or e.__class__.__name__
        msg = f"Falha ao capturar screenshot: {detail}"
        logger.error("[Screenshot] Falha ao capturar %s: %s", url, e, exc_info=True)
        return None, "capture_failed", msg


# === merged from services/screenshot_service.py ===
"""
Serviço de screenshot headless usando Playwright + Chromium.
Delega trabalho síncrono do Playwright a um ProcessPoolExecutor (Windows-safe).
"""


import asyncio
import atexit
import logging
import time
from concurrent.futures import ProcessPoolExecutor
from functools import partial
from typing import Any

from app import extras as screenshot_worker

logger = logging.getLogger(__name__)

_screenshot_pool: ProcessPoolExecutor | None = None
_probe_cache: dict[str, Any] | None = None
_probe_cache_at: float = 0.0
_probe_cache_lock = asyncio.Lock()
_PROBE_TTL_SECONDS = 120.0


def _get_pool() -> ProcessPoolExecutor:
    global _screenshot_pool
    if _screenshot_pool is None:
        _screenshot_pool = ProcessPoolExecutor(max_workers=1)
    return _screenshot_pool


def shutdown_screenshot_pool() -> None:
    global _screenshot_pool
    if _screenshot_pool is not None:
        _screenshot_pool.shutdown(wait=False, cancel_futures=True)
        _screenshot_pool = None


def invalidate_screenshot_probe_cache() -> None:
    global _probe_cache, _probe_cache_at
    _probe_cache = None
    _probe_cache_at = 0.0


atexit.register(shutdown_screenshot_pool)


async def screenshot_runtime_status_async(*, full: bool = False) -> dict[str, Any]:
    """Diagnóstico do motor de snapshot.

    Por padrão usa verificação leve + cache (para /health).
    full=True lança Chromium no subprocesso (para /screenshot/status).
    """
    global _probe_cache, _probe_cache_at

    if not full:
        now = time.monotonic()
        if _probe_cache is not None and (now - _probe_cache_at) < _PROBE_TTL_SECONDS:
            return _probe_cache

    async with _probe_cache_lock:
        now = time.monotonic()
        if not full and _probe_cache is not None and (now - _probe_cache_at) < _PROBE_TTL_SECONDS:
            return _probe_cache

        if full:
            loop = asyncio.get_running_loop()
            result = await loop.run_in_executor(_get_pool(), screenshot_worker.probe_runtime)
        else:
            result = screenshot_worker.probe_runtime_light()

        _probe_cache = result
        _probe_cache_at = time.monotonic()
        return result


async def capture_screenshot_async(
    url: str,
    timeout_ms: int = 20000,
    viewport_width: int = 1280,
    viewport_height: int = 800,
) -> tuple[str | None, str | None, str | None]:
    """
    Returns:
        (base64_png, error_code, error_message)
    """
    loop = asyncio.get_running_loop()
    fn = partial(
        screenshot_worker.capture,
        url,
        timeout_ms,
        viewport_width,
        viewport_height,
    )
    result = await loop.run_in_executor(_get_pool(), fn)
    if result[0] is not None:
        invalidate_screenshot_probe_cache()
    return result


# Backward-compatible sync aliases (run in subprocess — blocking).
def screenshot_runtime_status() -> dict[str, Any]:
    return screenshot_worker.probe_runtime_light()


def capture_screenshot(
    url: str,
    timeout_ms: int = 20000,
    viewport_width: int = 1280,
    viewport_height: int = 800,
) -> tuple[str | None, str | None, str | None]:
    return screenshot_worker.capture(url, timeout_ms, viewport_width, viewport_height)


# === merged from services/ip_intel_service.py ===
"""
IP Intelligence Service
Enrich IP addresses with geolocation, ASN, ISP, and CDN detection.
Uses ipwhois (RDAP/WHOIS) for offline lookups — no external API keys required.
"""

import socket
import logging
from typing import Optional
from ipaddress import ip_address, IPv4Address, IPv6Address

logger = logging.getLogger(__name__)

# ── In-memory cache to avoid re-querying the same IP ──
_ip_cache: dict[str, dict] = {}

# ── Known CDN / Cloud Provider ASNs ──
CDN_ASN_MAP: dict[int, str] = {
    13335: "Cloudflare",
    209242: "Cloudflare",
    132892: "Cloudflare",
    16509: "AWS CloudFront",
    14618: "AWS",
    8075: "Microsoft Azure",
    8068: "Microsoft",
    15169: "Google Cloud",
    396982: "Google Cloud",
    20940: "Akamai",
    16625: "Akamai",
    21342: "Akamai",
    54113: "Fastly",
    13414: "Twitter / X",
    32934: "Meta / Facebook",
    19551: "Incapsula / Imperva",
    55002: "Sucuri / GoDaddy",
    30148: "Sucuri",
    22222: "Cloudflare (Spectrum)",
    209: "CenturyLink / Lumen",
    2906: "Netflix",
    46489: "AmpliFi / Ubiquiti",
}

# ── Known CDN hostname patterns ──
CDN_HOSTNAME_PATTERNS: list[tuple[str, str]] = [
    ("cloudflare", "Cloudflare"),
    ("cloudfront.net", "AWS CloudFront"),
    ("akamaiedge.net", "Akamai"),
    ("akamai.net", "Akamai"),
    ("fastly.net", "Fastly"),
    ("azureedge.net", "Microsoft Azure CDN"),
    ("edgecastcdn.net", "Edgecast / Verizon"),
    ("stackpath", "StackPath"),
    ("sucuri", "Sucuri WAF"),
    ("incapdns", "Imperva / Incapsula"),
    ("googleusercontent.com", "Google Cloud"),
]


def _is_private_ip(ip_str: str) -> bool:
    """Check if an IP is private/reserved."""
    try:
        addr = ip_address(ip_str)
        return addr.is_private or addr.is_loopback or addr.is_reserved or addr.is_link_local
    except ValueError:
        return False


def _reverse_dns(ip_str: str) -> str:
    """Get reverse DNS hostname for an IP."""
    try:
        result = socket.getfqdn(ip_str)
        # getfqdn returns the IP itself if no PTR record exists
        if result == ip_str:
            try:
                hostname, _, _ = socket.gethostbyaddr(ip_str)
                return hostname
            except (socket.herror, socket.gaierror):
                return ""
        return result
    except Exception:
        return ""


def _detect_cdn_from_hostname(hostname: str) -> Optional[str]:
    """Check if hostname matches known CDN patterns."""
    hostname_lower = hostname.lower()
    for pattern, cdn_name in CDN_HOSTNAME_PATTERNS:
        if pattern in hostname_lower:
            return cdn_name
    return None


def enrich_ip(ip_str: str) -> dict:
    """
    Enrich an IP address with intelligence data.
    Returns a dict with: ip, hostname, country, country_code, city, region,
    asn, isp, org, is_cdn, cdn_name, ip_range, timezone, zip, lat, lon
    """
    # Return from cache if available
    if ip_str in _ip_cache:
        return _ip_cache[ip_str]

    result = {
        "ip": ip_str,
        "hostname": "",
        "country": "",
        "country_code": "",
        "city": "",
        "region": "",
        "asn": "",
        "isp": "",
        "org": "",
        "is_cdn": False,
        "cdn_name": "",
        "ip_range": "",
        "timezone": "",
        "zip": "",
        "lat": 0.0,
        "lon": 0.0,
    }

    # Private IPs → skip external lookups
    if _is_private_ip(ip_str):
        result["hostname"] = _reverse_dns(ip_str) or "localhost"
        result["country"] = "Local Network"
        result["country_code"] = "LO"
        result["org"] = "Private Network"
        result["ip_range"] = "127.0.0.0/8" if ip_str.startswith("127.") else "192.168.0.0/16"
        _ip_cache[ip_str] = result
        return result

    # ── 1. Reverse DNS ──
    result["hostname"] = _reverse_dns(ip_str)

    # ── 2. Primary: Online GeoIP API Lookup ──
    online_success = False
    try:
        import urllib.request
        import json
        
        # 2 seconds timeout to keep it responsive
        url = f"http://ip-api.com/json/{ip_str}?fields=status,message,country,countryCode,regionName,city,zip,lat,lon,timezone,isp,org,as,query"
        req = urllib.request.Request(url, headers={'User-Agent': 'Mozilla/5.0'})
        with urllib.request.urlopen(req, timeout=2.0) as response:
            resp_data = json.loads(response.read().decode('utf-8'))
            
            if resp_data.get("status") == "success":
                result["country"] = resp_data.get("country", "")
                result["country_code"] = (resp_data.get("countryCode") or "").upper()
                result["region"] = resp_data.get("regionName", "")
                result["city"] = resp_data.get("city", "")
                result["zip"] = resp_data.get("zip", "")
                result["lat"] = resp_data.get("lat", 0.0)
                result["lon"] = resp_data.get("lon", 0.0)
                result["timezone"] = resp_data.get("timezone", "")
                result["isp"] = resp_data.get("isp", "")
                result["org"] = resp_data.get("org", "")
                
                as_str = resp_data.get("as", "")
                if as_str:
                    result["asn"] = as_str.split(" ")[0]
                
                online_success = True
    except Exception as e:
        logger.warning(f"Online ip-api.com lookup failed for {ip_str}, falling back to offline: {e}")

    # ── 3. Fallback/Complement: RDAP / WHOIS lookup via ipwhois ──
    try:
        from ipwhois import IPWhois

        obj = IPWhois(ip_str)
        rdap = obj.lookup_rdap(depth=1)

        # Populate WHOIS network range (IP range)
        network = rdap.get("network", {}) or {}
        cidr = network.get("cidr")
        if cidr:
            result["ip_range"] = cidr
        else:
            start_addr = network.get("start_address", "")
            end_addr = network.get("end_address", "")
            if start_addr and end_addr:
                result["ip_range"] = f"{start_addr} - {end_addr}"

        if not online_success:
            # ASN info
            asn_num = rdap.get("asn")
            result["asn"] = f"AS{asn_num}" if asn_num and asn_num != "NA" else ""
            result["isp"] = rdap.get("asn_description", "") or ""
            result["country_code"] = (rdap.get("asn_country_code") or "").upper()

            # Network info
            result["org"] = network.get("name", "") or result["isp"]
            
            # Country from network if not from ASN
            if not result["country_code"]:
                result["country_code"] = (network.get("country", "") or "").upper()
            
            result["country"] = _country_code_to_name(result["country_code"])

    except Exception as e:
        logger.warning(f"ipwhois lookup failed for {ip_str}: {e}")

    # Ensure IP range has a fallback if still empty
    if not result["ip_range"]:
        result["ip_range"] = f"{ip_str}/32"

    # ── 4. CDN Detection via ASN ──
    try:
        asn_str = result["asn"] or ""
        asn_int = int(asn_str.replace("AS", "")) if asn_str.startswith("AS") else 0
    except (ValueError, TypeError):
        asn_int = 0

    cdn_from_asn = CDN_ASN_MAP.get(asn_int)
    if cdn_from_asn:
        result["is_cdn"] = True
        result["cdn_name"] = cdn_from_asn

    # ── 5. CDN Detection via hostname (fallback) ──
    if not result["is_cdn"] and result["hostname"]:
        cdn_from_host = _detect_cdn_from_hostname(result["hostname"])
        if cdn_from_host:
            result["is_cdn"] = True
            result["cdn_name"] = cdn_from_host

    # ── 6. CDN Detection via org name (fallback 2) ──
    if not result["is_cdn"]:
        org_lower = (result["org"] or "").lower()
        isp_lower = (result["isp"] or "").lower()
        combined = f"{org_lower} {isp_lower}"
        for pattern, cdn_name in CDN_HOSTNAME_PATTERNS:
            if pattern in combined:
                result["is_cdn"] = True
                result["cdn_name"] = cdn_name
                break

    # Map country code if still not mapped
    if result["country_code"] and not result["country"]:
        result["country"] = _country_code_to_name(result["country_code"])

    _ip_cache[ip_str] = result
    return result



# ── Country code mapping (top 50 most common) ──
_COUNTRY_MAP = {
    "US": "United States", "BR": "Brazil", "DE": "Germany", "GB": "United Kingdom",
    "FR": "France", "NL": "Netherlands", "CA": "Canada", "AU": "Australia",
    "JP": "Japan", "IN": "India", "CN": "China", "KR": "South Korea",
    "SG": "Singapore", "RU": "Russia", "IT": "Italy", "ES": "Spain",
    "SE": "Sweden", "CH": "Switzerland", "PL": "Poland", "PT": "Portugal",
    "IE": "Ireland", "FI": "Finland", "NO": "Norway", "DK": "Denmark",
    "AT": "Austria", "BE": "Belgium", "CZ": "Czech Republic", "RO": "Romania",
    "UA": "Ukraine", "MX": "Mexico", "AR": "Argentina", "CL": "Chile",
    "CO": "Colombia", "ZA": "South Africa", "IL": "Israel", "AE": "UAE",
    "HK": "Hong Kong", "TW": "Taiwan", "TH": "Thailand", "ID": "Indonesia",
    "MY": "Malaysia", "PH": "Philippines", "VN": "Vietnam", "NZ": "New Zealand",
    "HU": "Hungary", "BG": "Bulgaria", "HR": "Croatia", "SK": "Slovakia",
    "LT": "Lithuania", "LV": "Latvia", "EE": "Estonia",
}


def _country_code_to_name(code: str) -> str:
    if not code:
        return ""
    return _COUNTRY_MAP.get(code.upper(), code.upper())


def ip_intel_health_status() -> dict:
    """Lightweight diagnostics for /health — no user IP lookup."""
    offline_rdap_available = False
    try:
        import ipwhois  # noqa: F401

        offline_rdap_available = True
    except ImportError:
        pass

    online_api_reachable = False
    try:
        import json
        import urllib.request

        req = urllib.request.Request(
            "http://ip-api.com/json/1.1.1.1?fields=status",
            headers={"User-Agent": "Vulnix-Health/1.0"},
        )
        with urllib.request.urlopen(req, timeout=2.0) as response:
            payload = json.loads(response.read().decode("utf-8"))
            online_api_reachable = payload.get("status") == "success"
    except Exception as exc:
        logger.debug("ip_intel health online probe failed: %s", exc)

    return {
        "online_api_reachable": online_api_reachable,
        "offline_rdap_available": offline_rdap_available,
    }


# === merged from services/email_breach_service.py ===
"""Consulta vazamentos de e-mail via XposedOrNot (API pública gratuita)."""


import logging
import re
from typing import Any
from urllib.parse import quote

import requests

logger = logging.getLogger(__name__)

EMAIL_RE = re.compile(r"^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$")
USER_AGENT = "Vulnix-Email-Breach-Check/1.0"
XON_BASE = "https://api.xposedornot.com/v1"


def _normalize_email(raw: str) -> str:
    email = (raw or "").strip().lower()
    if not EMAIL_RE.match(email):
        raise ValueError("Informe um endereço de e-mail válido.")
    return email


def _split_data_classes(raw: str | list[str] | None) -> list[str]:
    if not raw:
        return []
    if isinstance(raw, list):
        return [str(item).strip() for item in raw if str(item).strip()]
    return [part.strip() for part in str(raw).replace(";", ",").split(",") if part.strip()]


def _query_xposedornot(email: str) -> dict[str, Any]:
    result: dict[str, Any] = {"ok": False, "message": None, "breaches": [], "paste_count": 0, "risk_score": None}
    session = requests.Session()
    session.headers.update({"User-Agent": USER_AGENT, "Accept": "application/json"})

    try:
        quick = session.get(f"{XON_BASE}/check-email/{quote(email)}", timeout=25)
        quick.raise_for_status()
        quick_data = quick.json()
        if quick_data.get("Error") == "Not found":
            result["ok"] = True
            return result

        analytics = session.get(
            f"{XON_BASE}/breach-analytics",
            params={"email": email},
            timeout=35,
        )
        analytics.raise_for_status()
        payload = analytics.json()
        details = (payload.get("ExposedBreaches") or {}).get("breaches_details") or []
        breaches: list[dict[str, Any]] = []
        for item in details:
            if not isinstance(item, dict):
                continue
            breaches.append(
                {
                    "name": item.get("breach") or "Desconhecido",
                    "domain": item.get("domain") or "",
                    "date": str(item.get("xposed_date") or ""),
                    "records": int(item.get("xposed_records") or 0),
                    "data_classes": _split_data_classes(item.get("xposed_data")),
                    "description": (item.get("details") or "").strip(),
                    "verified": str(item.get("verified", "")).lower() in {"yes", "true", "1"},
                    "industry": item.get("industry") or "",
                    "source": "xposedornot",
                }
            )

        paste_summary = payload.get("PastesSummary") or {}
        metrics = payload.get("BreachMetrics") or {}
        risk = metrics.get("risk") if isinstance(metrics, dict) else None
        if isinstance(risk, list) and risk:
            risk = risk[0]
        if isinstance(risk, (int, float)):
            result["risk_score"] = int(risk)

        result["ok"] = True
        result["breaches"] = breaches
        result["paste_count"] = int(paste_summary.get("cnt") or 0)
        return result
    except requests.RequestException as exc:
        logger.warning("XposedOrNot lookup failed for %s: %s", email, exc)
        result["message"] = "Não foi possível consultar vazamentos no momento."
        return result


def check_email_breaches(email: str) -> dict[str, Any]:
    normalized = _normalize_email(email)
    xon = _query_xposedornot(normalized)
    breaches = xon.get("breaches") or []
    paste_count = int(xon.get("paste_count") or 0)
    risk_score = xon.get("risk_score")
    pwned = bool(breaches) or paste_count > 0

    if not xon.get("ok") and not pwned:
        raise RuntimeError(xon.get("message") or "Não foi possível consultar vazamentos.")

    return {
        "email": normalized,
        "pwned": pwned,
        "breach_count": len(breaches),
        "paste_count": paste_count,
        "risk_score": risk_score,
        "breaches": breaches,
        "sources": {
            "xposedornot": {"ok": bool(xon.get("ok")), "message": xon.get("message")},
        },
        "attribution": "Dados agregados de bases públicas de vazamentos. O endereço consultado não é armazenado pelo Vulnix.",
    }
