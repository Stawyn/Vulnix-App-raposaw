<?php

namespace Database\Seeders;

use App\Models\Scan;
use App\Models\Target;
use App\Models\Vulnerabilidade;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Dados de demonstração com alvos públicos e varreduras de exemplo.
 *
 * Executar: php artisan db:seed --class=VulnixSeeder
 */
class VulnixSeeder extends Seeder
{
    /** @var list<string> */
    private const DEMO_URLS = [
        'https://example.com',
        'http://testasp.vulnweb.com',
        'http://testphp.vulnweb.com',
        'http://scanme.nmap.org',
    ];

    public function run(): void
    {
        $this->purgePreviousDemoData();

        $targets = $this->seedTargets();
        $scans = $this->seedScans($targets);
        $this->seedVulnerabilities($targets, $scans);

        $this->command?->info('Vulnix: dados de demonstração criados.');
        $this->command?->info('  → '.count($targets).' alvos');
        $this->command?->info('  → '.count($scans).' varreduras');
    }

    private function purgePreviousDemoData(): void
    {
        $targets = Target::withTrashed()
            ->whereIn('url', self::DEMO_URLS)
            ->get();

        foreach ($targets as $target) {
            Vulnerabilidade::query()->where('target_id', $target->id)->delete();
            Scan::withTrashed()->where('target_id', $target->id)->forceDelete();
            $target->forceDelete();
        }
    }

    /**
     * @return array<string, Target>
     */
    private function seedTargets(): array
    {
        $definitions = [
            'https://example.com' => [
                'descricao' => 'Domínio de referência IANA (sempre online)',
                'tipo' => 'web',
            ],
            'http://testasp.vulnweb.com' => [
                'descricao' => 'Site de testes OWASP — ASP clássico',
                'tipo' => 'web',
            ],
            'http://testphp.vulnweb.com' => [
                'descricao' => 'Site de testes OWASP — PHP',
                'tipo' => 'web',
            ],
            'http://scanme.nmap.org' => [
                'descricao' => 'Alvo público autorizado para varredura de portas',
                'tipo' => 'network',
            ],
        ];

        $created = [];
        foreach ($definitions as $url => $data) {
            $created[$url] = Target::create([
                'url' => $url,
                'descricao' => $data['descricao'],
                'tipo' => $data['tipo'],
                'ativo' => true,
            ]);
        }

        return $created;
    }

