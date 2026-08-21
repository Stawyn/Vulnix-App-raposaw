---
id: perfis-de-scan
title: Perfis de Scan
sidebar_label: "Perfis de Scan"
sidebar_position: 2
slug: /referencia/perfis-de-scan
---

# Perfis de Scan

Cada alvo é diferente. O Vulnix tem perfis pré-configurados para cada situação — do levantamento rápido à análise mais detalhada.

---

## Perfis Disponíveis

### Quick Scan

Varredura rápida das portas mais comuns. Resultado em menos de 3 minutos.

| | |
|---|---|
| Portas | Top 1.000 mais comuns |
| Detecção de serviço | Sim |
| Detecção de OS | Parcial |
| Tempo estimado | 1–3 min |

Bom para: verificações rápidas de rotina, confirmar se uma porta específica está aberta.

---

### Full Scan

Análise completa. Verifica todas as 65.535 portas TCP e identifica serviços, versões e sistema operacional.

| | |
|---|---|
| Portas | Todas (65.535) |
| Detecção de serviço | Sim |
| Detecção de OS | Sim |
| Tempo estimado | 5–15 min |

Bom para: primeira análise de um alvo, auditorias periódicas, quando você não quer deixar nada passar.

---

### Light Scan

Análise superficial, focada em presença e acessibilidade. Mais leve que o Quick.

| | |
|---|---|
| Portas | Top 100 mais comuns |
| Detecção de serviço | Básica |
| Detecção de OS | Não |
| Tempo estimado | &lt; 1 min |

Bom para: levantamento inicial, alta quantidade de alvos.

---

### Medium Scan

Equilíbrio entre velocidade e profundidade.

| | |
|---|---|
| Portas | Top 5.000 portas |
| Detecção de serviço | Sim |
| Detecção de OS | Sim |
| Tempo estimado | 3–7 min |

Bom para: análises de rotina onde o Full Scan seria excessivo.

---

### Deep Scan

Análise aprofundada com fingerprinting avançado.

| | |
|---|---|
| Portas | Todas (65.535) + scripts de detecção |
| Detecção de serviço | Avançada (com versão exata) |
| Detecção de OS | Avançada |
| Tempo estimado | 15–30 min |

Bom para: auditorias formais, quando você precisa de máxima precisão.

---

### Stealth Scan

Análise com menor probabilidade de detecção por firewalls e IDS.

| | |
|---|---|
| Portas | Top 1.000 |
| Detecção de serviço | Limitada |
| Velocidade | Reduzida intencionalmente |
| Tempo estimado | 5–10 min |

Bom para: ambientes sensíveis onde o tráfego de análise precisa ser discreto.

---

## Qual escolher?

```
Primeira vez analisando um alvo?
    → Full Scan

Verificação rápida de rotina?
    → Quick Scan

Muitos alvos para varrer de uma vez?
    → Light Scan

Auditoria formal com relatório?
    → Deep Scan

Ambiente de produção sensível?
    → Stealth Scan
```
