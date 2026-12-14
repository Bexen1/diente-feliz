<?php

namespace App\Http\Requests;

use App\Models\Horario;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListaEsperaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $usuario = $this->user();
        $sucursal = $usuario->esAdministrador() ? null : $usuario->sucursal_clinica_id;

        return [
            'paciente_id' => $this->isMethod('POST')
                ? ['bail', 'required', 'integer', Rule::exists('pacientes', 'id')->where('activo', true)]
                : ['prohibited'],
            'sucursal_id' => $sucursal
                ? ['required', 'integer', Rule::in([$sucursal])]
                : ['bail', 'nullable', 'integer', 'exists:sucursales,id'],
            'doctor_id' => ['bail', 'nullable', 'integer', Rule::exists('doctores', 'id')->where('activo', true)],
            'cita_a_adelantar_id' => ['nullable', 'integer', 'min:1'],
            'fecha_preferida' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'dias' => ['nullable', 'array', 'max:7'],
            'dias.*' => ['integer', 'distinct', Rule::in(array_keys(Horario::DIAS))],
            'desde' => ['required_with:hasta', 'nullable', 'date_format:H:i'],
            'hasta' => ['required_with:desde', 'nullable', 'date_format:H:i', 'after:desde'],
        ];
    }

    public function preferencias(): array
    {
        return [
            'sucursal_id' => $this->validated('sucursal_id'),
            'doctor_id' => $this->validated('doctor_id'),
            'fecha_preferida' => $this->validated('fecha_preferida'),
            'dias' => array_values(array_map('intval', $this->validated('dias') ?? [])),
            'desde' => $this->validated('desde'),
            'hasta' => $this->validated('hasta'),
        ];
    }
}
