<?php

namespace App\Services\Backend;

use Symfony\Component\Process\Process;

/**
 * Libera a porta do motor encerrando listeners presos.
 */
class BackendPortReclaimer
{
    /**
     * @return array{ok: bool, message: string, killed: list<int>}
     */
    public function reclaim(string $host, int $port, int $waitMs = 5000): array
    {
        $pids = $this->listeningProcessIds($port);
        if ($pids === []) {
            if ($this->portOpen($host, $port)) {
                return [
                    'ok' => false,
                    'message' => 'Não deu para liberar a porta. Tente de novo.',
                    'killed' => [],
                ];
            }

            return ['ok' => true, 'message' => '', 'killed' => []];
        }

        $killed = [];
        foreach ($pids as $pid) {
            if ($this->terminateProcessId($pid)) {
                $killed[] = $pid;
            }
        }

        $deadline = microtime(true) + ($waitMs / 1000);
        while (microtime(true) < $deadline) {
            if (! $this->portOpen($host, $port)) {
                return [
                    'ok' => true,
                    'message' => 'Porta liberada.',
                    'killed' => $killed,
                ];
            }
            usleep(250_000);
        }

        if ($this->portOpen($host, $port)) {
            return [
                'ok' => false,
                'message' => 'Não deu para liberar a porta. Tente de novo.',
                'killed' => $killed,
            ];
        }

        return ['ok' => true, 'message' => 'Porta liberada.', 'killed' => $killed];
    }

    /**
     * @return list<int>
     */
    public function parseNetstatListeningPids(string $output, int $port): array
    {
        $portNeedle = ':' . $port;
        $pids = [];

        foreach (preg_split('/\R/', $output) as $line) {
            if (! is_string($line) || $line === '') {
                continue;
            }

            if (stripos($line, 'LISTENING') === false && stripos($line, 'LISTEN') === false) {
                continue;
            }

            if (! str_contains($line, $portNeedle)) {
                continue;
            }

            $parts = preg_split('/\s+/', trim($line));
            if (! is_array($parts) || $parts === []) {
                continue;
            }

            $pid = (int) end($parts);
            if ($pid > 0) {
                $pids[] = $pid;
            }
        }

        return array_values(array_unique($pids));
    }

    /**
     * @return list<int>
     */
    private function listeningProcessIds(int $port): array
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $process = new Process([
                'cmd.exe',
                '/C',
                'netstat -ano | findstr /I ":' . $port . '"',
            ]);
            $process->run();

            if (! $process->isSuccessful() && trim($process->getOutput()) === '') {
                return [];
            }

            return $this->parseNetstatListeningPids($process->getOutput(), $port);
        }

        $process = new Process(['sh', '-c', 'netstat -anv -p tcp 2>/dev/null || ss -ltnp 2>/dev/null']);
        $process->run();
        $output = $process->getOutput() . $process->getErrorOutput();

        $pids = $this->parseNetstatListeningPids($output, $port);
        if ($pids !== []) {
            return $pids;
        }

        $lsof = new Process(['sh', '-c', sprintf('lsof -ti tcp:%d -sTCP:LISTEN 2>/dev/null', $port)]);
        $lsof->run();
        $lines = preg_split('/\R/', trim($lsof->getOutput()));
        if (! is_array($lines)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $lines))));
    }

    private function terminateProcessId(int $pid): bool
    {
        if ($pid <= 0) {
            return false;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $process = new Process(['taskkill', '/F', '/T', '/PID', (string) $pid]);
            $process->run();

            return $process->isSuccessful();
        }

        $process = new Process(['kill', '-9', (string) $pid]);
        $process->run();

        return $process->isSuccessful();
    }

    private function portOpen(string $host, int $port, float $timeout = 0.5): bool
    {
        $errno = 0;
        $errstr = '';
        $socket = @fsockopen($host, $port, $errno, $errstr, $timeout);
        if (is_resource($socket)) {
            fclose($socket);

            return true;
        }

        return false;
    }
}
