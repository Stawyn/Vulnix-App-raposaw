# Antigravity API Proxy

Este script cria uma API local compativel com o formato basico da OpenAI para
chamar um comando oficial/configurado do Antigravity.

Ele nao usa `CLIProxyAPI`, `sub2api` ou `AIClient2API`, porque esses projetos se
apresentam como conversores de clientes/assinaturas em API e podem violar termos
de servico ou limites de uso. Este proxy e apenas um wrapper local: ele executa o
comando que voce informar e nao le cookies, storage do IDE, tokens OAuth ou
arquivos de sessao.

## Subir o servidor

Padrao: `127.0.0.1:8787`, com token bearer gerado automaticamente.

No Windows, o instalador oficial atual cria o CLI como:

```text
%LOCALAPPDATA%\agy\bin\agy.exe
```

O proxy tenta detectar esse caminho automaticamente e, quando encontra `agy.exe`,
usa o modo de prompt unico:

```powershell
python scripts\antigravity_api_proxy.py
```

Equivalente explicito:

```powershell
python scripts\antigravity_api_proxy.py --command "$env:LOCALAPPDATA\agy\bin\agy.exe" --arg=--print --arg "{prompt}" --no-stdin
```

Se voce estiver usando outro CLI documentado do Antigravity, configure o comando
e os argumentos manualmente.

```powershell
python scripts\antigravity_api_proxy.py --command antigravity --arg run --stdin
```

Se o CLI oficial receber o prompt como argumento, use `{prompt}`:

```powershell
python scripts\antigravity_api_proxy.py --command antigravity --arg run --arg "{prompt}" --no-stdin
```

Tambem da para configurar por variaveis:

```powershell
$env:ANTIGRAVITY_CMD = "antigravity"
$env:ANTIGRAVITY_API_KEY = "troque-este-token"
python scripts\antigravity_api_proxy.py --arg run --stdin
```

## Testar

Use o token impresso no terminal ao iniciar o servidor.

```powershell
$token = "TOKEN_IMPRESSO_PELO_SERVIDOR"
Invoke-RestMethod `
  -Uri http://127.0.0.1:8787/v1/chat/completions `
  -Method Post `
  -Headers @{ Authorization = "Bearer $token" } `
  -ContentType "application/json" `
  -Body '{
    "model": "antigravity-local",
    "messages": [
      { "role": "user", "content": "Responda em uma frase: o proxy esta funcionando?" }
    ]
  }'
```

## Endpoints

- `GET /health`
- `GET /v1/models`
- `POST /v1/chat/completions`

Streaming ainda nao foi implementado. O endpoint retorna erro se receber
`"stream": true`.

## Notas de seguranca

- O bind padrao e apenas local: `127.0.0.1`.
- Para expor na LAN, e preciso passar `--allow-lan` de forma explicita.
- A autenticacao bearer fica ativa por padrao.
- Nao coloque o servidor aberto na internet.
- Use apenas com um CLI/SDK documentado e permitido pela licenca/termos do
  provedor.
