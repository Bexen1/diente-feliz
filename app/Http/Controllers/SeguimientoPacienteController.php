<?php

namespace App\Http\Controllers;

use App\Models\Paciente;
use App\Services\SeguimientoPacienteService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SeguimientoPacienteController extends Controller
{
    public function index(Request $request, SeguimientoPacienteService $seguimiento)
    {
        $usuario = $request->user();
        $filtros = $request->validate([
            'estado' => ['nullable', Rule::in(['pendientes', 'mis-seguimientos', 'contactados', 'todos'])],
            'buscar' => Paciente::REGLAS_BUSQUEDA,
        ]);
        $estado = $filtros['estado'] ?? 'pendientes';
        $buscar = $filtros['buscar'] ?? '';

        $pacientes = $seguimiento->pendientes($usuario)
            ->coincideCon($buscar)
            ->when($estado === 'pendientes', fn ($q) => $q->whereDoesntHave('seguimiento', fn ($s) => $s->whereNotNull('contactado_en')))
            ->when($estado === 'mis-seguimientos', fn ($q) => $q->whereHas('seguimiento', fn ($s) => $s
                ->where('responsable_id', $usuario->id)->whereNull('contactado_en')))
            ->when($estado === 'contactados', fn ($q) => $q->whereHas('seguimiento', fn ($s) => $s->whereNotNull('contactado_en')))
            ->orderBy('nombre')->orderBy('id')->paginate(20)->appends(['estado' => $estado, 'buscar' => $filtros['buscar'] ?? null]);

        return response()->view('reportes.seguimiento', compact('pacientes', 'estado', 'buscar'))->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, Paciente $paciente, SeguimientoPacienteService $seguimiento)
    {
        $datos = $request->validate(['accion' => ['required', Rule::in(['tomar', 'contactar', 'liberar', 'reabrir'])]]);
        $seguimiento->actualizar($paciente, $request->user(), $datos['accion']);

        return back()->with('exito', match ($datos['accion']) {
            'tomar' => 'Seguimiento asignado a tu usuario.',
            'contactar' => 'Contacto registrado.',
            'liberar' => 'Seguimiento liberado.',
            'reabrir' => 'Seguimiento reabierto.',
        });
    }
}
