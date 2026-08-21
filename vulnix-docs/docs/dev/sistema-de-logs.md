---
id: sistema-de-logs
title: Sistema de Logs
sidebar_label: "Sistema de Logs"
sidebar_position: 9
slug: /dev/sistema-de-logs
---

# Sistema de Logs

<span class="badge-dev">Para Desenvolvedores</span>

O Vulnix usa logs operacionais separados por dominio funcional. A ideia e registrar as acoes importantes do sistema sem misturar tudo no `laravel.log` e sem espalhar chamadas diretas de `Log::info()` pelas services.

---

## Visao Geral

Os logs da aplicacao Laravel ficam em:

```text
frontend/storage/logs/
```

Os canais principais sao configurados em:

```text
frontend/config/logging.php
```

Cada canal grava um arquivo diario proprio:

| Canal | Arquivo | Uso |
|-------|---------|-----|
| `discovery` | `storage/logs/discovery-YYYY-MM-DD.log` | Descoberta de ativos, subdominios, portas, probes e IP intel |
| `scans` | `storage/logs/scans-YYYY-MM-DD.log` | Criacao, inicio, cancelamento, sincronizacao e lote de varreduras |
| `targets` | `storage/logs/targets-YYYY-MM-DD.log` | Criacao, edicao e exclusao de alvos |
| `vulnerabilities` | `storage/logs/vulnerabilities-YYYY-MM-DD.log` | Triagem, mudanca de status e reteste de vulnerabilidades |
| `nativephp` | `storage/logs/nativephp.log` | Inicializacao e ciclo de vida do app desktop |

---

## OperationLogger

A camada central de log fica em:

```text
frontend/app/Support/OperationLogger.php
```

Ela padroniza o ciclo de vida de uma operacao:

```text
1. registra o inicio
2. executa o callback
3. registra sucesso, retorno negativo, falha ou erro inesperado
4. devolve o mesmo resultado esperado pela service
```

Exemplo:

```php
return OperationLogger::run(
    channel: 'scans',
    operation: 'Iniciar varredura',
    context: [
        'scan_id' => $scanId,
    ],
    callback: function () use ($scanId) {
        // acao real da service
    }
);
```

O `callback` e a operacao real que sera executada. O logger apenas envolve essa execucao para registrar antes e depois.

---

## Tipos de Resultado

Por padrao, qualquer retorno normal e registrado como sucesso:

```php
return [
    'ok' => true,
    'message' => 'Operacao concluida.',
];
```

Para casos esperados, mas negativos, use `negative()`:

```php
return OperationLogger::negative([
    'ok' => false,
    'message' => 'Alvo nao encontrado.',
]);
```

Isso gera log em nivel `warning`.

Para falhas tecnicas ou operacionais, use `failure()`:

```php
return OperationLogger::failure([
    'ok' => false,
    'message' => 'Backend indisponivel.',
]);
```

Isso gera log em nivel `error`.

As chaves internas usadas pelo logger sao removidas antes do resultado voltar para a tela ou para a service chamadora.

---

## Onde Logar

O padrao atual e logar nas services de negocio, nao nos clients HTTP nem nas views.

### Services com log operacional

```text
app/Services/Discovery/DiscoveryService.php
app/Services/Scans/ScanService.php
app/Services/Scans/ScanProfileService.php
app/Services/Targets/TargetService.php
app/Services/Targets/TargetFormService.php
app/Services/Vulnerabilities/VulnerabilityTriageService.php
```

### Services que normalmente nao devem logar

```text
app/Services/Scans/ScanDisplayService.php
app/Services/Ui/DashboardService.php
repositories de consulta simples
```

Regra pratica:

```text
Logue operacoes.
Nao logue calculos, formatacao de tela ou renderizacao.
```

---

## Scans

O canal `scans` cobre operacoes como:

- criar varredura em fila
- iniciar varredura
- cancelar varredura
- sincronizar mudancas vindas do backend
- iniciar lote de varreduras
- consultar disponibilidade e escolher perfil de scan

O polling de status do backend nao e logado por padrao para evitar excesso de linhas durante uma varredura em andamento.

---

## Targets

O canal `targets` cobre:

- criar alvos em lote
- atualizar alvo
- excluir alvo individual
- excluir alvos em lote

Quando um alvo vindo do Discovery e removido, a service tambem reseta o status do asset promovido e remove scans filhos dentro da mesma operacao transacional.

---

## Vulnerabilidades

O canal `vulnerabilities` cobre:

- atualizar status de vulnerabilidade
- marcar falso positivo por meio do status
- registrar status invalido
- criar varredura de reteste
- registrar quando a vulnerabilidade nao pertence ao scan atual

Essas operacoes ficam concentradas em `VulnerabilityTriageService`, porque representam decisoes do usuario sobre um achado.

---

## Boas Praticas

- Use `OperationLogger::run()` para novas operacoes de service.
- Escolha sempre um canal especifico: `scans`, `targets`, `vulnerabilities` ou `discovery`.
- Coloque no `context` apenas dados uteis para diagnostico.
- Evite payloads grandes, HTML, headers completos, screenshots em base64 e respostas integrais do backend.
- Prefira IDs, contagens, nomes de campos e mensagens curtas.
- Evite logs dentro de metodos chamados por polling intenso ou renderizacao frequente.

---

## Proximas Melhorias

O formato atual prioriza rastreabilidade rapida durante o desenvolvimento. Uma evolucao planejada e melhorar a legibilidade dos arquivos gerados, reduzindo objetos grandes no campo `result` e gerando resumos padronizados por tipo de retorno.
