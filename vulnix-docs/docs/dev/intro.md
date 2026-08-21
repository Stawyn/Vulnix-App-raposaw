---
id: intro
title: Introdução para Desenvolvedores
sidebar_label: "🛠️ Visão Geral"
sidebar_position: 1
slug: /dev/intro
---

# Vulnix — Guia do Desenvolvedor

<span class="badge-dev">Para Desenvolvedores</span>

Esta seção documenta tudo que um desenvolvedor precisa para entender, modificar e contribuir com o Vulnix.

---

## Stack Tecnológica

```
┌────────────────────────────────────────────────────────┐
│  CAMADA DESKTOP                                        │
│  NativePHP/Desktop v2.2.0  +  Electron                 │
│  Empacota o Laravel como app .exe nativo               │
├────────────────────────────────────────────────────────┤
│  CAMADA FRONTEND                                       │
│  Laravel 11  +  PHP 8.4  +  Livewire  +  Chart.js     │
│  Interface, dashboard, rotas web, autenticação         │
├────────────────────────────────────────────────────────┤
│  CAMADA BACKEND                                        │
│  FastAPI (Python 3.12)  +  SQLAlchemy  +  SQLite       │
│  Motor de scans, API REST, Nmap, Subfinder             │
├────────────────────────────────────────────────────────┤
│  CAMADA BUILD                                          │
│  PyInstaller  +  Vite  +  Composer  +  Scripts .bat    │
│  Automação de build portátil para Windows              │
└────────────────────────────────────────────────────────┘
```

---

## Filosofia do Projeto

O Vulnix foi construído com três princípios:

1. **Zero dependências no PC do usuário final** — tudo que precisa (PHP, Python, Nmap) vai dentro do pacote portátil.

2. **Um comando para tudo** — o desenvolvedor roda `vulnix.bat` e o menu guia pelo resto. Scripts internos não são para uso humano direto.

3. **Separação clara de responsabilidades** — Backend Python só faz scans. Laravel só faz UI. NativePHP só faz a janela desktop.

---

## Onde Cada Tipo de Mudança Entra

| O que mudar | Onde mexer |
|-------------|------------|
| Telas e UI | `frontend/resources/views/` |
| Lógica PHP | `frontend/app/` |
| Rotas web | `frontend/routes/web.php` |
| CSS e JS | `frontend/resources/css|js/` |
| API de scans | `Backend/app/api/v1/` |
| Serviços Python | `Backend/app/services/` |
| Config desktop | `frontend/config/nativephp.php` |
| Inicialização | `frontend/app/Providers/NativeAppServiceProvider.php` |
| Scripts de build | `scripts/` (`scripts/windows/` e `packaging/windows/` são compatibilidade/legado) |

---

## Pré-requisitos de Desenvolvimento

**Obrigatório no PC de desenvolvimento:**
- Windows 10 ou 11 (64-bit)

**Baixados automaticamente pelos scripts:**
- PHP 8.4.21 (portátil, em `.build/tools/php/`)
- Composer 2.9.7 (portátil)
- Node 24.15.0 (portátil)
- Python 3.12.10 (portátil)

**Opcionais:**
- Npcap (para scans SYN nos testes)

---

## Próximos Passos

- **[🏗️ Arquitetura →](/dev/arquitetura)** — Como as 3 camadas se comunicam
- **[⚙️ Setup do Ambiente →](/dev/setup-ambiente)** — Rodar o projeto em dev
- **[⚡ Backend API →](/dev/backend-api)** — Referência completa dos endpoints
