"""
Vulnix Chatbots — servidor Flask
Roda em http://localhost:5050

Rotas:
  GET  /                     → página inicial (escolha de chatbot)
  GET  /chat/uso             → chatbot "Como Usar" (copiloto in-app)
  GET  /chat/tecnico         → chatbot "Como Funciona" (assistente técnico)
  POST /api/chat             → endpoint de chat (streaming SSE)
  POST /api/clear            → limpa histórico da sessão
  POST /api/reload-docs      → força recarga da documentação (chatbot técnico)
"""

import sys
import os

# Garante que o diretório do app.py esteja no sys.path (necessário para Python embarcado)
_here = os.path.dirname(os.path.abspath(__file__))
if _here not in sys.path:
    sys.path.insert(0, _here)

import json
import os
import uuid
from pathlib import Path

from dotenv import load_dotenv
from flask import Flask, Response, jsonify, render_template, request, stream_with_context

load_dotenv()

from core.gemini import chat_stream, clear_history
from core.knowledge import reload_context

app = Flask(__name__)
app.secret_key = os.getenv("FLASK_SECRET", os.urandom(24))

TIPOS_VALIDOS = {"uso", "tecnico"}

NOMES = {
    "uso": {
        "titulo": "Assistente de Uso",
        "subtitulo": "Assistente inteligente do Vulnix",
        "cor": "blue",
        "placeholder": "Como faço para criar um alvo?",
        "saudacao": (
            "Olá! Sou o **Assistente Vulnix**. 👋\n\n"
            "Posso te guiar pela interface, mostrar onde estão as coisas e te ajudar com:\n"
            "- Criar e gerenciar **alvos**\n"
            "- Configurar e iniciar **varreduras**\n"
            "- Interpretar **vulnerabilidades** e a nota CVSS\n"
            "- Navegar por qualquer tela do sistema\n\n"
            "O que você precisa fazer agora?"
        ),
    },
    "tecnico": {
        "titulo": "Assistente Técnico",
        "subtitulo": "Entenda como o sistema foi construído",
        "cor": "purple",
        "placeholder": "Como o frontend e o backend se comunicam?",
        "saudacao": (
            "Olá! Sou o assistente técnico do **Vulnix**.\n\n"
            "Posso explicar:\n"
            "- A **arquitetura** do sistema (Python + Laravel + Electron)\n"
            "- Como as **camadas se comunicam**\n"
            "- O **banco de dados** e o modelo de dados\n"
            "- O **fluxo de uma varredura** ponta a ponta\n"
            "- Como o sistema é **empacotado e distribuído**\n\n"
            "Tenho acesso à documentação do projeto. O que quer saber?"
        ),
    },
}


@app.route("/")
def index():
    return render_template("index.html", nomes=NOMES)


@app.route("/chat/<tipo>")
def chat_page(tipo):
    if tipo not in TIPOS_VALIDOS:
        return "Chatbot não encontrado", 404
    # Parâmetro opcional: modo compacto para uso dentro do iframe/drawer
    compact = request.args.get("compact", "false").lower() == "true"
    return render_template("chat.html", tipo=tipo, info=NOMES[tipo], compact=compact)


@app.post("/api/chat")
def api_chat():
    body = request.get_json(silent=True) or {}
    tipo = body.get("tipo", "")
    user_message = (body.get("message") or "").strip()
    session_id = (body.get("session_id") or "").strip()

    if tipo not in TIPOS_VALIDOS:
        return {"error": "Tipo inválido"}, 400
    if not user_message:
        return {"error": "Mensagem vazia"}, 400
    if not session_id:
        session_id = str(uuid.uuid4())

    def generate():
        # Envia session_id no primeiro chunk para o frontend armazenar
        yield f"data: {json.dumps({'session_id': session_id, 'type': 'meta'})}\n\n"

        try:
            for chunk in chat_stream(session_id, tipo, user_message):
                payload = json.dumps({"text": chunk, "type": "text"})
                yield f"data: {payload}\n\n"
        except RuntimeError as e:
            error_payload = json.dumps({"error": str(e), "type": "error"})
            yield f"data: {error_payload}\n\n"
        except Exception as e:
            err_str = str(e)
            if "429" in err_str or "RESOURCE_EXHAUSTED" in err_str or "quota" in err_str.lower():
                msg = ("⏳ O assistente está temporariamente sobrecarregado (limite de requisições atingido). "
                       "Aguarde alguns instantes e tente novamente.")
            else:
                app.logger.exception("Erro no chat stream")
                msg = "Erro interno do servidor. Tente novamente."
            error_payload = json.dumps({"error": msg, "type": "error"})
            yield f"data: {error_payload}\n\n"

        yield "data: [DONE]\n\n"

    return Response(
        stream_with_context(generate()),
        mimetype="text/event-stream",
        headers={
            "Cache-Control": "no-cache",
            "X-Accel-Buffering": "no",
        },
    )


@app.route("/api/history/<tipo>/<session_id>")
def api_history(tipo, session_id):
    if tipo not in TIPOS_VALIDOS:
        return {"error": "Tipo inválido"}, 400
    from core.memory import load as memory_load
    history = memory_load(session_id, tipo)
    return {"history": history}


@app.post("/api/clear")
def api_clear():
    body = request.get_json(silent=True) or {}
    tipo = body.get("tipo", "")
    session_id = (body.get("session_id") or "").strip()

    if tipo not in TIPOS_VALIDOS or not session_id:
        return {"error": "Parâmetros inválidos"}, 400

    clear_history(session_id, tipo)
    return {"ok": True}


@app.post("/api/reload-docs")
def api_reload_docs():
    reload_context()
    return {"ok": True, "message": "Documentação recarregada."}


if __name__ == "__main__":
    port = int(os.getenv("PORT", 5050))
    print(f"\n  Vulnix Chatbots rodando em http://localhost:{port}\n")
    app.run(host="0.0.0.0", port=port, debug=False, threaded=True)
