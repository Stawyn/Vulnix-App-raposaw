---
id: faq
title: Perguntas Frequentes (FAQ)
sidebar_label: "FAQ"
sidebar_position: 3
slug: /produto/faq
---

# Perguntas Frequentes

---

## Sobre o Produto

**O que é o Vulnix?**
O Vulnix é uma plataforma desktop de segurança ofensiva para Windows. Ele junta Discovery, DAST e SAST/IA para mapear ativos expostos, analisar aplicações em execução e revisar código-fonte em busca de riscos.

**O Vulnix é legal?**
O Vulnix é uma ferramenta de segurança legítima. O uso é legal quando feito em ativos próprios ou com autorização explícita do proprietário. O uso não autorizado em sistemas de terceiros pode ser ilegal.

**Preciso ser especialista em segurança para usar?**
Não. O Vulnix foi desenvolvido para ser acessível a administradores de TI, gestores e profissionais de segurança de todos os níveis. A interface guia você pelo processo.

**O Vulnix ataca sistemas?**
Não. O Vulnix executa análises de segurança autorizadas e não deve ser usado contra sistemas de terceiros sem permissão. O objetivo é encontrar evidências, classificar riscos e ajudar na correção.

---

## Instalação e Compatibilidade

**Quais sistemas operacionais são suportados?**
Atualmente, o Vulnix suporta **Windows 10 e Windows 11** (64-bit). Suporte para macOS e Linux está no roadmap.

**Preciso instalar algo além do Vulnix?**
Não. O Vulnix é completamente portátil — basta extrair o ZIP e executar. Não são necessários Python, PHP, Node.js, Docker ou qualquer outro runtime.

**O antivírus está bloqueando o Vulnix. O que faço?**
Isso pode acontecer com ferramentas de análise de segurança, principalmente em builds locais sem assinatura digital. Adicione a pasta do Vulnix às exclusões do antivírus apenas quando você confiar na origem do pacote. Veja o [Glossário](/referencia/glossario#falso-positivo) para mais detalhes.

**Posso rodar o Vulnix de um pendrive?**
Sim. Como o Vulnix é portátil, ele pode ser executado de qualquer pasta, incluindo dispositivos externos. Recomendamos uma pasta sem acentos ou espaços no nome.

---

## Scans e Resultados

**Quanto tempo demora um scan?**
Depende do alvo e do perfil escolhido. Um Quick Scan leva poucos minutos. Um Full Scan com todas as portas, detecção de versão e coleta de evidências pode demorar mais, especialmente em alvos filtrados ou com muitos serviços.

**O scan vai afetar o servidor que estou analisando?**
O Vulnix usa técnicas de análise não destrutivas. O alvo pode registrar o tráfego de análise em seus logs, e scans mais profundos podem gerar mais requisições. Use sempre em ambientes próprios ou autorizados.

**Por que alguns hosts retornam poucas informações?**
Alvos protegidos por firewall ou CDN podem ter portas filtradas, respostas limitadas ou bloqueios por reputação. Isso é esperado e também ajuda a entender a postura de exposição do ambiente.

**O que significa falso positivo?**
É quando o Vulnix, ou qualquer ferramenta de segurança, reporta algo como vulnerabilidade ou ameaça quando na verdade não é. Analise sempre os resultados em contexto.

---

## Assinatura e Suporte

**Posso cancelar a qualquer momento?**
Sim. Não há fidelidade. Você pode cancelar sua assinatura a qualquer momento pelo painel de conta.

**O que acontece com meus dados se eu cancelar?**
Seus dados ficam disponíveis por 30 dias após o cancelamento. Após esse período, são removidos permanentemente.

**Como entro em contato com o suporte?**
Envie um e-mail para [suporte@vulnix.com.br](mailto:suporte@vulnix.com.br). Clientes do plano Professional e Enterprise têm suporte prioritário.

**Oferecem licenças para estudantes ou entidades educacionais?**
Entre em contato via [contato@vulnix.com.br](mailto:contato@vulnix.com.br) para discutir condições especiais.
