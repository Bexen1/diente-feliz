<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vistas_reporte', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('usuarios')->cascadeOnDelete();
            $table->string('nombre', 80);
            $table->string('periodo', 16);
            $table->jsonb('parametros');
            $table->timestamps();
            $table->unique(['usuario_id', 'nombre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vistas_reporte');
    }
};
