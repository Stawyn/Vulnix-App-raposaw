<?php

namespace App\Services\Backend;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;

/**
 * Inicia o motor de análise (backend Python) quando estiver offline.
 */
class BackendMotorStarter
{
    private const ALIAS = 'vulnix-api';

    public function __construct(
        private BackendHealthClient $health,
        private BackendPortReclaimer $portReclaimer,
    ) {
    }

    /**
     * @return array{state: string, message: string}
     */
    public function status(): array
    {
        if ($this->isRunning()) {
            return ['state' => 'running', 'message' => 'Motor ativo.'];
        }

        [$host, $port] = $this->apiHostPort();
        if ($this->portOpen($host, $port)) {
            return [
                'state' => 'port_busy',
                'message' => 'Motor travado na porta — use Religar motor para corrigir.',
            ];
        }

        if ($this->executablePath() !== null || $this->devPythonPath() !== null) {
            return ['state' => 'offline', 'message' => 'Motor parado. Use Religar motor para iniciar.'];
        }

        return [
            'state' => 'missing',
            'message' => 'Motor não encontrado no pacote. Use o instalador ou o menu de desenvolvimento do Vulnix.',
        ];
    }

    /**
     * @return array{ok: bool, message: string, reclaiming?: bool}
     */
    public function startIfOffline(): array
    {
        $lockPath = storage_path('framework/cache/vulnix-motor-start.lock');
        $lockDirectory = dirname($lockPath);

        if (! is_dir($lockDirectory) && ! @mkdir($lockDirectory, 0775, true) && ! is_dir($lockDirectory)) {
            return ['ok' => false, 'message' => 'Falha ao iniciar o motor. Tente novamente.'];
        }

        $lockHandle = @fopen($lockPath, 'c');
        if ($lockHandle === false) {
            return ['ok' => false, 'message' => 'Falha ao iniciar o motor. Tente novamente.'];
        }

        try {
            if (! flock($lockHandle, LOCK_EX)) {
                return ['ok' => false, 'message' => 'Falha ao iniciar o motor. Tente novamente.'];
            }

            return $this->startIfOfflineLocked();
        } finally {
            @flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
        }
    }

    /**
     * The file lock prevents duplicate clicks from racing over the same listener.
     * The second request re-checks the health endpoint after the first finishes.
     *
     * @return array{ok: bool, message: string, reclaiming?: bool}
     */
    private function startIfOfflineLocked(): array
    {
        if ($this->isRunning()) {
            return ['ok' => true, 'message' => 'Motor já está ativo.'];
        }

        [$host, $port] = $this->apiHostPort();
        $portWasOpen = $this->portOpen($host, $port);
        if ($portWasOpen) {
            $reclaim = $this->portReclaimer->reclaim($host, $port);
            if (! $reclaim['ok']) {
                if ($this->isRunning()) {
                    return ['ok' => true, 'message' => 'Motor ativo.'];
                }

                return ['ok' => false, 'message' => $reclaim['message']];
            }

            if ($this->portOpen($host, $port)) {
                if ($this->isRunning()) {
                    return ['ok' => true, 'message' => 'Motor já está ativo.'];
                }

                return ['ok' => false, 'message' => 'Não deu para liberar a porta. Tente de novo.'];
            }
        }

        $databasePath = $this->activeSqliteDatabasePath();
        $dataDir = dirname($databasePath);
        if (! is_dir($dataDir)) {
            mkdir($dataDir, 0777, true);
        }

        $exe = $this->executablePath();
        if ($exe !== null) {
            return $this->startExecutable($exe, $dataDir, $databasePath);
        }

        $python = $this->devPythonPath();
        $backendDir = $this->backendDirectory();
        if ($python !== null && $backendDir !== null) {
            $result = $this->startDevUvicorn($python, $backendDir, $dataDir, $databasePath);
            usleep(2_000_000);

            return $result;
        }

        return [
            'ok' => false,
            'message' => 'Motor não encontrado no pacote. Use o instalador ou o menu de desenvolvimento do Vulnix.',
        ];
    }

    public function isRunning(?string $expectedDatabasePath = null): bool
    {
        try {
            $response = Http::connectTimeout(3)
                ->timeout(12)
                ->get($this->apiUrl() . '/health');

            if (! $response->successful()) {
                return false;
            }

            if ($expectedDatabasePath === null) {
                return true;
            }

            $actualDatabasePath = $response->json('database_path');
            if (! is_string($actualDatabasePath) || $actualDatabasePath === '') {
                return false;
            }

            return strcasecmp(
                $this->normalizePath($actualDatabasePath),
                $this->normalizePath($expectedDatabasePath)
            ) === 0;
        } catch (\Throwable) {
            return false;
        }
    }

