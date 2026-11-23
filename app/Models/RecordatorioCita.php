<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecordatorioCita extends Model
{
    protected $table = 'recordatorios_cita';

    protected $fillable = [
        'version', 'canal', 'estado', 'token_hash', 'contacto_hash', 'referencia', 'enviado_en', 'confirmado_en',
    ];

    protected $hidden = ['token_hash', 'contacto_hash'];

    protected function casts(): array
    {
        return ['enviado_en' => 'datetime', 'confirmado_en' => 'datetime'];
    }

    public function cita(): BelongsTo
    {
        return $this->belongsTo(Cita::class);
    }
}
