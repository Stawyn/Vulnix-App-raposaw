"""
Persistência do histórico de chat em JSON.
Cada sessão é um arquivo separado em chatbots/data/<session_id>_<tipo>.json
"""

import json
import os
from datetime import datetime
from pathlib import Path

DATA_DIR = Path(__file__).parent.parent / "data"


def _path(session_id: str, tipo: str) -> Path:
    return DATA_DIR / f"{session_id}_{tipo}.json"


def group_consecutive_messages(history: list[dict]) -> list[dict]:
    """Agrupa mensagens consecutivas que possuem o mesmo role."""
    grouped = []
    for msg in history:
        role = msg.get("role")
        parts = msg.get("parts", [])
        if not role:
            continue
        
        if grouped and grouped[-1]["role"] == role:
            grouped[-1]["parts"].extend(parts)
        else:
            grouped.append({
                "role": role,
                "parts": list(parts)
            })
    return grouped


def load(session_id: str, tipo: str) -> list[dict]:
    """Retorna o histórico salvo ou lista vazia se não existir."""
    p = _path(session_id, tipo)
    if not p.exists():
        return []
    try:
        with open(p, encoding="utf-8") as f:
            data = json.load(f)
        raw_history = data.get("history", [])
        return group_consecutive_messages(raw_history)
    except (json.JSONDecodeError, KeyError):
        return []


def save(session_id: str, tipo: str, history: list[dict]) -> None:
    """Salva o histórico completo em disco."""
    DATA_DIR.mkdir(parents=True, exist_ok=True)
    p = _path(session_id, tipo)

    existing: dict = {}
    if p.exists():
        try:
            with open(p, encoding="utf-8") as f:
                existing = json.load(f)
        except (json.JSONDecodeError, KeyError):
            existing = {}

    payload = {
        "session_id": session_id,
        "tipo": tipo,
        "created_at": existing.get("created_at", datetime.utcnow().isoformat()),
        "updated_at": datetime.utcnow().isoformat(),
        "history": history,
    }
    with open(p, "w", encoding="utf-8") as f:
        json.dump(payload, f, ensure_ascii=False, indent=2)


def clear(session_id: str, tipo: str) -> None:
    """Apaga o histórico de uma sessão."""
    p = _path(session_id, tipo)
    if p.exists():
        p.unlink()


def list_sessions(tipo: str) -> list[dict]:
    """Lista todas as sessões de um tipo com metadata básica."""
    sessions = []
    for p in DATA_DIR.glob(f"*_{tipo}.json"):
        try:
            with open(p, encoding="utf-8") as f:
                data = json.load(f)
            sessions.append({
                "session_id": data.get("session_id"),
                "created_at": data.get("created_at"),
                "updated_at": data.get("updated_at"),
                "message_count": len(data.get("history", [])),
            })
        except (json.JSONDecodeError, KeyError):
            continue
    return sorted(sessions, key=lambda x: x.get("updated_at", ""), reverse=True)


def history_to_genai(history: list[dict]):
    """Converte lista de dicts JSON para objetos do SDK google-genai."""
    from google.genai import types
    result = []
    grouped = group_consecutive_messages(history)
    for item in grouped:
        parts = [types.Part(text=p["text"]) for p in item.get("parts", []) if "text" in p]
        if parts:
            result.append(types.Content(role=item["role"], parts=parts))
    return result


def history_from_genai(chat_history) -> list[dict]:
    """Converte objetos do SDK google-genai para lista de dicts serializável."""
    result = []
    for content in chat_history:
        parts = []
        for part in content.parts:
            if hasattr(part, "text") and part.text:
                parts.append({"text": part.text})
        if parts:
            if result and result[-1]["role"] == content.role:
                result[-1]["parts"].extend(parts)
            else:
                result.append({"role": content.role, "parts": parts})
    return result
