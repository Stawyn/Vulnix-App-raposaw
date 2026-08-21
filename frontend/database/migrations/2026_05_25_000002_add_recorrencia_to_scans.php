<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('scans')) {
            return;
        }

        $hasRecurrence = Schema::hasColumn('scans', 'recorrencia');
        $hasNextExecution = Schema::hasColumn('scans', 'proxima_execucao');

        if ($hasRecurrence && $hasNextExecution) {
            return;
        }

        Schema::table('scans', function (Blueprint $table) use ($hasRecurrence, $hasNextExecution) {
            if (!$hasRecurrence) {
                $table->string('recorrencia', 20)
                    ->nullable()
                    ->after('agendamento')
                    ->comment('Frequência de repetição: diario, semanal, mensal, trimestral, anual');
            }

            if (!$hasNextExecution) {
                $table->dateTime('proxima_execucao')
                    ->nullable()
                    ->after('recorrencia')
                    ->comment('Próxima execução automática para scans recorrentes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('scans', function (Blueprint $table) {
            $table->dropColumn(['recorrencia', 'proxima_execucao']);
        });
    }
};
