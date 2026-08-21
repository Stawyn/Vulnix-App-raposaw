"""
Carrega documentos do projeto e os sanitiza antes de injetar como contexto.

Fontes (em ordem de prioridade):
  1. documentacao-leiga/   (docs leigos gerados pela IA documentadora)
  2. docs/                 (docs técnicos do dev)
  3. README.md

Sanitização: remove menções a ferramentas internas proibidas antes de injetar.
"""

import os
import re
from pathlib import Path
from functools import lru_cache

from .prompts import FERRAMENTAS_PROIBIDAS, SUBSTITUTO

# Limite de caracteres do contexto injetado (~600k chars ≈ ~150k tokens — seguro para Flash)
MAX_CHARS = 600_000


def _project_root() -> Path:
    env_root = os.getenv("PROJECT_ROOT", "")
    if env_root:
        return Path(env_root)
    # Sobe da pasta chatbots/ para a raiz do projeto
    return Path(__file__).parent.parent.parent


def _sanitize(text: str) -> str:
    """Remove menções a ferramentas internas de scanning."""
    for termo in FERRAMENTAS_PROIBIDAS:
        # Case-insensitive, mas preserva quebras de linha
        pattern = re.compile(re.escape(termo), re.IGNORECASE)
        text = pattern.sub(f"[{SUBSTITUTO}]", text)
    return text


def _read_md_files(folder: Path, max_depth: int = 3) -> list[tuple[str, str]]:
    """Retorna lista de (caminho_relativo, conteúdo) para todos os .md na pasta."""
    results = []
    if not folder.exists():
        return results

    for path in sorted(folder.rglob("*.md")):
        # Ignora vendor, node_modules, tmp
        parts = path.parts
        if any(p in parts for p in ("vendor", "node_modules", "tmp", ".build")):
            continue
        try:
            content = path.read_text(encoding="utf-8", errors="ignore")
            rel = str(path.relative_to(folder.parent))
            results.append((rel, content))
        except (OSError, ValueError):
            continue
    return results


@lru_cache(maxsize=2)
def load_context_for_tecnico() -> str:
    """
    Carrega e sanitiza todos os documentos relevantes para o chatbot técnico.
    Resultado cacheado em memória (reinicie o servidor para recarregar).
    """
    root = _project_root()

    sources: list[tuple[str, str]] = []

    # 1. Documentação leiga (prioridade máxima)
    leiga_dir = root / "documentacao-leiga"
    sources.extend(_read_md_files(leiga_dir))

    # 2. docs/ do projeto
    docs_dir = root / "docs"
    sources.extend(_read_md_files(docs_dir))

    # 3. README.md
    readme = root / "README.md"
    if readme.exists():
        try:
            sources.append(("README.md", readme.read_text(encoding="utf-8", errors="ignore")))
        except OSError:
            pass

    if not sources:
        return (
            "Nenhuma documentação encontrada. "
            "A pasta documentacao-leiga/ ainda não foi gerada. "
            "Responda com base no seu conhecimento geral sobre o sistema."
        )

    parts = ["# Documentação do Projeto Vulnix\n"]
    total_chars = 0

    for rel_path, content in sources:
        sanitized = _sanitize(content)
        section = f"\n---\n## Arquivo: {rel_path}\n\n{sanitized}\n"
        if total_chars + len(section) > MAX_CHARS:
            parts.append("\n\n[Documentação truncada por limite de contexto]")
            break
        parts.append(section)
        total_chars += len(section)

    return "".join(parts)


def reload_context() -> None:
    """Força recarga da documentação (limpa cache)."""
    load_context_for_tecnico.cache_clear()