    /**
     * @param  array<string, Target>  $targets
     * @return array<string, Scan>
     */
    private function seedScans(array $targets): array
    {
        $now = Carbon::now();

        $definitions = [
            'example-nmap' => [
                'target' => $targets['https://example.com'],
                'tipo_scan' => 'nmap',
                'status' => 'concluido',
                'iniciado_em' => $now->copy()->subDays(5)->setTime(9, 12, 0),
                'finalizado_em' => $now->copy()->subDays(5)->setTime(9, 18, 40),
                'total_vulnerabilidades' => 2,
                'configuracoes' => [
                    'ports_range' => 'top1000',
                    'timing_template' => 'T4',
                    'req_count' => 0,
                    'progress' => 100,
                    'last_message' => 'Varredura finalizada.',
                ],
            ],
            'testasp-owasp' => [
                'target' => $targets['http://testasp.vulnweb.com'],
                'tipo_scan' => 'owasp',
                'status' => 'concluido',
                'iniciado_em' => $now->copy()->subDays(3)->setTime(14, 5, 0),
                'finalizado_em' => $now->copy()->subDays(3)->setTime(14, 41, 18),
                'total_vulnerabilidades' => 6,
                'configuracoes' => [
                    'req_count' => 1842,
                    'req_rate' => 12.4,
                    'progress' => 100,
                    'last_message' => 'Varredura finalizada.',
                ],
            ],
            'testphp-nuclei' => [
                'target' => $targets['http://testphp.vulnweb.com'],
                'tipo_scan' => 'nuclei',
                'status' => 'concluido',
                'iniciado_em' => $now->copy()->subDays(2)->setTime(11, 20, 0),
                'finalizado_em' => $now->copy()->subDays(2)->setTime(11, 47, 5),
                'total_vulnerabilidades' => 4,
                'configuracoes' => [
                    'req_count' => 2605,
                    'req_rate' => 30.0,
                    'progress' => 100,
                    'last_message' => 'Varredura finalizada.',
                ],
            ],
            'scanme-nmap' => [
                'target' => $targets['http://scanme.nmap.org'],
                'tipo_scan' => 'nmap',
                'status' => 'concluido',
                'iniciado_em' => $now->copy()->subDay()->setTime(16, 0, 0),
                'finalizado_em' => $now->copy()->subDay()->setTime(16, 9, 22),
                'total_vulnerabilidades' => 3,
                'configuracoes' => [
                    'ports_range' => 'top1000',
                    'timing_template' => 'T4',
                    'req_count' => 0,
                    'progress' => 100,
                    'last_message' => 'Varredura finalizada.',
                ],
            ],
            'testasp-owaspr' => [
                'target' => $targets['http://testasp.vulnweb.com'],
                'tipo_scan' => 'owaspr',
                'status' => 'aguardando',
                'iniciado_em' => null,
                'finalizado_em' => null,
                'total_vulnerabilidades' => 0,
                'configuracoes' => null,
            ],
            'testphp-owasp' => [
                'target' => $targets['http://testphp.vulnweb.com'],
                'tipo_scan' => 'owasp',
                'status' => 'aguardando',
                'iniciado_em' => null,
                'finalizado_em' => null,
                'total_vulnerabilidades' => 0,
                'agendamento' => $now->copy()->addDay()->setTime(10, 0, 0),
                'configuracoes' => null,
            ],
        ];

        $created = [];
        foreach ($definitions as $key => $data) {
            $created[$key] = Scan::create([
                'target_id' => $data['target']->id,
                'tipo_scan' => $data['tipo_scan'],
                'status' => $data['status'],
                'configuracoes' => $data['configuracoes'],
                'agendamento' => $data['agendamento'] ?? null,
                'iniciado_em' => $data['iniciado_em'],
                'finalizado_em' => $data['finalizado_em'],
                'total_vulnerabilidades' => $data['total_vulnerabilidades'],
            ]);
        }

        return $created;
    }

