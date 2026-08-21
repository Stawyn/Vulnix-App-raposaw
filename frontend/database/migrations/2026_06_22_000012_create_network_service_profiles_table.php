<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('network_service_profiles')) {
            return;
        }

        Schema::create('network_service_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('profile_key', 64)->unique();
            $table->unsignedInteger('port')->nullable()->index();
            $table->string('protocol', 8)->default('tcp');
            $table->string('service_name', 64)->nullable()->index();
            $table->string('display_name', 120);
            $table->text('description')->nullable();
            $table->text('impacto')->nullable();
            $table->text('remediacao')->nullable();
            $table->string('cwe_id', 20)->nullable();
            $table->string('cvss_score', 10)->nullable();
            $table->string('cvss_metrics', 255)->nullable();
            $table->string('severity', 20)->default('info');
            $table->string('risk_tier', 20)->default('low');
            $table->string('source', 30)->default('curated');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('network_service_profiles');
    }
};
