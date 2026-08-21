---
id: o-que-e-vulnix
title: O que é o Vulnix?
sidebar_label: "O que é o Vulnix?"
sidebar_position: 1
slug: /inicio/o-que-e-vulnix
---

# O que é o Vulnix?

O Vulnix é uma plataforma completa de segurança para Windows que integra os três pilares fundamentais da proteção digital: Reconhecimento, Análise Dinâmica (DAST) e Análise Estática (SAST) com Inteligência Artificial.

A plataforma funciona como uma central de auditoria portátil: você mapeia sua superfície de ataque, identifica vulnerabilidades em serviços ativos e analisa o código-fonte em busca de falhas lógicas — tudo sem depender de configurações complexas ou infraestrutura externa.

---

## Os Três Pilares de Análise

O Vulnix foi projetado para oferecer visibilidade total sobre o seu ambiente, cobrindo diferentes camadas de segurança:

### 1. Reconhecimento e Exposição (Discovery)

O primeiro passo para se proteger é saber o que está exposto. O Vulnix automatiza o mapeamento de ativos:
- **Mapeamento de Superfície**: Descobre subdomínios, hosts e IPs associados à sua marca.
- **Inteligência de Rede**: Identifica o contexto real de cada ativo (ASN, provedor, geolocalização e uso de CDNs).
- **Visibilidade de Serviços**: Encontra portas abertas, serviços ativos e as versões exatas de cada software em execução.

### 2. Análise Dinâmica (DAST)

O **DAST (Dynamic Application Security Testing)** analisa a aplicação de "fora para dentro", simulando o comportamento de um usuário ou atacante real contra o sistema em execução.
- **Auditoria em Tempo Real**: Interage com serviços, endpoints e aplicações para identificar falhas de configuração e vulnerabilidades ativas.
- **Simulação Ofensiva**: Identifica riscos que só aparecem quando o sistema está rodando, como headers de segurança ausentes, serviços mal configurados e exposições acidentais.
- **Consolidação de Riscos**: Agrupa os achados por severidade para que você foque no que realmente oferece perigo imediato.

### 3. Análise Estática (SAST) e Inteligência Artificial

O **SAST (Static Application Security Testing)** analisa a aplicação de "dentro para fora", examinando o código-fonte original em busca de falhas estruturais.
- **Análise Preventiva**: Identifica riscos antes mesmo da aplicação ser publicada ou ir para produção.
- **Detecção de Segredos**: Encontra chaves de API, tokens e credenciais que possam ter sido deixadas por acidente no código.
- **Refinamento via IA**: Utiliza Inteligência Artificial para revisar fluxos de dados complexos, validar evidências e reduzir drasticamente a ocorrência de falsos positivos, entregando apenas o que é acionável.

Em resumo, o Vulnix entrega inteligência sobre:

```text
1. O que existe exposto para a internet?
2. O que está vulnerável nos serviços ativos?
3. O que está inseguro na estrutura do código?
```

---

## Como o Vulnix é organizado

O app segue a mesma lógica visual do painel:

### Overview

Visão geral do ambiente. Mostra alvos cadastrados, scans, alertas por severidade e o resumo do que precisa de atenção primeiro.

### Discovery

Área para encontrar ativos. Você informa um domínio e o Vulnix procura subdomínios, resolve IPs, identifica contexto de rede e ajuda a transformar descoberta em alvos analisáveis.

### Targets

Área onde ficam os alvos. Cada IP, domínio, aplicação ou projeto analisado pode ter histórico próprio, resultados anteriores e novos scans associados.

### Scans

Área onde as análises acontecem. Aqui entram os perfis de rede, os scans DAST e os fluxos SAST/IA conforme os módulos estiverem disponíveis no app.

---

## Próximos passos

- **[Como Funciona →](/inicio/como-funciona)** — veja o fluxo de trabalho em detalhe
- **[Primeiros Passos →](/inicio/primeiros-passos)** — instale e faça seu primeiro scan
