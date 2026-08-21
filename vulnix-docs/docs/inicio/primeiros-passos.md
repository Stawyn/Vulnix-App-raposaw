---
id: primeiros-passos
title: Primeiros Passos
sidebar_label: "Primeiros Passos"
sidebar_position: 3
slug: /inicio/primeiros-passos
---

# Primeiros Passos

Este guia leva você do zero à sua primeira análise de segurança em menos de 10 minutos.

---

## Pré-requisitos

- Windows 10 ou 11 (64-bit)
- Conexão com a internet (para ativação do plano)
- Aproximadamente 500 MB de espaço livre em disco

:::info Sem instalação de dependências
O Vulnix é completamente portátil. Não é necessário instalar Python, PHP, Docker ou qualquer outro software.
:::

---

## Passo 1 — Assine um Plano

Escolha o plano que melhor se adapta à sua necessidade em **[Planos e Preços](/produto/planos)**.

Após a assinatura, você receberá por e-mail o link de download e sua chave de ativação.

---

## Passo 2 — Baixe e Extraia

1. Faça o download do arquivo `Vulnix-1.0.0-portable.zip`
2. Extraia para uma pasta **sem acentos e sem espaços**:

```
✅  C:\Vulnix\
✅  C:\Ferramentas\Vulnix\
❌  C:\Users\João\Downloads\vulnix\     ← acento no nome
❌  C:\Minha Pasta\vulnix\              ← espaço no nome
```

:::warning Antivírus pode bloquear
Alguns antivírus podem sinalizar o Vulnix como ameaça. Isso é um **falso positivo** — o executável foi gerado a partir do código-fonte do projeto. Adicione a pasta do Vulnix às exclusões do seu antivírus se necessário.

[Ver como resolver →](/referencia/glossario#falso-positivo)
:::

---

## Passo 3 — Inicie o Vulnix

Execute `vulnix.exe` dentro da pasta extraída. Uma janela como esta será aberta:

![Painel principal do Vulnix](/img/screenshot-dashboard.png)

O aplicativo pode levar alguns segundos para iniciar — está preparando o motor de análise internamente.

---

## Passo 4 — Adicione seu Primeiro Alvo

1. No menu lateral, clique em **Targets** → **+**
2. Informe um nome para identificar o alvo (ex: "Meu Site")
3. Informe o endereço: IP ou domínio (ex: `192.168.1.1` ou `empresa.com.br`)
4. Salve

---

## Passo 5 — Execute um Scan

1. No menu lateral, clique em **Scans**
2. Clique em **New Scan**
3. Selecione o alvo que você criou
4. Escolha o perfil:
   - **Full Scan** — análise completa (recomendado para início)
5. Clique em **Save** para iniciar

![Criando um novo scan](/img/screenshot-scan.png)

O scan começa imediatamente. Dependendo do alvo, pode levar de 2 a 15 minutos.

---

## Passo 6 — Analise os Resultados

Quando o scan finalizar, acesse **Vulnerabilities** para ver os achados classificados por severidade.

Para entender o que cada resultado significa: **[Interpretando os Resultados →](/funcionalidades/interpretando-resultados)**

---

## Dicas para o Primeiro Scan

:::tip Comece com seus próprios ativos
Antes de analisar qualquer alvo externo, **certifique-se de ter autorização**. O Vulnix é uma ferramenta poderosa e deve ser usado apenas em ativos que você possui ou tem permissão explícita para testar.
:::

- **Teste primeiro em `127.0.0.1`** (seu próprio computador) para ver o Vulnix funcionando sem riscos
- **Use o Discovery** para mapear todos os subdomínios de um domínio que você controla
- **Comece com Full Scan** — é o mais abrangente e recomendado para iniciantes

---

## Algo deu errado?

- **[Troubleshooting →](/referencia/glossario)** — problemas comuns e como resolver
- **[FAQ →](/produto/faq)** — perguntas frequentes
