---
id: glossario
title: Glossário
sidebar_label: "Glossário"
sidebar_position: 3
slug: /referencia/glossario
---

# Glossário

Referência rápida dos termos técnicos utilizados no Vulnix e na área de segurança ofensiva.

---

## A

**ASN (Autonomous System Number)**
Número que identifica uma rede autônoma na internet. Cada grande provedor de internet, CDN ou datacenter possui um ASN. Exemplo: `AS13335` é o ASN da Cloudflare.

**Ataque de força bruta**
Tentativa sistemática de descobrir credenciais tentando diversas combinações de usuário e senha automaticamente.

---

## C

**CDN (Content Delivery Network)**
Rede distribuída de servidores que entrega conteúdo de forma mais rápida ao usuário final. Cloudflare, Akamai e Fastly são exemplos de CDNs. Quando um IP pertence a uma CDN, o servidor real está oculto.

**CVE (Common Vulnerabilities and Exposures)**
Sistema padronizado de identificação de vulnerabilidades de segurança. Cada vulnerabilidade recebe um identificador único, ex: `CVE-2021-44228` (Log4Shell).

**CVSS (Common Vulnerability Scoring System)**
Sistema de pontuação para classificar a severidade de vulnerabilidades em uma escala de 0 a 10. É o padrão adotado pela indústria e pelo Vulnix.

---

## D

**Discovery**
Processo de enumeração de ativos associados a um domínio. Identifica subdomínios, hosts e IPs que pertencem a uma organização.

---

## F

### Falso Positivo {#falso-positivo}

Quando uma ferramenta de segurança identifica algo como ameaça, mas na realidade não é. Antivírus frequentemente marcam ferramentas de segurança legítimas como falso positivo.

**Fingerprinting**
Técnica de análise de características de um sistema (respostas de rede, headers, comportamento) para identificar o software, versão ou sistema operacional em uso — sem precisar de acesso privilegiado.

---

## I

**IDS/IPS (Intrusion Detection/Prevention System)**
Sistemas que monitoram o tráfego de rede em busca de atividades suspeitas. Um scan pode ser registrado por esses sistemas.

**IoT (Internet of Things)**
Dispositivos conectados à internet além de computadores tradicionais: câmeras, roteadores, impressoras, smart TVs. Frequentemente possuem vulnerabilidades e são alvos fáceis.

---

## O

**OSINT (Open Source Intelligence)**
Coleta de informações usando apenas fontes públicas e abertas. O Discovery de Ativos do Vulnix usa técnicas de OSINT para mapear a presença digital de um domínio.

---

## P

**Pentest (Penetration Test)**
Teste de intrusão autorizado realizado por profissionais de segurança para identificar vulnerabilidades em um sistema. O Vulnix é uma ferramenta de suporte para pentesters.

**Porta**
Ponto de comunicação numérico em um servidor. Cada serviço de rede usa uma porta específica (ex: serviços web usam portas 80 e 443).

---

## S

**Scan**
Processo de análise automatizada de um alvo para identificar serviços expostos, vulnerabilidades ou configurações inadequadas.

**Subdomínio**
Parte de um domínio maior. Exemplo: `api.empresa.com.br` é um subdomínio de `empresa.com.br`. Cada subdomínio pode apontar para um servidor diferente.

**Superfície de Ataque**
Conjunto de todos os pontos de entrada de um sistema que podem ser explorados por um atacante. Reduzir a superfície de ataque é o objetivo principal de uma auditoria de segurança.

---

## T

**TCP (Transmission Control Protocol)**
Protocolo de comunicação que garante a entrega dos dados. A maioria dos serviços web, SSH, banco de dados e e-mail usam TCP.

**TLS/SSL**
Protocolos de criptografia que protegem a comunicação entre cliente e servidor. HTTPS usa TLS. A ausência de TLS em serviços que transmitem dados sensíveis é um achado de segurança.

---

## V

**Vulnerabilidade**
Fraqueza em um sistema que pode ser explorada para causar danos, acessar dados não autorizados ou comprometer a disponibilidade do serviço.

**VPN (Virtual Private Network)**
Rede virtual privada que cria um canal criptografado entre dispositivos. Frequentemente usada para proteger o acesso a sistemas internos.
