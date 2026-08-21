<?php

namespace App\Services\Sast;

use App\Models\SastScan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Throwable;

class SastScanRunner
{
    public function engineStatus(): array
    {
        return Cache::remember('vulnix:sast:engine-status', 30, function (): array {
            $engine = $this->enginePath();
            $isPackagedExecutable = str_ends_with(strtolower($engine), '.exe');
            $ready = is_file($engine)
                && ($isPackagedExecutable || $this->executableExists($this->pythonExecutable()));

            return [
                'ready' => $ready,
                'message' => $ready
                    ? 'Análise de código disponível.'
                    : 'A análise de código está temporariamente indisponível. Tente novamente ou repare a instalação do Vulnix.',
            ];
        });
    }

    public function run(SastScan $scan): array
    {
        $status = $this->engineStatus();

        if (!$status['ready']) {
            $scan->forceFill([
                'status' => 'falhou',
                'error_message' => $status['message'],
                'finished_at' => now(),
            ])->save();

            return ['ok' => false, 'message' => $status['message']];
        }

        if (!is_dir($scan->target_path)) {
            $message = 'O caminho do projeto SAST não existe ou não é uma pasta.';
            $scan->forceFill([
                'status' => 'falhou',
                'error_message' => $message,
                'finished_at' => now(),
            ])->save();

            return ['ok' => false, 'message' => $message];
        }

        $scan->forceFill([
            'status' => 'em_progresso',
            'started_at' => now(),
            'finished_at' => null,
            'error_message' => null,
        ])->save();

        try {
            $directory = "reports/sast/{$scan->id}";
            Storage::disk('local')->makeDirectory($directory);

            $jsonRelativePath = "{$directory}/vulnix-sast-{$scan->id}.json";
            $sarifRelativePath = "{$directory}/vulnix-sast-{$scan->id}.sarif";
            $jsonPath = Storage::disk('local')->path($jsonRelativePath);
            $sarifPath = Storage::disk('local')->path($sarifRelativePath);

            $process = new Process(
                $this->commandFor($scan, $jsonPath, $sarifPath),
                dirname($this->enginePath()),
                null,
                null,
                $this->timeout()
            );

            $process->run();

            $rawOutput = trim($process->getOutput() . "\n" . $process->getErrorOutput());
            $hasReport = is_file($jsonPath);

            if (!$hasReport) {
                $message = $process->isSuccessful()
                    ? 'O motor finalizou, mas não gerou o JSON esperado.'
                    : 'O motor SAST falhou antes de gerar relatório.';

                $scan->forceFill([
                    'status' => 'falhou',
                    'raw_output' => $this->truncate($rawOutput),
                    'error_message' => $this->truncate($message . "\n" . $rawOutput, 2000),
                    'finished_at' => now(),
                ])->save();

                return ['ok' => false, 'message' => $message];
            }

            $report = json_decode((string) file_get_contents($jsonPath), true);
            if (!is_array($report)) {
                $message = 'O motor gerou um JSON inválido.';
                $scan->forceFill([
                    'status' => 'falhou',
                    'report_path' => $jsonRelativePath,
                    'raw_output' => $this->truncate($rawOutput),
                    'error_message' => $message,
                    'finished_at' => now(),
                ])->save();

                return ['ok' => false, 'message' => $message];
            }

            $summary = $this->summaryFromReport($report);
            $severityCounts = $this->severityCountsFromSummary($summary);
            $exitWarning = $process->isSuccessful()
                ? null
                : 'O motor retornou código ' . $process->getExitCode() . '. O relatório foi preservado para revisão.';

            $scan->forceFill([
                'status' => 'concluido',
                'tools_used' => $report['tools_used'] ?? null,
                'summary' => $summary,
                'severity_counts' => $severityCounts,
                'report_path' => $jsonRelativePath,
                'sarif_path' => is_file($sarifPath) ? $sarifRelativePath : null,
                'raw_output' => $this->truncate($rawOutput),
                'error_message' => $exitWarning,
                'finished_at' => now(),
            ])->save();

            return [
                'ok' => true,
                'message' => $exitWarning ?: 'Análise SAST concluída e relatório arquivado.',
            ];
        } catch (Throwable $exception) {
            report($exception);

            $scan->forceFill([
                'status' => 'falhou',
                'error_message' => $this->truncate($exception->getMessage(), 2000),
                'finished_at' => now(),
            ])->save();

            return ['ok' => false, 'message' => 'Erro ao executar o motor SAST: ' . $exception->getMessage()];
        }
    }

    private function commandFor(SastScan $scan, string $jsonPath, string $sarifPath): array
    {
        $options = $scan->options ?: [];
        $engine = $this->enginePath();
        $command = str_ends_with(strtolower($engine), '.exe')
            ? [$engine]
            : [$this->pythonExecutable(), $engine];

        array_push(
            $command,
            $scan->target_path,
            '--output',
            $jsonPath,
            '--scan-profile',
            $scan->profile,
            '--sarif',
            $sarifPath,
            '--fail-on',
            $options['fail_on'] ?? 'none',
        );

        if (!($options['use_llm'] ?? false)) {
            $command[] = '--no-llm';
        }

        if ($options['skip_gitleaks'] ?? false) {
            $command[] = '--skip-gitleaks';
        }

        $maxBundles = (int) ($options['max_llm_bundles'] ?? 0);
        if ($maxBundles > 0) {
            $command[] = '--max-llm-bundles';
            $command[] = (string) $maxBundles;
        }

        return $command;
    }

    private function enginePath(): string
    {
        return (string) config('vulnix.sast.engine_path');
    }

    private function pythonExecutable(): string
    {
        $configured = (string) config('vulnix.sast.python_path');

        if ($configured !== '' && (is_file($configured) || !str_contains($configured, DIRECTORY_SEPARATOR))) {
            return $configured;
        }

        return 'python';
    }

    private function timeout(): int
    {
        return max(60, (int) config('vulnix.sast.timeout', 7200));
    }

    private function executableExists(string $executable): bool
    {
        if (is_file($executable)) {
            return true;
        }

        return $this->commandExists($executable);
    }

    private function commandExists(string $command): bool
    {
        $probe = PHP_OS_FAMILY === 'Windows'
            ? new Process(['where.exe', $command])
            : Process::fromShellCommandline('command -v ' . escapeshellarg($command));

        $probe->setTimeout(2);
        $probe->run();

        return $probe->isSuccessful();
    }

    private function summaryFromReport(array $report): array
    {
        $summary = $report['consolidated_report']['summary'] ?? [];
        $phases = $report['phases'] ?? [];

        return array_merge(is_array($summary) ? $summary : [], [
            'files_scanned' => $phases['files_scanned'] ?? null,
            'dependencies_mapped' => $phases['dependencies_mapped'] ?? null,
            'bundles_analyzed' => $phases['bundles_analyzed'] ?? null,
            'scan_profile' => $report['scan_profile'] ?? null,
            'scanner' => $report['scanner'] ?? null,
            'model' => $report['model'] ?? null,
        ]);
    }

    private function severityCountsFromSummary(array $summary): array
    {
        return [
            'critical' => (int) ($summary['critical'] ?? 0),
            'high' => (int) ($summary['high'] ?? 0),
            'medium' => (int) ($summary['medium'] ?? 0),
            'low' => (int) ($summary['low'] ?? 0),
        ];
    }

    private function truncate(string $value, int $limit = 60000): string
    {
        if (mb_strlen($value) <= $limit) {
            return $value;
        }

        return mb_substr($value, 0, $limit) . "\n...[truncado]";
    }
}
