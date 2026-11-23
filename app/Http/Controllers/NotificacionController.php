<?php

namespace App\Http\Controllers;

use App\Models\AuditoriaLog;
use App\Models\Cita;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class NotificacionController extends Controller
{
    public function index(Request $request)
    {
        $usuario = $request->user();
        $notificaciones = $this->eventos($usuario)
            ->leftJoin('notificaciones_leidas as lecturas', function (JoinClause $join) use ($usuario) {
                $join->on('lecturas.auditoria_log_id', '=', 'auditoria_logs.id')
                    ->where('lecturas.usuario_id', $usuario->id);
            })
            ->select('auditoria_logs.*', 'lecturas.leida_en')
            ->with('cita.paciente')
            ->orderByDesc('auditoria_logs.id')
            ->simplePaginate(20);

        return view('notificaciones.index', compact('notificaciones'));
    }

    public function abrir(Request $request, int $registro)
    {
        $usuario = $request->user();
        $evento = $this->eventos($usuario)->findOrFail($registro);
        $cita = $evento->cita()->firstOrFail();
        Gate::authorize('ver', $cita);

        DB::table('notificaciones_leidas')->insertOrIgnore([
            'usuario_id' => $usuario->id,
            'auditoria_log_id' => $evento->id,
            'leida_en' => now(),
        ]);

        return redirect()->route('citas.show', $cita);
    }

    private function eventos(Usuario $usuario): Builder
    {
        return AuditoriaLog::query()
            ->where('tabla_afectada', 'citas')
            ->whereIn('registro_id', Cita::visiblesPara($usuario)->select('id'))
            ->where(function (Builder $consulta) {
                $consulta->where('accion', 'cancelar')
                    ->orWhere(fn (Builder $horario) => $horario->where('accion', 'reagendar')
                        ->whereRaw("((payload_cambios_json->'antes') - 'estado'::text) IS DISTINCT FROM ((payload_cambios_json->'despues') - 'estado'::text)"))
                    ->orWhere(fn (Builder $estado) => $estado->where('accion', 'cambiar_estado')
                        ->where('payload_cambios_json->despues->estado', 'confirmada'));
            });
    }
}
