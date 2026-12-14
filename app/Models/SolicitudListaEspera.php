<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SolicitudListaEspera extends Model
{
    public const ESTADOS = ['pendiente' => 'Pendiente', 'reservada' => 'Reservada', 'retirada' => 'Retirada'];

    protected $table = 'lista_espera';

    protected $fillable = ['paciente_id', 'sucursal_id', 'doctor_id', 'dias', 'desde', 'hasta', 'estado', 'cita_id', 'cita_a_adelantar_id', 'fecha_preferida'];

    protected function casts(): array
    {
        return ['dias' => 'array', 'fecha_preferida' => 'date'];
    }

    #[Scope]
    protected function visiblesPara(Builder $consulta, Usuario $usuario): void
    {
        if (! $usuario->esAdministrador() && $usuario->sucursal_clinica_id) {
            $consulta->where(fn ($q) => $q->whereNull('sucursal_id')->orWhere('sucursal_id', $usuario->sucursal_clinica_id));
        }
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    public function cita(): BelongsTo
    {
        return $this->belongsTo(Cita::class);
    }

    public function citaAAdelantar(): BelongsTo
    {
        return $this->belongsTo(Cita::class, 'cita_a_adelantar_id');
    }
}
