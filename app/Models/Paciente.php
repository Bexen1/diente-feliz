<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Paciente extends Model
{
    protected $table = 'pacientes';

    protected $fillable = [
        'rut', 'nombre', 'fecha_nacimiento', 'telefono', 'email', 'direccion',
        'contacto_emergencia_nombre', 'contacto_emergencia_telefono', 'convenio_id', 'canal_recordatorios',
        'alergias', 'patologias', 'medicamentos', 'activo',
    ];

    public const CAMPOS_SALUD = ['alergias', 'patologias', 'medicamentos'];

    public const REGLAS_BUSQUEDA = ['nullable', 'string', 'max:150'];

    #[Scope]
    protected function coincideCon(Builder $consulta, string $buscar): void
    {
        $buscar = trim($buscar);
        if ($buscar === '') {
            return;
        }

        $nombre = strtr(mb_strtolower($buscar), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u']);
        $patron = '%'.strtr($nombre, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $rut = str_replace(['.', '-', ' '], '', strtoupper($buscar));

        $consulta->where(function (Builder $q) use ($patron, $rut) {
            $q->whereRaw("translate(lower(pacientes.nombre), 'áéíóúü', 'aeiouu') LIKE ? ESCAPE '!'", [$patron]);

            if (preg_match('/^\d+[K]?$/D', $rut)) {
                $q->orWhereRaw("translate(upper(pacientes.rut), '.- ', '') LIKE ?", ['%'.$rut.'%']);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'fecha_nacimiento' => 'date',
            'activo' => 'boolean',
            'alergias' => 'encrypted',
            'patologias' => 'encrypted',
            'medicamentos' => 'encrypted',
        ];
    }

    public function convenio(): BelongsTo
    {
        return $this->belongsTo(Convenio::class, 'convenio_id');
    }

    public function ficha(): HasOne
    {
        return $this->hasOne(FichaClinica::class, 'paciente_id');
    }

    public function citas(): HasMany
    {
        return $this->hasMany(Cita::class, 'paciente_id');
    }

    public function presupuestos(): HasMany
    {
        return $this->hasMany(Presupuesto::class, 'paciente_id');
    }

    public function seguimiento(): HasOne
    {
        return $this->hasOne(SeguimientoPaciente::class, 'paciente_id');
    }
}
