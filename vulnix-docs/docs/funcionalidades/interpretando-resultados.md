---
id: interpretando-resultados
title: Interpretando os Resultados
sidebar_label: "Interpretando Resultados"
sidebar_position: 4
slug: /funcionalidades/interpretando-resultados
---

# Interpretando os Resultados

Quando um scan finaliza, o Vulnix organiza tudo no Overview por severidade. Esta página explica o que cada nível significa e o que fazer com cada tipo de resultado.

---

## A escala de severidade

O Vulnix classifica cada achado em cinco níveis:

```
  CRITICAL  ████████████████  Ação imediata
  HIGH      █████████████     Corrigir em breve
  MEDIUM    █████████         Avaliar e planejar
  LOW       ██████            Monitorar
  INFO      ███               Apenas informação
```

**Critical** — serviço crítico exposto sem proteção. Banco de dados acessível pela internet, painel administrativo sem autenticação, vulnerabilidade com exploração pública conhecida.

**High** — exposição significativa que aumenta a superfície de ataque. SSH com versão desatualizada, RDP exposto, serviço web sem HTTPS.

**Medium** — configuração abaixo do recomendado, sem risco imediato. Versões com meses de atraso, cabeçalhos de segurança ausentes.

**Low** — informações que merecem atenção mas não representam risco direto. Portas abertas desnecessárias, configurações não-padrão.

**Info** — tudo que foi identificado mas não representa risco. Portas abertas esperadas, serviços funcionando corretamente, dados de IP.

---

## Lendo um resultado típico

```
TARGET: api.empresa.com.br (200.100.50.30)
Scan: Full Scan · concluído em 8m 23s

┌──────────────────────────────────────────────────────┐
│  CRITICAL  1    HIGH  2    MEDIUM  3    LOW  5        │
└──────────────────────────────────────────────────────┘

CRITICAL
  ⚠ 3306/tcp — MySQL 8.0.31 exposto externamente
    Banco de dados sem firewall intermediário.
    Permite conexões diretas sem restrição de IP.

HIGH
  ⚠ 22/tcp — OpenSSH 7.4 (versão de 2016)
    Múltiplos CVEs conhecidos para esta versão.

  ⚠ 8080/tcp — Apache Tomcat 9.0.12 sem HTTPS
    Tráfego não criptografado em serviço web ativo.

MEDIUM
  · 80/tcp — HTTP sem redirecionamento para HTTPS
  · Cabeçalho X-Frame-Options ausente
  · Cabeçalho Content-Security-Policy ausente
```

---

## Estados de porta

| Estado | O que significa |
|--------|----------------|
| **Aberta** | Serviço ativo, aceitando conexões |
| **Fechada** | Porta acessível, mas sem serviço respondendo |
| **Filtrada** | Firewall bloqueando — estado real desconhecido |

:::info Filtrada não garante segurança
Significa que tem um firewall na frente, mas não confirma que o serviço foi desativado. Vale monitorar se o filtro é permanente.
:::

---

## Falsos positivos

Nem todo alerta é um problema real. O Vulnix pode sinalizar algo que, no seu ambiente, é intencional e seguro.

Exemplo: MySQL exposto numa rede de desenvolvimento interno. O Vulnix vai classificar como Critical porque o padrão de comportamento é idêntico ao de um servidor de produção mal configurado — mas se o acesso é restrito por VPN ou firewall externo, o risco real é diferente.

Sempre avalie no contexto da sua infraestrutura.

---

## O que fazer com os resultados

```
1. Comece pelo CRITICAL
   └── Isole ou corrija antes de qualquer outra coisa

2. Trate o HIGH na mesma semana
   └── Atualize versões, feche portas, revise exposição

3. Programe o MEDIUM para o próximo sprint
   └── Melhoria contínua, não emergência

4. Registre LOW e INFO
   └── Contexto útil para auditorias futuras

5. Rode um novo scan após cada correção
   └── Confirme que o problema foi de fato resolvido
```

---

**[Ver escala de severidade detalhada →](/referencia/niveis-de-severidade)**
