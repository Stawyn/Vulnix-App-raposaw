# Vulnix Chatbots

Dois assistentes com IA para o sistema Vulnix, alimentados pelo **Gemini 2.5 Flash** (Google AI Studio — gratuito).

---

## Chatbots disponíveis

| # | Nome | Cor | Para quem |
|---|------|-----|-----------|
| 1 | **Assistente de Uso** | Azul | Usuários finais — como criar alvos, iniciar scans, interpretar resultados |
| 2 | **Assistente Técnico** | Roxo | Banca / devs — arquitetura, camadas, banco de dados, fluxo de dados |

Ambos **nunca revelam** os nomes das ferramentas internas de scanning.

---

## Configuração rápida

### 1. Obter a API Key (gratuito)

1. Acesse **https://aistudio.google.com/app/apikey**
2. Clique em **"Create API key"**
3. Copie a chave gerada

### 2. Configurar o `.env`

```powershell
# Na pasta chatbots/
copy .env.example .env
# Abra .env e substitua o valor de GEMINI_API_KEY
```

O arquivo `.env` deve ficar assim:
```
GEMINI_API_KEY=substitua_pela_sua_chave
PORT=5050
```

### 3. Iniciar o servidor

**Opção A — PowerShell (recomendado, cria venv automático):**
```powershell
cd chatbots
.\start.ps1
```

**Opção B — Manual (se já tiver as dependências):**
```powershell
cd chatbots
python -m pip install -r requirements.txt
python app.py
```

### 4. Abrir no navegador

```
http://localhost:5050
```

---

## Como funciona

### Memória persistente
- Cada conversa recebe um `session_id` único (UUID) salvo no `localStorage` do navegador.
- O histórico completo é salvo em `chatbots/data/<session_id>_<tipo>.json`.
- Ao reabrir o navegador ou recarregar a página, a conversa continua exatamente do ponto em que parou.
- O botão 🗑 inicia uma **nova conversa** (apaga o histórico da sessão atual).

### RAG — Documentação no contexto (Chatbot Técnico)
- Ao iniciar, o Assistente Técnico carrega automaticamente todos os arquivos `.md` de:
  - `documentacao-leiga/` (prioridade)
  - `docs/`
  - `README.md`
- Esses documentos são injetados como contexto no sistema do modelo.
- Depois de atualizar a documentação, clique no botão **↺** no header para recarregar os docs sem reiniciar o servidor.

### Filtro de ferramentas
- Todos os documentos são **sanitizados** antes de serem injetados: menções a ferramentas internas são substituídas por `[tecnologia especializada de análise]`.
- As respostas também passam por um filtro final antes de chegarem ao usuário.

---

## Estrutura de arquivos

```
chatbots/
├── app.py              ← servidor Flask (rotas e SSE streaming)
├── core/
│   ├── gemini.py       ← cliente Gemini, streaming, persistência
│   ├── memory.py       ← leitura/escrita do histórico JSON
│   ├── knowledge.py    ← carrega e sanitiza documentos para RAG
│   └── prompts.py      ← system prompts + lista de ferramentas proibidas
├── data/               ← históricos de sessão (JSON, não versionar)
├── templates/
│   ├── index.html      ← página inicial com os dois cards
│   └── chat.html       ← interface de chat (reutilizada pelos dois bots)
├── .env                ← sua API key (não versionar)
├── .env.example        ← template
├── requirements.txt
└── start.ps1           ← script de início Windows
```

---

## Limites do tier gratuito (Google AI Studio)

| Modelo | Req/min | Req/dia | Tokens/min |
|--------|---------|---------|------------|
| Gemini 2.5 Flash | 10 | 500 | 250.000 |

Para uso em demos e apresentações, o tier gratuito é suficiente.

---

## Dependências

```
google-genai    ← SDK oficial do Google (novo, unificado)
flask           ← servidor web
python-dotenv   ← leitura do .env
```
