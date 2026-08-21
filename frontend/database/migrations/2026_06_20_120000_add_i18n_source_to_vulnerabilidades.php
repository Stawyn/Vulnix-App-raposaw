<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vulnerabilidades', function (Blueprint $table) {
            if (!Schema::hasColumn('vulnerabilidades', 'i18n_source')) {
                $table->json('i18n_source')->nullable()->after('sugestao_ia');
            }
        });

        Schema::table('vulnerability_evidences', function (Blueprint $table) {
            if (!Schema::hasColumn('vulnerability_evidences', 'i18n_source')) {
                $table->json('i18n_source')->nullable()->after('remediation');
            }
        });

        Schema::table('vulnerability_types', function (Blueprint $table) {
            if (!Schema::hasColumn('vulnerability_types', 'i18n_source')) {
                $table->json('i18n_source')->nullable()->after('remediacao');
            }
        });
    }

    public function down(): void
    {
        Schema::table('vulnerabilidades', function (Blueprint $table) {
            if (Schema::hasColumn('vulnerabilidades', 'i18n_source')) {
                $table->dropColumn('i18n_source');
            }
        });

        Schema::table('vulnerability_evidences', function (Blueprint $table) {
            if (Schema::hasColumn('vulnerability_evidences', 'i18n_source')) {
                $table->dropColumn('i18n_source');
            }
        });

        Schema::table('vulnerability_types', function (Blueprint $table) {
            if (Schema::hasColumn('vulnerability_types', 'i18n_source')) {
                $table->dropColumn('i18n_source');
            }
        });
    }
};
