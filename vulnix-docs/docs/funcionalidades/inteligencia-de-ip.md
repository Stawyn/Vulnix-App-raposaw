---
id: inteligencia-de-ip
title: Inteligência de IP
sidebar_label: "Inteligência de IP"
sidebar_position: 3
slug: /funcionalidades/inteligencia-de-ip
---

# Inteligência de IP

O Vulnix enriquece automaticamente cada endereço IP analisado com dados contextuais de rede — entregando muito mais do que apenas "porta aberta". Você entende **quem está por trás de cada IP**.

---

## O Que É Inteligência de IP?

Cada endereço IP na internet pertence a uma organização, está registrado em um bloco de redes (ASN) e possui uma localização geográfica. Essas informações são públicas e ajudam a:

- Identificar se um serviço está atrás de uma CDN (como Cloudflare)
- Descobrir o provedor de hospedagem do alvo
- Detectar se um IP é de um datacenter ou residencial
- Entender a infraestrutura de rede de uma organização

---

## Dados Disponíveis por IP

Para cada IP descoberto, o Vulnix coleta:

| Campo | Descrição | Exemplo |
|-------|-----------|---------|
| **País** | País onde o IP está registrado | Brasil |
| **Cidade** | Cidade de registro (aproximada) | São Paulo |
| **Organização** | Empresa que detém o bloco de IPs | Cloudflare Inc. |
| **ASN** | Número do Sistema Autônomo | AS13335 |
| **ISP** | Provedor de internet | AWS, DigitalOcean, Claro |
| **Tipo** | Classificação da rede | CDN, Datacenter, Residencial |

---

## Como Interpretar os Resultados

### IP em CDN

Quando um IP pertence a um provedor de CDN (Cloudflare, Fastly, Akamai), significa que o servidor real está protegido atrás de uma camada intermediária.

```
Endereço analisado:  empresa.com.br → 104.21.45.12
Organização:         Cloudflare Inc.
ASN:                 AS13335
Interpretação:       Servidor protegido por CDN
                     O IP real do servidor está oculto
```

:::tip Implicação
Se o alvo usa CDN, a análise de portas pode retornar resultados referentes à infraestrutura da CDN, não do servidor de origem. Isso é esperado.
:::

### IP em Datacenter

Indica que o servidor está hospedado em um provedor de nuvem ou datacenter.

```
Endereço analisado:  api.empresa.com.br → 18.230.45.100
Organização:         Amazon Technologies
ASN:                 AS16509
Interpretação:       Hospedado na AWS (Amazon Web Services)
                     Região: América do Sul
```

### IP Residencial

Um IP residencial expondo serviços é um sinal de alerta — pode indicar infraestrutura improvisada ou dispositivos IoT/câmeras expostos.

---

## Acesso aos Dados de Inteligência

Os dados de inteligência de IP são exibidos automaticamente nos resultados do Discovery e nos detalhes de cada scan. Não há configuração adicional necessária.

---

## Casos de Uso

**Auditoria de Infraestrutura Própria**
Confirme se seus servidores estão onde você acha que estão. Serviços migrados podem ter IPs legados ainda ativos.

**Análise de Fornecedores**
Antes de integrar com APIs de terceiros, verifique onde eles hospedam seus serviços e se estão protegidos adequadamente.

**Identificação de Shadow IT**
Descubra serviços expostos publicamente que foram criados sem o conhecimento da equipe de TI.
