<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CupoLiberado extends Model
{
    protected $table = 'cupos_liberados';

    protected $fillable = ['doctor_id', 'box_id', 'cita_origen_id', 'inicio', 'fin', 'solicitud_ofrecida_id', 'ofrecida_por_id', 'ofrecida_en'];

    protected function casts(): array
    {
        return ['inicio' => 'datetime', 'fin' => 'datetime', 'ofrecida_en' => 'datetime'];
    }

    #[Scope]
    protected function visiblesPara(Builder $consulta, Usuario $usuario): void
    {
        if (! $usuario->esAdministrador() && $usuario->sucursal_clinica_id) {
            $consulta->whereHas('box', fn ($q) => $q->where('sucursal_id', $usuario->sucursal_clinica_id));
        }
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function box(): BelongsTo
    {
        return $this->belongsTo(Box::class);
    }

    public function solicitudOfrecida(): BelongsTo
    {
        return $this->belongsTo(SolicitudListaEspera::class, 'solicitud_ofrecida_id');
    }

    public function ofrecidaPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'ofrecida_por_id');
    }
}
