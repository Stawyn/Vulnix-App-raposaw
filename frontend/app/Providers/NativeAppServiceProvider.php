<?php

// Documentação leiga: documentacao-leiga/desktop/01_PROVIDER.md

namespace App\Providers;

use App\Services\Backend\BackendMotorStarter;
use Native\Desktop\Facades\Window;
use Native\Desktop\Facades\ChildProcess;
use Native\Desktop\Facades\AutoUpdater;
use Native\Desktop\Contracts\ProvidesPhpIni;

class NativeAppServiceProvider implements ProvidesPhpIni
{
    /**
     * Executed once the native application has been booted.
     * Use this method to open windows, register global shortcuts, etc.
     */
    public function boot(): void
    {
        // Forçar a conexão do SQLite a usar o banco de dados unificado do Backend
        $databasePath = $this->resolveUnifiedSqliteDatabasePath();
        config(['database.connections.sqlite.database' => $databasePath]);
        config(['database.connections.nativephp.database' => $databasePath]);
        \Illuminate\Support\Facades\DB::purge('sqlite');
        \Illuminate\Support\Facades\DB::purge('nativephp');

        $motor = app(BackendMotorStarter::class);
        if (! $motor->isRunning($databasePath)) {
            $motor->startIfOffline();
        }

        $this->scheduleUpdateCheck();

        // Spawn scheduler worker on app startup
        try {
            ChildProcess::php(
                ['artisan', 'schedule:work'],
                alias: 'vulnix-scheduler',
                persistent: true,
            );
        } catch (\Throwable $exception) {
            report($exception);
        }

        Window::open()
            ->width(1360)
            ->height(820)
            ->minWidth(1280)
            ->minHeight(720)
            ->showDevTools(false)
            ->hideMenu()
            ->titleBarHidden();
    }

    private function resolveUnifiedSqliteDatabasePath(): string
    {
        $portableDataDir = env('VULNIX_DATA_DIR');
        if (is_string($portableDataDir) && $portableDataDir !== '') {
            $portableDatabase = rtrim($portableDataDir, "\\/").DIRECTORY_SEPARATOR.'vulnix.db';
            if (! is_dir(dirname($portableDatabase))) {
                mkdir(dirname($portableDatabase), 0777, true);
            }

            return realpath($portableDatabase) ?: $portableDatabase;
        }

        $devDatabaseVar = base_path('../backend/var/vulnix.db');
        if (is_file($devDatabaseVar)) {
            return realpath($devDatabaseVar) ?: $devDatabaseVar;
        }

        $devDatabase = base_path('../backend/vulnix.db');
        if (is_file($devDatabase)) {
            return realpath($devDatabase) ?: $devDatabase;
        }

        $configured = config('database.connections.sqlite.database') ?: env('DB_DATABASE');
        if (is_string($configured) && $configured !== '' && $configured !== ':memory:') {
            if (! preg_match('/^([A-Za-z]:[\\\\\\/]|\\\\\\\\|\\/)/', $configured)) {
                $configured = base_path($configured);
            }

            return realpath($configured) ?: $configured;
        }

        return $devDatabaseVar;
    }

    private function scheduleUpdateCheck(): void
    {
        if (! config('nativephp.updater.enabled')) {
            return;
        }

        try {
            AutoUpdater::checkForUpdates();
        } catch (\Throwable) {
            // silencioso em dev — updater so funciona no app empacotado
        }
    }

    /**
     * Return an array of php.ini directives to be set.
     */
    public function phpIni(): array
    {
        return [
        ];
    }
}
