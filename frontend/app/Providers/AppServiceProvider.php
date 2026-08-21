<?php

namespace App\Providers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->configureUnifiedSqliteDatabase();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureUnifiedSqliteDatabase(purge: true);
    }

    private function configureUnifiedSqliteDatabase(bool $purge = false): void
    {
        $databasePath = $this->resolveUnifiedSqliteDatabasePath();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $databasePath,
        ]);

        if (config()->has('database.connections.nativephp')) {
            config(['database.connections.nativephp.database' => $databasePath]);
        }

        if ($purge) {
            DB::purge('sqlite');
            DB::purge('nativephp');
        }
    }

    private function resolveUnifiedSqliteDatabasePath(): string
    {
        // PHPUnit must never open or mutate the operational database. The
        // testing connection is intentionally isolated in memory.
        if (app()->environment('testing')) {
            return ':memory:';
        }

        $portableDataDir = env('VULNIX_DATA_DIR');
        if (is_string($portableDataDir) && $portableDataDir !== '') {
            $portableDatabase = rtrim($portableDataDir, "\\/").DIRECTORY_SEPARATOR.'vulnix.db';
            if (! is_dir(dirname($portableDatabase))) {
                mkdir(dirname($portableDatabase), 0777, true);
            }

            return realpath($portableDatabase) ?: $portableDatabase;
        }

        // Em desenvolvimento, o banco SQLite fica em backend/var/vulnix.db (ou backend/vulnix.db).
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
}
