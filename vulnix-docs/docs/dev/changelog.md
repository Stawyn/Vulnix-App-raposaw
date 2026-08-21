---
id: changelog
title: Changelog
sidebar_label: "📋 Changelog"
sidebar_position: 9
slug: /dev/changelog
---

# Changelog

Todas as mudanças notáveis do Vulnix são documentadas aqui.  
Formato baseado em [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/) · Versionamento Semântico.

---

## [v1.0.0] — 2026-05-10
**Build Portátil Windows — Release Estável**

Esta versão marca a conclusão do objetivo principal do projeto: um executável Windows portátil, sem dependências no PC do usuário final.

### Adicionado
- **`Vulnix-1.0.0-portable.zip`** — pacote final com Electron, Laravel, backend Python, Nmap e Subfinder embutidos.
- **`vulnix-api.exe`** — backend Python compilado com PyInstaller em modo `onedir`, incluindo as DLLs do Npcap para compatibilidade máxima.
- **Menu `vulnix.bat`** — ponto único de entrada para dev e build, com 6 opções: download de ferramentas, verificação, dev, build, limpeza e cache offline.
- **Scripts PowerShell em `packaging/windows/`** — `Bootstrap-Tools.ps1`, `Build-Backend.ps1`, `Patch-NativeElectronBuilder.ps1`, `Package-Portable.ps1`.
- **Cache offline** — opção 6 do menu exporta instaladores para `tools/offline/`, permitindo setup sem internet.
- **Health check endpoint** — `GET /health` retorna status completo de nmap, npcap e banco.

### Corrigido
- **Erro 0xC000007B** — DLLs do Npcap (wpcap.dll, Packet.dll) agora copiadas corretamente para o onedir do PyInstaller.
- **BOM UTF-8** — patch automático no `BuildCommand.php` do NativePHP para evitar o erro `Namespace declaration must be the first statement`.
- **UPX desabilitado** — o UPX causava corrupção nos binários do Nmap dentro do pacote.

---


## [v0.8.0] - 2026-06-21
**Sistema de Logs Operacionais por Dominio**

Esta versao organiza o registro de eventos internos do Laravel em canais separados por area funcional, facilitando diagnostico durante desenvolvimento, auditoria de operacoes e acompanhamento das acoes executadas pelo usuario.

### Adicionado
- **Canal `scans`** - registra criacao de varreduras, inicio, cancelamento, sincronizacao com backend, lotes e selecao de perfis.
- **Canal `targets`** - registra criacao, atualizacao e exclusao de alvos, incluindo exclusao em lote.
- **Canal `vulnerabilities`** - registra triagem, alteracao de status, status invalido e criacao de varreduras de reteste.
- **Documentacao interna `Sistema de Logs`** - nova pagina em `docs/dev` explicando canais, arquivos gerados, uso do `OperationLogger` e boas praticas.

### Alterado
- **`ScanService`** passou a usar `OperationLogger` para operacoes principais de varredura.
- **`ScanProfileService`** passou a registrar consultas de disponibilidade e escolha de perfil.
- **`TargetService` e `TargetFormService`** passaram a usar o canal `targets` em vez de logs genericos.
- **`VulnerabilityTriageService`** passou a usar o canal `vulnerabilities` preservando os retornos publicos originais.

### Observacoes
- Polling frequente e services de montagem visual continuam sem log para evitar ruido excessivo.
- A legibilidade dos resultados registrados ainda pode ser refinada em uma proxima etapa, principalmente para reduzir objetos grandes no campo `result`.

---

## [v0.7.0] — 2026-05-24
**Refatoração Arquitetural e Estabilização da Camada de Dados**

Esta versão elimina o acoplamento do componente de descoberta, dividindo a lógica de negócio, persistência e interface em camadas bem definidas.

### Adicionado
- **`DiscoveredAssetRepository`** — nova camada de persistência encapsulando todas as consultas de banco de dados e abstraindo chamadas diretas da facade `DB`.
- **`DiscoveredAssetService`** — nova camada de serviço isolada para gerenciar regras de negócio, tratamento de exceções e a comunicação HTTP com o backend em FastAPI.
- **`DiscoveredAsset` (Model)** — mapeamento declarativo da tabela usando Eloquent ORM, configurando proteção de `$fillable` e conversão automática de tipos via `$casts` para os campos JSON.

### Alterado
- **`DiscoveryIndex` (Livewire)** — componente transformado em um controlador magro, responsável estritamente pelo gerenciamento do estado da interface, modais e acionamento do polling.

### Corrigido
- **Conflito de Tipo na Renderização (Blade)** — resolvido o erro fatal `json_decode(): Argument #1 ($json) must be of type string` ao ajustar os casts da Model para retornar objetos nativos e remover decodificações manuais redundantes na View.
- **Blindagem de Atributos Nulos** — implementação do operador Nullsafe (`?->`) do PHP 8.4 em toda a árvore de renderização da Blade para prevenir falhas de leitura em ativos sem metadados ou informações de host.

