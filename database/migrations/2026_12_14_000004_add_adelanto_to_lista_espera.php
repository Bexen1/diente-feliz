<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lista_espera', function (Blueprint $table) {
            $table->foreignId('cita_a_adelantar_id')->nullable()->constrained('citas')->restrictOnDelete();
            $table->date('fecha_preferida')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('lista_espera', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cita_a_adelantar_id');
            $table->dropColumn('fecha_preferida');
        });
    }
};
