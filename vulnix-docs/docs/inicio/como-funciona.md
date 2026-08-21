---
id: como-funciona
title: Como Funciona
sidebar_label: "Como Funciona"
sidebar_position: 2
slug: /inicio/como-funciona
---

# Como Funciona o Vulnix

O fluxo é simples: você cadastra um alvo, cria um scan, e lê os resultados. Tudo dentro do app, sem precisar abrir terminal ou configurar nada.

---

## O fluxo básico

```
  Abra o Vulnix
       |
       v
  +-------------+
  |   OVERVIEW  |  <- Visão geral do ambiente
  +------+------+
         |
         v
  +-------------+
  |  DISCOVERY  |  <- Mapeie domínios e descubra ativos
  +------+------+
         |
         v
  +-------------+
  |   TARGETS   |  <- Cadastre os alvos encontrados
  +------+------+
         |
         v
  +-------------+
  |    SCANS    |  <- Analise e leia os resultados
  +-------------+
```

---

## As quatro telas

### Overview

O painel inicial. Assim que você abre o Vulnix, é o que aparece. Mostra em tempo real:

- Total de alvos cadastrados
- Scans em andamento e concluídos
- Vulnerabilidades agrupadas por severidade — Critical, High, Medium, Low, Info
- Histórico de análises recentes com gráfico de distribuição

É a visão executiva. Se algo novo aparecer num scan, aparece aqui primeiro.

---

### Discovery

Tela dedicada para mapear domínios. Diferente de criar um scan, aqui você só informa o domínio e o Vulnix faz tudo:

1. Enumera todos os subdomínios associados
2. Resolve os IPs de cada um
3. Identifica portas abertas em cada host descoberto

```
Você informa: empresa.com.br

Vulnix descobre:
  ├── www.empresa.com.br    → 104.21.45.12   (Cloudflare CDN)
  ├── api.empresa.com.br    → 18.230.45.100  (AWS)
  ├── admin.empresa.com.br  → 200.100.50.30  ⚠ portas abertas
  └── dev.empresa.com.br    → 200.100.50.31  ⚠ ambiente exposto
```

Útil quando você ainda não sabe exatamente quais alvos existem. Use o Discovery antes de criar Targets.

---

### Targets

Onde você registra o que vai analisar. Pode ser:

- Um IP direto: `192.168.1.1`, `200.100.50.30`
- Um domínio: `empresa.com.br`, `api.empresa.com.br`

Cada target tem seu próprio histórico — todos os scans feitos, quando foram rodados e o resumo dos resultados. Útil para acompanhar mudanças ao longo do tempo.

---

### Scans

A funcionalidade principal. Você seleciona um target, escolhe o perfil de análise e clica em salvar. O scan começa automaticamente.

#### Perfis disponíveis

| Perfil | O que analisa | Quando usar |
|--------|--------------|-------------|
| **Quick Scan** | Top 1.000 portas mais comuns | Verificações rápidas de rotina |
| **Full Scan** | Todas as 65.535 portas TCP, serviços, versões e OS | Primeira análise ou auditoria completa |
| **Light Scan** | Top 100 portas, detecção básica | Levantamento inicial de muitos alvos |
| **Medium Scan** | Top 5.000 portas com detecção de serviço | Rotina balanceada |
| **Deep Scan** | Análise avançada com fingerprinting | Auditorias formais |
| **Stealth Scan** | Top 1.000, velocidade reduzida | Ambientes sensíveis |

Enquanto o scan roda, você pode continuar usando o app normalmente. Os resultados aparecem no Overview assim que o scan conclui.

---

## Da instalação ao primeiro resultado

```
1. Extraia o ZIP em C:\Vulnix\
2. Execute vulnix.exe
3. Discovery → Informe um domínio → aguarde o mapeamento
4. Targets → + → Informe um IP ou domínio encontrado → Salve
5. Scans → New Scan → Selecione o target → Full Scan → Save
6. Aguarde 5–15 min (dependendo do alvo)
7. Overview → veja os resultados por severidade
```

Só isso. Sem configuração prévia, sem dependências, sem terminal.

---

## Próximo passo

**[Primeiros Passos →](/inicio/primeiros-passos)** — instalação e primeiro scan passo a passo com capturas de tela.
