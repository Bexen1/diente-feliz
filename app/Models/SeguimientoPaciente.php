<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SeguimientoPaciente extends Model
{
    protected $table = 'seguimientos_paciente';

    protected $fillable = ['paciente_id', 'responsable_id', 'contactado_por', 'contactado_en'];

    protected function casts(): array
    {
        return ['contactado_en' => 'datetime'];
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'responsable_id');
    }

    public function contacto(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'contactado_por');
    }
}