    public function executablePath(): ?string
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return null;
        }

        foreach ($this->executableCandidates() as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @return array{ok: bool, message: string}
     */
    private function startExecutable(string $exe, string $dataDir, string $databasePath): array
    {
        $env = [
            'VULNIX_DATA_DIR' => $dataDir,
            'DB_PATH' => $databasePath,
            'BURP_EXECUTABLE_PATH' => (string) env('BURP_EXECUTABLE_PATH', ''),
        ];

        if ($this->canUseNativeChildProcess()) {
            try {
                \Native\Desktop\Facades\ChildProcess::start(
                    [$exe],
                    self::ALIAS,
                    dirname($exe),
                    $env,
                    true
                );

                return ['ok' => true, 'message' => 'Religando motor…'];
            } catch (\Throwable $exception) {
                report($exception);

                return ['ok' => false, 'message' => 'Não foi possível iniciar o motor. Tente novamente.'];
            }
        }

        try {
            $process = new Process([$exe], dirname($exe), $env);
            $process->disableOutput();
            $process->start();

            return ['ok' => true, 'message' => 'Religando motor…'];
        } catch (\Throwable $exception) {
            report($exception);

            return ['ok' => false, 'message' => 'Não foi possível iniciar o motor. Tente novamente.'];
        }
    }

    /**
     * @param array<string, string> $env
     * @return array{ok: bool, message: string}
     */
    private function startDevUvicorn(string $python, string $backendDir, string $dataDir, string $databasePath): array
    {
        $playwrightBrowsers = dirname(base_path())
            . DIRECTORY_SEPARATOR . '.build'
            . DIRECTORY_SEPARATOR . 'playwright-browsers';

        $env = array_filter([
            'VULNIX_DATA_DIR' => $dataDir,
            'DB_PATH' => $databasePath,
            'PLAYWRIGHT_BROWSERS_PATH' => is_dir($playwrightBrowsers) ? $playwrightBrowsers : null,
            'BURP_EXECUTABLE_PATH' => env('BURP_EXECUTABLE_PATH') ?: null,
        ]);

        $port = (string) $this->apiHostPort()[1];
        $args = [
            $python,
            '-m',
            'uvicorn',
            'app.main:app',
            '--host',
            '127.0.0.1',
            '--port',
            $port,
        ];

        try {
            if (PHP_OS_FAMILY === 'Windows') {
                return $this->startDevUvicornWindows($python, $backendDir, $env, $port);
            }

            $process = new Process($args, $backendDir, $env);
            $process->disableOutput();
            $process->start();

            return ['ok' => true, 'message' => 'Religando motor…'];
        } catch (\Throwable $exception) {
            report($exception);

            return ['ok' => false, 'message' => 'Não foi possível iniciar o motor. Tente novamente.'];
        }
    }

    /**
     * @param array<string, string> $env
     * @return array{ok: bool, message: string}
     */
    private function startDevUvicornWindows(string $python, string $backendDir, array $env, string $port): array
    {
        $logDir = storage_path('logs');
        if (! is_dir($logDir)) {
            mkdir($logDir, 0775, true);
        }

        $scriptPath = $logDir . DIRECTORY_SEPARATOR . 'vulnix-start-motor.cmd';
        $stdoutLog = $logDir . DIRECTORY_SEPARATOR . 'vulnix-motor-stdout.log';
        $stderrLog = $logDir . DIRECTORY_SEPARATOR . 'vulnix-motor-stderr.log';

        $lines = ['@echo off', 'setlocal'];
        foreach ($env as $key => $value) {
            $lines[] = 'set "' . $key . '=' . $this->cmdEscapeEnv($value) . '"';
        }
        $lines[] = 'cd /d "' . $this->cmdEscapePath($backendDir) . '"';
        $lines[] = sprintf(
            'start "" /MIN "%s" -m uvicorn app.main:app --host 127.0.0.1 --port %s 1>>"%s" 2>>"%s"',
            $this->cmdEscapePath($python),
            $port,
            $this->cmdEscapePath($stdoutLog),
            $this->cmdEscapePath($stderrLog),
        );
        $lines[] = 'endlocal';

        if (file_put_contents($scriptPath, implode("\r\n", $lines) . "\r\n") === false) {
            return ['ok' => false, 'message' => 'Não foi possível iniciar o motor. Tente novamente.'];
        }

        $launcherCommand = 'cmd /c "' . $this->cmdEscapePath($scriptPath) . '"';
        $handle = @popen($launcherCommand, 'r');
        if ($handle === false) {
            return ['ok' => false, 'message' => 'Não foi possível iniciar o motor. Tente novamente.'];
        }

        pclose($handle);

        return ['ok' => true, 'message' => 'Religando motor…'];
    }

    private function cmdEscapePath(string $path): string
    {
        return str_replace(['%', '"'], ['%%', '""'], $path);
    }

    private function cmdEscapeEnv(string $value): string
    {
        return str_replace(['%', '"', "\r", "\n"], ['%%', '""', '', ''], $value);
    }

    private function canUseNativeChildProcess(): bool
    {
        return class_exists(\Native\Desktop\Facades\ChildProcess::class)
            && (env('NATIVEPHP_PHP_BINARY_PATH') || env('NATIVEPHP_RUNNING'));
    }

    /**
     * @return list<string>
     */
    private function executableCandidates(): array
    {
        $candidates = [];
        $phpBinary = env('NATIVEPHP_PHP_BINARY_PATH') ?: PHP_BINARY;

        if ($phpBinary) {
            $candidates[] = dirname($phpBinary, 2)
                . DIRECTORY_SEPARATOR . 'extras'
                . DIRECTORY_SEPARATOR . 'backend'
                . DIRECTORY_SEPARATOR . 'vulnix-api.exe';
            $candidates[] = dirname($phpBinary, 3)
                . DIRECTORY_SEPARATOR . 'extras'
                . DIRECTORY_SEPARATOR . 'backend'
                . DIRECTORY_SEPARATOR . 'vulnix-api.exe';
        }

        $resourcesPath = env('NATIVEPHP_RESOURCES_PATH');
        if ($resourcesPath) {
            $candidates[] = $resourcesPath
                . DIRECTORY_SEPARATOR . 'extras'
                . DIRECTORY_SEPARATOR . 'backend'
                . DIRECTORY_SEPARATOR . 'vulnix-api.exe';
        }

        $candidates[] = dirname(base_path())
            . DIRECTORY_SEPARATOR . 'dist'
            . DIRECTORY_SEPARATOR . 'backend'
            . DIRECTORY_SEPARATOR . 'vulnix-api'
            . DIRECTORY_SEPARATOR . 'vulnix-api.exe';

        $candidates[] = base_path('extras'
            . DIRECTORY_SEPARATOR . 'backend'
            . DIRECTORY_SEPARATOR . 'vulnix-api.exe');

        return $candidates;
    }

    private function devPythonPath(): ?string
    {
        $python = dirname(base_path())
            . DIRECTORY_SEPARATOR . '.build'
            . DIRECTORY_SEPARATOR . 'tools'
            . DIRECTORY_SEPARATOR . 'python'
            . DIRECTORY_SEPARATOR . (PHP_OS_FAMILY === 'Windows' ? 'python.exe' : 'bin' . DIRECTORY_SEPARATOR . 'python3');

        return is_file($python) ? $python : null;
    }

    private function backendDirectory(): ?string
    {
        $backendDir = dirname(base_path()) . DIRECTORY_SEPARATOR . 'backend';

        return is_dir($backendDir) ? $backendDir : null;
    }

    private function activeSqliteDatabasePath(): string
    {
        $portableDataDir = env('VULNIX_DATA_DIR');
        if (is_string($portableDataDir) && $portableDataDir !== '') {
            $portableDatabase = rtrim($portableDataDir, "\\/") . DIRECTORY_SEPARATOR . 'vulnix.db';

            return realpath($portableDatabase) ?: $portableDatabase;
        }

        $database = config('database.connections.sqlite.database');
        if (! is_string($database) || $database === '' || $database === ':memory:') {
            $database = database_path('nativephp.sqlite');
        }

        if (! preg_match('/^([A-Za-z]:[\\\\\\/]|\\\\\\\\|\\/)/', $database)) {
            $database = base_path($database);
        }

        return str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $database);
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function apiHostPort(): array
    {
        $url = parse_url($this->apiUrl());
        $host = is_string($url['host'] ?? null) ? $url['host'] : '127.0.0.1';
        $port = is_numeric($url['port'] ?? null) ? (int) $url['port'] : 8001;

        return [$host, $port];
    }

    private function apiUrl(): string
    {
        return rtrim(config('vulnix.api_url', 'http://127.0.0.1:8001'), '/');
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

    private function normalizePath(string $path): string
    {
        $real = realpath($path) ?: $path;

        return strtolower(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $real));
    }

}
