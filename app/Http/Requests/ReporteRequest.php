<?php

namespace App\Http\Requests;

use App\Models\Cita;
use App\Models\Paciente;
use App\Services\ReporteService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReporteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tipo' => ['nullable', Rule::in(array_keys(ReporteService::TIPOS))],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'formato' => ['nullable', Rule::in(['pantalla', 'imprimir', 'csv', 'pdf', 'xlsx'])],
            'estado_cita' => ['nullable', Rule::in(Cita::ESTADOS)],
            'sucursal_id' => ['bail', 'nullable', 'integer', 'exists:sucursales,id'],
            'doctor_id' => ['bail', 'nullable', 'integer', 'exists:doctores,id'],
            'box_id' => ['bail', 'nullable', 'integer', 'exists:box,id'],
            'solo_vigentes' => ['nullable', 'boolean'],
            'antiguedad' => ['nullable', Rule::in(array_keys(ReporteService::FILTROS_SALDO))],
            'sin_proxima_cita' => ['nullable', 'boolean'],
            'buscar' => Paciente::REGLAS_BUSQUEDA,
        ];
    }

    public function filtros(string $tipo): array
    {
        $filtros = array_filter(match ($tipo) {
            'citas' => $this->safe()->only(['estado_cita', 'sucursal_id', 'doctor_id', 'box_id']),
            'saldos' => $this->safe()->only(['antiguedad']),
            'tratamientos' => ['sin_proxima_cita' => $this->boolean('sin_proxima_cita')],
            'ventas' => ['solo_vigentes' => $this->boolean('solo_vigentes')],
            default => [],
        });

        $buscar = $this->validated('buscar');
        if (in_array($tipo, ReporteService::TIPOS_CON_PACIENTE, true) && $buscar !== null && $buscar !== '') {
            $filtros['buscar'] = $buscar;
        }

        return $filtros;
    }
}
