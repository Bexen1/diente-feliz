<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReporteRequest;
use App\Models\VistaReporte;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class VistaReporteController extends Controller
{
    public function store(ReporteRequest $request)
    {
        $vista = $request->validate([
            'nombre' => ['required', 'string', 'max:80'],
            'periodo' => ['required', Rule::in(array_keys(VistaReporte::PERIODOS))],
            'tipo' => ['required'],
            'desde' => ['required_if:periodo,fijo'],
            'hasta' => ['required_if:periodo,fijo'],
        ]);
        $tipo = $vista['tipo'];
        abort_if($tipo === 'tratamientos' && ! $request->user()->puede('fichas.gestionar'), 403);
        $consulta = ['tipo' => $tipo] + $request->filtros($tipo);
        if ($vista['periodo'] === 'fijo') {
            $consulta += ['desde' => $vista['desde'], 'hasta' => $vista['hasta']];
        }

        VistaReporte::query()->upsert([[
            'usuario_id' => $request->user()->id,
            'nombre' => $vista['nombre'],
            'periodo' => $vista['periodo'],
            'parametros' => json_encode($consulta, JSON_THROW_ON_ERROR),
        ]], ['usuario_id', 'nombre'], ['parametros', 'periodo']);

        return redirect()->route('reportes.index', VistaReporte::fechas($vista['periodo']) + $consulta)
            ->with('exito', 'Vista guardada.');
    }

    public function show(Request $request, int $vista)
    {
        $guardada = $this->delUsuario($request, $vista);
        $consulta = $guardada->consulta();
        abort_if($consulta['tipo'] === 'tratamientos' && ! $request->user()->puede('fichas.gestionar'), 403);

        if (Validator::make($consulta, (new ReporteRequest)->rules())->fails()) {
            return redirect()->route('reportes.index')->with('error', 'La vista guardada contiene filtros que ya no están disponibles.');
        }

        return redirect()->route('reportes.index', $consulta);
    }

    public function destroy(Request $request, int $vista)
    {
        $this->delUsuario($request, $vista)->delete();

        return back()->with('exito', 'Vista eliminada.');
    }

    private function delUsuario(Request $request, int $vista): VistaReporte
    {
        return VistaReporte::where('usuario_id', $request->user()->id)->findOrFail($vista);
    }
}