---

## [v0.6.0] — 2026-05-18
**Migração para Electron Nativo e Terminal Incorporado**

### Adicionado
- **Painel de Terminal Inline** — interface de console embutida diretamente na View do aplicativo para exibir a saída do fluxo de varredura capturada em tempo real do motor em Python.
- Mecanismo de rolagem automática baseada em observadores do Alpine.js para acompanhamento dinâmico dos logs.

### Alterado
- **Remoção Completa do Docker no App** — eliminação definitiva dos contêineres de execução locais e do FrankenPHP no ecossistema do executável, consolidando o ciclo de vida do ambiente através do empacotamento nativo do NativePHP com Electron.

---

## [v0.5.0] — 2026-05-12
**Orquestração e Automação de Ferramentas Portáteis**

### Adicionado
- **Menu `vulnix.bat`** — ponto único de entrada via linha de comando para gerenciamento do ecossistema portátil de desenvolvimento e compilação do aplicativo executável.
- Implementação de sub-rotinas automatizadas para download isolado de ferramentas, checagem de pré-requisitos locais de build, inicialização simultânea dos serviços (Laravel, FastAPI e Electron) e gerenciamento de limpeza de cache leve e pesado.

---

## [v0.4.0] — 2026-04-30
**Migração para App Desktop Portátil (NativePHP)**

### Adicionado
- **NativePHP Desktop v2.2.0** integrado ao projeto Laravel.
- **`NativeAppServiceProvider.php`** com lógica de inicialização do backend Python via `ChildProcess`.
- **PyInstaller** adicionado como dependência de build do backend.
- **`scripts/windows/`** — estrutura de scripts .bat para automação de dev e build.
- **`packaging/windows/`** — scripts PowerShell internos de empacotamento.

### Alterado
- Foco mudou de Docker para executável portátil Windows.
- Backend agora compilado como `vulnix-api.exe` em vez de rodar via `uvicorn` diretamente.
- Ferramentas de build (PHP, Node, Python, Composer) agora portáteis em `.build/tools/`.

### Removido
- Dependência do Docker para execução — eliminado completamente para o caso de uso desktop.
- `docker-compose.yml` movido para referência histórica.

---

## [v0.3.0] — 2026-04-27
**Otimização de I/O do Vite, Livewire e Chart.js**

### Adicionado
- **Chart.js** instalado nativamente e instanciado globalmente em `resources/js/app.js`.
- Lógica de destruição/recriação de gráficos atrelada ao ciclo de vida do Livewire.
- `wire:poll.5s` no Dashboard para atualização em tempo real dos scans.

### Alterado
- **Vite Config** otimizado para Windows + Docker: `usePolling: true`, `interval: 500ms`, lista de `ignored` para eliminar gargalos de I/O.
- **Componentes Livewire** refatorados para ter **root element único** — corrige `MultipleRootElementsDetectedException`.
- `@section` movidas para fora do root element Livewire.
- `FRANKENPHP_WORKER_ENABLED=0` em dev para evitar cache de views.

### Removido
- Scripts soltos e múltiplos nós no primeiro nível dos Blade do Livewire.

---

## [v0.2.0] — 2026-04-26
**Migração para FrankenPHP + Laravel Octane**

### Adicionado
- **FrankenPHP** como servidor PHP único (substitui PHP-FPM + Nginx).
- **Laravel Octane** v2.17.2 com suporte a FrankenPHP worker e reload via `--watch`.
- Extensão PHP `pcntl` para suporte a sinais do sistema.
- Volumes `caddy_data` e `caddy_config` para persistência do Caddy interno.

### Alterado
- Imagem base: `php:8.4-fpm-alpine` → `dunglas/frankenphp:php8.4-alpine`.
- `WORKDIR`: `/var/www/html` → `/app`.
- Serviço `app` inicializa via `php artisan octane:frankenphp`.

### Removido
- Container `web` (Nginx Alpine) — absorvido pelo FrankenPHP.
- `docker-conf/nginx.conf` e pasta `docker-conf/`.

---

## [v0.1.1] — 2026-04-13
**Infraestrutura Docker Base**

### Adicionado
- `docker-compose.yml` na raiz com 4 serviços: FastAPI, Laravel, Nginx, MySQL.
- Monitoramento (healthcheck) de MySQL para sequência correta de inicialização.
- `CHANGELOG.md` para documentar evolução do projeto.

### Alterado
- Laravel com bootstrap automático: `composer install`, `.env`, `key:generate`, `migrate`.
- Conexão do banco: `sqlite` → `mysql`.

### Removido
- `Laravel-app/docker-compose.yml` (conflito com o orquestrador raiz).
- `COMO_EXECUTAR.md`.
