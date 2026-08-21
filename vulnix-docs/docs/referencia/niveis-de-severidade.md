---
id: niveis-de-severidade
title: Níveis de Severidade
sidebar_label: "Severidade"
sidebar_position: 1
slug: /referencia/niveis-de-severidade
---

# Níveis de Severidade

O Vulnix classifica cada achado em cinco níveis de severidade, alinhados ao padrão CVSS (Common Vulnerability Scoring System) utilizado pela indústria de segurança.

---

## Tabela de Referência

| Nível | CVSS Score | Prazo Recomendado | Descrição |
|-------|-----------|-------------------|-----------|
| 🔴 **Crítico** | 9.0–10.0 | Imediato | Exploração ativa ou exposição direta de dados sensíveis |
| 🟠 **Alto** | 7.0–8.9 | 48 horas | Risco elevado, exploração provável sem mitigações |
| 🟡 **Médio** | 4.0–6.9 | Próximo ciclo | Risco moderado, exploração requer condições específicas |
| 🔵 **Baixo** | 0.1–3.9 | Agendado | Impacto limitado, relevante em conjunto com outros achados |
| ⚪ **Info** | — | Monitorar | Informação de contexto sem risco direto |

---

## Crítico

**CVSS: 9.0 – 10.0**

Representa uma exposição que pode ser explorada imediatamente, com impacto grave (perda total de confidencialidade, integridade ou disponibilidade).

**Exemplos:**
- Banco de dados exposto diretamente na internet sem autenticação
- Serviço com vulnerabilidade conhecida ativamente explorada (ex: Log4Shell, EternalBlue)
- RDP exposto externamente com versão vulnerável
- Credenciais padrão de fábrica ativas em dispositivos expostos

**Ação:** Isolar o serviço ou bloquear o acesso imediatamente.

---

## Alto

**CVSS: 7.0 – 8.9**

Risco elevado que provavelmente será explorado se não mitigado. Pode requerer tempo ou condições adicionais para ser explorado.

**Exemplos:**
- SSH exposto externamente com versão desatualizada
- Painel administrativo acessível sem restrição de IP
- Serviço sem TLS expondo dados sensíveis

**Ação:** Resolver em até 48 horas.

---

## Médio

**CVSS: 4.0 – 6.9**

Risco moderado. Geralmente requer condições específicas para ser explorado ou tem impacto limitado isoladamente.

**Exemplos:**
- Versão de software levemente desatualizada com patches disponíveis
- Serviço desnecessário ativo que aumenta a superfície de ataque
- Informações de versão expostas nos headers HTTP

**Ação:** Incluir no próximo ciclo de manutenção.

---

## Baixo

**CVSS: 0.1 – 3.9**

Baixo impacto isolado. Pode se tornar relevante em combinação com outros achados.

**Exemplos:**
- Banner de versão exposto em serviço de e-mail
- Configuração de TLS com algoritmos antigos mas não quebrados
- Porta filtrada por firewall (mas serviço potencialmente ativo)

**Ação:** Registrar e agendar correção.

---

## Info

Informação relevante que não representa risco direto, mas é útil para contextualizar a análise.

**Exemplos:**
- Sistema operacional identificado (Linux Ubuntu 22.04)
- Servidor protegido por CDN (Cloudflare)
- Porta fechada confirmada

**Ação:** Registrar para contexto e referência futura.

---

## Por Que o CVSS?

O CVSS é o padrão da indústria usado por organizações como NIST, CVE, e todos os principais fornecedores de segurança. Ao alinhar o Vulnix ao CVSS, garantimos que seus relatórios falem a mesma linguagem de ferramentas corporativas como Qualys, Tenable e Rapid7.
