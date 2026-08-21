<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('vulnerabilidades') || Schema::hasColumn('vulnerabilidades', 'last_seen')) {
            return;
        }

        Schema::table('vulnerabilidades', function (Blueprint $table) {
            $table->dateTime('last_seen')
                ->nullable()
                ->after('confianca')
                ->comment('Ultima vez em que o achado foi detectado por um scanner');
        });
    }

    public function down(): void
    {
        Schema::table('vulnerabilidades', function (Blueprint $table) {
            $table->dropColumn('last_seen');
        });
    }
};
