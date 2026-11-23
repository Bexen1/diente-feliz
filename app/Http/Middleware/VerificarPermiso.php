<?php

namespace App\Http\Middleware;

use App\Models\DetallePresupuesto;
use App\Models\Evolucion;
use App\Models\Paciente;
use App\Models\Radiografia;
use App\Services\AuditoriaService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class VerificarPermiso
{
    public function handle(Request $request, Closure $next, string ...$permisos): Response
    {
        $usuario = $request->user();

        if (! $usuario->puede(...$permisos)) {
            AuditoriaService::registrar('acceso_denegado', 'rutas', null, null, [
                'ruta' => $request->path(),
                'rol' => $usuario->rol->nombre,
                'permiso' => implode(', ', $permisos),
            ]);

            abort(403);
        }

        $accion = match ($permisos) {
            ['fichas.gestionar'] => 'verFicha',
            ['fichas.exportar'] => 'exportarFicha',
            ['plan.registrar'] => 'registrarPlan',
            default => null,
        };

        if ($accion === null) {
            return $next($request);
        }

        $registro = $request->route('paciente') ?? $request->route('evolucion')
            ?? $request->route('radiografia') ?? $request->route('detalle');
        $paciente = match (true) {
            $registro instanceof Paciente => $registro,
            $registro instanceof Evolucion, $registro instanceof Radiografia => $registro->ficha->paciente,
            $registro instanceof DetallePresupuesto => $registro->presupuesto->paciente,
            default => null,
        };
        abort_unless($paciente, 403);
        Gate::authorize($accion, $paciente);

        $respuesta = $next($request);
        $respuesta->headers->set('Cache-Control', 'private, no-store');

        return $respuesta;
    }
}
