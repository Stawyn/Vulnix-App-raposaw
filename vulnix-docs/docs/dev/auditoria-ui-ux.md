---
sidebar_position: 11
title: Regras de auditoria UI/UX
description: Checklist obrigatória para encontrar e corrigir problemas visuais, de usabilidade e acessibilidade no Vulnix.
---

# Regras de auditoria UI/UX

Esta é a checklist operacional usada para revisar o Vulnix tela por tela. Uma tela só é considerada aprovada quando passa pelas regras aplicáveis e existe evidência visual ou funcional da verificação.

## 1. Escopo e prioridade

- Auditar a tela em estado vazio, com dados, carregando, concluída, erro e ação desabilitada quando esses estados existirem.
- Reproduzir a navegação real do usuário, incluindo voltar, abrir detalhes, filtros, ordenação, limpar, paginação e ações principais.
- Classificar cada achado:
  - **P0 — bloqueador:** conteúdo inacessível, ação impossível, perda de dados, overflow que esconde controles ou erro que impede o fluxo.
  - **P1 — grave:** desalinhamento que confunde, filtro sem lógica previsível, foco perdido, estado assíncrono enganoso ou ação importante escondida.
  - **P2 — moderado:** inconsistência visual, espaçamento irregular, texto truncado sem acesso ao valor completo ou feedback insuficiente.
  - **P3 — polimento:** ajuste de proporção, microespaçamento, ícone ou acabamento que não bloqueia o uso.
- Não corrigir um detalhe isolado criando uma exceção local quando o problema pertence a um componente compartilhado.

## 2. Geometria e alinhamento

- Usar um eixo comum: título, subtítulo, barra de ações, filtros, tabela e estado vazio devem respeitar o mesmo contêiner interno.
- Comparar bordas, linhas de base, alturas e espaçamentos entre controles vizinhos; nada pode parecer inclinado, deslocado ou “solto”.
- Verificar `x`, `y`, largura, altura, `right` e `bottom` dos elementos importantes, não apenas a aparência da captura.
- Evitar que um elemento filho altere a largura do painel, cause `scrollWidth` maior que o viewport ou escape do contêiner.
- Não usar margem automática para empurrar filtros para longe quando a barra quebra; a segunda linha deve começar no mesmo eixo da primeira.
- Manter alturas previsíveis para toolbars, pickers, botões, cabeçalhos de tabela, chips e estados vazios.
- Validar que o cabeçalho sticky contém somente o que deve permanecer fixo; tabelas, rodapés e conteúdo não devem ficar presos no sticky por erro de markup.
- Usar tokens e componentes compartilhados; não corrigir a mesma geometria com valores diferentes em cada tela.

## 3. Filtros, busca e ordenação

- Só oferecer um filtro se ele restringir um atributo real exibido ou útil para a decisão do usuário naquela lista.
- O texto do filtro deve ser leigo e específico: “Resultado” precisa explicar o resultado que será filtrado; não usar uma chave interna ou um nome ambíguo.
- Busca, filtro e ordenação têm papéis distintos:
  - busca encontra por texto;
  - filtro reduz o conjunto por atributo;
  - ordenação muda a ordem, sem reduzir o conjunto.
- Usar lógica previsível: opções do mesmo grupo combinam como **OU**; grupos diferentes combinam como **E**, salvo indicação explícita.
- Mostrar confirmação do estado aplicado: seleção visível no controle, contagem quando útil e resumo/chips removíveis perto da lista.
- Permitir remover um filtro individualmente e limpar todos sem reabrir vários menus.
- O estado vazio deve distinguir “nenhum item cadastrado” de “nenhum resultado para os filtros atuais” e oferecer a próxima ação correta.
- Não misturar controles nativos e `vx-picker` na mesma barra.
- Não esconder a opção “limpar” atrás de uma etiqueta truncada ou de um ícone sem nome acessível.
- Não forçar quatro ou mais controles em uma linha se os rótulos perderem legibilidade; quebrar em linhas intencionais, sempre alinhadas.
- Conferir que o resultado, a paginação e o subtítulo da tela refletem os filtros atuais sem atraso enganoso.
- Verificar que filtros dependentes só mostram opções válidas para o contexto e não deixam seleções impossíveis ou sem resultado sem explicação.

## 4. Tabelas, listas e densidade

- Cabeçalho, colunas e células devem manter alinhamento vertical e largura previsível.
- Identidade primária, descrição, status, severidade, data e ações devem aparecer na mesma ordem em telas equivalentes.
- Textos longos devem truncar somente quando o valor completo continuar acessível por título, detalhe ou drawer.
- Ações repetidas não devem competir com o clique da linha; escolher um padrão claro por tipo de lista.
- Paginação deve mostrar quantidade, página atual e estados desabilitados de forma compreensível.
- Em painéis estreitos, trocar tabela densa por lista/cartão quando a tabela não couber; não esconder colunas importantes por overflow invisível.
- Estados vazios precisam ter ícone, título, explicação curta e ação coerente, sem ocupar espaço desproporcional ou deslocar a tabela de forma inesperada.

## 5. Formulários e ações

- Cada campo precisa de rótulo persistente, exemplo útil, unidade quando necessária e mensagem de erro próxima ao campo.
- Agrupar campos por decisão; a ordem visual e a ordem de teclado devem ser iguais.
- Radios, cards selecionáveis e checkboxes devem responder imediatamente no visual, sem round-trip desnecessário.
- Botão primário deve ser único e descrever o resultado; cancelar, voltar e ações destrutivas devem ter hierarquia distinta.
- Ação destrutiva precisa de confirmação e deve preservar evidências e histórico.
- Desabilitado deve explicar o motivo por texto ou ajuda acessível, não apenas por opacidade.
- Formulários longos devem manter a ação principal alcançável em 1280×720 e permitir rolagem sem cobrir o último campo.

