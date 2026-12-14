<?php

namespace App\Http\Requests;

use App\Models\Paciente;
use App\Models\Presupuesto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PresupuestoFiltroRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'estado' => ['nullable', Rule::in(Presupuesto::ESTADOS)],
            'paciente_id' => ['nullable', 'integer', 'exists:pacientes,id'],
            'buscar' => Paciente::REGLAS_BUSQUEDA,
            'saldo' => ['nullable', Rule::in(['pendiente', 'antiguo'])],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ];
    }
}
