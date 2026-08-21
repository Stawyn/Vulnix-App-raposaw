---
id: analise-de-portas
title: Análise de Portas e Serviços
sidebar_label: "Análise de Portas"
sidebar_position: 1
slug: /funcionalidades/analise-de-portas
---

# Análise de Portas e Serviços

Quando você cria um scan, o Vulnix verifica quais portas estão abertas no alvo e identifica o que está rodando em cada uma. O resultado é uma lista completa de serviços expostos, com versões e alertas de risco.

---

## O que é uma porta?

Todo servidor tem até 65.535 portas — pense nelas como entradas numeradas. Cada serviço escuta em uma porta específica:

```
Porta 22   → Acesso remoto (SSH)
Porta 80   → Site HTTP
Porta 443  → Site HTTPS
Porta 3306 → Banco de dados MySQL   ← crítico se exposto
Porta 3389 → Desktop Remoto (RDP)  ← alto risco
Porta 8080 → Serviço web alternativo
```

Se uma dessas portas está aberta para a internet quando não deveria, é uma vulnerabilidade. O Vulnix encontra isso.

---

## O que o Vulnix entrega por scan

Para cada porta aberta, o resultado inclui:

```
PORTA      ESTADO   SERVIÇO              VERSÃO
─────────────────────────────────────────────────────
22/tcp     OPEN     OpenSSH              9.1p1
80/tcp     OPEN     Apache httpd         2.4.54
443/tcp    OPEN     Apache httpd         2.4.54 (SSL)
3306/tcp   OPEN     MySQL                8.0.31    ⚠
8080/tcp   OPEN     Apache Tomcat        9.0.68
```

**Por que a versão importa?** Cada versão de software tem um histórico de vulnerabilidades conhecidas. Saber que o servidor roda `Apache 2.4.54` já é suficiente para verificar se existem CVEs ativos para aquela versão.

---

## Identificação de sistema operacional

Além das portas, o Vulnix tenta identificar o sistema operacional do alvo:

```
Sistema operacional detectado:
  Linux 5.15 (Ubuntu 22.04)
  Confiança: alta

Método: análise de padrões de rede
```

Isso ajuda a entender o contexto — um servidor Linux expondo RDP na porta 3389, por exemplo, é um sinal imediato de má configuração.

---

## Perfis de scan disponíveis

| Perfil | Portas verificadas | Tempo estimado |
|--------|-------------------|---------------|
| **Quick Scan** | Top 1.000 | 1–3 min |
| **Full Scan** | Todas (65.535) | 5–15 min |
| **Light Scan** | Top 100 | &lt; 1 min |
| **Medium Scan** | Top 5.000 | 3–7 min |
| **Deep Scan** | Todas + fingerprinting avançado | 15–30 min |
| **Stealth Scan** | Top 1.000, velocidade reduzida | 5–10 min |

:::tip Para a maioria dos casos, use o Full Scan
Administradores frequentemente configuram serviços em portas não-padrão para dificultar a detecção. O Full Scan garante que nada passe despercebido.
:::

---

## Como criar um scan

1. **Targets** → certifique-se de ter um alvo cadastrado
2. **Scans** → **New Scan**
3. Selecione o alvo
4. Escolha o perfil
5. **Save** — o scan inicia imediatamente

O progresso aparece na lista de scans. Quando concluir, os resultados ficam disponíveis no Overview.

---

## Perguntas frequentes

**O scan vai derrubar o servidor?**
Não. O Vulnix usa técnicas não-destrutivas que não afetam a disponibilidade do alvo.

**O alvo vai saber que está sendo escaneado?**
Pode ser. Firewalls e sistemas IDS/IPS podem registrar a atividade. Use apenas em ativos que você tem autorização para testar.

**[Ver como interpretar os resultados →](/funcionalidades/interpretando-resultados)**
