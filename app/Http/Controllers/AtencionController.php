<?php

namespace App\Http\Controllers;

use App\Http\Requests\AgendaFiltroRequest;
use App\Models\Cita;
use App\Models\Evolucion;
use App\Services\AuditoriaService;
use App\Services\OdontogramaService;
use Illuminate\Http\Request;

class AtencionController extends Controller
{
    public function show(Request $request, Evolucion $evolucion, OdontogramaService $odontograma)
    {
        $evolucion->load(['doctor.usuario', 'ficha.paciente.convenio', 'detalle.tratamiento', 'detalle.presupuesto']);
        AuditoriaService::registrar('ver', 'evoluciones', $evolucion->id);
        $ficha = $evolucion->ficha;
        $dia = $evolucion->fecha->toDateString();

        $anterior = $ficha->evoluciones()
            ->where(fn ($q) => $q->where('fecha', '<', $dia)->orWhere(fn ($q) => $q->where('fecha', $dia)->where('id', '<', $evolucion->id)))
            ->orderByDesc('fecha')->orderByDesc('id')->first();
        $siguiente = $ficha->evoluciones()
            ->where(fn ($q) => $q->where('fecha', '>', $dia)->orWhere(fn ($q) => $q->where('fecha', $dia)->where('id', '>', $evolucion->id)))
            ->orderBy('fecha')->orderBy('id')->first();

        $datos = [
            'evolucion' => $evolucion,
            'paciente' => $ficha->paciente,
            'citas' => Cita::with(['doctor.usuario', 'box.sucursal'])
                ->where('paciente_id', $ficha->paciente_id)
                ->when($evolucion->cita_id, fn ($q) => $q->whereKey($evolucion->cita_id), fn ($q) => $q->whereDate('hora_inicio', $dia))
                ->orderBy('hora_inicio')
                ->get(),
            'cambios' => $odontograma->historial($ficha, null, 52, $evolucion->cita_id ? null : $dia, $evolucion->cita_id),
            'radiografias' => $ficha->radiografias()->whereDate('fecha', $dia)->get(),
            'otras' => $ficha->evoluciones()->with('doctor.usuario')->whereDate('fecha', $dia)->where('id', '<>', $evolucion->id)->get(),
            'anterior' => $anterior,
            'siguiente' => $siguiente,
            'contextoAgenda' => AgendaFiltroRequest::contextoPara($request),
        ];

        if ($request->boolean('panel')) {
            return response()->view('fichas.atencion-detalle', $datos)
                ->header('Cache-Control', 'no-store, private');
        }

        return view('fichas.atencion', $datos);
    }
}
