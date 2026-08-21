---
id: discovery-de-ativos
title: Discovery de Ativos
sidebar_label: "Discovery de Ativos"
sidebar_position: 2
slug: /funcionalidades/discovery-de-ativos
---

# Discovery de Ativos

O Discovery de Ativos é o ponto de partida de qualquer análise profissional. Antes de entender sua exposição, você precisa saber **exatamente quais ativos você possui na internet**.

![Tela de Discovery do Vulnix](/img/screenshot-discovery.png)

---

## Quando Usar o Discovery

O Discovery é indicado quando você tem um **domínio** e quer saber **todos os servidores e subdomínios que existem por trás dele** — mapeando a superfície antes de realizar análises específicas em cada host.

**Use o Discovery quando:**
- Você quer mapear a presença completa de um domínio na internet (`empresa.com.br`)
- Precisa descobrir subdomínios que podem estar expostos sem você saber
- Está iniciando uma auditoria e não sabe quantos hosts existem no domínio

**Não precisa do Discovery quando:**
- Você já tem um IP específico para analisar — use diretamente a [Análise de Portas →](/funcionalidades/analise-de-portas)
- Quer apenas enriquecer um IP com dados de localização — use a [Inteligência de IP →](/funcionalidades/inteligencia-de-ip)

---

## O Problema Que o Discovery Resolve

A maioria das empresas não tem visibilidade completa de seus próprios ativos digitais. Com o tempo, surgem subdomínios esquecidos, ambientes de teste públicos, APIs não documentadas — e cada um deles é um ponto de entrada potencial.

**O invasor sempre mapeia seus ativos antes de atacar. O Discovery garante que você faça isso primeiro.**

---

## O Que o Discovery Faz

Ao informar um domínio, o Vulnix realiza uma enumeração de ativos para descobrir:

```
empresa.com.br
├── www.empresa.com.br          → Site principal
├── api.empresa.com.br          → API de produção
├── admin.empresa.com.br        → Painel administrativo
├── staging.empresa.com.br      → Ambiente de homologação [!]
├── dev.empresa.com.br          → Ambiente de desenvolvimento [!]
├── mail.empresa.com.br         → Servidor de e-mail
└── vpn.empresa.com.br          → Gateway VPN [!]
```

Ambientes de staging e dev são especialmente perigosos quando expostos publicamente — geralmente têm menos proteções e credenciais fracas.

---

## Como Usar o Discovery

1. No menu lateral, clique em **Discovery**
2. No campo superior, digite o domínio que deseja analisar (ex: `suaempresa.com.br`)
3. Clique em **Scan Ports** para iniciar

O Vulnix realiza a análise em duas etapas automaticamente:
1. **Enumeração de subdomínios** — descobre todos os hosts associados ao domínio
2. **Mapeamento de portas** — analisa cada host descoberto

---

## O Que Você Recebe

Para cada ativo descoberto, o Vulnix retorna:

| Dado | Descrição |
|------|-----------|
| Hostname | Nome do subdomínio (ex: `api.empresa.com.br`) |
| Endereço IP | IP resolvido pelo DNS |
| Portas abertas | Lista de portas abertas naquele host |
| Serviços | Software e versões rodando em cada porta |
| IP Intelligence | País, organização, ASN |

---

## Subdomínios vs IPs Diretos

O Discovery trabalha a partir de **domínios**. Se você quiser analisar um IP diretamente, use a funcionalidade de **Análise de Portas** — ela não precisa de um domínio para funcionar.

| Situação | Use |
|----------|-----|
| Tenho um domínio (`empresa.com.br`) | Discovery de Ativos |
| Tenho um IP direto (`200.100.50.30`) | Análise de Portas |
| Quero ambos | Discovery → depois analise os IPs individualmente |

---

## Boas Práticas

:::tip Inclua domínios secundários também
Se sua empresa usa `empresa.com.br` e `empresa.net`, faça Discovery em ambos. Cada domínio pode ter ativos independentes.
:::

:::warning Use apenas em domínios que você controla
O Discovery é uma técnica utilizada tanto por defensores quanto por atacantes. Use somente em domínios pelos quais você é responsável ou tem autorização explícita.
:::

---

## Próximos Passos com o Vulnix

Depois de mapear seus ativos com o Discovery, o Vulnix oferece outras análises para aprofundar a investigação:

| O que fazer a seguir | Funcionalidade |
|----------------------|----------------|
| Analisar portas de um IP específico | [Análise de Portas →](/funcionalidades/analise-de-portas) |
| Entender qual país/provedor hospeda um IP | [Inteligência de IP →](/funcionalidades/inteligencia-de-ip) |
| Interpretar o que os resultados significam | [Interpretando Resultados →](/funcionalidades/interpretando-resultados) |
