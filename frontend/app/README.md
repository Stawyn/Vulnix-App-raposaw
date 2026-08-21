# Guia leigo do codigo Laravel do Vulnix

Este diretorio e a parte Laravel/Livewire do Vulnix. Pense nele como o
"aplicativo visual" que o usuario usa no desktop.

O backend Python faz o trabalho pesado de varredura. O Laravel organiza telas,
formularios, listagens, status, banco SQLite e a conversa com esse backend.

## Como ler este codigo

```text
Usuario clica na tela
        |
        v
Livewire/          Guarda estado da tela e reage ao clique
        |
        v
Services/          Executa a regra de produto
        |
        +--> Services/Backend/   Conversa por HTTP com o backend Python
        |
        +--> Repositories/       Busca ou salva dados no banco
        |
        v
Models/            Representa tabelas do banco SQLite
```

## Pastas principais

```text
app/
  Livewire/
    Componentes interativos. Cada arquivo geralmente representa uma tela ou
    pedaco vivo da interface. Aqui deve ficar estado visual, validacao simples,
    abrir/fechar modal, flash message e redirecionamento.

  Models/
    Classes que representam tabelas do banco. Exemplo: Target e um alvo,
    Scan e uma varredura, Vulnerabilidade e um achado.

  Services/
    Onde mora a regra de produto. Se uma acao tem varios passos, como criar
    scan, chamar backend, atualizar status e mostrar erro seguro, ela fica aqui.

  Services/Backend/
    Clientes HTTP. Sao os unicos lugares que devem conhecer URLs como
    /api/v1/scans/{id}/run. A tela nao conversa direto com o backend Python.

  Repositories/
    Consultas reutilizaveis do banco. Se mais de uma tela precisa da mesma
    query, ela deve morar aqui para evitar duplicacao.

  Support/
    Pequenas regras compartilhadas: normalizar dominio, padronizar erro,
    montar helper visual simples.
```

## Regra mental mais importante

```text
Livewire nao faz trabalho pesado.
Livewire pergunta para um Service.
Service usa Repository para banco.
Service usa Backend Client para HTTP.
```

Isso evita componentes gigantes e facilita testar, trocar layout, corrigir erro
de backend e padronizar mensagens.

## O que cada classe principal faz

### Livewire

```text
BackendStatusBadge
  Mostra se o motor esta online e se o banco do Laravel e do backend batem.

Dashboard
  Mostra painel inicial. Pede os numeros prontos ao DashboardService.

DiscoveryIndex
  Tela de descoberta de ativos. Controla campos, modais, progresso e botoes.
  A regra de descoberta fica no DiscoveryService.

ScanDetail
  Tela de detalhes da varredura. Controla polling, logs, drawer de achado,
  cancelar, retestar e atualizar status.

ScanForm
  Tela de criar/agendar varredura. Valida campos e chama ScanService.

ScanIndex
  Lista de varreduras. Busca, seleciona, remove, inicia e cancela via servicos.

TargetForm
  Tela de criar/editar alvos. Valida os campos e chama TargetFormService.

TargetIndex
  Lista de alvos. Controla selecao, quick scan, batch scan e delete.

VulnerabilityIndex
  Lista global de vulnerabilidades. Controla filtros, drawer, status e reteste.
```

### Services

```text
BackendHealthClient
  Verifica saude do backend Python e diagnosticos locais.

DiscoveryBackendClient
  Chama endpoints de descoberta, scan de portas, cancelamento, screenshot e IP.

HttpProbeClient
  Faz uma tentativa leve de acessar uma URL e extrair status/header/titulo.

ScanBackendClient
  Chama endpoints de iniciar, cancelar e consultar progresso de varredura.

DiscoveryService
  Orquestra descoberta: normaliza dominio, inicia job, persiste resultados,
  promove asset para alvo, remove asset, faz probe e busca informacao de IP.

ScanDisplayService
  Prepara informacoes de exibicao do Scan Detail, como duracao, arvore de URLs
  e dados de servicos de rede.

ScanProfileService
  Descobre quais perfis de varredura estao disponiveis agora.

ScanService
  Cria, inicia, cancela, sincroniza progresso e calcula recorrencia de scans.

TargetFormService
  Cria e atualiza alvos usados pelo formulario.

TargetService
  Remove alvos e ajusta assets descobertos que tinham sido promovidos.

DashboardService
  Monta todos os numeros e listas do painel inicial.

VulnerabilityTriageService
  Atualiza status de vulnerabilidade e cria scan de reteste.
```

### Repositories

```text
DiscoveredAssetRepository
  Le e grava assets descobertos pelo modulo de descoberta.

ScanRepository
  Queries e persistencia repetida de varreduras.

TargetRepository
  Queries repetidas de alvos e contagens por severidade.

VulnerabilityRepository
  Queries e atualizacoes repetidas de vulnerabilidades.
```

### Support

```text
BackendErrorMapper
  Transforma erro tecnico em mensagem segura para usuario.

DomainNormalizer
  Limpa e valida dominio/IP digitado.

NetworkUi
  Pequenos helpers de exibicao de rede, como servico web e bandeira por pais.
```

## Onde mexer em cada tipo de mudanca

```text
Mudar layout de uma tela
  resources/views/livewire/*.blade.php
  resources/css/app.css

Mudar comportamento de clique/modal/filtro
  app/Livewire/<Tela>.php

Mudar regra de negocio
  app/Services/<Area>/*.php

Mudar endpoint do backend Python
  app/Services/Backend/*.php

Mudar query reutilizada
  app/Repositories/*.php

Mudar tabela/campos
  app/Models/*.php
  database/migrations/*.php
```

## Exemplo: clicar em "Escanear portas"

```text
1. Usuario clica no botao na tela de Descoberta.
2. DiscoveryIndex valida o dominio e chama DiscoveryService.
3. DiscoveryService limpa o dominio e pede ao DiscoveryBackendClient para
   iniciar a varredura no backend Python.
4. DiscoveryBackendClient faz HTTP para o backend.
5. Enquanto roda, DiscoveryIndex faz polling.
6. Quando termina, DiscoveryService salva os assets via DiscoveredAssetRepository.
7. A tela renderiza a arvore de resultados.
```

## Exemplo: clicar em "Retestar" numa vulnerabilidade

```text
1. Usuario clica em Retestar.
2. Livewire chama VulnerabilityTriageService.
3. O servico encontra a vulnerabilidade e o scan original.
4. ScanRepository cria uma nova varredura na fila.
5. A tela redireciona para Scan Detail com autostart.
```
