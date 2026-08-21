<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indices usados pelas telas de listagem.
 *
 * Explicacao leiga: estas telas perguntam sempre pelas mesmas colunas, como
 * alvo, severidade, status e datas recentes. Os indices funcionam como um
 * sumario do banco para o SQLite encontrar essas linhas sem varrer tudo.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->addIndexIfMissing('targets', ['created_at'], 'idx_targets_created_at');
        $this->addIndexIfMissing('targets', ['ativo', 'url'], 'idx_targets_ativo_url');

        $this->addIndexIfMissing('scans', ['target_id', 'id'], 'idx_scans_target_id_id');
        $this->addIndexIfMissing('scans', ['status', 'created_at'], 'idx_scans_status_created_at');
        $this->addIndexIfMissing('scans', ['finalizado_em', 'iniciado_em', 'created_at'], 'idx_scans_recent_dates');

        $this->addIndexIfMissing('vulnerabilidades', ['target_id', 'severidade'], 'idx_vulns_target_severity');
        $this->addIndexIfMissing('vulnerabilidades', ['scan_id', 'severidade'], 'idx_vulns_scan_severity');
        $this->addIndexIfMissing('vulnerabilidades', ['status', 'created_at'], 'idx_vulns_status_created_at');
        $this->addIndexIfMissing('vulnerabilidades', ['last_seen'], 'idx_vulns_last_seen');

        $this->addIndexIfMissing('discovered_assets', ['domain', 'subdomain', 'port'], 'idx_discovery_domain_host_port');
        $this->addIndexIfMissing('discovered_assets', ['status', 'domain'], 'idx_discovery_status_domain');
    }

    private function addIndexIfMissing(string $tableName, array $columns, string $indexName): void
    {
        if (!Schema::hasTable($tableName) || Schema::hasIndex($tableName, $indexName)) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName): void {
            $table->index($columns, $indexName);
        });
    }

    public function down(): void
    {
        Schema::table('discovered_assets', function (Blueprint $table) {
            $table->dropIndex('idx_discovery_status_domain');
            $table->dropIndex('idx_discovery_domain_host_port');
        });

        Schema::table('vulnerabilidades', function (Blueprint $table) {
            $table->dropIndex('idx_vulns_last_seen');
            $table->dropIndex('idx_vulns_status_created_at');
            $table->dropIndex('idx_vulns_scan_severity');
            $table->dropIndex('idx_vulns_target_severity');
        });

        Schema::table('scans', function (Blueprint $table) {
            $table->dropIndex('idx_scans_recent_dates');
            $table->dropIndex('idx_scans_status_created_at');
            $table->dropIndex('idx_scans_target_id_id');
        });

        Schema::table('targets', function (Blueprint $table) {
            $table->dropIndex('idx_targets_ativo_url');
            $table->dropIndex('idx_targets_created_at');
        });
    }
};
