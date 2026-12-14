<?php

namespace App\Http\Requests;

use App\Models\Paciente;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AgendaFiltroRequest extends FormRequest
{
    private const FILTROS = [
        'fecha' => ['nullable', 'date_format:Y-m-d'],
        'doctor_id' => ['bail', 'nullable', 'integer', 'exists:doctores,id'],
        'box_id' => ['bail', 'nullable', 'integer', 'exists:box,id'],
        'sucursal_id' => ['bail', 'nullable', 'integer', 'exists:sucursales,id'],
        'vista' => ['nullable', 'in:dia,semana'],
        'buscar' => Paciente::REGLAS_BUSQUEDA,
    ];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return self::FILTROS;
    }

    public static function contextoPara(Request $request): array
    {
        $contexto = $request->query()['agenda'] ?? [];
        $validacion = Validator::make(is_array($contexto) ? $contexto : [], self::FILTROS);

        return $validacion->fails() ? [] : array_filter($validacion->validated(), fn ($valor) => $valor !== null && $valor !== '');
    }
}
