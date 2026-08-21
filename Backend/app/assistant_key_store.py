"""Armazenamento local e privado da chave do assistente.

A credencial é gravada somente no diretório de dados da instalação. Ela nunca é
incluída em respostas HTTP, mensagens de erro ou logs.
"""

from __future__ import annotations

import json
import logging
import os
import tempfile
import threading
from pathlib import Path

from app.core.config import get_settings

logger = logging.getLogger(__name__)

_STORE_FILENAME = "assistant_user_key.json"
_lock = threading.RLock()
_cache: str | None = None
_loaded = False


def _store_path() -> Path:
    return Path(get_settings().DATA_DIR) / _STORE_FILENAME


def _load_from_disk() -> str | None:
    path = _store_path()
    try:
        if not path.is_file():
            return None
        payload = json.loads(path.read_text(encoding="utf-8"))
        value = payload.get("api_key") if isinstance(payload, dict) else None
        return value.strip() if isinstance(value, str) and value.strip() else None
    except (OSError, ValueError):
        logger.warning("Não foi possível ler a configuração local do assistente.")
        return None


def get_user_key() -> str | None:
    """Retorna a chave armazenada sem expô-la para a interface."""
    global _cache, _loaded
    with _lock:
        if not _loaded:
            _cache = _load_from_disk()
            _loaded = True
        return _cache


def has_user_key() -> bool:
    return bool(get_user_key())


def _write_atomically(path: Path, value: str) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    handle, temporary_name = tempfile.mkstemp(
        prefix=f".{path.stem}-",
        suffix=".tmp",
        dir=path.parent,
        text=True,
    )
    temporary_path = Path(temporary_name)
    try:
        with os.fdopen(handle, "w", encoding="utf-8") as stream:
            json.dump({"api_key": value}, stream, ensure_ascii=False)
            stream.flush()
            os.fsync(stream.fileno())
        os.replace(temporary_path, path)
    finally:
        if temporary_path.exists():
            temporary_path.unlink(missing_ok=True)


def set_user_key(api_key: str | None) -> None:
    """Persiste ou remove a chave, sempre atualizando o cache em memória."""
    global _cache, _loaded
    normalized = (api_key or "").strip()
    path = _store_path()

    with _lock:
        if normalized:
            _write_atomically(path, normalized)
            _cache = normalized
        else:
            path.unlink(missing_ok=True)
            _cache = None
        _loaded = True