## 6. Estados assíncronos e feedback

- Toda ação assíncrona tem estado pendente, sucesso, vazio e erro.
- O estado pendente deve aparecer no controle acionado, evitar duplo envio e não deslocar o layout.
- Mensagens de erro devem dizer o que aconteceu, o impacto e como recuperar.
- Atualizações automáticas não podem apagar seleção, filtro, foco ou resultado mais novo.
- Polling e refresh devem atualizar somente o que mudou; não reiniciar a tela inteira sem necessidade.
- Status técnicos devem ser traduzidos em capacidade e ação para o usuário; detalhes internos ficam fora da interface.

## 7. Responsividade e reflow

- Validar obrigatoriamente em **1280×720**, **1360×820**, **1366×768** e **1920×1080**.
- Em 1280×720, não pode existir scroll horizontal no documento, controle cortado, tooltip fora da janela ou botão primário oculto.
- Quando o conteúdo útil for menor que o viewport por causa da sidebar, usar container queries; não confiar somente na largura da janela.
- Validar também a degradação abaixo do mínimo para garantir que a interface quebra de modo intencional, sem sobreposição.
- Testar zoom de texto/reflow até 200% quando aplicável; nenhuma função deve depender de uma largura fixa.
- Sidebar, topbar, chat/assistente, drawers e modais não podem cobrir campos, tabelas, foco ou botões.

## 8. Acessibilidade e teclado

- Garantir título de página, um `h1` útil e hierarquia de headings sem saltos desnecessários.
- Todo controle tem nome acessível, papel, estado e valor perceptíveis para tecnologia assistiva.
- Toda sequência de Tab é lógica, sem armadilha; Enter e Espaço ativam botões e seleções conforme esperado.
- Foco é sempre visível, tem contraste suficiente e não fica escondido atrás de sticky, drawer, modal ou assistente.
- Ícones funcionais têm nome acessível; ícones decorativos ficam ocultos para leitores de tela.
- Cor nunca é a única forma de comunicar severidade, status, erro ou seleção.
- Contraste de texto, borda, foco e controles deve atender WCAG 2.2 AA.
- Alvos interativos devem ter área suficiente e espaço para não causar acionamento acidental.
- Modais devem anunciar título, prender foco enquanto abertos, fechar com Escape quando apropriado e devolver foco ao acionador.
- Mensagens dinâmicas importantes usam região de status/anúncio sem interromper o usuário desnecessariamente.

## 9. Consistência visual e conteúdo

- Mesma ação usa o mesmo rótulo, ícone, destino e padrão de confirmação em todo o produto.
- Reutilizar cores, bordas, raio, tipografia, estados hover/focus e espaçamento dos tokens existentes.
- Não misturar estilos de tabela CRUD, superfície de vulnerabilidades e cards de formulário.
- Texto deve ser curto, direto e coerente com a tarefa; não expor nomes internos, caminhos, portas, URLs de API ou binários.
- Não usar ícone sem necessidade nem ícone que contradiga o rótulo.
- Light/dark mode, contraste e estados desabilitados devem preservar a mesma semântica.
- Animações devem respeitar `prefers-reduced-motion` e nunca atrasar uma ação simples.

## 10. Evidência e regressão

- Para cada achado, registrar tela, resolução, seletor/componente, evidência, impacto, causa e correção.
- Corrigir primeiro o componente compartilhado e depois confirmar todas as telas consumidoras.
- Após CSS/Blade: recompilar assets e conferir console, foco, filtros, loading, erro, tema e rolagem.
- Criar teste focado quando a regressão for de lógica, autorização, filtros, estado assíncrono ou navegação.
- Repetir a auditoria depois da correção; “parece alinhado” sem medida ou fluxo reproduzido não é aprovação.

## 11. Padrão sistêmico de lógica das listas

- Listas equivalentes devem expor o mesmo contrato: busca textual, filtros por atributo, ordenação independente, paginação e limpeza global.
- Cada filtro aplicado precisa aparecer no subtítulo ou em um controle visível; o usuário nunca deve depender de lembrar o que foi escolhido dentro de um menu fechado.
- `clearFilters` limpa somente busca e filtros, preserva a ordenação escolhida e sempre reseta a página para a primeira.
- Listas com seleção em massa também limpam a seleção ao mudar busca, filtro ou ordenação, evitando ações sobre itens que não estão mais visíveis.
- Estado sem registros e estado sem correspondência são diferentes: o primeiro orienta cadastro/criação; o segundo oferece ajuste ou limpeza dos filtros.
- A mesma ação deve usar o mesmo verbo, ícone, `aria-label`, evento Livewire e feedback em todas as telas consumidoras.
- Opções de filtro devem corresponder ao campo realmente consultado; rótulos como “Resultado” precisam deixar claro que se referem à última varredura quando esse for o caso.
- Mudanças assíncronas devem manter o layout, atualizar o contador e refletir o novo estado antes de permitir outra ação dependente dele.

## Referências externas

- [WCAG 2.2 — W3C](https://www.w3.org/TR/WCAG22/): reflow, foco, contraste, teclado, rótulos e tamanho de alvo.
- [Chips — Material Design](https://m1.material.io/components/chips.html): uso, comportamento e proporção de chips.
- [Applied Filters Overview — Baymard](https://baymard.com/blog/how-to-design-applied-filters): confirmação, contexto e remoção rápida de filtros.
- [Filter UI Best Practices — Baymard](https://baymard.com/learn/ecommerce-filter-ui): relevância, priorização e impacto das escolhas.
