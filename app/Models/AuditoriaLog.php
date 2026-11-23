<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditoriaLog extends Model
{
    private const CAMPOS_CLINICOS = [
        'evoluciones' => ['diagnostico', 'tratamiento_realizado'],
        'fichas_clinicas' => ['evolucion_general'],
        'radiografias' => ['diagnostico'],
    ];

    protected $table = 'auditoria_logs';

    protected $fillable = ['usuario_id', 'accion', 'tabla_afectada', 'registro_id', 'payload_cambios_json', 'ip'];

    protected function casts(): array
    {
        return ['payload_cambios_json' => 'array'];
    }

    protected function payloadCambiosJson(): Attribute
    {
        return Attribute::get(fn (?string $valor) => self::ocultarTextoClinico(
            $this->tabla_afectada,
            $this->fromJson($valor),
        ));
    }

    public static function ocultarTextoClinico(string $tabla, ?array $cambios): ?array
    {
        $campos = self::CAMPOS_CLINICOS[$tabla] ?? [];

        foreach (['antes', 'despues'] as $lado) {
            foreach ($campos as $campo) {
                if (isset($cambios[$lado][$campo])) {
                    $cambios[$lado][$campo] = '(texto clínico omitido)';
                }
            }
        }

        return $cambios;
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function cita(): BelongsTo
    {
        return $this->belongsTo(Cita::class, 'registro_id');
    }
}
