<?php

namespace App\Services\Ui;

use App\Models\Scan;
use App\Models\Target;
use App\Models\Vulnerabilidade;

/**
 * Montador do painel inicial.
 *
 * Explicacao leiga: junta todos os numeros que a dashboard precisa, como total
 * de alvos, varreduras recentes, scans ativos, severidades e nivel de risco.
 * A tela so renderiza o resultado.
 */
class DashboardService
{
    public function data(): array
    {
        $totalTargets = Target::count();
        $totalScans = Scan::whereHas('target')->count();
        $totalVulns = Vulnerabilidade::whereHas('scan')->whereHas('target')->count();
        $scansAtivos = Scan::whereHas('target')->where('status', 'em_progresso')->count();
        $failedScans = Scan::whereHas('target')->where('status', 'falhou')->count();

        $severidades = array_merge([
            'critical' => 0,
            'high' => 0,
            'medium' => 0,
            'low' => 0,
            'info' => 0,
        ], Vulnerabilidade::whereHas('scan')
            ->whereHas('target')
            ->selectRaw('severidade, COUNT(*) as total')
            ->groupBy('severidade')
            ->pluck('total', 'severidade')
            ->toArray());

        $risk = $this->riskSummary($totalVulns, $severidades);

        return [
            'totalTargets' => $totalTargets,
            'totalScans' => $totalScans,
            'totalVulns' => $totalVulns,
            'scansAtivos' => $scansAtivos,
            'failedScans' => $failedScans,
            'severidades' => $severidades,
            ...$risk,
            'scansRecentes' => Scan::with(['target', 'vulnerabilidades'])
                ->whereHas('target')
                ->orderByRaw('COALESCE(finalizado_em, iniciado_em, created_at) DESC')
                ->limit(10)
                ->get(),
            'activeScans' => Scan::with('target')
                ->whereHas('target')
                ->where('status', 'em_progresso')
                ->orderByRaw('COALESCE(iniciado_em, created_at) DESC')
                ->limit(4)
                ->get(),
            'topTargets' => $this->topTargets(),
        ];
    }

    private function riskSummary(int $totalVulns, array $severidades): array
    {
        $weights = [
            'critical' => 10.0,
            'high' => 7.5,
            'medium' => 5.0,
            'low' => 2.0,
            'info' => 0.1,
        ];

        $weightedSum = 0.0;
        foreach ($weights as $severity => $weight) {
            $weightedSum += ($severidades[$severity] ?? 0) * $weight;
        }

        if ($totalVulns === 0) {
            $riskScore = 0.0;
        } else {
            $rawAvg = $weightedSum / $totalVulns;
            $criticalBoost = min(1.5, $severidades['critical'] * 0.3);
            $highBoost = min(0.8, $severidades['high'] * 0.1);
            $riskScore = min(10.0, round($rawAvg + $criticalBoost + $highBoost, 1));
        }

        if ($totalVulns === 0 || $riskScore == 0.0) {
            return [
                'riskScore' => $riskScore,
                'riskPercent' => $riskScore * 10,
                'riskTone' => 'is-empty',
                'riskLevel' => 'Sem achados',
                'riskDescription' => 'Nenhuma vulnerabilidade registrada no banco atual.',
            ];
        }

        if ($riskScore >= 9.0) {
            return [
                'riskScore' => $riskScore,
                'riskPercent' => $riskScore * 10,
                'riskTone' => 'is-critical',
                'riskLevel' => 'Critico',
                'riskDescription' => 'Achados criticos exigem remediacao imediata antes de novas varreduras.',
            ];
        }

        if ($riskScore >= 7.0) {
            return [
                'riskScore' => $riskScore,
                'riskPercent' => $riskScore * 10,
                'riskTone' => 'is-high',
                'riskLevel' => 'Alto',
                'riskDescription' => 'Vulnerabilidades de alta severidade com potencial de exploracao relevante.',
            ];
        }

        if ($riskScore >= 4.0) {
            return [
                'riskScore' => $riskScore,
                'riskPercent' => $riskScore * 10,
                'riskTone' => 'is-medium',
                'riskLevel' => 'Medio',
                'riskDescription' => 'Exposicoes que precisam de revisao tecnica e priorizacao.',
            ];
        }

        return [
            'riskScore' => $riskScore,
            'riskPercent' => $riskScore * 10,
            'riskTone' => 'is-low',
            'riskLevel' => 'Baixo',
            'riskDescription' => 'A base atual tem achados de baixo impacto ou informativos.',
        ];
    }

    private function topTargets()
    {
        return Vulnerabilidade::query()
            ->select('target_id')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN severidade = 'critical' THEN 1 ELSE 0 END) as critical")
            ->selectRaw("SUM(CASE WHEN severidade = 'high' THEN 1 ELSE 0 END) as high")
            ->selectRaw("SUM(CASE WHEN severidade = 'medium' THEN 1 ELSE 0 END) as medium")
            ->selectRaw("SUM(CASE WHEN severidade = 'low' THEN 1 ELSE 0 END) as low")
            ->selectRaw("SUM(CASE WHEN severidade = 'info' THEN 1 ELSE 0 END) as info")
            ->with('target')
            ->whereHas('scan')
            ->whereHas('target')
            ->whereNotNull('target_id')
            ->groupBy('target_id')
            ->orderByRaw("SUM(CASE WHEN severidade = 'critical' THEN 10.0 WHEN severidade = 'high' THEN 7.5 WHEN severidade = 'medium' THEN 5.0 WHEN severidade = 'low' THEN 2.0 ELSE 0.1 END) DESC")
            ->limit(5)
            ->get();
    }
}
