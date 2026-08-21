<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('vulnerabilidades')) {
            return;
        }

        $hasStatus = Schema::hasColumn('vulnerabilidades', 'status');
        $hasConfidence = Schema::hasColumn('vulnerabilidades', 'confianca');

        if ($hasStatus && $hasConfidence) {
            return;
        }

        Schema::table('vulnerabilidades', function (Blueprint $table) use ($hasStatus, $hasConfidence) {
            if (!$hasStatus) {
                $table->string('status', 20)
                    ->default('aberto')
                    ->after('falso_positivo')
                    ->comment('Ciclo de vida: aberto, corrigido, falso_positivo, ignorado');
            }

            if (!$hasConfidence) {
                $table->unsignedTinyInteger('confianca')
                    ->nullable()
                    ->after('status')
                    ->comment('Confiança do scanner 0-100 (null = não informado)');
            }
        });
    }

    public function down(): void
    {
        Schema::table('vulnerabilidades', function (Blueprint $table) {
            $table->dropColumn(['status', 'confianca']);
        });
    }
};
