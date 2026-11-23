<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notificaciones_leidas', function (Blueprint $table) {
            $table->foreignId('usuario_id')->constrained('usuarios')->cascadeOnDelete();
            $table->foreignId('auditoria_log_id')->constrained('auditoria_logs')->cascadeOnDelete();
            $table->timestamp('leida_en');
            $table->primary(['usuario_id', 'auditoria_log_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notificaciones_leidas');
    }
};