    /**
     * @param  array<string, Target>  $targets
     * @param  array<string, Scan>  $scans
     */
    private function seedVulnerabilities(array $targets, array $scans): void
    {
        $rows = [
            // example.com — Port Scan
            [
                'scan' => $scans['example-nmap'],
                'target' => $targets['https://example.com'],
                'nome' => 'HTTPS disponível na porta 443',
                'severidade' => 'info',
                'descricao' => 'Serviço TLS respondendo com certificado válido para example.com.',
                'url_afetada' => 'https://example.com:443',
            ],
            [
                'scan' => $scans['example-nmap'],
                'target' => $targets['https://example.com'],
                'nome' => 'Redirecionamento HTTP para HTTPS',
                'severidade' => 'info',
                'descricao' => 'Porta 80 redireciona para a versão segura do site.',
                'url_afetada' => 'http://example.com:80',
            ],

            // testasp — Auditoria web
            [
                'scan' => $scans['testasp-owasp'],
                'target' => $targets['http://testasp.vulnweb.com'],
                'nome' => 'SQL Injection',
                'severidade' => 'critical',
                'descricao' => 'Entrada do usuário concatenada em consulta SQL sem sanitização.',
                'url_afetada' => 'http://testasp.vulnweb.com/showforum.asp',
            ],
            [
                'scan' => $scans['testasp-owasp'],
                'target' => $targets['http://testasp.vulnweb.com'],
                'nome' => 'Cross-Site Scripting (refletido)',
                'severidade' => 'high',
                'descricao' => 'Parâmetro refletido na resposta sem codificação adequada.',
                'url_afetada' => 'http://testasp.vulnweb.com/search.asp',
            ],
            [
                'scan' => $scans['testasp-owasp'],
                'target' => $targets['http://testasp.vulnweb.com'],
                'nome' => 'Cabeçalhos de segurança ausentes',
                'severidade' => 'medium',
                'descricao' => 'Resposta sem Content-Security-Policy e X-Frame-Options.',
                'url_afetada' => 'http://testasp.vulnweb.com/',
            ],
            [
                'scan' => $scans['testasp-owasp'],
                'target' => $targets['http://testasp.vulnweb.com'],
                'nome' => 'Divulgação de versão do servidor',
                'severidade' => 'low',
                'descricao' => 'Banner do servidor expõe stack tecnológica.',
                'url_afetada' => 'http://testasp.vulnweb.com/',
            ],
            [
                'scan' => $scans['testasp-owasp'],
                'target' => $targets['http://testasp.vulnweb.com'],
                'nome' => 'Cookie sem flag HttpOnly',
                'severidade' => 'low',
                'descricao' => 'Cookie de sessão acessível via script no navegador.',
                'url_afetada' => 'http://testasp.vulnweb.com/',
            ],
            [
                'scan' => $scans['testasp-owasp'],
                'target' => $targets['http://testasp.vulnweb.com'],
                'nome' => 'Formulário sem proteção CSRF',
                'severidade' => 'medium',
                'descricao' => 'Ação sensível aceita requisição sem token anti-CSRF.',
                'url_afetada' => 'http://testasp.vulnweb.com/Login.asp',
            ],

            // testphp — Exploits (nuclei)
            [
                'scan' => $scans['testphp-nuclei'],
                'target' => $targets['http://testphp.vulnweb.com'],
                'nome' => 'PHP CGI argument injection',
                'severidade' => 'high',
                'descricao' => 'Configuração legada permite manipulação de argumentos do interpretador.',
                'url_afetada' => 'http://testphp.vulnweb.com/',
            ],
            [
                'scan' => $scans['testphp-nuclei'],
                'target' => $targets['http://testphp.vulnweb.com'],
                'nome' => 'Arquivo sensível acessível',
                'severidade' => 'medium',
                'descricao' => 'Caminho comum de backup ou configuração responde com conteúdo legível.',
                'url_afetada' => 'http://testphp.vulnweb.com/admin/',
            ],
            [
                'scan' => $scans['testphp-nuclei'],
                'target' => $targets['http://testphp.vulnweb.com'],
                'nome' => 'Painel administrativo exposto',
                'severidade' => 'medium',
                'descricao' => 'Interface administrativa acessível sem restrição de rede.',
                'url_afetada' => 'http://testphp.vulnweb.com/userinfo.php',
            ],
            [
                'scan' => $scans['testphp-nuclei'],
                'target' => $targets['http://testphp.vulnweb.com'],
                'nome' => 'Tecnologias expostas em cabeçalhos',
                'severidade' => 'info',
                'descricao' => 'Headers revelam versões de PHP e servidor web.',
                'url_afetada' => 'http://testphp.vulnweb.com/',
            ],

            // scanme.nmap.org — Port Scan
            [
                'scan' => $scans['scanme-nmap'],
                'target' => $targets['http://scanme.nmap.org'],
                'nome' => 'SSH aberto na porta 22',
                'severidade' => 'info',
                'descricao' => 'Serviço SSH acessível publicamente (esperado neste alvo de demonstração).',
                'url_afetada' => 'scanme.nmap.org:22',
            ],
            [
                'scan' => $scans['scanme-nmap'],
                'target' => $targets['http://scanme.nmap.org'],
                'nome' => 'HTTP aberto na porta 80',
                'severidade' => 'info',
                'descricao' => 'Servidor web respondendo na porta padrão.',
                'url_afetada' => 'http://scanme.nmap.org:80',
            ],
            [
                'scan' => $scans['scanme-nmap'],
                'target' => $targets['http://scanme.nmap.org'],
                'nome' => 'Serviço desconhecido na porta 9929',
                'severidade' => 'info',
                'descricao' => 'Porta adicional com banner não identificado automaticamente.',
                'url_afetada' => 'scanme.nmap.org:9929',
            ],
        ];

        foreach ($rows as $row) {
            Vulnerabilidade::create([
                'scan_id' => $row['scan']->id,
                'target_id' => $row['target']->id,
                'nome' => $row['nome'],
                'severidade' => $row['severidade'],
                'descricao' => $row['descricao'],
                'url_afetada' => $row['url_afetada'],
                'status' => 'aberto',
                'falso_positivo' => false,
            ]);
        }
    }
}
