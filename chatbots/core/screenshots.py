"""
Catálogo de screenshots disponíveis para os chatbots.
As imagens ficam em chatbots/static/screenshots/<arquivo>.

O chatbot inclui [IMG:chave] nas respostas → o frontend renderiza a imagem.
"""

CATALOGO: dict[str, dict] = {
    # ── Dashboard ─────────────────────────────────────────────────
    "dashboard": {
        "arquivo": "dashboard.png",
        "titulo": "Painel Principal",
        "descricao": "Visão geral do sistema: totais de alvos, varreduras, vulnerabilidades e risco atual",
    },
    "nivel-risco": {
        "arquivo": "nivel-risco.png",
        "titulo": "Nível de Risco Atual",
        "descricao": "Gauge CVSS com nota geral e barras de severidade (Crítico, Alto, Médio, Baixo, Informativo)",
    },
    "alvos-prioritarios": {
        "arquivo": "alvos-prioritarios.png",
        "titulo": "Alvos Prioritários",
        "descricao": "Lista de alvos ordenados pelo maior risco acumulado com contadores de severidade",
    },
    "varreduras-recentes": {
        "arquivo": "varreduras-recentes.png",
        "titulo": "Varreduras Recentes",
        "descricao": "Histórico das últimas varreduras realizadas no painel",
    },

    # ── Alvos ─────────────────────────────────────────────────────
    "alvos-lista": {
        "arquivo": "alvos-lista.png",
        "titulo": "Lista de Alvos",
        "descricao": "Tabela com todos os alvos cadastrados, tipo, status e botões de ação",
    },
    "alvo-novo": {
        "arquivo": "alvo-novo.png",
        "titulo": "Formulário de Novo Alvo",
        "descricao": "Tela de cadastro de novo alvo com campos de URL, tipo e descrição",
    },

    # ── Varreduras ────────────────────────────────────────────────
    "varreduras-lista": {
        "arquivo": "varreduras-lista.png",
        "titulo": "Lista de Varreduras",
        "descricao": "Tabela com todas as varreduras realizadas, status, perfil e resultados",
    },
    "varredura-nova": {
        "arquivo": "varredura-nova.png",
        "titulo": "Nova Varredura",
        "descricao": "Formulário para iniciar uma varredura: escolha de alvo e perfil de análise",
    },
    "varredura-detalhe": {
        "arquivo": "varredura-detalhe.png",
        "titulo": "Detalhes da Varredura",
        "descricao": "Página com progresso, estatísticas e lista de vulnerabilidades encontradas",
    },
    "varredura-progresso": {
        "arquivo": "varredura-progresso.png",
        "titulo": "Progresso da Varredura",
        "descricao": "Barra de progresso em tempo real enquanto a varredura está em execução",
    },

    # ── Vulnerabilidades ──────────────────────────────────────────
    "vulnerabilidades-lista": {
        "arquivo": "vulnerabilidades-lista.png",
        "titulo": "Lista de Vulnerabilidades",
        "descricao": "Tabela de todas as vulnerabilidades encontradas com filtros de severidade",
    },
    "vulnerabilidade-detalhe": {
        "arquivo": "vulnerabilidade-detalhe.png",
        "titulo": "Detalhe de Vulnerabilidade",
        "descricao": "Informações completas: nome, CVE, severidade, evidência e URL afetada",
    },

    # ── Descoberta ────────────────────────────────────────────────
    "descoberta": {
        "arquivo": "descoberta.png",
        "titulo": "Módulo de Descoberta",
        "descricao": "Árvore de ativos descobertos: subdomínios, IPs, URLs e tecnologias detectadas",
    },
}


def catalogo_para_prompt() -> str:
    """Retorna o catálogo formatado para incluir no system prompt."""
    linhas = [
        "SCREENSHOTS DISPONÍVEIS — quando explicar uma dessas áreas, inclua a tag [IMG:chave] "
        "ANTES do texto explicativo para mostrar visualmente ao usuário:\n"
    ]
    for chave, info in CATALOGO.items():
        linhas.append(f'  [IMG:{chave}] → {info["titulo"]}: {info["descricao"]}')
    linhas.append(
        "\nREGRA: Sempre que o usuário perguntar COMO FAZER algo ou ONDE VER algo, "
        "mostre o screenshot da área relevante PRIMEIRO, depois explique em texto."
    )
    return "\n".join(linhas)


def arquivo_existe(chave: str) -> bool:
    from pathlib import Path
    if chave not in CATALOGO:
        return False
    p = Path(__file__).parent.parent / "static" / "screenshots" / CATALOGO[chave]["arquivo"]
    return p.exists()


def chaves_disponiveis() -> list[str]:
    """Retorna apenas as chaves que têm arquivo de imagem no disco."""
    return [k for k in CATALOGO if arquivo_existe(k)]
