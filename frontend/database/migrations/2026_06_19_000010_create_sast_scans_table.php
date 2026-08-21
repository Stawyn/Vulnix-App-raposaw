<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sast_scans', function (Blueprint $table) {
            $table->id();
            $table->string('project_name', 255);
            $table->string('target_path', 1000);
            $table->string('profile', 20)->default('audit');
            $table->string('status', 20)->default('aguardando');
            $table->json('options')->nullable();
            $table->json('tools_used')->nullable();
            $table->json('summary')->nullable();
            $table->json('severity_counts')->nullable();
            $table->string('report_path', 1000)->nullable();
            $table->string('sarif_path', 1000)->nullable();
            $table->longText('raw_output')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['profile', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sast_scans');
    }
};
