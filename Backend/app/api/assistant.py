"""Rotas /api/v1/assistant — chat de ajuda do app."""

import json
import logging
from uuid import uuid4

from fastapi import APIRouter, HTTPException
from fastapi.responses import StreamingResponse
from pydantic import BaseModel, Field

from app import assistant_key_store
from app.extras import clear, load, normalize_session_id
from app.extras import chat_stream, status_payload, test_user_key

router = APIRouter(prefix="/assistant", tags=["Assistant"])
logger = logging.getLogger(__name__)


class ChatRequest(BaseModel):
    message: str = Field(min_length=1, max_length=4000)
    session_id: str | None = None


class ClearRequest(BaseModel):
    session_id: str


class KeyRequest(BaseModel):
    api_key: str = Field(default="", max_length=400)


def _session_id(value: str | None) -> str:
    if not value:
        return str(uuid4())
    try:
        return normalize_session_id(value)
    except ValueError as exc:
        raise HTTPException(status_code=400, detail="Sessao invalida.") from exc


@router.get("/status")
def status():
    return status_payload()


@router.get("/key/status")
def key_status():
    """Informa somente se há uma chave local, sem devolver qualquer segredo."""
    return {"has_key": assistant_key_store.has_user_key()}


@router.post("/key")
def set_key(request: KeyRequest):
    try:
        assistant_key_store.set_user_key(request.api_key)
    except OSError as exc:
        raise HTTPException(
            status_code=500,
            detail="Não foi possível salvar a configuração local da IA.",
        ) from exc

    return {
        "ok": True,
        "has_key": assistant_key_store.has_user_key(),
        "test": test_user_key(),
    }


@router.post("/key/test")
def key_test():
    return test_user_key()


@router.delete("/key")
def delete_key():
    try:
        assistant_key_store.set_user_key(None)
    except OSError as exc:
        raise HTTPException(
            status_code=500,
            detail="Não foi possível remover a configuração local da IA.",
        ) from exc

    return {"ok": True, "has_key": False}


@router.post("/chat")
def chat(request: ChatRequest):
    message = request.message.strip()
    if not message:
        raise HTTPException(status_code=400, detail="Mensagem vazia.")

    session_id = _session_id(request.session_id)

    def event_stream():
        yield f"data: {json.dumps({'session_id': session_id, 'type': 'meta'})}\n\n"

        try:
            for chunk in chat_stream(session_id, message):
                payload = json.dumps({"text": chunk, "type": "text"})
                yield f"data: {payload}\n\n"
        except RuntimeError as exc:
            payload = json.dumps({"error": str(exc), "type": "error"})
            yield f"data: {payload}\n\n"
        except Exception:
            logger.exception("Erro no Assistente Vulnix")
            payload = json.dumps(
                {"error": "Erro interno do assistente. Tente novamente.", "type": "error"}
            )
            yield f"data: {payload}\n\n"

        yield "data: [DONE]\n\n"

    return StreamingResponse(
        event_stream(),
        media_type="text/event-stream",
        headers={"Cache-Control": "no-cache", "X-Accel-Buffering": "no"},
    )


@router.get("/history/{session_id}")
def history(session_id: str):
    return {"history": load(_session_id(session_id))}


@router.post("/clear")
def clear_history(request: ClearRequest):
    clear(_session_id(request.session_id))
    return {"ok": True}
