<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pacientes', function (Blueprint $table) {
            $table->string('canal_recordatorios', 15)->nullable();
        });
        Schema::table('citas', function (Blueprint $table) {
            $table->unsignedInteger('version_recordatorio')->default(0);
        });
        Schema::create('recordatorios_cita', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cita_id')->constrained('citas')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('canal', 15);
            $table->string('estado', 20);
            $table->string('token_hash', 64)->unique();
            $table->string('contacto_hash', 64);
            $table->string('referencia', 191)->nullable()->unique();
            $table->timestamp('enviado_en')->nullable();
            $table->timestamp('confirmado_en')->nullable();
            $table->timestamps();
            $table->unique(['cita_id', 'version', 'canal']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recordatorios_cita');
        Schema::table('citas', fn (Blueprint $table) => $table->dropColumn('version_recordatorio'));
        Schema::table('pacientes', fn (Blueprint $table) => $table->dropColumn('canal_recordatorios'));
    }
};
