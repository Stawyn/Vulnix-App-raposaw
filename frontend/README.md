# Vulnix — Scanner de Vulnerabilidades

> Aplicação desktop para Windows voltada à varredura e análise de vulnerabilidades em redes e aplicações web, com interface moderna e mecanismos de escaneamento integrados.

---

## Sobre

O **Vulnix** é um scanner de vulnerabilidades local que combina uma interface gráfica rica com motores de escaneamento profissionais. Projetado para rodar inteiramente no desktop Windows, sem dependência de servidores externos, o Vulnix permite que analistas de segurança executem varreduras de rede, detecção de CVEs e testes de segurança web a partir de uma única ferramenta.

---

## Arquitetura

O projeto é composto por três camadas principais:

| Camada | Tecnologia | Responsabilidade |
|--------|-----------|-----------------|
| **Frontend** | Laravel 13 + Livewire | Interface gráfica do usuário, renderizada via NativePHP/Electron como aplicação desktop |
| **Backend de Escaneamento** | FastAPI (Python) | API local que orquestra os motores de varredura (Nmap, Nuclei, OWASP ZAP) |
| **Armazenamento** | SQLite | Banco de dados local para relatórios, configurações e histórico de varreduras |

### Diagrama Simplificado

```
┌──────────────────────────┐
│   NativePHP / Electron   │
│  ┌────────────────────┐  │
│  │  Laravel + Livewire │  │
│  └────────┬───────────┘  │
│           │ HTTP          │
│  ┌────────▼───────────┐  │
│  │   FastAPI (Python)  │  │
│  │  ┌──────────────┐  │  │
│  │  │ Nmap │Nuclei │  │  │
│  │  │  OWASP ZAP   │  │  │
│  │  └──────────────┘  │  │
│  └────────┬───────────┘  │
│           │               │
│  ┌────────▼───────────┐  │
│  │      SQLite         │  │
│  └────────────────────┘  │
└──────────────────────────┘
```

---

## Funcionalidades

- **Varredura de Rede** — Descoberta de hosts e portas via Nmap
- **Detecção de Vulnerabilidades** — Identificação de CVEs com Nuclei
- **Teste de Segurança Web** — Escaneamento de aplicações web com OWASP ZAP
- **Painel de Resultados** — Visualização consolidada de todas as varreduras
- **Histórico de Varreduras** — Registro completo com filtros e exportação
- **Relatórios** — Geração de relatórios detalhados por varredura
- **Autenticação Local** — Controle de acesso com login e senha
- **Toolchain Portátil** — Ferramentas de escaneamento embutidas em `.build/tools/`, sem instalação externa

---

## Requisitos

| Requisito | Versão Mínima |
|-----------|--------------|
| Windows | 10 ou superior |
| PHP | 8.2+ |
| Composer | 2.x |
| Node.js | 18+ |
| Python | 3.10+ |

> **Nota:** Os motores de escaneamento (Nmap, Nuclei, OWASP ZAP) já estão incluídos no diretório `.build/tools/` e não precisam ser instalados separadamente.

---

## Primeiros Passos

### 1. Clone o repositório

```bash
git clone <url-do-repositorio>
cd Vulnix-App
```

### 2. Instale as dependências do frontend

```bash
cd frontend
composer install
npm install
```

### 3. Configure o ambiente

```bash
cp .env.example .env
php artisan key:generate
```

### 4. Execute a aplicação

Na raiz do projeto, execute:

```bash
vulnix.bat
```

O script `vulnix.bat` inicializa automaticamente todos os serviços necessários (Laravel, FastAPI e Electron) e abre a interface da aplicação.

---

## Login Padrão

| Campo | Valor |
|-------|-------|
| **Usuário** | `admin` |
| **Senha** | `admin` |

> **Atenção:** Altere as credenciais padrão após o primeiro acesso.

---

## Estrutura do Projeto

```
Vulnix-App/
├── frontend/               # Aplicação Laravel + Livewire (interface desktop)
│   ├── app/                # Lógica da aplicação (Models, Livewire, Services)
│   ├── resources/          # Views Blade, assets CSS/JS
│   ├── routes/             # Definição de rotas
│   ├── database/           # Migrations e seeders (SQLite)
│   └── ...
├── backend/                # API FastAPI (Python) — motores de escaneamento
│   ├── app/                # Módulos da API
│   ├── scanners/           # Integrações com Nmap, Nuclei, ZAP
│   └── ...
├── .build/
│   └── tools/              # Toolchain portátil (Nmap, Nuclei, ZAP)
├── vulnix.bat              # Script de inicialização da aplicação
└── README.md
```

---

## Licença

Este projeto é software proprietário. Todos os direitos reservados.
