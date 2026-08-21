# Diagrama de Classes de Dados - Vulnix

Este diagrama representa as principais classes de dados utilizadas pelo Vulnix para cadastro de alvos, execucao de varreduras, armazenamento de vulnerabilidades, registro de relatorios, auditoria e descoberta de ativos.

```mermaid
classDiagram
    direction LR

    class User {
        +int id
        +string name
        +string email
        +datetime email_verified_at
        +string password
        +string remember_token
        +datetime created_at
        +datetime updated_at
    }

    class Target {
        +int id
        +string url
        +text descricao
        +string tipo
        +boolean ativo
        +json cdn_info
        +datetime created_at
        +datetime updated_at
        +datetime deleted_at
    }

    class Scan {
        +int id
        +int target_id
        +string tipo_scan
        +string status
        +json configuracoes
        +datetime agendamento
        +string recorrencia
        +datetime proxima_execucao
        +datetime iniciado_em
        +datetime finalizado_em
        +int total_vulnerabilidades
        +longtext resultado_bruto
        +datetime created_at
        +datetime updated_at
        +datetime deleted_at
    }

    class Vulnerabilidade {
        +int id
        +int scan_id
        +int target_id
        +string nome
        +text descricao
        +string severidade
        +string cve_id
        +text evidencia
        +string url_afetada
        +text sugestao_ia
        +boolean falso_positivo
        +string status
        +int confianca
        +datetime last_seen
        +datetime created_at
        +datetime updated_at
    }

    class Relatorio {
        +int id
        +int scan_id
        +string titulo
        +string formato
        +string caminho_arquivo
        +datetime created_at
        +datetime updated_at
    }

    class DiscoveredAsset {
        +int id
        +string domain
        +string subdomain
        +string ip
        +string port
        +string service
        +string status
        +json metadata
        +json host_info
        +datetime last_seen
        +datetime created_at
        +datetime updated_at
    }

    class LogApp {
        +int id
        +string tipo
        +string entidade
        +int entidade_id
        +string acao
        +text descricao
        +string criticidade
        +datetime created_at
    }

    Target "1" --> "0..*" Scan : possui
    Target "1" --> "0..*" Vulnerabilidade : possui
    Scan "1" --> "0..*" Vulnerabilidade : gera
    Scan "1" --> "0..*" Relatorio : gera
    LogApp ..> Target : audita por entidade
    LogApp ..> Scan : audita por entidade
    LogApp ..> Vulnerabilidade : audita por entidade
    DiscoveredAsset ..> Target : pode ser promovido para alvo
```

## Descricao para o TCC

O modelo de dados do Vulnix foi estruturado ao redor da entidade `Target`, que representa os alvos analisados pela ferramenta, como aplicacoes web, APIs ou ativos de rede. Cada alvo pode possuir varias varreduras (`Scan`), nas quais sao registrados o perfil utilizado, status de execucao, configuracoes, agendamento, horarios de inicio e termino, alem dos resultados brutos retornados pelos mecanismos de analise.

As vulnerabilidades identificadas sao armazenadas na entidade `Vulnerabilidade`, vinculada tanto ao alvo quanto a varredura que originou o achado. Essa estrutura permite rastrear a origem de cada problema, registrar severidade, evidencia tecnica, URL afetada, CVE, recomendacao de correcao, status de tratamento, confianca e data da ultima observacao.

A entidade `Relatorio` registra documentos gerados a partir das varreduras, como relatorios tecnicos, executivos ou de superficie afetada. A entidade `DiscoveredAsset` representa ativos encontrados durante o processo de descoberta, como dominios, subdominios, IPs, portas e servicos, podendo posteriormente ser promovidos para alvos monitorados. Por fim, `LogApp` armazena eventos de auditoria do sistema, registrando acoes realizadas sobre entidades relevantes.

Esse conjunto de classes permite ao Vulnix manter rastreabilidade entre alvo, varredura, achado, evidencia e relatorio, apoiando processos de gestao de vulnerabilidades e documentacao tecnica.
