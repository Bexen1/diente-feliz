<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lista_espera', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paciente_id')->constrained('pacientes')->restrictOnDelete();
            $table->foreignId('sucursal_id')->nullable()->constrained('sucursales')->restrictOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained('doctores')->restrictOnDelete();
            $table->jsonb('dias');
            $table->time('desde')->nullable();
            $table->time('hasta')->nullable();
            $table->string('estado', 16)->default('pendiente');
            $table->foreignId('cita_id')->nullable()->unique()->constrained('citas')->restrictOnDelete();
            $table->timestamps();
            $table->index(['estado', 'created_at']);
        });
        DB::statement("CREATE UNIQUE INDEX lista_espera_paciente_pendiente ON lista_espera (paciente_id) WHERE estado = 'pendiente'");

        Schema::create('cupos_liberados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')->constrained('doctores')->restrictOnDelete();
            $table->foreignId('box_id')->constrained('box')->restrictOnDelete();
            $table->foreignId('cita_origen_id')->constrained('citas')->restrictOnDelete();
            $table->timestamp('inicio')->index();
            $table->timestamp('fin');
            $table->foreignId('solicitud_ofrecida_id')->nullable()->constrained('lista_espera')->nullOnDelete();
            $table->foreignId('ofrecida_por_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamp('ofrecida_en')->nullable();
            $table->timestamps();
            $table->unique(['doctor_id', 'box_id', 'inicio', 'fin']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cupos_liberados');
        Schema::dropIfExists('lista_espera');
    }
};
