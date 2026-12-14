<?php

namespace App\Http\Controllers;

use App\Http\Requests\AgendaFiltroRequest;
use App\Models\CupoLiberado;
use App\Services\ListaEsperaService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CupoLiberadoController extends Controller
{
    public function show(Request $request, CupoLiberado $cupo, ListaEsperaService $lista)
    {
        $cupo = CupoLiberado::visiblesPara($request->user())->with([
            'doctor.usuario', 'box.sucursal', 'solicitudOfrecida.paciente', 'ofrecidaPor',
        ])->findOrFail($cupo->id);
        $problema = $lista->problemaDeDisponibilidad($cupo);
        $contextoAgenda = AgendaFiltroRequest::contextoPara($request);
        $solicitudes = $problema ? collect() : $lista->coincidencias($cupo, $request->user())->get();

        return response()->view('lista-espera.cupo', compact('cupo', 'problema', 'solicitudes', 'contextoAgenda'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, CupoLiberado $cupo, ListaEsperaService $lista)
    {
        $datos = $request->validate([
            'accion' => ['required', Rule::in(['ofrecer', 'reservar', 'liberar'])],
            'solicitud_id' => ['required', 'integer', 'min:1'],
        ]);
        $cita = $lista->gestionar($cupo, $request->user(), $datos['accion'], (int) $datos['solicitud_id']);
        $contextoAgenda = AgendaFiltroRequest::contextoPara($request);
        if ($cita) {
            $mensaje = $cita->estado === 'reagendada' ? 'Cita adelantada para ' : 'Cupo reservado para ';

            return redirect()->route('citas.show', ['cita' => $cita, 'agenda' => $contextoAgenda])
                ->with('exito', $mensaje.$cita->paciente->nombre.'.');
        }

        return redirect()->route('cupos-liberados.show', ['cupo' => $cupo, 'agenda' => $contextoAgenda])
            ->with('exito', $datos['accion'] === 'ofrecer' ? 'Oferta registrada.' : 'Oferta liberada.');
    }
}
