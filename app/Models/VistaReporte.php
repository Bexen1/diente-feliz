<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class VistaReporte extends Model
{
    public const PERIODOS = [
        'fijo' => 'Fechas del reporte actual',
        'hoy' => 'Hoy',
        'semana' => 'Semana actual',
        'mes' => 'Mes actual',
    ];

    protected $table = 'vistas_reporte';

    protected $fillable = ['usuario_id', 'nombre', 'periodo', 'parametros'];

    protected function casts(): array
    {
        return ['parametros' => 'array'];
    }

    public function consulta(): array
    {
        return self::fechas($this->periodo) + $this->parametros;
    }

    public static function fechas(string $periodo): array
    {
        $hoy = today();
        $intervalo = match ($periodo) {
            'hoy' => [$hoy, $hoy],
            'semana' => [$hoy->copy()->startOfWeek(Carbon::MONDAY), $hoy->copy()->endOfWeek(Carbon::SUNDAY)],
            'mes' => [$hoy->copy()->startOfMonth(), $hoy->copy()->endOfMonth()],
            default => null,
        };

        return $intervalo ? ['desde' => $intervalo[0]->toDateString(), 'hasta' => $intervalo[1]->toDateString()] : [];
    }
}
