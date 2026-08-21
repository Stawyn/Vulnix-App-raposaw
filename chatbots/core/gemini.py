"""
Wrapper do SDK google-genai para os dois chatbots.
Suporta streaming via generator e persistência de histórico.
"""

import os
from typing import Generator

from google import genai
from google.genai import types

from .memory import (
    load as memory_load,
    save as memory_save,
    history_to_genai,
    history_from_genai,
)
from .prompts import build_system_uso, SYSTEM_TECNICO, FERRAMENTAS_PROIBIDAS, SUBSTITUTO
from .knowledge import load_context_for_tecnico

MODEL = "gemini-3.1-flash-lite"


def _get_client() -> genai.Client:
    api_key = os.getenv("GEMINI_API_KEY", "")
    if not api_key:
        raise RuntimeError("GEMINI_API_KEY não está definida. Copie .env.example para .env e preencha.")
    return genai.Client(api_key=api_key)


def _sanitize_response(text: str) -> str:
    """Última barreira: remove das respostas qualquer tool name que escapou."""
    import re
    for termo in FERRAMENTAS_PROIBIDAS:
        pattern = re.compile(re.escape(termo), re.IGNORECASE)
        text = pattern.sub(f"[{SUBSTITUTO}]", text)
    return text


def _build_config(tipo: str) -> types.GenerateContentConfig:
    system = build_system_uso() if tipo == "uso" else SYSTEM_TECNICO

    if tipo == "tecnico":
        context = load_context_for_tecnico()
        # Injeta a documentação como parte do system instruction
        system = system + "\n\n" + "=" * 60 + "\n# DOCUMENTAÇÃO DO PROJETO (use como referência)\n\n" + context

    return types.GenerateContentConfig(
        system_instruction=system,
        temperature=0.4,
        max_output_tokens=2048,
    )


def chat_stream(
    session_id: str,
    tipo: str,
    user_message: str,
) -> Generator[str, None, None]:
    """
    Envia uma mensagem e retorna um generator com chunks de texto da resposta.
    Persiste o histórico atualizado em disco ao final.
    """
    client = _get_client()

    # Carrega histórico salvo
    saved_history = memory_load(session_id, tipo)
    genai_history = history_to_genai(saved_history)

    config = _build_config(tipo)

    # Cria chat session com histórico restaurado
    chat = client.chats.create(
        model=MODEL,
        config=config,
        history=genai_history,
    )

    try:
        # Coleta a resposta completa para aplicar sanitização antes de enviar
        full_response = ""
        for chunk in chat.send_message_stream(user_message):
            if chunk.text:
                full_response += chunk.text

        # Aplica sanitização (remove nomes de ferramentas proibidas)
        full_response = _sanitize_response(full_response)

        # Envia em um único chunk (simplifica o streaming sem perder a funcionalidade SSE)
        yield full_response
    finally:
        # Persiste histórico atualizado
        updated_history = history_from_genai(chat.get_history())
        memory_save(session_id, tipo, updated_history)


def chat_once(session_id: str, tipo: str, user_message: str) -> str:
    """Versão síncrona não-streaming (útil para testes)."""
    return "".join(chat_stream(session_id, tipo, user_message))


def clear_history(session_id: str, tipo: str) -> None:
    from .memory import clear as memory_clear
    memory_clear(session_id, tipo)
